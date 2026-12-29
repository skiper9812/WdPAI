# Platform and infrastructure: architecture

## Purpose

Provide the containerized runtime, front controller, DI Composition Root, HTTP router, PostgreSQL access/migrations, centralized PL/EN i18n, SMTP mail, CRON runner, safe photo upload storage, PHPUnit test harness, and production deployment configuration shared by all domain sections.

---

## 1. Current verified state (as of 2026-12-19)

```text
docker-compose.yaml (network: pg-network)
  ├─ server (nginx:stable-alpine, :8080->80, ./public:/app/public:ro, depends_on: php, security headers, FastCGI restricted to internal /index.php, /views & /uploads/*.php blocked) -> FastCGI php:9000
  ├─ php (php:8.3-fpm-alpine + Composer 2, opcache/zip/gd/bcmath/pgsql/pdo_pgsql, hardened portal.ini + env-aware entrypoint.sh, explicit COPY, APP_ENV + DB_* + MAIL_*, depends_on: db healthy)
  │    └─ command: composer install --no-dev --optimize-autoloader && php-fpm
  ├─ db (postgres:18-alpine, :5433->5432, pg-data:/var/lib/postgresql, init: ./docker/db/init:ro, TCP pg_isready healthcheck)
  ├─ mailpit (axllent/mailpit:latest, :8025->8025, SMTP :1025 internal)
  └─ pgadmin-wdpai (dpage/pgadmin4:latest, :5050->80, depends_on: db)

Request path today:
  public/index.php -> error/shutdown handlers + session setup -> Container::createDefault()
                   -> Routing (GET/POST/PATCH/DELETE/HEAD, regex & query params, default-deny access metadata, 405 + Allow)
                   -> DI-resolved Controller (e.g., SecurityController <- DormitoryRepository, UserRepository & Translator; LocaleController <- Translator)
                   -> ErrorHandler (localized SSR HTML / 303 /login vs /api/* JSON envelopes via Translator + redacted 500 error_log)
```

### Verified defects & technical debt in live infrastructure
*(Resolved in `INFRA-02.1`–`INFRA-02.2`: `pg-data:/var/lib/postgresql` mounted on `db` with TCP healthcheck, `APP_ENV`/`MAIL_*` passed to `php`, deprecated `links:` replaced with `depends_on:`, `server` tightened to `./public:/app/public:ro`, `.dockerignore` added; `mealplanner.ini` replaced with hardened `docker/php/portal.ini` + env-aware `docker/php/entrypoint.sh` and explicit `COPY` in `docker/php/Dockerfile`; `docker/nginx/nginx.conf` hardened with security headers, `server_tokens off`, `client_max_body_size 10m`, `internal` `/index.php` FastCGI, `/views` and `/uploads/*.php` blocks; hardcoded DB credential fallbacks removed from `src/Database.php`.)*

*(Resolved in `INFRA-03.1`–`INFRA-03.2`: removed Lab 2 `ProjectController`, `DefaultController::index()`, `/projects*` routes, and Polish comment in `src/Routing.php`; added lazy singleton `src/Container.php` Composition Root + required `PDO` injection in `Repository` + DI in `SecurityController`; extended `src/Routing.php` with `PATCH`/`DELETE`/`HEAD`, `{id}`/`{name:regex}` params, query parsing, strict `//...` URI rejection, default-deny route access metadata with fail-closed policy `action` + pluggable `setAccessGuard()`, and `405 Method Not Allowed` with `Allow`; added `src/Http/{HttpException,ErrorHandler}.php` and `AppController` Dual HTTP JSON/query/CSRF helpers.)*

*(Resolved in `INFRA-05.1`: added `lang/pl.php` and `lang/en.php` (90 keys, 1:1 parity — expanded in `UI-03`/`UI-04` to 276 keys), `src/Service/Translator.php` (session-backed `$_SESSION['locale']`, allowlist `['pl', 'en']`, single-pass `strtr()` interpolation), `LocaleController` (`POST /locale` + CSRF + open-redirect/control-char hardening -> `303`), `Translator` DI wiring across `Container`, `AppController`, `ErrorHandler`, `HttpException`, `Routing`, active controllers, and views, plus `COPY lang ./lang` in `docker/php/Dockerfile`.)*

*(Resolved in `INFRA-04.1`: added `database/migrations/0001_init_dormitories.sql` & `0002_init_users.sql`, OOP `src/Database/MigrationRunner.php` + CLI `bin/migrate.php` (`schema_migrations`, PostgreSQL advisory lock, per-file transactions, `--status`/`--seed`/`--force`, prod seed guard), `Container` DI wiring, idempotent `database/seed.sql`, clean-import UTF-8 `database/dump.sql`, and `COPY bin ./bin` + `COPY database/migrations ./database/migrations` in `docker/php/Dockerfile`.)*

No blocking infrastructure defects remain before `AUTH-02` (`PASSWORD_ARGON2ID` + `is_blocked` migration) and `INFRA-06` (`MailService` + CRON).

---

## 2. Target architecture (planned increments)

### Composition Root & Routing (`INFRA-03` — Implemented)
- `src/Container.php` (`Container::createDefault()`) wires shared single per-request instances of `PDO`, repositories (`DormitoryRepository`, `UserRepository`), controllers, and `ErrorHandler` (ready to add `Translator`, `Authorization`, `MailService`, `UploadService`, and domain services in subsequent steps).
- `src/Routing.php`:
  - Methods: `get()`, `post()`, `patch()`, `delete()` (plus automatic `HEAD` on `GET`).
  - Parameter matching: numeric `{id}` / `{id:int}` (`\d+` with overflow -> `400`), typed/regex tokens (`{code:[A-Z0-9-]+}`), positional controller dispatch, strict URI validation (`//...` -> `400`), and parsed query params passed into `AppController`.
  - Default-deny route access metadata (`ACCESS_AUTHENTICATED` default, 4 canonical roles, fail-closed `action`, pluggable `setAccessGuard()` for `AUTH-02`/`AUTH-03`) evaluated before parameter extraction and controller invocation.
  - Distinguishes `404 Not Found` vs `405 Method Not Allowed` (with `Allow` header).
- `src/Http/{HttpException,ErrorHandler}.php` + `public/index.php`: centralized error/shutdown handling converting active PHP errors to `ErrorException`, logging secret-redacted `500` details to `error_log` (`php://stderr`), and rendering clean SSR HTML (`303 /login` on `401`) or JSON `{ "error": { "code", "message", "fields"? } }` envelopes on `/api/*`.

### Database migrations & `.sql` export (`INFRA-04` — Implemented)
- Persistent volume `pg-data:/var/lib/postgresql` (`PGDATA=/var/lib/postgresql/18/docker`) is mounted on `db` (`INFRA-02.1`).
- `database/migrations/` (`0001_init_dormitories.sql`, `0002_init_users.sql`), `src/Database/MigrationRunner.php`, and CLI `bin/migrate.php` track applied migrations in `schema_migrations` under a PostgreSQL session advisory lock and per-file PDO transactions, with `--status` (read-only), `--seed` (idempotent `database/seed.sql`, blocked in `APP_ENV=production` without `--force`), and clean-import UTF-8 `database/dump.sql` (Criterion 12).

### Centralized i18n (`INFRA-05` — Implemented, ADR-006)
- `lang/pl.php` and `lang/en.php` return dot-namespaced `array<string, string>` catalogs with 1:1 key and `:placeholder` parity.
- `App\Service\Translator` reads locale dynamically from `$_SESSION['locale']` (default `'pl'`, allowlisted `['pl', 'en']`) with single-pass `:placeholder` interpolation (`strtr()`), registered as a singleton in `Container` and injected into `AppController` (passing `$translator`, `$locale`, `$t`, `$csrfToken` to views) and `ErrorHandler` so SSR views, form validations, and `/api/*` JSON errors share one catalog.
- `POST /locale` (`LocaleController::switch()`) enforces CSRF (`403`), allowlist locale validation (`400`), `Cache-Control: no-store, private`, and PRG `303 See Other` with strict internal/same-origin redirect sanitization.

### SMTP Mail & CRON (`INFRA-06`, ADR-008)
- `App\Service\MailService`: sends UTF-8 multipart/plain e-mails via SMTP (`MAIL_HOST`, `MAIL_PORT`, `MAIL_FROM`, `MAIL_FROM_NAME`, optional SMTP auth/TLS in production; Mailpit `mailpit:1025` in dev).
- `bin/cron-reservations.php`: CLI entry point using the same DI container:
  1. Marks overdue reservations (`ends_at < NOW()` and `status = 'confirmed'`) as `expired`.
  2. Finds upcoming reservations (e.g., starting within 24h) and upcoming cleaning duties (due tomorrow) where `reminder_sent_at IS NULL`.
  3. Sends localized reminder e-mails via `MailService`, creates in-app `notifications`, and sets `reminder_sent_at = NOW()` atomically so re-running never duplicates mail.
  4. Writes a summary row to `cron_runs` and prints structured log output.
- Scheduled via a dedicated lightweight cron container or `crond` configuration in Docker Compose, and directly executable via `docker compose exec -T php php bin/cron-reservations.php` for deterministic demo testing.

### Shared Cross-Module Primitives (`INFRA-06.3` — Implemented)
Reusable low-level primitives extracted and verified ahead of `admin-panel`, `schedules-info`, `notifications-comms`, and `profile-settings`:
- **`AppController` helpers:** `queryEnum()` (canonical allowlist + optional `all`), `queryDate()` (strict Gregorian `YYYY-MM-DD` validation), unified PRG `setFlash()`/`pullFlash()` matching `partials/flash.php`, and `syncAuthenticatedUser(AuthService)` (syncing `$_SESSION['user']` + `Cache-Control: no-store, private` or throwing `401`).
- **`App\Support\CampusClock`:** injectable `Europe/Warsaw` time source (`now()`, `today()`, `tomorrow()`, `dayBounds()`, ISO Mon–Sun `weekWindow()`/`weekRange()`, `fixed()`, strict Gregorian date & ISO-8601/PostgreSQL timestamp parsing) registered as a singleton in `Container` and shared by `ReservationService`, `ReservationCronService`, `ReservationController`, upcoming `SCH` (`cleaning_duties` / `DashboardService`), CRON, and deterministic PHPUnit tests (`INFRA-08.1`).
- **`App\Service\CronJobRunner`:** extracts PostgreSQL session advisory locking (`pg_try_advisory_lock`), `cron_runs` lifecycle recording (`GREATEST(started_at, CURRENT_TIMESTAMP)`), rollback safety, and secret-redacted `sanitizeSummary()` from `ReservationCronService` so future CRON jobs (`cleaning_duties` in `NOTIF-03.1`) reuse one idempotent execution harness.
- **`public/scripts/api-client.js` (`window.PortalApi`):** external `defer` vanilla ES6+ Fetch/DOM utility loaded automatically for authenticated views in `layout.html.php` (before page `$scripts`, deduplicated), centralizing same-origin `<meta name="csrf-token">` injection, `{ data, meta }` / `{ error }` / `204` envelope parsing, `AbortController` request channels (`createRequestChannel()`), XSS-safe `el()`/`replaceChildren()` DOM builders, `setBusy()` (`aria-busy`), accessible `showFeedback()`/`clearFeedback()` (paired with `.ui-flash[hidden]` in `globals.css`), `readJsonDataset()`, and single-pass `formatTemplate()` — adopted by `reservations.js` and ready for `admin-users.js`, `admin-rooms.js`, and `dashboard.js`.

### Photo Upload Service (`INFRA-07` — Implemented)
- `App\Service\UploadService` (registered as a lazy singleton in `Container` writing to `/app/public/uploads`, outside `src/`):
  - `hasUploadedFile(?array $file): bool` cleanly distinguishes omitted optional files (`UPLOAD_ERR_NO_FILE`) from real, oversized (`UPLOAD_ERR_INI_SIZE`), or malformed multi-file (`photo[]`) upload attempts.
  - `storeImage(array $file, string $subdirectory, string $fieldName = 'photo'): string` enforces allowlisted subdirectories (`'rooms'` for `ADM-02.2`, `'reports'` for `SCH-04.1`), strict `$_FILES` shape/error checks, client filename control-byte/extension guards (blocking `.php`/`.phtml`/`.svg`/`.html` + trailing dots), `is_uploaded_file()` + non-symlink verification, real on-disk `filesize()` cap (`5 MiB` default), `finfo(FILEINFO_MIME_TYPE)` (`image/jpeg`, `image/png`, `image/webp`), `getimagesize()` type/MIME/dimension check (`<= 4096×4096 px`), MIME-derived extension mapping, CSPRNG `bin2hex(random_bytes(16)) . '.' . $ext` filenames, and `chmod 0644` (non-executable) permissions, returning only the canonical relative public path (`/uploads/{rooms,reports}/<32-hex>.<ext>`) and throwing localized `422` `HttpException` field errors (`upload.error.*` in `lang/{pl,en}.php`).
  - `isManagedPath(string $relativePath, ?string $expectedSubdirectory = null): bool` and `delete(string $relativePath, ?string $expectedSubdirectory = null): void` provide traversal-, symlink-, and static-asset-safe cleanup (preserving `/img/*` and `.gitkeep`) for DB rollback or photo replacement.
  - Persisted in dedicated named Docker volume `uploads-data` (`rw` on `php` with `www-data:www-data` `0755` initialization in `docker/php/Dockerfile` & `mountpoint -q`-guarded `entrypoint.sh`; `:ro` on `server`; absent on `cron`), served exclusively as static files by Nginx (`location ^~ /uploads/` with `autoindex off`, `disable_symlinks on from=$document_root`, dotfile/PHP blocks, strict quoted allowlist regex `"^/uploads/(?:rooms|reports)/[0-9a-f]{32}\.(?:jpg|png|webp)$"`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; sandbox`, and `Cache-Control: private, no-transform, max-age=3600`).

### Testing & Production Deploy (`INFRA-08`, `INFRA-09`)
- **Phase 4 PHPUnit (`INFRA-08`, ADR-007):** add `phpunit/phpunit` in `composer.json` `require-dev`, run `composer install` in local dev `docker-compose.yaml`, add `phpunit.xml` and isolated unit tests in `tests/`.
- **Production (`INFRA-09`):** `compose.production.yaml` (no bind mounts, `--no-dev`, `APP_ENV=production`, `display_errors=0`, no pgAdmin/Mailpit exposed, persistent `pg-data` & `uploads-data`) + `Caddyfile` (automatic Let's Encrypt HTTPS, HTTP->HTTPS redirect, security headers) + full 14-section `README.md`.
