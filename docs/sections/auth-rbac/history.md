# auth-rbac history

Archived completed tasks and handoff entries from [`auth-rbac_todo.md`](./auth-rbac_todo.md).

---

## Archived Steps

### AUTH-01 Session hardening, safe `POST /logout`, and dashboard protection
- [x] AUTH-01.1 Require authentication on `DashboardController::index` (`/` and `/main`), set `Cache-Control: no-store, private` on authenticated responses, and redirect authenticated users away from `GET /login`
  - Files: `public/index.php`, `src/controllers/DashboardController.php`, `src/controllers/SecurityController.php`, `src/controllers/AppController.php`
  - Done when: unauthenticated `GET /` redirects `303 /login`; authenticated `GET /` sends `Cache-Control: no-store, private`; `php -l` passes
  - Depends on: none
- [x] AUTH-01.2 Switch logout from `GET /logout` to `POST /logout` with CSRF verification, session cookie expiration (`setcookie`), `session_destroy()`, and `303 /login`; rotate CSRF token on login; remove `$debugPayload` from `SecurityController::login()`; handle proxied HTTPS header for `Secure` cookie flag
  - Files: `public/index.php`, `src/controllers/SecurityController.php`, `src/controllers/AppController.php`, `src/controllers/LocaleController.php`, `public/views/login.html.php`
  - Done when: `GET /logout` fails (`404`/`405`), `POST /logout` without CSRF returns `403`, valid `POST /logout` clears session & expires `PHPSESSID`, and pressing Back does not restore `/`
  - Depends on: AUTH-01.1 (coordinated with `UI-02` & `UI-03` for login inline JS removal and nav logout button)

---

## Archived Handoff log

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
