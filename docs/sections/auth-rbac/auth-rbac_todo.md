# auth-rbac todo

Section: `auth-rbac` (`AUTH`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: AUTH-01 (AUTH-01.1 & AUTH-01.2 complete) · Branch: `feat/auth-01-logout-csrf` (ready for PR into `main` via **Create a merge commit**) · Next step: AUTH-02.1 (`PASSWORD_ARGON2ID` migration, `users.is_blocked`, and per-request principal revalidation; depends on `INFRA-04.1`) or UI-02.1 / UI-03.1.

## Steps

### AUTH-01 Session hardening, safe `POST /logout`, and dashboard protection
- [x] AUTH-01.1 Require authentication on `DashboardController::index` (`/` and `/main`), set `Cache-Control: no-store, private` on authenticated responses, and redirect authenticated users away from `GET /login`
  - Files: `public/index.php`, `src/controllers/DashboardController.php`, `src/controllers/SecurityController.php`, `src/controllers/AppController.php`
  - Done when: unauthenticated `GET /` redirects `303 /login`; authenticated `GET /` sends `Cache-Control: no-store, private`; `php -l` passes
  - Depends on: none
- [x] AUTH-01.2 Switch logout from `GET /logout` to `POST /logout` with CSRF verification, session cookie expiration (`setcookie`), `session_destroy()`, and `303 /login`; rotate CSRF token on login; remove `$debugPayload` from `SecurityController::login()`; handle proxied HTTPS header for `Secure` cookie flag
  - Files: `public/index.php`, `src/controllers/SecurityController.php`, `src/controllers/AppController.php`, `src/controllers/LocaleController.php`, `public/views/login.html.php`
  - Done when: `GET /logout` fails (`404`/`405`), `POST /logout` without CSRF returns `403`, valid `POST /logout` clears session & expires `PHPSESSID`, and pressing Back does not restore `/`
  - Depends on: AUTH-01.1 (coordinated with `UI-02` & `UI-03` for login inline JS removal and nav logout button)

### AUTH-02 `PASSWORD_ARGON2ID` migration, `is_blocked`, and per-request principal revalidation
- [ ] AUTH-02.1 Verify `defined('PASSWORD_ARGON2ID')` in the running `php` container, add migration for `users.is_blocked` / `blocked_at` / `blocked_by` / `blocked_reason`, split `UserRepository::findForAuthentication()` vs `findAuthPrincipalById()` (Security Bingo `C5`), and upgrade demo hashes + `password_needs_rehash()` support
  - Files: `database/migrations/*_users_blocking.sql`, `docker/db/init/003_seed_demo.sql`, `src/Model/User.php`, `src/Repository/UserRepository.php`, `src/Service/AuthService.php`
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
### 2026-12-19 · AUTH-01.2
- Done: Switched `/logout` to `POST /logout` (`Routing::ACCESS_AUTHENTICATED`) in `public/index.php` (`GET`/`HEAD /logout` now return `405 Method Not Allowed` with `Allow: POST`); added `AppController::isHttpsRequest()` (direct `HTTPS`, fail-closed `APP_ENV=production`, and trusted private/loopback proxy `X-Forwarded-Proto` last hop — shared with `public/index.php` and `LocaleController.php`), `AppController::rotateCsrfToken()`, and `AppController::destroySession()` (clears `$_SESSION`, expires `PHPSESSID` cookie with matching params, calls `session_destroy()`); updated `SecurityController::login()` to remove `$debugPayload`, guard `$_POST` strings, return `403`/`422`/`401` + `Cache-Control: no-store, private` on failure, and rotate CSRF token on login; updated `SecurityController::logout()` to enforce `requireLogin()` + CSRF (`403`) + `destroySession()` + `Cache-Control: no-store, private` + `303 /login`; removed `$debugPayload` `console.log` from `public/views/login.html.php`; synced docs and Security Bingo (`A3`, `B3`, `C3`, `D3`, `E3` — complete Row 3 — plus `D5`, `B5`). Verified `php -l` in Docker on all 5 edited PHP files, 17 live HTTP/proxy checks on `http://localhost:8080` + Docker PHP, and completed `security-auditor` (`PASS`, 0 required) and `contract-checker` (`CONSISTENT`, 0 required) reviews.
- Next conversation needs to know: `AUTH-01` is complete on branch `feat/auth-01-logout-csrf` and ready to merge into `main` via **Create a merge commit**. Next steps can proceed to `INFRA-04.1` (migrations + dump, unblocking `AUTH-02.1`), `UI-02.1` (extract remaining inline password-toggle `<script>` from `login.html.php` + `.sr-only` checkbox + ARIA), or `UI-03.1` (visible `POST /logout` CSRF form + `PL`/`EN` switcher in nav).
- Fragile / not covered: Authenticated nav partials (`navigation.php`, `mobile-nav.php`) do not yet render a visible `POST /logout` button (`UI-03.1`), the remaining password-toggle inline `<script>` stays in `login.html.php` until `UI-02.1`, login input max-length caps and `429` rate limiting remain queued in `AUTH-05.1`, and PHPUnit is deferred until Phase 4 (`INFRA-08.1`).

### 2026-12-19 · AUTH-01.1
- Done: Switched `/` and `/main` to `Routing::ACCESS_AUTHENTICATED` in `public/index.php`, added `AppController::isAuthenticated()` (`is_array` + positive `int` user ID), updated `AppController::requireLogin()` and `AppController::render()` to emit `Cache-Control: no-store, private` on authenticated responses/redirects, added `$this->requireLogin()` in `DashboardController::index()`, and updated `SecurityController::login()` to redirect authenticated `GET`/`HEAD /login` requests with `303 /` + `Cache-Control: no-store, private` (and emit `Cache-Control: no-store, private` on successful `POST /login` redirect). Verified `php -l` on all 4 modified files in Docker, ran 11 live HTTP checks on `http://localhost:8080`, and completed `security-auditor` (`PASS`) and `contract-checker` (`CONSISTENT`) reviews with zero required changes.
- Next conversation needs to know: Proceed directly to `AUTH-01.2` on branch `feat/auth-01-logout-csrf` (switch `/logout` to `POST` + CSRF + `PHPSESSID` cookie expiry + `303 /login`, rotate CSRF token on login, remove `$debugPayload`, and handle trusted `X-Forwarded-Proto: https` for the `Secure` cookie flag). Note that `UI-02` & `UI-03` coordinate login inline `<script>` removal and the navigation logout button.
- Fragile / not covered: `GET /logout` remains active without CSRF or cookie expiration, `$debugPayload` is still passed to `login.html.php`, and PHPUnit is not installed until Phase 4 (`INFRA-08.1`). `Routing::enforceAccess()` still uses `empty($_SESSION['user']['id'])` as its fallback check (hardened by `AppController::isAuthenticated()` in `DashboardController::index()` and scheduled to be replaced by the DB principal guard in `AUTH-03.1`).

### 2026-12-14 · Phase 2 baseline
- Done: Audited live auth/session files (`public/index.php`, `AppController`, `SecurityController`, `DashboardController`, `User`, `UserRepository`, `002_create_users.sql`, `003_seed_demo.sql`, `login.html.php`), authored 4-role [`permissions.md`](./permissions.md), mapped all 25 official Lab 12 Security Bingo cells (`A1–E5`) in [`security.md`](./security.md), and captured registration/approval open questions.
- Next conversation needs to know: Start with `AUTH-01` (protecting `/`, enforcing `POST /logout` + CSRF + cookie expiration, removing `$debugPayload`) or resolve the registration open questions before `AUTH-04`.
- Fragile / not covered: `DashboardController::index` is currently unauthenticated and `GET /logout` has no CSRF protection in live code; keep `AUTH-01` top priority once Phase 3 AI setup finishes.
