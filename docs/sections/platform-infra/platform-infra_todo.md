# platform-infra todo

Section: `platform-infra` (`INFRA`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: INFRA-02 · Branch: `chore/infra-02-docker-hardening` (ready for PR merge into `main` via **Create a merge commit**) · Next step: INFRA-03.1 (remove Lab 2 leftover routes/controllers and translate Polish comment in `src/Routing.php`)

## Steps

### INFRA-01 Antigravity AI workflow foundation
- [x] INFRA-01.1 Phase 1: root `AGENTS.md`, `.env.example`, `.gitignore`, `.geminiignore`, and `.agents/hooks/` (`session-start.mjs`, `guard-secrets.mjs`, `guard-commands.mjs`)
  - Files: `AGENTS.md`, `.env.example`, `.gitignore`, `.geminiignore`, `.agents/hooks.json`, `.agents/hooks/*.mjs`
  - Done when: hooks active and verified on startup/tool guardrails
  - Depends on: none
- [x] INFRA-01.2 Phase 2: core documentation, contracts, and initial 3 section folders (`platform-infra`, `auth-rbac`, `ui-shell`)
  - Files: `docs/product/prd.md`, `docs/product/evaluation-criteria.md`, `docs/architecture.md`, `docs/decisions.md`, `docs/project-status.md`, `docs/workflow-templates.md`, `docs/database/schema.md`, `docs/contracts/http-contract.md`, `docs/sections/{platform-infra,auth-rbac,ui-shell}/*`
  - Done when: all 19 Phase 2 docs exist, match verified live code, and `session-start.mjs` parses all 3 section todos cleanly
  - Depends on: INFRA-01.1
- [x] INFRA-01.3 Phase 3: reusable `.agents/skills/` and reviewer `.agents/subagents/` playbooks
  - Files: `.agents/skills/{add-php-endpoint,add-portal-view,add-db-migration,audit-security-php,review-and-handoff}/SKILL.md`, `.agents/subagents/{security-auditor,contract-checker,ui-standards-reviewer,verification-runner}.md`, `AGENTS.md`, `docs/project-status.md`, `docs/sections/platform-infra/platform-infra_todo.md`
  - Done when: skills and reviewer playbooks cover PHP DoD, security audit, contract check, and UI/WCAG review, verified by live `security-auditor` smoke audit
  - Depends on: INFRA-01.2

### INFRA-02 Docker, PostgreSQL persistence, and PHP/Nginx hardening
- [x] INFRA-02.1 Mount `pg-data` volume on `db`, pass `APP_ENV` and `MAIL_*` env vars to `php`, replace deprecated `links` with `depends_on`, and add `.dockerignore`
  - Files: `docker-compose.yaml`, `.dockerignore`
  - Done when: `docker compose config` passes and `pg-data:/var/lib/postgresql` is mounted on `db` (matching `postgres:18-alpine` `PGDATA=/var/lib/postgresql/18/docker`)
  - Depends on: INFRA-01.2
- [x] INFRA-02.2 Replace leftover `mealplanner.ini` with hardened `portal.ini` (reasonable `memory_limit`, `upload_max_filesize`, `post_max_size`, `expose_php=Off`, env-aware `display_errors`), add Nginx security headers & upload PHP-execution block, and remove hardcoded fallback DB creds in `src/Database.php`
  - Files: `docker/php/Dockerfile`, `docker/php/portal.ini`, `docker/php/entrypoint.sh`, `docker/nginx/nginx.conf`, `src/Database.php`
  - Done when: `docker compose up -d --build` succeeds, `php -l src/Database.php` passes, and missing DB env fails fast without hardcoded password
  - Depends on: INFRA-02.1

### INFRA-03 Composition Root (DI), extended Router, and Lab 2 cleanup
- [ ] INFRA-03.1 Remove Lab 2 leftover routes/controllers (`DefaultController::index`, `ProjectController`, `/projects*`) and translate Polish comment in `src/Routing.php`
  - Files: `public/index.php`, `src/Routing.php`, `src/controllers/DefaultController.php`, `src/controllers/ProjectController.php`
  - Done when: `/projects` returns `404`, `php -l` passes on touched files
  - Depends on: INFRA-02.2
- [ ] INFRA-03.2 Add DI Composition Root (`src/Container.php`) and extend `src/Routing.php` with `PATCH`/`DELETE`, regex & query support, `405 Method Not Allowed`, route access metadata, and JSON/SSR exception handling
  - Files: `src/Container.php`, `src/Routing.php`, `src/controllers/AppController.php`, `public/index.php`
  - Done when: controllers receive injected dependencies (zero `new Repository()` inside actions), `404`/`405` and JSON `/api/*` errors work cleanly
  - Depends on: INFRA-03.1

### INFRA-04 Incremental SQL migrations & clean `.sql` dump pipeline
- [ ] INFRA-04.1 Create `database/migrations/`, `bin/migrate.php` (`schema_migrations`), `database/seed.sql`, and clean-import `database/dump.sql`
  - Files: `database/migrations/*.sql`, `database/seed.sql`, `database/dump.sql`, `bin/migrate.php`
  - Done when: `docker compose exec -T php php bin/migrate.php` is idempotent and `database/dump.sql` imports cleanly into an empty database
  - Depends on: INFRA-02.1

### INFRA-05 Centralized PL/EN internationalization
- [ ] INFRA-05.1 Add `lang/pl.php`, `lang/en.php`, `src/Service/Translator.php`, and `POST /locale` route
  - Files: `lang/pl.php`, `lang/en.php`, `src/Service/Translator.php`, `src/controllers/LocaleController.php`, `public/index.php`
  - Done when: switching locale updates session and translates views, validation messages, and `/api/*` error messages
  - Depends on: INFRA-03.2

### INFRA-06 SMTP `MailService` (Mailpit) & idempotent CRON job
- [ ] INFRA-06.1 Implement `src/Service/MailService.php` over SMTP (`mailpit:1025` in dev) with env config and graceful error logging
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
- [ ] Confirm SMTP transport implementation for `MailService`: install `phpmailer/phpmailer` via Composer (explicitly named in Criterion 33) vs custom PHP socket SMTP client (Owner decision needed before `INFRA-06.1`).
- [ ] Confirm CRON scheduling topology in Docker Compose: separate lightweight `cron` service using the built `php` image running `crond -f` vs host/VPS crontab calling `docker compose exec -T php php bin/cron-reservations.php` (Owner decision needed before `INFRA-06.2`).
- [ ] Confirm public deployment target (VPS provider + domain for `Caddyfile` automatic HTTPS) before `INFRA-09.1`.

## Handoff log
### 2026-12-17 · INFRA-02.2
- Done: Replaced leftover `mealplanner.ini` in `docker/php/Dockerfile` with hardened `docker/php/portal.ini` (`memory_limit=128M`, `upload_max_filesize=8M`, `post_max_size=10M`, `max_file_uploads=5`, `expose_php=Off`, fail-closed `display_errors=Off`, `log_errors=On`, `zend.exception_ignore_args=On`, `cgi.fix_pathinfo=0`, strict session flags), added env-aware `docker/php/entrypoint.sh` (`zz-app-env.ini` enables `display_errors=On` only when `APP_ENV=development`), and switched `COPY . .` to explicit `COPY` (`composer.json`, `composer.lock`, `public`, `src`). Hardened `docker/nginx/nginx.conf` with `server_tokens off`, `client_max_body_size 10m`, security headers (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`), FastCGI restricted strictly to `internal` `location = /index.php` (with `HTTP_PROXY ""` and `fastcgi_hide_header X-Powered-By`), and `404`/`403` blocks on `/views`, `/uploads/*.php`, arbitrary `.php`/`.phtml`/`.phar`, and dotfiles. Removed all hardcoded DB fallback credentials from `src/Database.php` (fail-fast `RuntimeException` on missing `DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASSWORD` or out-of-range `DB_PORT`, plus `Database::createConnection(): PDO` ready for `INFRA-03.2` DI). Verified via `verification-runner` (**GREEN**: `docker compose config --quiet`, `docker compose up -d --build`, all 5 services up, `php -l src/Database.php`, PHP ini & `APP_ENV=production`/`development` checks, image `/app` check, fail-fast & live `SELECT 1` DB checks, `nginx -t`, HTTP `200`/`404`/`403` + header checks) and `security-auditor` (**0 code/config defects**; synced `docs/sections/auth-rbac/security.md` including `E4` Missing -> Partial, `docs/sections/platform-infra/{architecture.md,platform-infra_todo.md}`, `docs/project-status.md`, and `docs/product/evaluation-criteria.md`).
- Next conversation needs to know: `INFRA-02` is complete on `chore/infra-02-docker-hardening`. Merge into `main` via GitHub PR using **Create a merge commit** (never squash), then branch from `main` (e.g., `refactor/infra-03-di-router`) to start `INFRA-03.1` (remove Lab 2 leftover routes/controllers and translate Polish comment in `src/Routing.php`) or `AUTH-01` (`feat/auth-01-logout-csrf`).
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) is `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit`. Strict `Content-Security-Policy` header is intentionally deferred until `UI-02` removes the inline `<script>` in `login.html.php`. Global `500` exception handler (`E4` completion) remains in `INFRA-03.2`.

### 2026-12-14 · INFRA-02.1
- Done: Updated `docker-compose.yaml` to mount `pg-data:/var/lib/postgresql` on `db` (verified against `postgres:18-alpine` PostgreSQL 18.7 where `VOLUME /var/lib/postgresql` and `PGDATA=/var/lib/postgresql/18/docker`, avoiding anonymous volumes and PG18 mount errors), mount `./docker/db/init` read-only (`:ro`), add a TCP `pg_isready` healthcheck on `db`, pass `APP_ENV` and `MAIL_HOST`/`MAIL_PORT`/`MAIL_FROM`/`MAIL_FROM_NAME` to `php`, replace deprecated `links:` with `depends_on:` (`server -> php`, `php -> db` `service_healthy`, `pgadmin-wdpai -> db`), and tighten `server` bind mount to `./public:/app/public:ro`. Created `.dockerignore` excluding `.env*`, keys/certs, `.git`, `.agents`, `docs`, `vendor`, `docker/db`, `docker/data`, and Compose files while preserving `public/`, `src/`, `composer.*`, `docker/nginx/nginx.conf`, and `docker/php/*`. Verified live via `docker compose config --quiet`, `docker compose --env-file .env.example config`, `docker compose up -d --build`, `verification-runner` (**GREEN**: all 5 containers up, `db` healthy with `4|4` seeded rows in `wdpai_pg-data`, `APP_ENV`/`MAIL_*` in `php`, `.dockerignore` verified in `wdpai-php:latest`, `nginx -t` OK, `GET http://localhost:8080/login` -> `200`), and `security-auditor` (**PASS — 0 required** for `INFRA-02.1`). Synced `AGENTS.md`, `docs/project-status.md`, `docs/product/evaluation-criteria.md`, and `docs/sections/platform-infra/{AGENTS.md,architecture.md,platform-infra_todo.md}`.
- Next conversation needs to know: Continue on branch `chore/infra-02-docker-hardening` with `INFRA-02.2`: replace `mealplanner.ini` with hardened `portal.ini` in `docker/php/Dockerfile` (and consider explicit `COPY` statements), add Nginx security headers + restrict `.php` execution strictly to `/index.php` (blocking direct `/views/*.php` and future `/uploads/*.php` execution) in `docker/nginx/nginx.conf`, and remove hardcoded DB credential fallbacks in `src/Database.php`.
- Fragile / not covered: Zero `.php` files were edited in this step (`php -l` N/A); PHPUnit is not yet installed (SKIPPED until `INFRA-08.1`). Pre-existing `INFRA-02.2`, `INFRA-03`, `AUTH-01`–`AUTH-05`, and `UI-01`–`UI-02` security findings remain open as tracked backlog items. Note: unused commented `#ollama` service and `ollama_data:` volume remain untouched in `docker-compose.yaml`.

### 2026-12-14 · INFRA-01.3
- Done: Completed Phase 3 AI workflow setup — created 5 Antigravity skills in `.agents/skills/{add-php-endpoint,add-portal-view,add-db-migration,audit-security-php,review-and-handoff}/SKILL.md` and 4 canonical reviewer profiles in `.agents/subagents/{security-auditor,contract-checker,ui-standards-reviewer,verification-runner}.md`; updated `AGENTS.md` and `docs/project-status.md` to move Phases 2–3 from Planned to Exists; validated the workflow end-to-end with a live read-only `security-auditor` smoke audit of the current auth codebase (`FAIL: 11 required, 9 optional`; Security Bingo `A1–E5`: 6 Done, 9 Partial, 10 Missing).
- Next conversation needs to know: Merge `chore/infra-01-ai-workflow` into `main` via GitHub PR using **Create a merge commit** (never squash), then branch from `main` (e.g., `chore/infra-02-docker-hardening`) to start Phase 4 at `INFRA-02.1` (mount `pg-data`, pass `APP_ENV`/`MAIL_*` to `php`, replace `links`, add `.dockerignore`). In `INFRA-02.2`, also restrict `docker/nginx/nginx.conf` so `public/views/*.php` cannot be executed directly via `location ~ \.php$` (live bypass caught by `security-auditor`).
- Fragile / not covered: Configuration/documentation-only phase; zero PHP or Docker files were modified (`php -l` / `docker compose config` N/A for this step). All 11 live auth/infra findings from the smoke audit remain open for `INFRA-02`, `INFRA-03`, `AUTH-01`–`AUTH-05`, and `UI-02`.

### 2026-12-14 · INFRA-01.2
- Done: Created Phase 2 core documentation, contracts, and initial 3 section folders (`platform-infra`, `auth-rbac`, `ui-shell`) verified against live files in `public/`, `src/`, `docker/`, and official WdPAI 26/27 criteria/Lab 1–15/Security Bingo `A1–E5`.
- Next conversation needs to know: Start Phase 3 (`INFRA-01.3`: `.agents/skills/` and `.agents/subagents/`) or branch off `main` after merging `chore/infra-01-ai-workflow` to begin `INFRA-02` Docker/DB hardening.
- Fragile / not covered: Documentation-only phase; no PHP or Docker files were modified. All live code defects discovered during audit are logged in `docs/project-status.md` and section backlogs.
