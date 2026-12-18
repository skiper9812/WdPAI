# Auth and RBAC: architecture

## Purpose

Authenticate dormitory residents and staff against PostgreSQL, maintain secure PHP server-side sessions across requests, enforce default-deny role and dormitory/resource authorization for all 4 roles (`student`, `porter`, `administration`, `admin`), and satisfy every cell of Lab 12 Security Bingo (`A1–E5`).

---

## 1. Current verified state (as of 2026-12-19)

```text
GET/POST /login -> public/index.php (AppController::isHttpsRequest() + session_set_cookie_params + session_start + Container DI)
                -> Routing -> SecurityController (injected DormitoryRepository, UserRepository, Translator)
                -> [GET/HEAD if authenticated] Cache-Control: no-store, private -> 303 /
                -> DormitoryRepository::findAll()
                -> [POST] Cache-Control: no-store, private
                -> AppController::isCsrfTokenValid($_POST['csrf_token']) [fail: 403]
                -> validate required fields [fail: 422]
                -> UserRepository::findByDormitoryAndIdentifier($dormId, $id)
                -> $user->verifyPassword($password)  [currently bcrypt $2y$10$ demo hashes; fail: 401]
                -> session_regenerate_id(true) + AppController::rotateCsrfToken()
                -> $_SESSION['user'] = $user->toSessionArray()
                -> Cache-Control: no-store, private -> 303 /

POST /logout    -> Routing::ACCESS_AUTHENTICATED -> SecurityController::logout()
                -> requireLogin() + CSRF check [fail: 403]
                -> AppController::destroySession() ($_SESSION = [], setcookie expiry, session_destroy)
                -> Cache-Control: no-store, private -> 303 /login
                (GET/HEAD /logout -> 405 Method Not Allowed, Allow: POST)

GET /, /main    -> Routing::ACCESS_AUTHENTICATED -> DashboardController::index()
                -> requireLogin() [unauth: 303 /login; auth: Cache-Control: no-store, private]
```

### Verified live gaps & defects
1. **Remaining inline JS & missing nav logout UI (`login.html.php`, `navigation.php`):** `$debugPayload` and `console.log` were removed in `AUTH-01.2`, but the password-toggle inline `<script>` in `login.html.php` (`UI-02.1`) and visible `POST /logout` CSRF form in authenticated navigation (`UI-03.1`) are queued in `ui-shell`.
2. **Bcrypt demo seed instead of Argon2id:** `docker/db/init/003_seed_demo.sql` uses `$2y$10$` bcrypt hashes; target is `PASSWORD_ARGON2ID` after verifying container support (`AUTH-02.1`, ADR-003).
3. **Missing `is_blocked` & per-request revalidation:** `users` table has no `is_blocked` column; `$_SESSION['user']` caches role/identity at login and is never re-checked against PostgreSQL, so blocking a user or changing their role would not take effect until logout (`AUTH-02.1`).
4. **Missing registration flow:** No `GET`/`POST /register`, no server-side e-mail format check (`C1`), password strength check (`B4`), duplicate e-mail check (`C4`), or registration CSRF (`C2`) (`AUTH-04.1`).
5. **Missing abuse controls:** No input length limits (`D2`), no login attempt rate limiter (`A4`), no timing-safe dummy hash check on unknown accounts, no failed-login audit log (`E5`), and `remember` checkbox in `login.html.php` is silently ignored (`AUTH-05.1`).
6. **No central RBAC guard:** `User::hasRole()` and `User::isStaff()` exist on the model, but no route or controller enforces role or ownership rules yet (`AUTH-03.1`).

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
