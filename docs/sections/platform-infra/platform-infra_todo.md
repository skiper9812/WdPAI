# platform-infra todo

Section: `platform-infra` (`INFRA`) · Archive: [`history.md`](./history.md) *(contains `INFRA-01`–`INFRA-02`)*.

## Current state
Task completed: INFRA-06.1 · Branch: `feat/infra-06-mail-service` (create branch from `main` before committing, then merge via **Create a merge commit**) · Next step: `AUTH-04.1` (resident registration `/register` + welcome e-mail via `MailService`, now unblocked) or `UI-05.1` (cross-view WCAG hardening).

## Steps

### INFRA-03 Composition Root (DI), extended Router, and Lab 2 cleanup
- [x] INFRA-03.1 Remove Lab 2 leftover routes/controllers (`DefaultController::index`, `ProjectController`, `/projects*`) and translate Polish comment in `src/Routing.php`
  - Files: `public/index.php`, `src/Routing.php`, `src/controllers/DefaultController.php`, deleted `src/controllers/ProjectController.php`
  - Done when: `/projects` returns `404`, `php -l` passes on touched files
  - Depends on: INFRA-02.2
- [x] INFRA-03.2 Add DI Composition Root (`src/Container.php`) and extend `src/Routing.php` with `PATCH`/`DELETE`, regex & query support, `405 Method Not Allowed`, route access metadata, and JSON/SSR exception handling
  - Files: `src/Container.php`, `src/Routing.php`, `src/Http/HttpException.php`, `src/Http/ErrorHandler.php`, `src/Repository/Repository.php`, `src/controllers/AppController.php`, `src/controllers/DefaultController.php`, `src/controllers/SecurityController.php`, `public/index.php`
  - Done when: controllers receive injected dependencies (zero `new Repository()` inside actions), `404`/`405` and JSON `/api/*` errors work cleanly
  - Depends on: INFRA-03.1

### INFRA-04 Incremental SQL migrations & clean `.sql` dump pipeline
- [x] INFRA-04.1 Create `database/migrations/`, `bin/migrate.php` (`schema_migrations`), `database/seed.sql`, and clean-import `database/dump.sql`
  - Files: `database/migrations/0001_init_dormitories.sql`, `database/migrations/0002_init_users.sql`, `database/seed.sql`, `database/dump.sql`, `src/Database/MigrationRunner.php`, `bin/migrate.php`, `src/Container.php`, `docker/php/Dockerfile`, `docs/database/schema.md`
  - Done when: `docker compose exec -T php php bin/migrate.php` is idempotent and `database/dump.sql` imports cleanly into an empty database
  - Depends on: INFRA-02.1

### INFRA-05 Centralized PL/EN internationalization
- [x] INFRA-05.1 Add `lang/pl.php`, `lang/en.php`, `src/Service/Translator.php`, and `POST /locale` route
  - Files: `lang/pl.php`, `lang/en.php`, `src/Service/Translator.php`, `src/controllers/LocaleController.php`, `src/Container.php`, `src/Routing.php`, `src/Http/HttpException.php`, `src/Http/ErrorHandler.php`, `src/controllers/AppController.php`, `src/controllers/DefaultController.php`, `src/controllers/DashboardController.php`, `src/controllers/SecurityController.php`, `public/index.php`, `public/views/layout.html.php`, `public/views/not-found.html.php`, `public/views/login.html.php`, `docker/php/Dockerfile`
  - Done when: switching locale updates session and translates views, validation messages, and `/api/*` error messages
  - Depends on: INFRA-03.2

### INFRA-06 SMTP `MailService` (Mailpit) & idempotent CRON job
- [x] INFRA-06.1 Implement `src/Service/MailService.php` over SMTP (`mailpit:1025` in dev) with env config and graceful error logging
  - Files: `src/Service/MailService.php`, `src/Container.php`
  - Done when: test e-mail appears in Mailpit (`http://localhost:8025`) with valid UTF-8 Polish/English text
  - Depends on: INFRA-02.1, INFRA-03.2
- [ ] INFRA-06.2 Implement `bin/cron-reservations.php` (expire overdue reservations + send upcoming reservation/duty reminders) and schedule it in Docker Compose
  - Files: `bin/cron-reservations.php`, `docker-compose.yaml`, `database/migrations/*_cron_runs.sql`
  - Done when: manual run expires overdue bookings, delivers Mailpit reminders, logs in `cron_runs`, and immediate rerun sends zero duplicates
  - Depends on: INFRA-06.1, `RES` & `SCH` tables

### INFRA-07 Safe photo upload infrastructure
- [ ] INFRA-07.1 Implement `src/Service/UploadService.php` (size, `finfo` MIME, allowlisted extensions, random filenames) + dedicated `uploads-data` volume
  - Files: `src/Service/UploadService.php`, `docker-compose.yaml`, `docker/nginx/nginx.conf`
  - Done when: valid JPEG/PNG/WebP saves with random filename outside `src/`; spoofed PHP/text files and oversized files are rejected
  - Depends on: INFRA-02.2, INFRA-03.2

### INFRA-08 PHPUnit test harness (Phase 4, ADR-007)
- [ ] INFRA-08.1 Add `phpunit/phpunit` to `composer.json` `require-dev`, configure `phpunit.xml`, update local `docker-compose.yaml` to install dev deps, and add core unit tests
  - Files: `composer.json`, `composer.lock`, `phpunit.xml`, `docker-compose.yaml`, `tests/`
  - Done when: `docker compose exec -T php vendor/bin/phpunit` passes with isolated unit tests for core services/policies
  - Depends on: INFRA-03.2

### INFRA-09 Production deployment & 14-section `README.md`
- [ ] INFRA-09.1 Add `compose.production.yaml` and `Caddyfile` (automatic HTTPS, `--no-dev`, `display_errors=0`) and verify live deployment
  - Files: `compose.production.yaml`, `Caddyfile`
  - Done when: production stack validates cleanly and deployed public URL responds over HTTPS
  - Depends on: INFRA-08.1
- [ ] INFRA-09.2 Complete full 14-section `README.md` (with synced Mermaid ERD, WCAG report, Security Bingo evidence table, 5+5 screenshots, CRON/mail, deploy URL)
  - Files: `README.md`
  - Done when: clean clone following `README.md` alone passes all 36 evaluation criteria checks
  - Depends on: INFRA-09.1, `UI-06`, `AUTH-06`

## Open questions
- [x] Confirm SMTP transport implementation for `MailService`: custom PHP socket SMTP client (no external packages) against Mailpit (`mailpit:1025` in dev), per owner decision (`https://ii.pk.edu.pl/~awidlak/content/45`).
- [ ] Confirm CRON scheduling topology in Docker Compose: separate lightweight `cron` service using the built `php` image running `crond -f` vs host/VPS crontab calling `docker compose exec -T php php bin/cron-reservations.php` (Owner decision needed before `INFRA-06.2`).
- [ ] Confirm public deployment target (VPS provider + domain for `Caddyfile` automatic HTTPS) before `INFRA-09.1`.

## Handoff log
### 2026-12-19 · INFRA-06.1
- Done: Implemented `src/Service/MailService.php` (custom PHP stream socket SMTP client with zero external dependencies, `MailService::fromEnv()` validating `MAIL_HOST`, `MAIL_PORT`, `MAIL_FROM`, optional `MAIL_USER`/`MAIL_PASSWORD`/`MAIL_ENCRYPTION` `tls`/`ssl`, RFC 2047 UTF-8 `Subject`/`From` encoding, `base64` UTF-8 plain text + optional `multipart/alternative` HTML body, header/control-char injection guards, multi-line SMTP response parser, and sanitized `error_log()` returning `false` on transport/SMTP failure without crashing callers) and registered `MailService::class` as a lazy singleton in `src/Container.php`. Verified `php -l` on both PHP files, `Container::createDefault()->get(MailService::class)` delivery of UTF-8 PL/EN multipart mail to `mailpit:1025` (confirmed intact UTF-8 `Subject` and `Text` via Mailpit API `http://localhost:8025/api/v1/message/...`, then deleted the test message), invalid-recipient/newline-injection rejection (`false`), unreachable-host graceful failure (`false` even under `ErrorException`-converting `set_error_handler`), and fail-fast `fromEnv()` exception when `MAIL_HOST` is empty.
- Next conversation needs to know: Create branch `feat/infra-06-mail-service` from `main` before committing, push, and merge into `main` via GitHub PR using **Create a merge commit** (never squash). `AUTH-04.1` (working `/register` with welcome e-mail via `MailService`) is now unblocked.
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) is `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit`. `STARTTLS`/`AUTH LOGIN` paths are implemented for production SMTP relays but not exercised against Mailpit (Mailpit uses plain SMTP on `:1025`).

### 2026-12-19 · INFRA-04.1
- Done: Implemented the incremental PostgreSQL 18 SQL migration and clean-import dump pipeline (WdPAI Criteria 6, 10–12). Added `database/migrations/0001_init_dormitories.sql` and `0002_init_users.sql` (exact parity with `docker/db/init/001..002`), idempotent synthetic `database/seed.sql` (`DS-1`–`DS-4` + 4 demo accounts), OOP `src/Database/MigrationRunner.php` (`schema_migrations` table, `\z`-anchored `NNNN_*.sql` allowlist <= 128 chars, symlink and duplicate-prefix rejection, read-only `status()` via `to_regclass('schema_migrations')`, PostgreSQL session advisory lock released in `finally`, per-file PDO transactions with rollback and `exec() === false` check), thin CLI `bin/migrate.php` (`PHP_SAPI === 'cli'` guard, `--status`, `--seed`, `--force`, `--help`, blocking `--seed` in `APP_ENV=production` without `--force`, exit `2` on invalid/conflicting flags), lazy `MigrationRunner` singleton wiring in `src/Container.php`, explicit `COPY bin ./bin` + `COPY database/migrations ./database/migrations` in `docker/php/Dockerfile`, and UTF-8 LF clean-import `database/dump.sql` (`--clean --if-exists --no-owner --no-privileges`). Verified `docker compose config --quiet`, `docker compose build php`, `php -l` on all 3 PHP files, repeated `bin/migrate.php` / `--status` / `--seed` idempotency, prod `--seed` guard, and an ephemeral empty PostgreSQL 18 smoke test covering clean `dump.sql` import + `--clean` re-import (`psql -v ON_ERROR_STOP=1`, Polish UTF-8 verified) and from-scratch `bin/migrate.php --seed` idempotency. Completed `verification-runner` (**GREEN**), `contract-checker` (**CONSISTENT**: 0 required), and `security-auditor` (**PASS**: 0 required) reviews, and synced `AGENTS.md`, `docs/project-status.md`, `docs/architecture.md`, `docs/database/schema.md` (Verified Current ERD now includes `schema_migrations`), and `docs/sections/platform-infra/{AGENTS.md,architecture.md,platform-infra_todo.md}`.
- Next conversation needs to know: Create branch `feat/infra-04-migrations-and-dump` from `main` before committing, push, and merge into `main` via GitHub PR using **Create a merge commit** (never squash). `AUTH-02.1` (`PASSWORD_ARGON2ID` + `users.is_blocked` migration `0003_*`) is now unblocked; `UI-05.1` (WCAG hardening) or `INFRA-06.1` (`MailService` once Open Question #1 is confirmed) can also proceed.
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) is `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit`. `database/seed.sql` and `database/dump.sql` still carry bcrypt demo hashes until `AUTH-02.1` upgrades them to `PASSWORD_ARGON2ID` and regenerates `database/dump.sql`. On Windows PowerShell, always export `database/dump.sql` via `pg_dump -f` inside the `db` container + `docker cp` (not PowerShell `>` redirection) to preserve UTF-8 without BOM and LF endings.

### 2026-12-17 · INFRA-05.1
- Done: Implemented centralized PL/EN internationalization (ADR-006, WdPAI Criterion 30). Created `lang/pl.php` and `lang/en.php` (90 keys each, 1:1 key and `:placeholder` parity) and `src/Service/Translator.php` (allowlisted `['pl', 'en']` catalog loading, session-backed `$_SESSION['locale']` defaulting to `'pl'`, fallback to `'pl'` then key, single-pass `strtr()` placeholder interpolation ignoring empty placeholder keys). Registered `Translator` and `LocaleController` singletons in `src/Container.php` and injected `Translator` into `AppController` (exposing `$translator`, `$locale`, `$t`, and `$csrfToken` in `render()`), `ErrorHandler` (crash-safe `safeTranslate()`), `DefaultController`, `DashboardController`, and `SecurityController`. Added `POST /locale` (`LocaleController::switch()`, public + CSRF -> `403`, allowlisted locale -> `400`, `Cache-Control: no-store, private`, PRG `303 See Other` with strict internal/same-origin redirect sanitization blocking all ASCII C0/DEL control bytes `[\x00-\x1F\x7F]`, backslashes, external/protocol-relative targets, `/locale`, `/logout`, and `/api/*`; `GET /locale` -> `405` + `Allow: POST`). Updated `HttpException` (`messageKey`/`messageParams` + `payloadTooLarge()`), `Routing`, `ErrorHandler`, `AppController`, `DefaultController`, `DashboardController`, `SecurityController`, `public/views/{layout,not-found,login}.html.php`, and `docker/php/Dockerfile` (`COPY lang ./lang`). Verified via `verification-runner` (**GREEN**: `docker compose config`, 16/16 `php -l`, 90/90 PL/EN parity & `Translator` assertions, 15 live HTTP checks including HTAB `%2F%09%2Fevil.com` and `/api/rooms` redirect blocking and PL/EN SSR+JSON error switching), `contract-checker` (**CONSISTENT**: 0 required), `security-auditor` (**PASS**: 0 required after hardening `[\x00-\x1F\x7F]` in `LocaleController` & `AppController::redirect()`), and `ui-standards-reviewer` (**COMPLIANT**: 0 required). Synced `AGENTS.md`, `docs/project-status.md`, `docs/architecture.md`, `docs/contracts/http-contract.md`, and `docs/sections/platform-infra/{AGENTS.md,architecture.md,platform-infra_todo.md}`.
- Next conversation needs to know: Create branch `feat/infra-05-i18n` from `main` before committing `INFRA-05.1` changes, push, and merge into `main` via GitHub PR using **Create a merge commit** (never squash). Then proceed to `INFRA-04.1` (migrations & clean `.sql` dump), `AUTH-01.1` (protect dashboard & `POST /logout`), or `UI-01.1` (pre-CSS anti-FOUC + localize `theme.js`).
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) is `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit`. Interactive UI `PL`/`EN` switcher controls and dashboard partial localization belong to `UI-03.1`; `public/scripts/theme.js` still overwrites `#theme-toggle` text with Polish until `UI-01.1`; `LocaleController::isHttpsRequest()` ignores proxied `X-Forwarded-Proto` until unified HTTPS detection lands in `AUTH-01` / `INFRA-09.1`.

### 2026-12-17 · INFRA-03
- Done: Completed `INFRA-03.1` and `INFRA-03.2` (and archived `INFRA-01`–`INFRA-02` to `history.md`). Deleted Lab 2 `src/controllers/ProjectController.php`, removed `DefaultController::index()` and `/projects*` routes from `public/index.php`, and replaced the Polish comment in `src/Routing.php` with English docblocks. Added lazy singleton DI Composition Root `src/Container.php` (`Container::createDefault()`, circular-dependency guard), required explicit `PDO` injection in `src/Repository/Repository.php`, and injected `DormitoryRepository` + `UserRepository` into `SecurityController::__construct()` (achieving Security Bingo `D1`). Extended `src/Routing.php` with `GET`/`POST`/`PATCH`/`DELETE`/`HEAD`, numeric `{id}`/`{id:int}` (overflow -> `400`), custom `{name:regex}`, positional argument dispatch, parsed query parameters, strict `//...`/scheme/host URI rejection (`400`), default-deny route access metadata (`ACCESS_AUTHENTICATED` default, 4 canonical roles, fail-closed `action`, pluggable `setAccessGuard()`, enforced before parameter extraction), and `405 Method Not Allowed` with `Allow`. Added `src/Http/HttpException.php` (`400`/`401`/`403`/`404`/`405`/`409`/`422`/`429`), `src/Http/ErrorHandler.php` (Dual HTTP SSR HTML / `303 /login` vs `/api/*` JSON error envelopes, output-buffer cleanup, secret-redacted + control-char-sanitized `500` `error_log` — achieving Security Bingo `E4`), hardened Dual HTTP/JSON/query/CSRF/redirect/template helpers in `AppController`, XSS-escaped `DefaultController::renderFallbackError()`, and centralized `set_error_handler` + `register_shutdown_function` in `public/index.php`. Verified via `verification-runner` (**GREEN**: 9/9 `php -l`, all 5 Docker services up, live HTTP `200`/`400`/`404`/`405`/JSON checks including `//nonexistent` -> `400` and `//api/admin/users` -> `400` JSON, plus PHP assertions), `contract-checker` (**CONSISTENT**: 0 required), and `security-auditor` (**PASS**: 0 required for `INFRA-03` scope). Synced `AGENTS.md`, `docs/project-status.md`, `docs/architecture.md`, `docs/contracts/http-contract.md`, `docs/sections/auth-rbac/security.md`, and `docs/sections/platform-infra/{AGENTS.md,architecture.md,platform-infra_todo.md,history.md}`.
- Next conversation needs to know: Create branch `refactor/infra-03-di-router` from `main` before committing `INFRA-03` changes, push and merge into `main` via GitHub PR using **Create a merge commit** (never squash). Then proceed to `INFRA-04.1` (migrations & clean `.sql` dump) or `AUTH-01.1` (protect `/` & `/main` via `Routing::ACCESS_AUTHENTICATED`, switch `/logout` to `POST` + CSRF + cookie expiry, remove `$debugPayload`).
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) is `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit`. Unreachable Lab 2 views (`public/views/{home,projects,project}.html.php`) remain queued for removal in `UI-04.1`. Active routes `/` and `/main` remain explicitly marked `Routing::ACCESS_PUBLIC` in `public/index.php` until `AUTH-01.1`.
