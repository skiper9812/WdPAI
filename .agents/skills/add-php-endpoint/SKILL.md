---
name: add-php-endpoint
description: Add or update a plain PHP 8.3 OOP MVC endpoint supporting SSR HTML (PRG 303 + CSRF) or REST /api/* JSON (X-CSRF-Token + typed error envelope), with Composition Root DI, PDO prepared statements, default-deny RBAC, and Docker verification.
---

# Skill: `add-php-endpoint`

## 1. Purpose and when to use
Use this skill whenever adding or modifying HTTP routes in `public/index.php` / `src/Routing.php`, controllers in `src/controllers/`, domain services in `src/Service/`, models in `src/Model/`, or PDO repositories in `src/Repository/` — for both traditional SSR HTML forms/pages and Fetch API `/api/*` JSON endpoints.

## 2. Required context before starting
1. Read the target section's `AGENTS.md`, `architecture.md`, and active sections (`## Current state`, active `## Steps`, `## Open questions`) of `<section>_todo.md` (root `AGENTS.md` is already loaded; read `history.md` only when tracing past decisions).
2. Read [`docs/contracts/http-contract.md`](../../../docs/contracts/http-contract.md) (Dual HTTP contract: SSR PRG + REST `/api/*` JSON envelopes & canonical status codes).
3. Read [`docs/sections/auth-rbac/permissions.md`](../../../docs/sections/auth-rbac/permissions.md) and [`docs/sections/auth-rbac/security.md`](../../../docs/sections/auth-rbac/security.md).
4. Check [`docs/database/schema.md`](../../../docs/database/schema.md) and inspect live files (`public/index.php`, `src/Container.php`, `src/Routing.php`, `src/controllers/AppController.php`, `docs/project-status.md`) before coding — reuse active shared services (`Container`, `Authorization`, `Translator`, `MailService`, and upcoming `INFRA-06.3` helpers) and never import planned modules before their prerequisite steps exist.

## 3. Step-by-step procedure
1. **Align HTTP contract & permission matrix first:**
   - Verify or update the route method (`GET`/`POST`/`PATCH`/`DELETE`), path pattern / validated `{id}` / documented query parameters (WdPAI Criterion 4), response payloads, status codes, and RBAC action ID in [`docs/contracts/http-contract.md`](../../../docs/contracts/http-contract.md) and [`docs/sections/auth-rbac/permissions.md`](../../../docs/sections/auth-rbac/permissions.md).
   - Confirm the endpoint stays strictly inside MVP scope (exclude *Finanse i Opłaty*, *Wnioski i Formularze*, SSO, and WebSockets).
2. **Implement Repository / DAO (`src/Repository/`) and Model (`src/Model/`):**
   - Start every PHP file with `declare(strict_types=1);` and follow PSR-12.
   - Use parameterized PDO prepared statements only (`PDO::ATTR_EMULATE_PREPARES => false`); allowlist any dynamic `ORDER BY` or filter column names (Security Bingo `A1`).
   - Select explicit minimal columns — never `SELECT *` on user/auth queries, and keep `password_hash` restricted to authentication-only repository methods (Security Bingo `C5`).
   - Map database rows to typed, encapsulated entities in `src/Model/` (zero PDO or HTTP globals inside models).
   - Wrap concurrent or multi-write invariants (e.g., room/laundry booking overlap checks) in a PDO transaction (`beginTransaction()` / `SELECT ... FOR UPDATE` / `commit()` / `rollBack()`), returning conflict domain results (`409`).
3. **Implement Service & default-deny RBAC (`src/Service/`, `src/Auth/`):**
   - Place domain validation, input length caps (Security Bingo `D2`), business rules, and calls to `UploadService` / `MailService` / `AuditLogRepository` inside OOP service classes rather than controllers or views.
   - Enforce server-side default-deny authorization (`Authorization::can($caller, $action, $resource)`) using per-request DB caller facts (`userId`, `role`, `dormitoryId`, `isBlocked`) across the 4 canonical roles (`student`, `porter`, `administration`, `admin`). Never trust hidden UI controls or client-supplied role/user IDs.
   - Resolve all user-facing validation, flash, e-mail, and API error messages through `Translator` (`lang/pl.php`, `lang/en.php`) and check parity with `docker compose exec -T php php bin/check-i18n.php`.
   - For security/session flows (password change/reset, account block, single-use token flows): store only `hash('sha256', $token)` digests + expiry TTL, never mutate/log in on `GET` (`A2`), and increment `users.session_version` when invalidating active sessions.
4. **Wire Dependency Injection in the Composition Root (`public/index.php` / `src/Container.php`):**
   - Construct shared `PDO`, repositories, and services once at the application edge and inject them via controller/service constructors (ADR-002, Security Bingo `D1`). Never instantiate `new UserRepository()` or other repositories inside controller action methods.
5. **Implement thin Controller (`src/controllers/`) obeying the Dual HTTP contract:**
   - **For SSR HTML routes:**
     - `GET` renders only — never mutate state on `GET` (Security Bingo `A2`).
     - `POST` validates hidden `csrf_token` via `hash_equals` (`403` on failure), validates input, executes the service, and redirects with **PRG `303 See Other`** on success (never echo raw passwords back into form fields).
     - Authenticated SSR responses send `Cache-Control: no-store, private`.
     - Unauthenticated access redirects `303 /login`; unauthorized/blocked/wrong-owner requests return styled `403 Forbidden`; invalid parameters return `400` or `404`.
   - **For REST `/api/*` JSON routes:**
     - Always send `Content-Type: application/json; charset=utf-8` (except `204 No Content`, empty body) and `Cache-Control: no-store`. Never render PHP HTML templates or warnings on `/api/*`.
     - State-changing methods (`POST`, `PATCH`, `DELETE`) MUST validate the `X-CSRF-Token` header via `hash_equals` -> `403` `{ "error": { "code": "csrf_invalid", "message": "..." } }`.
     - Parse JSON safely (`400 invalid_json`), enforce auth (`401 unauthenticated`), enforce blocked/role/ownership (`403 forbidden` / `account_blocked`), return `404 not_found`, `405 method_not_allowed` (with `Allow`), `409` on conflicts, `422` with `error.fields` on validation failures, and `429` with `Retry-After` on rate limits.
     - Return `{ "data": ... }` (plus optional `"meta"`) on `200`/`201`, and empty body on `204`.
6. **Register the route (`public/index.php` / `src/Routing.php`):**
   - Declare explicit HTTP method, route pattern/regex, controller handler, and access metadata (default deny).
7. **Add unit tests (Phase 4+, once PHPUnit is installed in `INFRA-08`):**
   - Add isolated PHPUnit tests in `tests/` covering happy path, input length/validation (`400`/`422`), missing session (`401`), invalid/missing CSRF (`403`), blocked user (`403`), every forbidden role and foreign dormitory/owner (`403`), missing resource (`404`), and concurrency/overlap conflict (`409`).

## 4. Rules and common pitfalls
- **Plain OOP PHP 8.3 only:** No web frameworks or unapproved packages; procedural handler scripts violate the mandatory WdPAI OOP pass condition (Criterion 5).
- **Zero error/secret leaks:** Never expose stack traces, SQL errors, file paths, `$debugPayload`, passwords, or hashes in responses, views, or logs (`display_errors=0` in production; Security Bingo `A3`, `B5`, `E4`).
- **Safe photo uploads (`multipart/form-data`):** Always delegate uploaded files to `UploadService` (size cap, `finfo_file()` MIME check, `getimagesize()`, allowlisted extension derived from MIME, random unique filename in non-executable upload volume, relative path only in PostgreSQL).
- **PHP runs inside Docker:** Never assume host `php`; run syntax and test commands via `docker compose exec -T php ...`.

## 5. Verification checklist (DoD)
- [ ] `declare(strict_types=1)` and PSR-12 applied; strict MVC/Service/Repository OOP layering with DI (no `new Repository()` inside actions).
- [ ] [`docs/contracts/http-contract.md`](../../../docs/contracts/http-contract.md) and [`docs/sections/auth-rbac/permissions.md`](../../../docs/sections/auth-rbac/permissions.md) (plus `security.md` if security behavior changed) updated.
- [ ] CSRF (`csrf_token` or `X-CSRF-Token`), default-deny RBAC, input length limits, and canonical HTTP status codes verified.
- [ ] `node .agents/scripts/verify-dod.mjs` passes (`php -l`, `bin/check-i18n.php`, `docker compose config`; plus `docker compose exec -T php vendor/bin/phpunit` in Phase 4+).
- [ ] Checked affected route(s) on `http://localhost:8080` (happy path + `401`/`403`/`404`, JSON-only on `/api/*`), or explicitly noted if Docker was stopped.
