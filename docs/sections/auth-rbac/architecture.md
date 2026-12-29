# Auth and RBAC: architecture

## Purpose

Authenticate dormitory residents and staff against PostgreSQL, maintain secure PHP server-side sessions across requests, enforce default-deny role and dormitory/resource authorization for all 4 roles (`student`, `porter`, `administration`, `admin`), and satisfy every cell of Lab 12 Security Bingo (`A1–E5`).

---

## 1. Current verified state (as of 2026-12-29)

```text
GET/POST /login -> public/index.php (AppController::isHttpsRequest() + session_set_cookie_params + session_start + Container DI)
                -> Routing (public) -> SecurityController (injected DormitoryRepository, AuthService, Translator, Authorization)
                -> [GET/HEAD if authenticated] AuthService::revalidateSession()
                     -> valid: Cache-Control: no-store, private -> 303 /
                     -> blocked/missing: destroySession() -> 303 /login (fresh CSRF session)
                -> DormitoryRepository::findAll()
                -> [POST] Cache-Control: no-store, private
                -> AppController::isCsrfTokenValid($_POST['csrf_token']) [fail: 403]
                -> validate required fields & dormitory NUL/UTF-8 [fail: 422]
                -> AuthService::authenticate($dormId, $id, $password, $clientIp, $userAgent)
                     -> D2 length/NUL/UTF-8 caps (identifier <= 64, password <= 128) BEFORE Argon2id
                          [fail: audit login_input_rejected -> 422]
                     -> A4 DB-backed RateLimiter::checkLoginAttempt() (5/account, 20/IP per 15 min) BEFORE Argon2id
                          [blocked: audit login_rate_limited -> 429 + Retry-After header]
                     -> UserRepository::findForAuthentication($dormId, $id)
                     -> [null user] timing-safe dummy Argon2id verify (m=65536,t=4,p=1) -> audit login_failed -> 401 generic
                     -> $user->verifyPassword($password) [fail: audit login_failed -> 401 generic invalid_credentials]
                     -> $user->isBlocked() [blocked after valid password: audit login_blocked -> 403 error.account_blocked]
                     -> !$user->isEmailVerified() [unverified after valid password: audit login_unverified -> 403 auth.error.email_unverified]
                     -> password_needs_rehash(PASSWORD_ARGON2ID) -> UserRepository::updatePasswordHash()
                     -> audit login_success (resets rolling per-account failure counter)
                -> AuthService::establishSession($user) (session_regenerate_id(true) + rotate CSRF + strip passwordHash)
                -> Cache-Control: no-store, private -> 303 /

GET/POST /register -> Routing (public, POST csrf => false for inline 403) -> SecurityController::register()
                -> [POST] inline isCsrfTokenValid() [fail: 403] -> AuthService::registerStudent()
                     -> length/NUL/email/identifier/dormitory/password(8..128, letter+digit)/consent checks [fail: 422]
                     -> PASSWORD_ARGON2ID hash -> duplicate check (email or dormitory+identifier)
                     -> new student (email_verified_at=NULL, SHA-256 24h token) + MailService verification mail
                     -> generic 303 /register PRG flash (C4 anti-enumeration)

GET /register/verify -> Routing (public) -> SecurityController::verifyEmail() -> AuthService::verifyRegistrationToken()
                -> valid 64-hex token: atomic verifyEmailByTokenHash() -> 303 /login (success flash)
                -> invalid/used/expired: 400 inline login.html.php with error flash

POST /logout    -> Routing::enforceAccess() -> AuthService::revalidateSession() (findAuthPrincipalById, no password_hash)
                -> default-on route CSRF check [fail: 403 csrf_invalid]
                -> Authorization::can($caller, 'auth.logout') -> inject Caller into controller
                -> SecurityController::logout() -> authorize('auth.logout') + requireFormCsrf()
                -> AuthService::destroySession() unconditionally ($_SESSION = [], setcookie expiry, session_destroy)
                -> best-effort try/catch AuthService::recordLogout() -> auth_audit_logs
                -> Cache-Control: no-store, private -> 303 /login
                (GET/HEAD /logout -> 405 Method Not Allowed, Allow: POST)

GET /, /main    -> Routing::enforceAccess() -> AuthService::revalidateSession()
                     -> unauth/missing: 303 /login (SSR) or 401 JSON (/api/*)
                     -> blocked: destroySession() -> 303 /login (SSR) or 403 account_blocked JSON (/api/*)
                     -> active: refreshes $_SESSION['user'] from live DB role/profile
                -> Authorization::can($caller, 'dashboard.view') -> inject Caller into controller
                -> DashboardController::index() (authorize('dashboard.view') + syncAuthenticatedUser() + Cache-Control: no-store, private)
```

### Verified live gaps & defects
1. **Unresolved UX decision:** `remember` checkbox in `login.html.php` is still parsed and ignored pending owner decision in `auth-rbac_todo.md` (`Open questions`).
2. **Production HTTPS (`E1`):** Enforced via `Caddyfile` + `compose.production.yaml` in `INFRA-09.1` (together with `TRUSTED_PROXIES` CIDR/proxy configuration for `AppController::clientIpAddress()`).

---

## 2. Target architecture

### Component layering (planned)

```text
public/index.php (session cookie config + Composition Root)
   │
   ▼
Routing (declares route access: public | authenticated | roles | {action})
   │  └─ Auth & CSRF Guard:
   │       • Reloads lightweight caller principal from UserRepository::findAuthPrincipalById()
   │       • Rejects missing/blocked accounts (clears session -> 303 /login or 401/403 JSON)
   │       • Enforces CSRF token (form csrf_token or API X-CSRF-Token) on POST/PATCH/DELETE
   │       • Delegates role + ownership predicates to pure App\Auth\Authorization::can()
   ▼
SecurityController (thin HTTP adapter: parses form, calls AuthService, renders/redirects)
   │
   ▼
App\Service\AuthService (injected: UserRepository, RateLimiter, AuditLogRepository, MailService, Translator)
   │  ├─ login(): length caps -> rate limit check -> findByDormitoryAndIdentifier ->
   │  │           password_verify (or dummy Argon2id verify) -> is_blocked check ->
   │  │           transparent password_needs_rehash upgrade -> audit log -> return result
   │  ├─ register(): CSRF -> validation (email, password strength, lengths) ->
   │  │              PASSWORD_ARGON2ID hash -> insert student -> welcome MailService
   │  └─ logout(): destroy $_SESSION + expire PHPSESSID cookie
   ▼
UserRepository (PDO prepared statements, explicit minimal column projections — never SELECT *)
```

### Key design choices

| Concern | Target design | Rationale |
| --- | --- | --- |
| **Password hashing** | `password_hash($pwd, PASSWORD_ARGON2ID)` + `password_verify()` + `password_needs_rehash()` (after verifying `defined('PASSWORD_ARGON2ID')` in `php` container). | OWASP recommendation, Security Bingo `E2`, ADR-003. |
| **Timing & enumeration** | Verify against a precomputed dummy Argon2id hash when `findByDormitoryAndIdentifier()` returns `null`; return identical generic localized error for invalid dorm/identifier/password. | Prevents user enumeration and timing side-channels (`B1`). |
| **Session storage** | Store minimal identity (`user_id`) in `$_SESSION`, reload active `(id, role, dormitory_id, is_blocked)` per authenticated request via `UserRepository::findAuthPrincipalById()`. | Role changes and admin `is_blocked` toggles apply immediately on the very next request; satisfies Security Bingo `C5`. |
| **Session cookie** | Central `session_set_cookie_params()` in `public/index.php`: `lifetime=0`, `path=/`, `httponly=true`, `samesite=Lax`, `secure` true when HTTPS (`$_SERVER['HTTPS']` or trusted `X-Forwarded-Proto: https` behind Caddy). | Protects session cookie from XSS (`C3`), CSRF (`E3`), and plaintext transport (`D3`); `session_regenerate_id(true)` + CSRF rotation on login prevents fixation (`B3`). |
| **Safe logout** | `POST /logout` only, CSRF-verified; `$_SESSION = []`, `setcookie(session_name(), '', time() - 42000, ...)`, `session_destroy()`, `303 See Other /login`, plus `Cache-Control: no-store, private` on authenticated views. | Satisfies Criterion 24 and Security Bingo `D5`. |
| **Authorization** | Pure `App\Auth\Authorization::can(Caller $caller, string $action, array $resource = []): bool` implementing [`permissions.md`](./permissions.md) with default deny. | Zero DB calls inside policy -> fast, deterministic PHPUnit table tests covering every role × action cell. |
| **Rate limiting & audit** | `RateLimiter` backed by `auth_audit_logs` (or dedicated table) in PostgreSQL: tracks failed attempts per `(dormitory_id, identifier)` and per IP in a rolling window (e.g., 5 failures / 15 min -> HTTP `429` / cooldown), logs failed attempts without passwords (`E5`). | Persistent across PHP-FPM workers and container restarts (unlike in-memory PHP arrays). |
| **HTTPS enforcement** | Local dev runs HTTP on `localhost:8080`; production behind Caddy enforces HTTPS redirect + `Secure` cookie + HSTS (`E1`, `D3`, `INFRA-09`). | Matches Lab 12/14 without breaking local Docker development. |
