# Platform and infrastructure: architecture

## Purpose

Provide the containerized runtime, front controller, DI Composition Root, HTTP router, PostgreSQL access/migrations, centralized PL/EN i18n, SMTP mail, CRON runner, safe photo upload storage, PHPUnit test harness, and production deployment configuration shared by all domain sections.

---

## 1. Current verified state (as of 2026-12-14)

```text
docker-compose.yaml (network: pg-network)
  ├─ server (nginx:stable-alpine, :8080->80, ./public:/app/public:ro, depends_on: php) -> FastCGI php:9000
  ├─ php (php:8.3-fpm-alpine + Composer 2, opcache/zip/gd/bcmath/pgsql/pdo_pgsql, APP_ENV + DB_* + MAIL_*, depends_on: db healthy)
  │    └─ command: composer install --no-dev --optimize-autoloader && php-fpm
  ├─ db (postgres:18-alpine, :5433->5432, pg-data:/var/lib/postgresql, init: ./docker/db/init:ro, TCP pg_isready healthcheck)
  ├─ mailpit (axllent/mailpit:latest, :8025->8025, SMTP :1025 internal)
  └─ pgadmin-wdpai (dpage/pgadmin4:latest, :5050->80, depends_on: db)

Request path today:
  public/index.php -> session setup -> new Routing() (7 routes)
                   -> new $controllerClass() (no DI)
                   -> Controller instantiates new Repository() -> Database::getInstance()
```

### Verified defects & technical debt in live infrastructure
*(Resolved in `INFRA-02.1`: `pg-data:/var/lib/postgresql` mounted on `db` with TCP healthcheck, `APP_ENV`/`MAIL_*` passed to `php`, deprecated `links:` replaced with `depends_on:`, `server` tightened to `./public:/app/public:ro`, and `.dockerignore` added.)*

1. **Hardcoded PHP ini leftovers:** `docker/php/Dockerfile` writes `/usr/local/etc/php/conf.d/mealplanner.ini` with `memory_limit = -1`, `upload_max_filesize = 512M`, `post_max_size = 512M` — excessive limits and unhardened error display.
2. **Hardcoded DB credential fallbacks:** `src/Database.php` falls back to `'mydatabase'`, `'postgres'`, `'mypassword'` if env vars are empty (violates Criterion 35 & Security Bingo hygiene).
3. **No DI Composition Root:** `src/Routing.php` creates `new $controllerClass()` with zero constructor arguments, forcing `SecurityController` to instantiate repositories inside `login()` (violates Security Bingo `D1` & ADR-002).
4. **Limited Router:** `src/Routing.php` supports only `GET` and `POST`, numeric `{id}` parameters only, no `PATCH`/`DELETE`, no route-level access declarations, no `405 Method Not Allowed`, and contains a Polish doc comment (lines 37–41).
5. **Lab 2 leftovers:** `DefaultController::index`, `ProjectController`, and `/projects` / `/projects/{id}` routes remain registered in `public/index.php`.
6. **Nginx defaults:** `docker/nginx/nginx.conf` lacks security response headers (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`), direct `.php` execution restriction (`/views/*.php`, `/uploads/*.php`), and explicit `client_max_body_size`.

---

## 2. Target architecture (planned increments)

### Composition Root & Routing (`INFRA-03`)
- Replace implicit `new $controllerClass()` with a lightweight `App\Container` / factory map constructed once in `public/index.php`:
  - Shared single instances per request: `PDO`, `Translator`, `Authorization`, `MailService`, `UploadService`, `DormitoryRepository`, `UserRepository`, domain services, and controllers.
- Extend `src/Routing.php`:
  - Methods: `get()`, `post()`, `patch()`, `delete()`.
  - Parameter matching: numeric `{id}` (`\d+`), typed/regex tokens (`{code:[A-Z0-9-]+}`), plus clean query parameter access.
  - Route access metadata (`public`, `authenticated`, roles list, or policy action) evaluated before controller invocation (`401`/`403` for SSR vs JSON `/api/*`).
  - Distinguish `404 Not Found` vs `405 Method Not Allowed` (with `Allow` header).
- Centralized exception handler in `public/index.php`: logs full details to `php://stderr` (never passwords/tokens) and renders either a localized `500` HTML page or JSON `{ "error": { "code": "internal_error", ... } }` for `/api/*` when `APP_ENV=production`.

### Database migrations & `.sql` export (`INFRA-04`)
- Persistent volume `pg-data:/var/lib/postgresql` (`PGDATA=/var/lib/postgresql/18/docker`) is mounted on `db` (done in `INFRA-02.1`).
- Add `database/migrations/` (numbered SQL files) + `bin/migrate.php` (tracks applied files in `schema_migrations`), `database/seed.sql` (idempotent safe demo data), and `database/dump.sql` (full clean-import export for Criterion 12).

### Centralized i18n (`INFRA-05`, ADR-006)
- `lang/pl.php` and `lang/en.php` returning flat or dot-namespaced `array<string, string>`.
- `App\Service\Translator` reading locale from `$_SESSION['locale']` (default `'pl'`, allowlisted `['pl', 'en']`) with placeholder interpolation (`:field`, `:min`, `:max`), injected into `AppController` and services so templates, form validations, and JSON API errors all use one catalog.

### SMTP Mail & CRON (`INFRA-06`, ADR-008)
- `App\Service\MailService`: sends UTF-8 multipart/plain e-mails via SMTP (`MAIL_HOST`, `MAIL_PORT`, `MAIL_FROM`, `MAIL_FROM_NAME`, optional SMTP auth/TLS in production; Mailpit `mailpit:1025` in dev).
- `bin/cron-reservations.php`: CLI entry point using the same DI container:
  1. Marks overdue reservations (`ends_at < NOW()` and `status = 'confirmed'`) as `expired`.
  2. Finds upcoming reservations (e.g., starting within 24h) and upcoming cleaning duties (due tomorrow) where `reminder_sent_at IS NULL`.
  3. Sends localized reminder e-mails via `MailService`, creates in-app `notifications`, and sets `reminder_sent_at = NOW()` atomically so re-running never duplicates mail.
  4. Writes a summary row to `cron_runs` and prints structured log output.
- Scheduled via a dedicated lightweight cron container or `crond` configuration in Docker Compose, and directly executable via `docker compose exec -T php php bin/cron-reservations.php` for deterministic demo testing.

### Photo Upload Service (`INFRA-07`)
- `App\Service\UploadService`:
  - Validates upload error code, max file size (e.g., `5 MiB`), real MIME via `finfo_file()` (`image/jpeg`, `image/png`, `image/webp`), image sanity (`getimagesize`), and allowlisted extension mapped from MIME (never trusting client filename/extension).
  - Writes `bin2hex(random_bytes(16)) . '.' . $ext` into a mounted uploads directory (`public/uploads/<subdir>/` backed by a named Docker volume `uploads-data` or dedicated storage path with Nginx `location ^~ /uploads/ { location ~ \.php$ { deny all; } }`).
  - Returns only the relative public path (e.g., `/uploads/rooms/<random>.jpg`) to persist in PostgreSQL.

### Testing & Production Deploy (`INFRA-08`, `INFRA-09`)
- **Phase 4 PHPUnit (`INFRA-08`, ADR-007):** add `phpunit/phpunit` in `composer.json` `require-dev`, run `composer install` in local dev `docker-compose.yaml`, add `phpunit.xml` and isolated unit tests in `tests/`.
- **Production (`INFRA-09`):** `compose.production.yaml` (no bind mounts, `--no-dev`, `APP_ENV=production`, `display_errors=0`, no pgAdmin/Mailpit exposed, persistent `pg-data` & `uploads-data`) + `Caddyfile` (automatic Let's Encrypt HTTPS, HTTP->HTTPS redirect, security headers) + full 14-section `README.md`.
