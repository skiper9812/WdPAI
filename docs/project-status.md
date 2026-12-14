# Project Status — Exists vs Planned

Detailed module-level inventory verified directly against live files in `public/`, `src/`, `docker/`, `.agents/`, and root configuration files. Extracted from [`AGENTS.md`](../AGENTS.md) so the root rule file stays concise.

> **Last verified against codebase:** 2026-12-14 (branch `chore/infra-02-docker-hardening`). Always re-check live files before editing; never import or describe planned modules as existing.

---

## 1. Exists (verified in repository)

### Infrastructure, Docker & Tooling
- **Docker Compose (`docker-compose.yaml`):** 5 active services on `pg-network`:
  - `server` (`docker/nginx/Dockerfile`, `nginx:stable-alpine`, `docker/nginx/nginx.conf`, host port `${APP_PORT:-8080}:80`, read-only `./public:/app/public:ro`, `depends_on: php`, FastCGI to `php:9000`).
  - `db` (`docker/db/Dockerfile`, `postgres:18-alpine`, host port `${POSTGRES_PORT:-5433}:5432`, persistent `pg-data:/var/lib/postgresql` for PG18 `PGDATA=/var/lib/postgresql/18/docker`, read-only init mount `./docker/db/init:/docker-entrypoint-initdb.d:ro`, TCP `pg_isready` healthcheck).
  - `php` (`docker/php/Dockerfile`, `php:8.3-fpm-alpine` + Composer 2 + extensions `opcache`, `zip`, `gd`, `bcmath`, `pgsql`, `pdo_pgsql`, `APP_ENV` + `DB_*` + `MAIL_*` env passthrough, `depends_on: db (service_healthy)`, startup command `composer install --no-dev --optimize-autoloader && php-fpm`).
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

### Backend (`public/index.php` & `src/`)
- **Front Controller (`public/index.php`):** Loads Composer autoloader, configures PHP session cookie parameters (`lifetime=0`, `path=/`, `secure=$isHttps`, `httponly=true`, `samesite=Lax`), starts session, registers 7 routes on `Routing`, dispatches request, and renders `DefaultController::notFound()` on `404`.
- **Router (`src/Routing.php`):** Supports `GET` and `POST`, numeric `{id}` named capture groups (`\d+`), casts digit params to `int`, instantiates `new $controllerClass()`, verifies `AppController` inheritance, invokes action.
- **Database (`src/Database.php`):** Singleton wrapping PDO (`pgsql`, `ATTR_ERRMODE => ERRMODE_EXCEPTION`, `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC`, `ATTR_EMULATE_PREPARES => false`).
- **Controllers (`src/controllers/`):**
  - `AppController.php`: `isGet()`, `isPost()`, `redirect()` (default `303`), `requireLogin()`, `csrfToken()` (`random_bytes(32)`), `isCsrfTokenValid()` (`hash_equals`), `render()` (buffers template into `layout.html.php`).
  - `SecurityController.php`: `login()` (`GET`/`POST /login`, CSRF validation, `DormitoryRepository::findAll()`, `UserRepository::findByDormitoryAndIdentifier()`, `password_verify()`, `session_regenerate_id(true)`, `$_SESSION['user'] = $user->toSessionArray()`, redirect to `/`) and `logout()` (`GET /logout`, clears `$_SESSION`, calls `session_destroy()`, redirects `302 /login`).
  - `DashboardController.php`: `index()` renders `main.html.php` with `currentUser => $_SESSION['user'] ?? null`.
  - **Lab 2 leftovers:** `DefaultController.php` (`index()` renders `home.html.php`, `notFound()` renders `not-found.html.php`) and `ProjectController.php` (`index()` / `show(int $id)` for `/projects` and `/projects/{id}`).
- **Models (`src/Model/`):** `Dormitory.php` and `User.php` (readonly typed properties, `verifyPassword()`, `hasRole()`, `isStaff()`, `locationLabel()`, `toSessionArray()`).
- **Repositories (`src/Repository/`):** Base `Repository.php` (accepts optional `?PDO`, falls back to `Database::getInstance()->getConnection()`), `DormitoryRepository.php` (`findAll()`, `findById()`), `UserRepository.php` (`findByDormitoryAndIdentifier()`, `findById()`, explicit column lists with `INNER JOIN dormitories`).

### Database (`docker/db/init/`)
- `001_create_dormitories.sql`: `dormitories` table (`id`, `code`, `name`, `campus`, `address`, `description`, `created_at`).
- `002_create_users.sql`: `users` table (`id`, `dormitory_id` FK `ON DELETE RESTRICT`, `identifier`, `email` `UNIQUE`, `password_hash`, `full_name`, `room_number`, `role` `CHECK ('student','porter','administration','admin')`, `created_at`, `UNIQUE (dormitory_id, identifier)`, index `idx_users_dormitory_id`).
- `003_seed_demo.sql`: Idempotent `ON CONFLICT DO NOTHING` seed of 4 dormitories (`DS-1 Rumcajs`, `DS-2 Leon`, `DS-3 Bartek`, `DS-4 Balon`) and 4 demo accounts (`123456` student, `portier1` porter, `adm1` administration, `root` admin) with bcrypt (`$2y$10$`) hashes.

### Frontend (`public/views/`, `public/css/`, `public/scripts/`, `public/img/`)
- **Layout & views:** `layout.html.php`, `login.html.php`, `main.html.php`, `not-found.html.php`, plus Lab 2 leftovers `home.html.php`, `projects.html.php`, `project.html.php`.
- **Dashboard partials (`public/views/partials/`):** `navigation.php`, `greeting.php`, `schedule.php`, `rooms.php`, `sidebar.php`, `footer.php`, `mobile-nav.php`.
- **CSS (`public/css/`):** `tokens.css` (Light/Dark palettes, semantic theme tokens, SVG data-URI icon masks), `globals.css` (reset, typography, `.ikona-mask`, `.przelacznik-motywu`, brand styles), `login.css` (`860px`/`360px` breakpoints), `main.css` (`1120px`/`860px` breakpoints).
- **JS (`public/scripts/`):** `theme.js` (`data-theme` on `<html>`, `body.light-mode` class toggle, `localStorage['theme']`, `prefers-color-scheme: light` fallback and live listener).
- **Assets (`public/img/`):** `ds4-balon.jpg`, 6 common-room photos (`room-billiards.jpg`, `room-boardgames.jpg`, `room-cinema.jpg`, `room-coworking.jpg`, `room-laundry.jpg`, `room-tabletennis.jpg`), and 4 SSO icon SVGs (`red.svg`, `blue.svg`, `green.svg`, `yellow.svg`).

---

## 2. Verified defects, leftovers, and mismatches in live code

Tracked in the initial section backlogs (`platform-infra`, `auth-rbac`, `ui-shell`):

| Area | Verified issue in live code | Target section |
| --- | --- | --- |
| **Auth / Access** | `DashboardController::index()` does **not** call `$this->requireLogin()` — `/` and `/main` render unauthenticated with hardcoded fallback user `"Piotr Kątniak"`. | `AUTH-01` |
| **Auth / Logout** | Logout is `GET /logout`, has no CSRF check, does not expire the session cookie, and redirects with `302` instead of `303`; navigation has no logout control. | `AUTH-01`, `UI-03` |
| **Auth / Debug leak** | `SecurityController::login()` passes `$debugPayload` to `login.html.php`, which runs an inline `<script>` calling `console.log('Login POST received data:', ...)` (violates external `defer` JS rule & cleanliness). | `AUTH-01`, `UI-02` |
| **Auth / Security** | Demo seed uses bcrypt (`$2y$10$`) instead of `PASSWORD_ARGON2ID`; `users` lacks `is_blocked`; `remember` checkbox is ignored; no registration, rate limit, input length cap, password strength rule, timing-safe dummy verify, audit log, or RBAC guard. | `AUTH-02`–`AUTH-06` |
| **Infra / PHP & Nginx** | `docker/php/Dockerfile` writes leftover `mealplanner.ini` with `memory_limit = -1`, `upload_max_filesize = 512M`, `post_max_size = 512M` and lacks production `display_errors=0`/`expose_php=Off`; `docker/nginx/nginx.conf` allows direct execution of any `public/**/*.php` file and lacks security headers. | `INFRA-02.2` |
| **Infra / Secrets & DI** | `src/Database.php` has hardcoded fallback credentials (`mydatabase`, `postgres`, `mypassword`); `SecurityController` instantiates `new DormitoryRepository()` / `new UserRepository()` directly (violates Security Bingo `D1`). | `INFRA-02`, `INFRA-03` |
| **Infra / Leftovers** | Lab 2 leftovers remain (`DefaultController::index`, `ProjectController`, `/projects`, `/projects/{id}`, `home`/`projects`/`project` views); Polish comment in `src/Routing.php`. | `INFRA-03`, `UI-04` |
| **UI / FOUC & i18n** | `public/views/layout.html.php` loads `theme.js` **after** CSS stylesheets (causes FOUC) and hardcodes `<html lang="pl">`; `theme.js` hardcodes Polish toggle strings. | `UI-01` |
| **UI / WCAG** | `login.html.php` puts `hidden` on `<input type="checkbox" name="remember">` (unreachable via keyboard/screen readers); `globals.css` styles `button:focus-visible` only (missing `a:focus-visible` and input focus); no skip-to-content link. | `UI-02`, `UI-05` |
| **UI / Mock data drift** | Dashboard partials (`greeting`, `schedule`, `rooms`, `sidebar`, `footer`) are static mock HTML; `rooms.php` and `schedule.php` name DS-3 `"DS-3 Akropol"` while `003_seed_demo.sql` seeds `"DS-3 Bartek"`. | `UI-03` |

---

## 3. Planned (does not exist yet)

Do not import, reference as live, or assume these exist until implemented:

- **Platform & infra (`INFRA`):** DI Composition Root, extended Router (`PATCH`/`DELETE`, regex & query params, `405`, route access metadata), incremental SQL migration runner & clean `database/dump.sql`, `Translator` (`lang/pl.php`, `lang/en.php`), `MailService` (SMTP/Mailpit), idempotent CRON job (`bin/cron-reservations.php`), `UploadService` + Docker upload volume, PHPUnit (`require-dev`, Phase 4), `compose.production.yaml` + `Caddyfile`, full 14-section `README.md`.
- **Auth & RBAC (`AUTH`):** `AuthService`, default-deny `Authorization` module, `POST /logout` + CSRF, resident registration (`/register`), `PASSWORD_ARGON2ID` migration, `is_blocked` enforcement, login rate limiter + audit log table, full Security Bingo `A1–E5` test suite.
- **UI shell (`UI`):** Anti-FOUC pre-CSS script (`theme-init.js`), external `login.js`, PL/EN switcher + logout form in nav, styled `403`/`404` & shared loading/empty/error partials, WCAG 2.1 AA audit report, 5 mobile + 5 desktop README screenshots.
- **Domain modules (incremental sections created when started):**
  - `reservations` (`RES`): Common-room & laundry catalog, room photos, Fetch API booking/cancellation, transactional conflict checks.
  - `schedules-info` (`SCH`): Live resident schedule, segment cleaning duties, dormitory directory, announcements, maintenance fault reports with photo upload.
  - `notifications-comms` (`NOTIF`): Resident notification inbox, staff-to-staff operational messages, CRON/Mailpit reminders.
  - `admin-panel` (`ADM`): Admin user management & blocking via Fetch API (`/admin/users`, `/api/admin/users/*`), room/announcement/report moderation.
