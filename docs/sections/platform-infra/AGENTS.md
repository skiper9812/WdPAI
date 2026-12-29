# Platform and infrastructure: AGENTS.md

Local rules for the `platform-infra` (`INFRA`) section. Root [`AGENTS.md`](../../../AGENTS.md) applies in full and takes precedence. Design detail is in [`architecture.md`](./architecture.md) and the active step plan is in [`platform-infra_todo.md`](./platform-infra_todo.md).

## Scope

- **Task ID prefix:** `INFRA`
- **WdPAI criteria covered:** `#1` README (14 sections), `#2` Docker, `#3` Architecture, `#4` Routing, `#5` OOP backend, `#6` Mermaid ERD, `#7` Git, `#10–#12` PostgreSQL & `.sql` dump, `#13` PHP, `#25–#26` DB transactions/views/triggers/FK actions, `#30` i18n backend (`lang/pl.php`, `lang/en.php`), `#31` PHPUnit (Phase 4), `#32` CRON, `#33` Mailpit/SMTP, `#34` Photo upload infrastructure, `#35` `.env`, `#36` Production deploy (`compose.production.yaml` + `Caddyfile`).
- **Out of scope:** domain business workflows (owned by `auth-rbac`, `ui-shell`, `reservations`, `schedules-info`, `notifications-comms`, `admin-panel`).

## Read before starting

- [`docs/architecture.md`](../../architecture.md), [`docs/decisions.md`](../../decisions.md), [`docs/project-status.md`](../../project-status.md)
- [`docs/database/schema.md`](../../database/schema.md) and [`docs/contracts/http-contract.md`](../../contracts/http-contract.md)
- Section docs: [`architecture.md`](./architecture.md) and active sections of [`platform-infra_todo.md`](./platform-infra_todo.md)
- Live files before editing: `docker-compose.yaml`, `docker/`, `composer.json`, `public/index.php`, `src/Routing.php`, `src/Database.php`, `.env.example`, `.agents/`.

## Owned paths

- **Containers & deployment:** `docker-compose.yaml`, `compose.production.yaml` *(planned)*, `Caddyfile` *(planned)*, `docker/nginx/`, `docker/php/`, `docker/db/`, `.dockerignore`, `.env.example`.
- **Application core, DB tooling & i18n:** `composer.json`, `composer.lock`, `public/index.php`, `src/Container.php`, `src/Routing.php`, `src/Http/` (`HttpException.php`, `ErrorHandler.php`), `src/Support/CampusClock.php`, `src/Database.php`, `src/Database/MigrationRunner.php`, `bin/migrate.php`, `bin/check-i18n.php`, `database/` (`migrations/`, `seed.sql`, `dump.sql`), `src/Repository/Repository.php`, `src/Service/Translator.php`, `lang/pl.php`, `lang/en.php`, `src/controllers/AppController.php` *(shared infrastructure methods; auth/CSRF owned with `auth-rbac`)*, `src/controllers/DefaultController.php`, `src/controllers/LocaleController.php`, `public/scripts/api-client.js` *(shared with `ui-shell`)*.
- **Cross-cutting services:** `src/Service/MailService.php`, `src/Service/CronJobRunner.php`, `src/Service/ReservationCronService.php`, `bin/cron-reservations.php`, `src/Service/UploadService.php` *(planned in `INFRA-07.1`)*.
- **Testing, AI workflow & root docs:** `tests/` & `phpunit.xml` *(Phase 4)*, `.agents/`, `README.md`, `docs/architecture.md`, `docs/decisions.md`, `docs/project-status.md`, `docs/workflow-templates.md`, `docs/database/schema.md`, `docs/contracts/http-contract.md`.

## Section checks

- `docker compose config` passes after any Compose or `.env.example` change.
- `docker compose exec -T php php -l <changed-file.php>` passes on every modified PHP file.
- *(Phase 4+)* `docker compose exec -T php vendor/bin/phpunit` passes.
- Fresh DB import check when `database/migrations/` or `database/dump.sql` changes (without running destructive volume commands on the active DB without owner approval).
- Never claim a Docker/PHP command passed if Docker was not running.

## Rules

1. **No hardcoded secrets or fallback credentials:** fail fast if required DB/SMTP env vars are missing; never leave fallback passwords in `src/Database.php` or commit real `.env` files.
2. **Explicit Composition Root (DI):** instantiate shared `PDO`, repositories, and services once at the edge (`public/index.php` / `Container`) and inject them into controllers (ADR-002, Security Bingo `D1`).
3. **Router parity with HTTP contract:** support `GET`, `POST`, `PATCH`, `DELETE`, regex route patterns, typed path params, query params, and explicit `400`/`404`/`405` responses without leaking PHP errors or HTML on `/api/*`.
4. **Safe non-executable uploads:** uploaded photos live in a dedicated Docker volume outside `src/`; Nginx blocks PHP execution in upload paths; `UploadService` checks size, `finfo` MIME, and extension allowlist, assigning random filenames.
5. **Idempotent CRON & safe SMTP:** CRON jobs record runs in `cron_runs` and never send duplicate reminders on immediate rerun; `MailService` reads host/port/from solely from env vars and handles SMTP errors gracefully without crashing user flows.
6. **Production vs development split:** never expose pgAdmin, Mailpit, `display_errors=1`, or `--dev` Composer dependencies in `compose.production.yaml`.

## Handoffs

- **To `auth-rbac`:** DI Composition Root + extended Router (`PATCH`/`DELETE` + route access metadata) + migration runner (`0003` `is_blocked`/`auth_audit_logs`) + `MailService` (registration welcome mail).
- **To `ui-shell`:** `Translator` service + `lang/pl.php` / `lang/en.php` + `/locale` route + removal of Lab 2 leftover controllers/routes.
- **To `reservations`, `schedules-info`, `notifications-comms`, `admin-panel`:** JSON response helpers, `UploadService`, `MailService`, CRON harness, and PHPUnit bootstrap.
