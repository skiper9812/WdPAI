# Auth and RBAC: AGENTS.md

Local rules for the `auth-rbac` (`AUTH`) section. Root [`AGENTS.md`](../../../AGENTS.md) applies in full and takes precedence. Design detail is in [`architecture.md`](./architecture.md), the 4-role permission matrix in [`permissions.md`](./permissions.md), the official Lab 12 Security Bingo (`A1–E5`) and threat register in [`security.md`](./security.md), and the active step plan in [`auth-rbac_todo.md`](./auth-rbac_todo.md).

## Scope

- **Task ID prefix:** `AUTH`
- **WdPAI criteria covered:** `#20` Login, `#21` User session, `#22` Permissions (`401`/`403`), `#23` User roles (`student`, `porter`, `administration`, `admin`), `#24` Logout, `#27` Security Bingo (`A1–E5`).
- **Out of scope:** Microsoft 365 PK SSO, `login.gov.pl` / mObywatel SSO (explicitly out of MVP; existing Figma buttons stay non-functional placeholders), and financial/housing-application roles.

## Read before starting

- [`docs/product/prd.md`](../../product/prd.md), [`docs/decisions.md`](../../decisions.md), [`docs/contracts/http-contract.md`](../../contracts/http-contract.md)
- Section docs: [`architecture.md`](./architecture.md), [`permissions.md`](./permissions.md), [`security.md`](./security.md), and active sections of [`auth-rbac_todo.md`](./auth-rbac_todo.md)
- Physical schema: [`docs/database/schema.md`](../../database/schema.md) and `docker/db/init/002_create_users.sql`, `003_seed_demo.sql`
- Live code: `public/index.php`, `src/controllers/AppController.php`, `src/controllers/SecurityController.php`, `src/controllers/DashboardController.php`, `src/Model/User.php`, `src/Repository/UserRepository.php`, `public/views/login.html.php`.

## Owned paths

- **Backend:** `src/controllers/SecurityController.php`, auth/session/CSRF methods in `src/controllers/AppController.php`, `src/Model/User.php`, `src/Repository/UserRepository.php`, plus planned `src/Service/AuthService.php`, `src/Auth/Authorization.php`, `src/Service/RateLimiter.php`, `src/Repository/AuditLogRepository.php`.
- **Views (form/auth contract):** `public/views/login.html.php`, planned `public/views/register.html.php` *(visual layout/CSS coordinated with `ui-shell`)*.
- **Database:** `docker/db/init/002_create_users.sql`, `003_seed_demo.sql`, and planned auth/blocking/audit migrations in `database/migrations/`.

## Section checks

- `docker compose exec -T php php -l <changed-file.php>` on every edited PHP file.
- *(Phase 4+)* `docker compose exec -T php vendor/bin/phpunit` covering password hashing, RBAC matrix cells (allow, deny `403`, wrong-dorm/foreign-owner `403`), CSRF failure (`403`), blocked account rejection, and login rate limiting.
- Keep [`security.md`](./security.md) (Security Bingo `A1–E5` evidence and threat register) and [`permissions.md`](./permissions.md) strictly synced whenever an auth/security behavior changes.
- Verify on `http://localhost:8080`: unauthenticated access redirects/rejects (`303`/`401`), wrong role gets `403`, `POST /logout` destroys session and expires cookie, browser Back does not restore access.

## Rules

1. **Canonical 4 roles:** `student`, `porter`, `administration`, `admin`. Never rename role IDs without updating SQL migrations, [`permissions.md`](./permissions.md), and [`http-contract.md`](../../contracts/http-contract.md) together.
2. **Default-deny server-side authorization:** Never trust hidden HTML buttons or client-supplied role/dormitory/user IDs. Re-check authentication, `is_blocked`, role, and resource/dormitory ownership server-side on every protected request.
3. **Password hashing (`PASSWORD_ARGON2ID`):** Verify `defined('PASSWORD_ARGON2ID')` inside the running `php` container before replacing the initial bcrypt demo hashes in `003_seed_demo.sql`. Always verify with `password_verify()`, never log/echo/return passwords or hashes, and cap input lengths before hashing.
4. **No account enumeration on login:** Invalid dormitory, unknown identifier, wrong password, or malformed input all produce the same localized generic error message (`401` on `/api/*`, generic form error on SSR) with timing-safe dummy verification when no user row exists.
5. **Session & CSRF hygiene:** Configure session cookies centrally in `public/index.php` (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS); call `session_regenerate_id(true)` and rotate the CSRF token on login; require `POST` + valid CSRF on `/logout`, `/login`, `/register`, and every state-changing endpoint (`X-CSRF-Token` on `/api/*`).
6. **Zero debug leaks:** Never pass `$debugPayload` or auth internals into templates, HTML comments, or browser `console.log`.

## Handoffs

- **From `platform-infra`:** DI Composition Root (`INFRA-03.2`), migration runner (`INFRA-04.1`), `Translator` (`INFRA-05.1`), `MailService` (`INFRA-06.1`).
- **To `ui-shell`:** `POST /logout` CSRF form contract, localized login/register validation errors, `<meta name="csrf-token">` in `layout.html.php`, removal of `$debugPayload` and inline JS in `login.html.php`.
- **To `reservations`, `schedules-info`, `notifications-comms`, `admin-panel`:** `Authorization` policy actions (`permissions.md`), `is_blocked` revalidation, and `X-CSRF-Token` guard for `/api/*`.
