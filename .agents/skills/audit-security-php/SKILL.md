---
name: audit-security-php
description: Security and authorization audit for Portal Mieszkańca DS PK covering 4 mandatory areas (RBAC/default-deny/DI, auth/sessions/CSRF, SQLi/XSS/errors/logging/uploads, secret & Docker/AI config hygiene) and all 25 official Lab 12 Security Bingo cells (A1–E5).
---

# Skill: `audit-security-php`

## 1. Purpose and when to use
Use this skill before committing or opening a pull request that touches `public/index.php`, `src/Routing.php`, `src/Database.php`, `src/controllers/`, `src/Service/`, `src/Auth/`, `src/Repository/`, authentication/form views, client Fetch/DOM scripts, upload/mail/CRON code, Docker/Nginx/PHP configs, or `.agents/` and ignore files.

## 2. Required context before starting
1. Follow root `AGENTS.md` Rules 2–7 and 10 (already loaded in context).
2. Read [`docs/sections/auth-rbac/AGENTS.md`](../../../docs/sections/auth-rbac/AGENTS.md), [`docs/sections/auth-rbac/permissions.md`](../../../docs/sections/auth-rbac/permissions.md), and [`docs/sections/auth-rbac/security.md`](../../../docs/sections/auth-rbac/security.md).
3. Read [`docs/contracts/http-contract.md`](../../../docs/contracts/http-contract.md).

## 3. Audit procedure (all 4 areas + 25-cell Security Bingo are mandatory)

1. **Authorization, RBAC & Dependency Injection (default deny):**
   - Every protected SSR and `/api/*` route enforces authentication and server-side RBAC matching [`docs/sections/auth-rbac/permissions.md`](../../../docs/sections/auth-rbac/permissions.md) across all 4 canonical roles (`student`, `porter`, `administration`, `admin`). Hidden UI elements and client-supplied roles/user/dormitory IDs are never trusted.
   - Authenticated requests revalidate active `(id, role, dormitory_id, is_blocked, email_verified_at, session_version)` against PostgreSQL; blocked, unverified, deleted, or session-version-mismatched accounts immediately fail closed with session cleared.
   - Resource ownership and dormitory scope are enforced server-side (`401` unauthenticated vs `403` forbidden/foreign/blocked), including gated secondary metadata such as `reservation_id` visibility in `/api/rooms/{id}` slots; admin self-block, self-delete, and self-role-change are denied.
   - Shared repositories (`UserRepository`, `DormitoryRepository`, etc.) are wired once via the DI Composition Root (`public/index.php` / `src/Container.php`) rather than `new Repository()` inside controller actions (**BINGO D1**).

2. **Authentication, sessions, HTTP methods & CSRF:**
   - `GET` renders views only; login, registration, logout, and all state-changing operations require `POST` (or `PATCH`/`DELETE` on `/api/*`) (**BINGO A2**).
   - CSRF tokens validated via `hash_equals` on login (**BINGO B2**), registration (**BINGO C2**), `POST /logout`, every state-changing SSR form, and via `X-CSRF-Token` on every `/api/*` `POST`/`PATCH`/`DELETE` (`403` on missing/invalid token).
   - Login returns a single generic localized error for invalid dormitory, unknown identifier, and wrong password, with timing-safe dummy verification when no user row exists (**BINGO B1**).
   - Registration validates e-mail format server-side (`FILTER_VALIDATE_EMAIL` — **BINGO C1**), checks duplicate e-mail safely without account enumeration leak (**BINGO C4**), enforces password complexity (`8–128` chars, letter + digit — **BINGO B4**), and forces `role = 'student'`.
   - Single-use e-mail tokens (verification, password reset, magic login): generated with `random_bytes(32)`, stored strictly as SHA-256 hex digests (`*_token_hash`) with bounded expiry TTL, consumed atomically once, and never mutate state or sign in on `GET` (`GET /reset-password`, `GET /login/magic` render confirmation forms only — **BINGO A2**). Password resets/changes increment `users.session_version` to evict stale sessions.
   - Explicit min/max input length limits are enforced before hashing or DB writes (`identifier <= 64`, `email <= 255`, `full_name <= 120`, `password <= 128`, upload caps — **BINGO D2**).
   - Passwords are hashed with `PASSWORD_ARGON2ID` via `password_hash()` / `password_verify()` / `password_needs_rehash()` (verify `defined('PASSWORD_ARGON2ID')` in the running `php` container before replacing bcrypt demo hashes — **BINGO E2**).
   - Session cookies are configured centrally in `public/index.php` with `HttpOnly` (**BINGO C3**), `Secure` on HTTPS including trusted reverse-proxy `X-Forwarded-Proto: https` (**BINGO D3**), and `SameSite=Lax|Strict` (**BINGO E3**).
   - `session_regenerate_id(true)` and CSRF token rotation run immediately upon login (**BINGO B3**).
   - `POST /logout` requires CSRF, clears `$_SESSION`, expires `PHPSESSID` via `setcookie(...)`, calls `session_destroy()`, redirects `303 /login`, and authenticated pages send `Cache-Control: no-store, private` (**BINGO D5**).
   - DB-backed login rate limiting / temporary lockout returns `429` + `Retry-After` (**BINGO A4**); production enforces HTTPS-only login and registration via `Caddyfile` + `compose.production.yaml` (**BINGO E1**).

3. **Data access, SQLi, XSS, errors, logging & file uploads:**
   - 100% parameterized PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`), zero SQL string concatenation, allowlisted dynamic identifiers (**BINGO A1**).
   - Explicit minimal column lists on user queries — no `SELECT *`, and keep `password_hash` out of non-authentication queries (`findAuthPrincipalById` / `findPublicProfileById`) (**BINGO C5**).
   - Passwords, password hashes, and session/CSRF tokens are never passed to views, `echo`/`var_dump`, JSON responses, session arrays, `$debugPayload`, or `console.log` (**BINGO B5**), and never written to server logs or error messages (**BINGO A3**).
   - Failed/blocked login attempts are audit-logged (`auth_audit_logs` / `error_log`) without passwords or secrets (**BINGO E5**).
   - All dynamic PHP view output is escaped with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`; page JS lives in external `defer` files (zero inline `<script>`); Fetch API DOM updates use `textContent` / `createElement` (never raw `innerHTML`) (**BINGO D4**).
   - Accurate HTTP status codes (`400`/`401`/`403`/`404`/`405`/`409`/`422`/`429`) matching [`docs/contracts/http-contract.md`](../../../docs/contracts/http-contract.md) (**BINGO A5**); zero stack traces, SQL errors, or file paths in production (`display_errors=0`, `expose_php=Off`, global exception handler — **BINGO E4**).
   - Concurrent state invariants (e.g., room/laundry bookings) combine transactional row locks (`SELECT ... FOR UPDATE`) with PostgreSQL constraints (`excl_reservations_no_overlap` `btree_gist` -> `409 reservation_conflict`) so double-booking races cannot bypass limits.
   - SMTP & CRON hygiene: `MailService` rejects CRLF/control-character header injection and logs transport failures without credentials/tokens; CRON jobs (`bin/cron-*.php`) guard `PHP_SAPI === 'cli'`, hold PostgreSQL advisory locks, skip blocked accounts (`is_blocked = FALSE`), and stamp `reminder_sent_at` only after delivery inside `FOR UPDATE SKIP LOCKED` transactions.
   - Photo uploads validate error code, max size, real MIME via `finfo_file()` + `getimagesize()`, allowlisted extension mapped from MIME, random `bin2hex(random_bytes(16))` filename, stored in a dedicated non-executable upload volume with Nginx `.php` execution denied, saving only the relative path in PostgreSQL.

4. **Secret hygiene, Docker/PHP/Nginx & repository/AI configuration (MANDATORY — never skip):**
   - Check code (`src/Database.php`, services), `docker-compose.yaml`, `compose.production.yaml`, `docker/php/Dockerfile`, `docker/nginx/nginx.conf`, and `.env.example` for hardcoded credentials, fallback passwords, leftover insecure PHP ini (`mealplanner.ini`, `memory_limit = -1`, `display_errors = 1` in prod), or exposed dev services in prod.
   - Check `.gitignore` and `.geminiignore` ignore `.env`, `.env.*`, `*.pem`, `*.key`, `*.p12`, `*.jks`, `*.p8`, `*.pfx` while keeping `!.env.example` readable.
   - Check `AGENTS.md`, `.agents/hooks.json`, `.agents/hooks/guard-secrets.mjs`, and `.agents/hooks/guard-commands.mjs` keep secrets protected, block agent Git write/squash commands, and gate destructive DB/Docker operations.

5. **Official Lab 12 Security BINGO quick reference (`A1–E5`, synced with `docs/sections/auth-rbac/security.md`):**

| Row | A | B | C | D | E |
| --- | --- | --- | --- | --- | --- |
| **1** | `A1` Parameterized PDO SQL (no concat) | `B1` No account existence leak on login (generic + timing-safe) | `C1` Server-side e-mail format validation | `D1` `UserRepository` singleton / DI Composition Root | `E1` Login & register over HTTPS only (prod Caddy) |
| **2** | `A2` Login/register on `POST` only (`GET` renders) | `B2` CSRF token in login form | `C2` CSRF token in registration form | `D2` Input length limits (email, password, id, uploads) | `E2` Strong hash (`PASSWORD_ARGON2ID` + `password_verify`) |
| **3** | `A3` Passwords never in logs/errors/console | `B3` `session_regenerate_id(true)` after login | `C3` Session cookie `HttpOnly` | `D3` Session cookie `Secure` (HTTPS / proxy header) | `E3` Session cookie `SameSite` (`Lax`/`Strict`) |
| **4** | `A4` Login rate limit / temporary lockout (`429`) | `B4` Password complexity validation (`8–128` chars, letter+digit) | `C4` Duplicate e-mail check on register (safe UX) | `D4` Escaped views + external `defer` JS + `textContent` | `E4` No stack traces/raw errors in prod (`display_errors=0`) |
| **5** | `A5` Meaningful HTTP codes (`400`/`401`/`403`/`404`/`405`/`409`/`422`/`429`) | `B5` Password never passed to views/`echo`/`var_dump`/JSON | `C5` Minimal DB user columns (no `SELECT *`, split queries) | `D5` Proper `POST /logout` (CSRF, destroy, expire cookie, `no-store`) | `E5` Audit-log failed logins (without passwords) |

## 4. Rules and common pitfalls
- **Never** read real `.env` files, private keys, or tokens during an audit (`.agents/hooks/guard-secrets.mjs` enforces this).
- Read-only Git inspection (`git status`, `git diff`, `git log`, `git show`) is permitted.
- Clearly separate **live defects in existing code** (`[REQUIRED CHANGE]`) from **planned backlog gaps not yet built** (annotate with target task ID, e.g., `AUTH-04`) and **hardening ideas** (`[OPTIONAL CHANGE]`).
- Whenever an auth or security fix lands, update [`docs/sections/auth-rbac/security.md`](../../../docs/sections/auth-rbac/security.md) in the same step.

## 5. Required report format (all sections mandatory)
Output all 4 audit areas and the Security Bingo summary explicitly so nothing can be skipped:

```markdown
### Audit status by area
1. Authorization, RBAC & DI (default deny): PASS | ISSUE | PARTIAL — <1-line note>
2. Authentication, sessions, HTTP & CSRF: PASS | ISSUE | PARTIAL — <1-line note>
3. Data access, SQLi, XSS, errors, logging & uploads: PASS | ISSUE | PARTIAL — <1-line note>
4. Secret hygiene, Docker/PHP/Nginx & repo/AI config: PASS | ISSUE | PARTIAL — <1-line note>

### Security BINGO summary (A1–E5)
- Done: <cells>
- Partial: <cells>
- Missing / Issue: <cells>
- Complete lines (row/col/diag): <e.g., None yet / Row 3 / Col A>

### [REQUIRED CHANGE]
- `<file path>:<line>` [BINGO XX / Threat]: <verified live issue and required fix> (or "None")

### [OPTIONAL CHANGE]
- `<file path>` [BINGO XX]: <hardening or planned follow-up note> (or "None")

### [SUMMARY]
PASS | FAIL (<N> required, <M> optional)
```
