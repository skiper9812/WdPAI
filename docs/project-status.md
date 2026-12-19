# Project Status — Exists vs Planned

Detailed module-level inventory verified directly against live files in `public/`, `src/`, `docker/`, `.agents/`, and root configuration files. Extracted from [`AGENTS.md`](../AGENTS.md) so the root rule file stays concise.

> **Last verified against codebase:** 2026-12-19 (`UI-04.1` complete on `feat/ui-04-status-pages-and-states`). Always re-check live files before editing; never import or describe planned modules as existing.

---

## 1. Exists (verified in repository)

### Infrastructure, Docker & Tooling
- **Docker Compose (`docker-compose.yaml`):** 5 active services on `pg-network`:
  - `server` (`docker/nginx/Dockerfile`, `nginx:stable-alpine`, `docker/nginx/nginx.conf`, host port `${APP_PORT:-8080}:80`, read-only `./public:/app/public:ro`, `depends_on: php`, `server_tokens off`, `client_max_body_size 10m`, security headers, FastCGI restricted to `internal` `/index.php`, `/views` & `/uploads/*.php` blocked).
  - `db` (`docker/db/Dockerfile`, `postgres:18-alpine`, host port `${POSTGRES_PORT:-5433}:5432`, persistent `pg-data:/var/lib/postgresql` for PG18 `PGDATA=/var/lib/postgresql/18/docker`, read-only init mount `./docker/db/init:/docker-entrypoint-initdb.d:ro`, TCP `pg_isready` healthcheck).
  - `php` (`docker/php/Dockerfile`, `php:8.3-fpm-alpine` + Composer 2 + extensions `opcache`, `zip`, `gd`, `bcmath`, `pgsql`, `pdo_pgsql`, hardened `docker/php/portal.ini` + env-aware `docker/php/entrypoint.sh`, explicit `COPY` of `composer.*`, `lang/`, `public/`, `src/`, `APP_ENV` + `DB_*` + `MAIL_*` env passthrough, `depends_on: db (service_healthy)`, startup command `composer install --no-dev --optimize-autoloader && php-fpm`).
  - `mailpit` (`axllent/mailpit:latest`, web UI `${MAILPIT_PORT:-8025}:8025`).
  - `pgadmin-wdpai` (`dpage/pgadmin4:latest`, web UI `${PGADMIN_PORT:-5050}:80`, `depends_on: db`).
  - *(Commented out: `ollama` service.)*
- **Composer (`composer.json`, `composer.lock`):** PSR-4 autoloading (`App\Controller\` -> `src/controllers/`, `App\` -> `src/`), zero dependencies currently declared.
- **Environment & Git hygiene:** `.env.example` (28 lines, placeholders for App, PostgreSQL, Mailpit, pgAdmin, Production `DOMAIN`), `.gitignore`, `.geminiignore`, `.dockerignore`, root `AGENTS.md`.
- **Antigravity AI workflow (`.agents/`):**
  - Hooks (`.agents/hooks.json`):
    - `.agents/hooks/session-start.mjs` (injects Git branch, dirty file count, and active `## Current state` from `docs/sections/*/*_todo.md`).
    - `.agents/hooks/guard-secrets.mjs` (blocks reading/writing `.env` and private keys/certs while allowing `.env.example`).
    - `.agents/hooks/guard-commands.mjs` (blocks agent Git write commands, commit squashing, secret shell exposure; prompts on destructive SQL/Docker commands).
  - Skills (`.agents/skills/*/SKILL.md`): `add-php-endpoint`, `add-portal-view`, `add-db-migration`, `audit-security-php`, `review-and-handoff`.
  - Canonical reviewer profiles (`.agents/subagents/*.md`): `security-auditor.md` (read-only), `contract-checker.md` (read-only), `ui-standards-reviewer.md` (read-only), `verification-runner.md` (executable DoD in Docker).
- **Documentation (`README.md`, `docs/`):** Core product/architecture/decision/workflow/contract/schema docs and initial 3 section folders (`platform-infra`, `auth-rbac`, `ui-shell`) exist in `docs/`; root `README.md` remains a 1-line placeholder (`"# WdPAI"`) until `INFRA-09.2`.

### Backend (`public/index.php`, `src/`, `lang/`)
- **Front Controller (`public/index.php`):** Loads Composer autoloader, registers `set_error_handler` (converting active PHP errors to `ErrorException`) and fatal-error `register_shutdown_function`, builds `Container::createDefault()`, resolves `ErrorHandler`, configures PHP session cookie parameters (`lifetime=0`, `path=/`, `secure=AppController::isHttpsRequest()`, `httponly=true`, `samesite=Lax`), starts session, registers 6 active portal routes on `Routing` (`/` and `/main` and `POST /logout` as `ACCESS_AUTHENTICATED`, plus public `GET`/`POST /login` and `POST /locale`; Lab 2 `/projects*` removed), dispatches inside centralized `try/catch (Throwable)`, and delegates HTTP/server errors to `ErrorHandler`.
- **Composition Root (`src/Container.php`):** Lazy per-request singleton DI container (`singleton()`, `instance()`, `has()`, `get()`, circular-dependency guard, `Container::createDefault()`) wiring shared `PDO`, `DormitoryRepository`, `UserRepository`, `Translator`, controllers (`DashboardController`, `DefaultController`, `LocaleController`, `SecurityController`), and `ErrorHandler` (Security Bingo `D1`).
- **Router (`src/Routing.php`):** Supports `GET`, `POST`, `PATCH`, `DELETE` (plus `HEAD` on `GET`), numeric `{id}` / `{id:int}` (with overflow -> `400`), custom regex `{name:regex}`, query-string parsing, strict URI validation (rejecting `//...`, schemes, hosts, `\0`), default-deny route access metadata (`ACCESS_AUTHENTICATED` default, 4 canonical roles, fail-closed policy `action`, pluggable `setAccessGuard()`), `405 Method Not Allowed` with `Allow`, and DI controller resolution.
- **HTTP Error Infrastructure (`src/Http/`):** `HttpException.php` (typed factories for `400`/`401`/`403`/`404`/`405`/`409`/`413`/`422`/`429` with `messageKey`/`messageParams` localization support) and `ErrorHandler.php` (Dual HTTP localized SSR HTML including styled `403`/`404` pages / `303 /login` vs localized `/api/*` JSON error envelopes via `Translator`, crash-safe `safeTranslate()`, output-buffer cleanup, secret-redacted + control-char-sanitized `error_log` for `500` errors — Security Bingo `E4`).
- **Internationalization (`src/Service/Translator.php`, `lang/pl.php`, `lang/en.php`):** Centralized PL/EN catalog (276 keys, 1:1 key and `:placeholder` parity covering errors, flash/state UI copy, auth/login, roles, navigation shell, and full dashboard copy), allowlisted `['pl', 'en']` lazy catalog loading, dynamic `$_SESSION['locale']` resolution (default `'pl'`), fallback to `'pl'` then key, and single-pass `strtr()` interpolation.
- **Database (`src/Database.php`):** Singleton + `createConnection(): PDO` factory wrapping PDO (`pgsql`, `ATTR_ERRMODE => ERRMODE_EXCEPTION`, `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC`, `ATTR_EMULATE_PREPARES => false`), failing fast on missing required `DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASSWORD` or invalid `DB_PORT` with zero fallback credentials.
- **Controllers (`src/controllers/`):**
  - `AppController.php`: Requires injected `Translator` (`translator()`, `locale()`, `trans()`), request context (`requestMethod`, `requestPath`, `isApiRequest`, `isGet`/`isPost`/`isPatch`/`isDelete`), typed query helpers (`queryString` with length + `\0` checks, `queryInt`), hardened internal-only `redirect()` (`303`, rejecting all ASCII control bytes `[\x00-\x1F\x7F]`, `\`, non-leading `/`, `//`), `isHttpsRequest()` (direct `HTTPS`, fail-closed `APP_ENV=production`, and trusted private/loopback proxy `X-Forwarded-Proto` last hop), `isAuthenticated()` (validates `$_SESSION['user']` array + positive `int` ID), `setNoStoreHeader()`, `requireLogin()` (SSR `303 /login` + `Cache-Control: no-store, private` or API `401`, and sets `Cache-Control: no-store, private` when authenticated), `csrfToken()`, `rotateCsrfToken()`, `isCsrfTokenValid()`, `requireApiCsrf()` (`X-CSRF-Token`), `destroySession()` (clears `$_SESSION`, expires `PHPSESSID` cookie with matching attributes, calls `session_destroy()`), `readJsonBody()` (`Content-Type: application/json`, 64 KB cap -> `413`, strict JSON object `{}` validation), `json()`/`jsonData()`/`jsonError()`/`noContent()`, `normalizeUserViewContext()` (localized, view-safe user display metadata), and allowlisted `render()` (injecting `$translator`, `$locale`, `$t`, `$csrfToken`, `$currentPath`, normalized `$currentUser`, and emitting `Cache-Control: no-store, private` when authenticated).
  - `LocaleController.php`: `switch()` (`POST /locale`, CSRF validation -> `403`, allowlisted locale validation -> `400`, updates `$_SESSION['locale']`, sends `Cache-Control: no-store, private`, redirects `303` to sanitized internal/same-origin target using `AppController::isHttpsRequest()`, rejecting control bytes, backslashes, external origins, `/locale`, `/logout`, and `/api/*`).
  - `SecurityController.php`: Receives injected `DormitoryRepository`, `UserRepository`, and `Translator` via constructor (zero `new Repository()` inside actions); `login()` (`GET`/`POST /login`, redirects authenticated `GET`/`HEAD /login` -> `303 /` with `Cache-Control: no-store, private`, validates CSRF -> `403`, missing/non-string fields -> `422` with per-field `$invalidFields`, invalid credentials -> `401` with generic `$invalidFields` and `Cache-Control: no-store, private`, passes `'scripts' => ['/scripts/login.js']`, `password_verify()`, `session_regenerate_id(true)` + `rotateCsrfToken()`, `$_SESSION['user'] = $user->toSessionArray()`, `303 /`) and `logout()` (`POST /logout`, `Routing::ACCESS_AUTHENTICATED` + `requireLogin()`, CSRF validation -> `403`, calls `destroySession()`, sets `Cache-Control: no-store, private`, redirects `303 /login`).
  - `DashboardController.php`: Receives injected `UserRepository` and `Translator` via DI; `index()` protected by `Routing::ACCESS_AUTHENTICATED` + `$this->requireLogin()` (`Cache-Control: no-store, private`), loads live `User` from PostgreSQL (destroying stale sessions if deleted), syncs `$_SESSION['user']`, and renders `main.html.php` with localized title and `normalizeUserViewContext()`.
  - `DefaultController.php`: `notFound()` (`404`, renders styled `not-found.html.php`), `forbidden()` (`403`, renders styled `forbidden.html.php`), and `renderFallbackError()` (localized, XSS-escaped HTML5 fallback for `400`/`405`/`500` or template render failure; Lab 2 `index()` removed and `ProjectController.php` deleted).
- **Models (`src/Model/`):** `Dormitory.php` and `User.php` (readonly typed properties, `verifyPassword()`, `hasRole()`, `isStaff()`, `locationLabel()`, `toSessionArray()`).
- **Repositories (`src/Repository/`):** Base `Repository.php` (requires explicit `PDO` injection — no singleton fallback), `DormitoryRepository.php` (`findAll()`, `findById()`), `UserRepository.php` (`findByDormitoryAndIdentifier()`, `findById()`, explicit column lists with `INNER JOIN dormitories`).

### Database (`docker/db/init/`)
- `001_create_dormitories.sql`: `dormitories` table (`id`, `code`, `name`, `campus`, `address`, `description`, `created_at`).
- `002_create_users.sql`: `users` table (`id`, `dormitory_id` FK `ON DELETE RESTRICT`, `identifier`, `email` `UNIQUE`, `password_hash`, `full_name`, `room_number`, `role` `CHECK ('student','porter','administration','admin')`, `created_at`, `UNIQUE (dormitory_id, identifier)`, index `idx_users_dormitory_id`).
- `003_seed_demo.sql`: Idempotent `ON CONFLICT DO NOTHING` seed of 4 dormitories (`DS-1 Rumcajs`, `DS-2 Leon`, `DS-3 Bartek`, `DS-4 Balon`) and 4 demo accounts (`123456` student, `portier1` porter, `adm1` administration, `root` admin) with bcrypt (`$2y$10$`) hashes.

### Frontend (`public/views/`, `public/css/`, `public/scripts/`, `public/img/`)
- **Layout & views:** `layout.html.php` (dynamic `<html lang>`, `<meta name="csrf-token">`, pre-CSS `theme-init.js`, deferred `theme.js`, conditional authenticated `nav-menu.js`, plus optional `$scripts`), `login.html.php` (with `.login-controls-bar` hosting `#theme-toggle` + `POST /locale` `PL`/`EN` switcher), `main.html.php`, styled `not-found.html.php` (`404`), and styled `forbidden.html.php` (`403`). *(All Lab 2 leftover views `home`/`projects`/`project` deleted.)*
- **Shared & dashboard partials (`public/views/partials/`):** Bilingual (`PL`/`EN`), live-user-aware `navigation.php` (`#theme-toggle` in place, avatar-triggered `<details id="profile-menu">` dropdown on desktop & top-right mini-avatar profile button on mobile hosting user identity, CSRF `POST /locale` switcher, and CSRF `POST /logout` form, role-gated `/staff/messages` & `/admin/users` links, disabled non-MVP placeholders), `mobile-nav.php` (role-gated tabs + disabled non-MVP placeholders with `.sr-only` labels), `greeting.php`, `schedule.php`, `rooms.php` (`DS-3 Bartek` synced with DB seed), `sidebar.php` (top-level `h2`/`h3` hierarchy), top-level `footer.php` (outside `<main id="main-content">`), plus reusable `status-page.php`, `flash.php`, `state-loading.php`, `state-empty.php`, and `state-error.php`.
- **CSS (`public/css/`):** `tokens.css` (Light/Dark palettes, semantic theme + status tokens with AA Light Mode `--status-success-text: #047857`, `--accent-crimson-hover`, SVG data-URI icon masks), `globals.css` (reset, typography, `.sr-only`, `.ikona-mask`, `.przelacznik-motywu`, brand styles, shared `.ui-btn`, `.ui-flash*`, `.ui-state*`, `.status-page*`), `login.css` (`860px`/`360px` breakpoints, `.login-controls-bar`, `.login-locale-switcher`, `.sso-placeholder`/`.sso-badge`, `.field-invalid:focus-within`, accessible checkbox focus), `main.css` (`1180px`/`1120px`/`1020px`/`860px` responsive breakpoints, `.profile-menu*`, `.locale-switcher`, `.logout-button`, disabled placeholder styles).
- **JS (`public/scripts/`):** `theme-init.js` (synchronous pre-CSS anti-FOUC `<html data-theme>` bootstrap), `theme.js` (`defer` toggle controller reading localized `data-*` attributes, syncing `data-theme`, `body.light-mode`, `localStorage['theme']`, `aria-pressed`, `prefers-color-scheme: light` changes, and cross-tab `storage` events), `nav-menu.js` (`defer` progressive enhancement for `#profile-menu` outside-click, `focusin`, and `Escape` dismissal), and `login.js` (`defer` password visibility toggle reading localized `data-label-show`/`data-label-hide` attributes).
- **Assets (`public/img/`):** `ds4-balon.jpg`, 6 common-room photos (`room-billiards.jpg`, `room-boardgames.jpg`, `room-cinema.jpg`, `room-coworking.jpg`, `room-laundry.jpg`, `room-tabletennis.jpg`), and 4 SSO icon SVGs (`red.svg`, `blue.svg`, `green.svg`, `yellow.svg`).

---

## 2. Verified defects, leftovers, and mismatches in live code

Tracked in the initial section backlogs (`platform-infra`, `auth-rbac`, `ui-shell`):

| Area | Verified issue in live code | Target section |
| --- | --- | --- |
| **Auth / Security** | Demo seed uses bcrypt (`$2y$10$`) instead of `PASSWORD_ARGON2ID`; `users` lacks `is_blocked`; `remember` checkbox is ignored; no registration, rate limit, input length cap, password strength rule, timing-safe dummy verify, audit log, or RBAC guard. | `AUTH-02`–`AUTH-06` |
| **UI / WCAG** | `globals.css` styles `button:focus-visible` only (missing `a:focus-visible`, `input:focus-visible`, `select:focus-visible`); no skip-to-content link or global `prefers-reduced-motion`; mobile fixed `#theme-toggle` on `/login` can overlap lower inputs when scrolled; Light Mode `--text-muted` (`#778db2` on `#ffffff`) is ~3.37:1 (< 4.5:1 AA). | `UI-05` |
| **Domain / Live data** | Dashboard schedule, room cards, and announcements show localized sample items until domain tables and queries land in Phase 3 (`RES`/`SCH`/`NOTIF`). | `RES`/`SCH`/`NOTIF` |

---

## 3. Planned (does not exist yet)

Do not import, reference as live, or assume these exist until implemented:

- **Platform & infra (`INFRA`):** incremental SQL migration runner & clean `database/dump.sql`, `MailService` (SMTP/Mailpit), idempotent CRON job (`bin/cron-reservations.php`), `UploadService` + Docker upload volume, PHPUnit (`require-dev`, Phase 4), `compose.production.yaml` + `Caddyfile`, full 14-section `README.md`.
- **Auth & RBAC (`AUTH`):** `AuthService`, default-deny `Authorization` module, resident registration (`/register`), `PASSWORD_ARGON2ID` migration, `is_blocked` enforcement, login rate limiter + audit log table, full Security Bingo `A1–E5` test suite.
- **UI shell (`UI`):** cross-view WCAG hardening (`UI-05`), WCAG 2.1 AA audit report & 5 mobile + 5 desktop README screenshots (`UI-06`).
- **Domain modules (incremental sections created when started):**
  - `reservations` (`RES`): Common-room & laundry catalog, room photos, Fetch API booking/cancellation, transactional conflict checks.
  - `schedules-info` (`SCH`): Live resident schedule, segment cleaning duties, dormitory directory, announcements, maintenance fault reports with photo upload.
  - `notifications-comms` (`NOTIF`): Resident notification inbox, staff-to-staff operational messages, CRON/Mailpit reminders.
  - `admin-panel` (`ADM`): Admin user management & blocking via Fetch API (`/admin/users`, `/api/admin/users/*`), room/announcement/report moderation.
