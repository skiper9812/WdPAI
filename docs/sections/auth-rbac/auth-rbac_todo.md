# auth-rbac todo

Section: `auth-rbac` (`AUTH`) · Archive: [`history.md`](./history.md) *(contains `AUTH-01` & Phase 2 baseline)*.

## Current state
Task completed: AUTH-02.1 · Branch: `feat/auth-02-argon2id-blocking` (create branch from `main` before committing, then merge via **Create a merge commit**) · Next step: AUTH-03.1 (default-deny `App\Auth\Authorization` & route RBAC guard) or AUTH-05.1 (login rate limiting, input length caps, dummy verify, audit log).

## Steps

### AUTH-02 `PASSWORD_ARGON2ID` migration, `is_blocked`, and per-request principal revalidation
- [x] AUTH-02.1 Verify `defined('PASSWORD_ARGON2ID')` in the running `php` container, add migration for `users.is_blocked` / `blocked_at` / `blocked_by` / `blocked_reason`, split `UserRepository::findForAuthentication()` vs `findAuthPrincipalById()` (Security Bingo `C5`), and upgrade demo hashes + `password_needs_rehash()` support
  - Files: `database/migrations/0003_users_blocking.sql`, `database/seed.sql`, `database/dump.sql`, `docker/db/init/003_seed_demo.sql`, `src/Model/User.php`, `src/Repository/UserRepository.php`, `src/Service/AuthResult.php`, `src/Service/AuthService.php`, `src/Container.php`, `public/index.php`, `src/controllers/SecurityController.php`, `src/controllers/DashboardController.php`
  - Done when: demo accounts verify with Argon2id, blocked users cannot log in and lose active sessions immediately on the next request, `php -l` passes
  - Depends on: `INFRA-03.2`, `INFRA-04.1`

### AUTH-03 Default-deny RBAC `Authorization` module & route guard
- [ ] AUTH-03.1 Implement pure `App\Auth\Authorization` matching [`permissions.md`](./permissions.md) across all 4 roles (`student`, `porter`, `administration`, `admin`) and wire route-level auth/role/CSRF guard in `Routing` + `AppController`
  - Files: `src/Auth/Caller.php`, `src/Auth/Authorization.php`, `src/Routing.php`, `src/controllers/AppController.php`
  - Done when: every protected SSR and `/api/*` route denies unknown actions, wrong roles (`403`), and foreign dormitory/owner resources (`403`)
  - Depends on: AUTH-02.1, `INFRA-03.2`

### AUTH-04 Resident registration flow & welcome e-mail (Mailpit)
- [ ] AUTH-04.1 Implement `GET`/`POST /register` with CSRF (`C2`), server-side e-mail validation (`C1`), duplicate check (`C4`), password policy (`B4`), input length caps (`D2`), `PASSWORD_ARGON2ID` hashing, and Mailpit welcome e-mail via `MailService`
  - Files: `src/controllers/SecurityController.php`, `src/Service/AuthService.php`, `src/Repository/UserRepository.php`, `public/views/register.html.php`, `public/index.php`
  - Done when: valid registration creates a `student` account, delivers welcome e-mail in Mailpit (`http://localhost:8025`), and invalid/CSRF/duplicate payloads are rejected safely
  - Depends on: AUTH-02.1, `INFRA-05.1`, `INFRA-06.1`, Open questions #1–#3 below

### AUTH-05 Login abuse controls & audit logging (`A4`, `B1`, `D2`, `E5`)
- [ ] AUTH-05.1 Add `auth_audit_logs` migration, `AuditLogRepository`, DB-backed `RateLimiter`, input length caps on `/login`, and timing-safe dummy Argon2id verification on unknown users
  - Files: `database/migrations/*_auth_audit_logs.sql`, `src/Repository/AuditLogRepository.php`, `src/Service/RateLimiter.php`, `src/Service/AuthService.php`
  - Done when: repeated failed logins trigger temporary lockout (`429`), failed attempts are logged without passwords, and unknown/wrong-password responses are generic and timing-balanced
  - Depends on: AUTH-02.1, `INFRA-04.1`

### AUTH-06 Security Bingo (`A1–E5`) full verification & PHPUnit suite (Phase 4)
- [ ] AUTH-06.1 Add PHPUnit tests covering `Authorization` matrix, `AuthService`, CSRF, `RateLimiter`, SQLi payloads, and update [`security.md`](./security.md) evidence table ready for `README.md`
  - Files: `tests/Auth/*.php`, `docs/sections/auth-rbac/security.md`
  - Done when: `docker compose exec -T php vendor/bin/phpunit` passes and every cell `A1–E5` in `security.md` has verified file/test evidence
  - Depends on: AUTH-03.1, AUTH-04.1, AUTH-05.1, `INFRA-08.1`

## Open questions
- [ ] **Registration activation vs admin approval flow (decides `AUTH-04`):** After submitting `/register`, should a new `student` account be:
  - *(Option A — simplest MVP)* active immediately with a welcome e-mail sent to Mailpit (matches Lab 13 *Mailpit: e-mail powitalny po rejestracji*),
  - *(Option B — e-mail verification)* inactive until clicking a single-use verification link / entering a 6-digit code from Mailpit, or
  - *(Option C — administration/admin approval)* created in `pending` status requiring `administration` or `admin` approval in the admin panel before login? (Owner decision needed before `AUTH-04.1`.)
- [ ] **Allowed registration e-mail domains & identifier rules (`AUTH-04`):** Should resident registration restrict e-mails to PK domains (e.g., `@student.pk.edu.pl`) or accept any valid `FILTER_VALIDATE_EMAIL` address (easier for testing/demo)? Also confirm whether residents enter their album number as `identifier` and optional `room_number` at sign-up or if `room_number` is assigned/edited by `administration`.
- [ ] **Registration account-enumeration trade-off (`C4` vs UX):** Lab 12 Security Bingo `C4` recommends a generic message when an e-mail already exists (*"Jeśli w systemie istnieje konto z tym adresem..."*), whereas an immediate-activation form without e-mail confirmation usually shows an inline validation error. Confirm which UX matches the chosen registration flow above.
- [ ] **`"Zapamiętaj na tym urządzeniu"` (`remember`) checkbox on `login.html.php`:** Currently parsed in `SecurityController` and ignored. Decide whether to implement a secure DB-hashed persistent remember-me token, extend session cookie lifetime when checked, or remove the checkbox from the login form (`AUTH-01` / `UI-02`).
- [ ] **`SameSite=Lax` vs `SameSite=Strict` (`E3`):** `public/index.php` currently uses `SameSite=Lax` (recommended default so links from Mailpit/bookmarks keep the session). Confirm keeping `Lax` vs switching to `Strict`.
- [ ] **Dormitory scope for `administration` role (`permissions.md`):** Confirm whether `administration` staff may block/unblock only `student` accounts within their assigned dormitory (`caller.dormitoryId`) or across all OSPK dormitories (`DS-1`–`DS-4`).

## Handoff log
### 2026-12-19 · AUTH-02.1
- Done: Verified `defined('PASSWORD_ARGON2ID') === true` in the running `php:8.3-fpm-alpine` container (PHP 8.3.37). Added forward-only migration `database/migrations/0003_users_blocking.sql` (`users.is_blocked`, `blocked_at`, `blocked_by REFERENCES users(id) ON DELETE SET NULL`, `blocked_reason`, `updated_at`, CHECK constraints `chk_users_blocked_by_not_self` & `chk_users_blocked_reason_nonempty`, partial indexes `idx_users_is_blocked` & `idx_users_blocked_by`, and `set_updated_at()` + `trg_users_set_updated_at` trigger). Upgraded demo hashes to `PASSWORD_ARGON2ID` in `database/seed.sql` and `docker/db/init/003_seed_demo.sql`, and regenerated UTF-8 LF `database/dump.sql`. Updated `src/Model/User.php` (blocking metadata, `passwordNeedsRehash()`, `withoutPasswordHash()`, no public hash getter, redacted `__debugInfo()`), split `src/Repository/UserRepository.php` into `findForAuthentication()` (login-only with `password_hash`), `findAuthPrincipalById()` (per-request revalidation omitting `password_hash`, Security Bingo `C5`), and `updatePasswordHash()`, and added `src/Service/AuthResult.php` + `src/Service/AuthService.php` (Argon2id hashing, post-password `is_blocked` check avoiding unauthenticated enumeration, transparent `password_needs_rehash()` upgrades, session establishment/teardown, and per-request DB principal revalidation). Wired `AuthService` singleton in `src/Container.php`, lazy `Routing::setAccessGuard()` in `public/index.php` (`303 /login` SSR or `403 account_blocked` JSON on `/api/*` with immediate session destruction + `PHPSESSID` expiry), and updated `SecurityController` & `DashboardController`. Verified `php -l` on all 8 PHP files, `bin/migrate.php` idempotency, transparent bcrypt -> Argon2id rehash + trigger on all 4 demo accounts, DB CHECK violations (`23514`), 21 live HTTP checks on `http://localhost:8080`, ephemeral PG18 clean import & re-import of `database/dump.sql`, and read-only `security-auditor` (**PASS**: 0 required) & `contract-checker` (**CONSISTENT**: 0 required) reviews. Synced Security Bingo (`E2` & `C5` -> **Done**), `schema.md`, `http-contract.md`, `architecture.md`, `project-status.md`, and `AGENTS.md`.
- Next conversation needs to know: Create branch `feat/auth-02-argon2id-blocking` from `main` before committing, push, and merge via **Create a merge commit** (never squash). Next unblocked steps in `auth-rbac` are `AUTH-03.1` (default-deny `App\Auth\Authorization` policy module & route RBAC guard) and `AUTH-05.1` (login length/NUL caps, timing-safe dummy Argon2id verify, DB rate limiting `429`, and `auth_audit_logs`). Note that `AppController::destroySession()` / `rotateCsrfToken()` are now superseded by `AuthService` and can be cleaned up in `AUTH-03.1`.
- Fragile / not covered: PHPUnit (`vendor/bin/phpunit`) is `SKIPPED` until `INFRA-08.1` installs `phpunit/phpunit`. Fresh Docker volumes bootstrapped only from `docker/db/init/001..003` require running `docker compose exec -T php php bin/migrate.php` to apply `0003_users_blocking.sql` (`users.is_blocked`). Login input max-length / NUL-byte caps (`D2`), timing-safe dummy Argon2id verification (`B1`), `429` rate limiting (`A4`), and `auth_audit_logs` (`E5`) remain queued in `AUTH-05.1`.
