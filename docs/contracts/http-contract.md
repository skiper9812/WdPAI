# HTTP & REST API Contract — Portal Mieszkańca Domów Studenckich PK

Defines all verified live routes in `public/index.php` and the target Dual HTTP contract (SSR HTML + JSON REST `/api/*`) aligned with ADR-004, Lab 2/6/9/11/12, and WdPAI Criteria 4, 15, 20–24, and 27.

---

## 1. Verified current live routes (`public/index.php`)

Audited directly against `public/index.php`, `src/Routing.php`, `src/Http/ErrorHandler.php`, and `src/controllers/*.php` on 2026-12-30:

| Method | Path | Handler | Current auth | Current response & verified gaps |
| --- | --- | --- | --- | --- |
| `GET` (`HEAD`) | `/` | `DashboardController::index` | Authenticated (`dashboard.view`) | Protected by `Routing::enforceAccess()` (`AuthService::revalidateSession()` via `UserRepository::findAuthPrincipalById()` omitting `password_hash`, `Authorization::can($caller, 'dashboard.view')`, `$caller` injection) + `$this->authorize('dashboard.view')`. Unauthenticated/deleted/blocked -> `303 /login` (`Cache-Control: no-store`, session destroyed + `PHPSESSID` expired if deleted/blocked); active -> refreshes `$_SESSION['user']` from DB and renders `main.html.php` (`200`) with `Cache-Control: no-store, private`. |
| `GET` (`HEAD`) | `/main` | `DashboardController::index` | Authenticated (`dashboard.view`) | Protected alias for `/`; same per-request DB principal revalidation, `Authorization` policy check, `303 /login` on unauth/blocked, and `200` + `Cache-Control: no-store, private` when active. |
| `GET` (`HEAD`) | `/profile-settings` | `ProfileController::index` | Authenticated (`profile.manage`, self-only) | Protected by `Routing::enforceAccess()` (`AuthService::revalidateSession()`) + `$this->authorize(Authorization::ACTION_PROFILE_MANAGE, ['userId' => $caller->userId])`. Unauthenticated/deleted/blocked -> `303 /login`; active -> syncs `$_SESSION['user']`, renders `profile-settings.html.php` (`200`) with `Cache-Control: no-store, private`, read-only account overview, password form, preferences placeholder, and danger-zone shell. |
| `POST` | `/profile-settings/password` | `ProfileController::changePassword` | Authenticated (`profile.manage`, self-only) + CSRF | Enforces `Routing` + `requireFormCsrf()` (`403`), `ACTION_PROFILE_MANAGE`, and `Cache-Control: no-store, private`. `ProfileService::changePassword()` enforces NUL/UTF-8/`<= 128` caps before Argon2id, enforces DB-backed re-authentication rate limiting (`RateLimiter::checkReauthAttempt()`, 5 failures/user or 20/IP per 15 min -> `429 Too Many Requests` + `Retry-After` header before Argon2id), verifies `current_password` via `UserRepository::findForAuthenticationById()` (logging `profile_reauth_failed` to `auth_audit_logs` + redacted `error_log` and returning `422` on mismatch), validates `new_password` + confirmation via shared `AuthService::validateNewPasswordPolicy()` and differs-from-current check (`422` without echoing passwords, rendering with `currentPath => '/profile-settings'` so `POST /locale` never hits `405`), updates `PASSWORD_ARGON2ID` hash + increments `users.session_version` + clears pending reset/magic tokens + records `password_changed` audit log inside a transaction, rotates current session (`session_regenerate_id(true)` + CSRF rotation via `AuthService::establishSession()`), sends localized Mailpit security notice, and redirects `303 /profile-settings` with PRG success flash. |
| `POST` | `/profile-settings/delete` | `ProfileController::deleteAccount` | Authenticated (`profile.manage`, self-only) + CSRF | Enforces `Routing` + `requireFormCsrf()` (`403`), `ACTION_PROFILE_MANAGE`, and `Cache-Control: no-store, private`. `ProfileService::deleteAccount()` enforces NUL/UTF-8/`<= 128` caps before Argon2id, requires `confirm_delete = '1'`, enforces DB-backed re-authentication rate limiting (`RateLimiter::checkReauthAttempt()`, 5 failures/user or 20/IP per 15 min -> `429 Too Many Requests` + `Retry-After` header before Argon2id), verifies `current_password` via `UserRepository::findForAuthenticationById()` (logging `profile_reauth_failed` to `auth_audit_logs` + redacted `error_log` and returning `422` without echoing passwords, rendering with `currentPath => '/profile-settings'`), locks active verified `admin` rows (`FOR UPDATE`) to block deleting the last active `admin` (`409 Conflict`), catches `SQLSTATE 23503` FK violations as `409 Conflict`, deletes `users` row inside a transaction (FK-safe `ON DELETE CASCADE`/`SET NULL`) + records `account_self_deleted` audit log with `NULL` user IDs, destroys the active session (`AuthService::destroySession()`), sends localized Mailpit deletion notice, starts a clean guest flash session preserving UI locale, and redirects `303 /login` with PRG success flash. |
| `GET` (`HEAD`) | `/reservations` | `ReservationController::index` | Authenticated (`room.read`) | Protected SSR reservation workspace (`?dormitory=&category=&room=` validated); loads DB dormitories, rooms, initial room slots/rules, and `mine`/`dorm` bookings. |
| `GET` (`HEAD`) | `/rooms/{id}` | `ReservationController::showRoom` | Authenticated (`room.read`) | Validates room ID via `ReservationService::getRoomDetails()` (`404` if missing/inactive, `400` on int overflow) and redirects `303 /reservations?room={id}`. |
| `GET` (`HEAD`) | `/api/rooms` | `ApiReservationController::listRooms` | Authenticated (`room.read`) | JSON room catalog with computed per-day availability (`?dormitory=&category=&search=&date=&availability=`; invalid enum/date -> `400`). |
| `GET` (`HEAD`) | `/api/rooms/{id}` | `ApiReservationController::showRoom` | Authenticated (`room.read`) | JSON room details, computed `08:00–22:00` slots (`?date=YYYY-MM-DD`), effective `room_booking_rules`, and `Authorization`-gated `reservation_id`. |
| `GET` (`HEAD`) | `/api/reservations` | `ApiReservationController::listReservations` | Authenticated (`reservation.read`) | JSON reservations (`?scope=mine\|dorm&date=&room_id=&status=`); invalid params -> `400`; `student` on `scope=dorm` -> `403`. |
| `POST` | `/api/reservations` | `ApiReservationController::createReservation` | Authenticated (`reservation.create`) + CSRF | Transactional booking (`SELECT ... FOR UPDATE` + `excl_reservations_no_overlap`) enforcing `room_booking_rules` (`201` + `Location`, `403` CSRF/role, `409` `reservation_conflict`/`room_unavailable`, `422` rule/validation). |
| `DELETE` | `/api/reservations/{id}` | `ApiReservationController::cancelReservation` | Owner or Staff (`reservation.cancel`) + CSRF | Transactional cancellation (`204 No Content`, `403` CSRF/RBAC, `404` missing, `409` not cancellable). |
| `GET` (`HEAD`) | `/login` | `SecurityController::login` | Public | Unauthenticated -> renders `login.html.php` (`200`) with DB dormitories (via DI) and `csrfToken`; authenticated -> revalidates principal against DB (`303 /` if active, or destroys session + `303 /login` if blocked/deleted). |
| `POST` | `/login` | `SecurityController::login` | Public + inline CSRF | Route sets `csrf => false` so `SecurityController::login()` renders inline `403` form error with `$oldInput` on CSRF failure. Always sets `Cache-Control: no-store, private`. Missing/malformed fields, NUL/invalid UTF-8 bytes, or oversized inputs (`identifier > 64`, `password > 128`, `D2`) -> `422` inline render before Argon2id (`login_input_rejected` audited); DB-backed rate limit (`RateLimiter`, 5/account or 20/IP per 15 min, `A4`) -> `429 Too Many Requests` + `Retry-After` header (`login_rate_limited` audited); invalid creds (timing-balanced via dummy `PASSWORD_ARGON2ID` verify when account absent, `B1`) -> `401` inline render (`auth.error.invalid_credentials`, `login_failed` audited without passwords, `E5`); blocked account with valid password -> `403` inline render (`error.account_blocked`, `login_blocked` audited); unverified account with valid password -> `403` inline render (`auth.error.email_unverified`, `login_unverified` audited); success -> `PASSWORD_ARGON2ID` verify + transparent `password_needs_rehash()` upgrade + `login_success` audit + `session_regenerate_id(true)` + CSRF rotation + `303 /`. |
| `GET` (`HEAD`) | `/register` | `SecurityController::register` | Public | Unauthenticated -> renders `register.html.php` (`200`) with DB dormitories (via DI), `csrfToken`, and one-time PRG session flash (`AppController::pullFlash('register')`); authenticated -> revalidates principal against DB (`303 /` if active, or destroys session + `303 /register` if blocked/unverified/deleted). |
| `POST` | `/register` | `SecurityController::register` | Public + inline CSRF | Route sets `csrf => false` so `SecurityController::register()` renders inline `403` form error with `$oldInput` (no passwords) on CSRF failure. Always sets `Cache-Control: no-store, private`. Validates required fields, lengths (`D2`), `FILTER_VALIDATE_EMAIL` (`C1`), identifier regex, valid dormitory, password policy (`8–128` chars, letter + digit, `B4`), confirmation, and consent -> `422` inline render on error. Valid payload hashes with `PASSWORD_ARGON2ID`, creates unverified `student` + SHA-256 verification token (24h) and sends Mailpit verification e-mail if unique, and always returns identical generic `303 /register` PRG flash (`C4` anti-enumeration). |
| `GET` (`HEAD`) | `/register/verify` | `SecurityController::verifyEmail` | Public | Always sets `Cache-Control: no-store, private`. Validates 64-hex `token` query param against `email_verification_token_hash` (`email_verified_at IS NULL AND email_verification_expires_at > CURRENT_TIMESTAMP`): valid single-use token -> marks account verified, clears token, stores PRG flash (`setFlash(..., channel: 'login')`), redirects `303 /login`; invalid/used/expired -> `400` rendering `login.html.php` with localized error flash. |
| `GET` (`HEAD`) | `/forgot-password` | `SecurityController::forgotPassword` | Public | Renders status-card form (`forgot-password.html.php`, `200`) with `csrfToken` and one-time PRG flash (`pullFlash('forgot_password')`); authenticated -> revalidates principal (`303 /`). |
| `POST` | `/forgot-password` | `SecurityController::forgotPassword` | Public + inline CSRF | Validates CSRF (`403` inline) and e-mail (`422` inline, `C1`/`D2`). For active verified accounts, stores SHA-256 reset token (60 min) and sends Mailpit reset link; always returns generic `303 /forgot-password` PRG flash (`B1`). |
| `GET` (`HEAD`) | `/reset-password` | `SecurityController::resetPassword` | Public | Read-only check (`A2`) of 64-hex `token` query param: valid token -> renders password change status-card form (`200`); invalid/expired -> `400` status card with link to `/forgot-password`. |
| `POST` | `/reset-password` | `SecurityController::resetPassword` | Public + inline CSRF | Validates CSRF (`403`), password policy (`8–128`, letter+digit, match -> `422`), and atomically consumes `password_reset_token_hash` (`400` if invalid/expired), hashes with `PASSWORD_ARGON2ID`, clears reset & magic tokens, redirects `303 /login` with success flash. |
| `POST` | `/login/magic-link` | `SecurityController::requestMagicLogin` | Public + CSRF | Enforces route CSRF (`403`), looks up active verified account by `(dormitory_id, identifier)`, stores SHA-256 magic token (15 min) and sends Mailpit link if found; always returns generic `303 /login` PRG flash (`B1`). |
| `GET` (`HEAD`) | `/login/magic` | `SecurityController::magicLogin` | Public | Read-only check (`A2`) of 64-hex `token` query param: valid token -> renders confirmation status-card form (`200`, never logs in on `GET`); invalid/expired -> `400` status card. |
| `POST` | `/login/magic` | `SecurityController::magicLogin` | Public + inline CSRF | Validates CSRF (`403`), atomically consumes `magic_login_token_hash` (`400` if invalid/expired), calls `AuthService::establishSession()` (`session_regenerate_id(true)` + CSRF rotation, `B3`), redirects `303 /`. |
| `POST` | `/logout` | `SecurityController::logout` | Authenticated (`auth.logout`) + CSRF | `Routing::enforceAccess()` revalidates active principal (`303 /login` if unauth/blocked), enforces default-on route CSRF (`403 csrf_invalid`), and checks `Authorization::ACTION_AUTH_LOGOUT`; controller repeats `$this->authorize()` + `$this->requireFormCsrf()`, unconditionally calls `AuthService::destroySession()` (clears `$_SESSION`, expires `PHPSESSID` cookie, calls `session_destroy()`), records best-effort `logout` audit event in `auth_audit_logs`, sends `Cache-Control: no-store, private`, redirects `303 /login`. `GET`/`HEAD /logout` -> `405` (`Allow: POST`). |
| `POST` | `/locale` | `LocaleController::switch` | Public + CSRF | `Routing::enforceAccess()` enforces default-on route CSRF (`403 csrf_invalid`); controller repeats `$this->requireFormCsrf()`, validates allowlisted `locale` (`pl`/`en`, `400`), updates `$_SESSION['locale']`, sends `Cache-Control: no-store, private`, and redirects `303` to sanitized internal/same-origin path (fallback `/`). `GET /locale` -> `405` (`Allow: POST`). |
| `GET` (`HEAD`) | `/admin/users` | `AdminController::users` | `administration`, `admin` (`admin.users.list`) | SSR admin user management page (`Cache-Control: no-store, private`) loading initial scoped dataset, dormitories, filters (`?q=&dormitory=&role=&status=&page=&per_page=`), and `<meta name="csrf-token">`. `administration` is scoped to own-dorm `student` accounts only; `admin` sees DS-1..DS-4 and all roles. `student`/`porter` -> `403`. |
| `GET` (`HEAD`) | `/api/admin/users` | `ApiAdminController::listUsers` | `administration`, `admin` (`admin.users.list`) | JSON `{ data, meta }` (`meta` includes `total`, `page`, `per_page`, `total_pages`, `summary`). Strictly omits `password_hash`, token hashes, and `session_version` (and `blocked_by` for `administration`). Cross-dorm or non-student filter by `administration` -> `403`. |
| `PATCH` | `/api/admin/users/{id}/block` | `ApiAdminController::blockUser` | `administration` (own-dorm `student`), `admin` (non-self) + CSRF | JSON body `{ "is_blocked": bool, "reason"?: string|null }`. Transactional update incrementing `session_version`, `404` if missing, `last_admin` guard (`409`), `403` on self/unauthorized/cross-dorm/staff target, `422` on invalid/oversized reason (`<= 255`), secret-free `AuditLogRepository` logging (`admin_user_blocked` / `admin_user_unblocked`). |
| `PATCH` | `/api/admin/users/{id}/role` | `ApiAdminController::changeRole` | `admin` (non-self) + CSRF | JSON body `{ "role": "student"|"porter"|"administration"|"admin" }`. Transactional role update incrementing `session_version`, `404` if missing, `last_admin` guard (`409`), `403` on non-admin/self, `422` on invalid role, `AuditLogRepository` logging (`admin_user_role_changed`). |
| `DELETE` | `/api/admin/users/{id}` | `ApiAdminController::deleteUser` | `admin` (non-self) + CSRF | Permanent transactional account deletion (`204 No Content`), `last_admin` / FK `23503` guard (`409`), `403` on non-admin/self, `404` if missing, `AuditLogRepository` logging (`admin_user_deleted` with `NULL` `user_id`). |
| `GET` (`HEAD`) | `/admin/rooms` | `AdminRoomController::index` | `administration`, `admin` (`room.manage`) | SSR common-room, photo & booking-rule management page (`Cache-Control: no-store, private`) with `?q=&dormitory=&category=&availability=&page=&edit_rule=`. `administration` is strictly scoped to own-dorm rooms & own-dorm rules (plus read-only campus defaults); cross-dorm filter or foreign `edit_rule` -> `403`. |
| `POST` | `/admin/rooms/{id}/availability` | `AdminRoomController::updateAvailability` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | Toggles `common_rooms.availability_status` (`available` / `maintenance`) inside a transaction (`SELECT ... FOR UPDATE`), redirecting `303 /admin/rooms?...#room-{id}` (`403` CSRF/cross-dorm, `404` missing/inactive room, `422` invalid status). Reflected immediately in `/reservations`. |
| `POST` | `/admin/rooms/{id}/metadata` | `AdminRoomController::updateMetadata` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | Updates `name` (`2–120`), `location` (`0–120`), `description` (`0–1000`), `capacity` (`1–500`), and `slot_minutes` (`30|60|90|120|180|240`) inside a transaction (`303 /admin/rooms?...#room-{id}` on success; `403` CSRF/cross-dorm, `404` missing/inactive room, `422` inline field errors with preserved input). |
| `POST` | `/admin/rooms/{id}/photo` | `AdminRoomController::uploadPhoto` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | `multipart/form-data` room photo upload/replacement (`photo`, `JPEG/PNG/WebP`, `<= 5 MiB`, `<= 4096×4096 px`). Enforces `ACTION_ROOM_MANAGE` before `UploadService::storeImage(..., 'rooms')` (`403` CSRF/cross-dorm, `404` missing/inactive room), atomically updates `common_rooms.photo_path`, rolls back/deletes new file on DB failure, and deletes replaced `/uploads/rooms/*` file after commit (never `/img/*`). Invalid/spoofed/oversized files return localized `422`. |
| `POST` | `/admin/rooms/{id}/status` | `AdminRoomController::updateActiveStatus` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | Soft-deactivates or reactivates `common_rooms.is_active` (`is_active=0\|1`, optional `confirm_cancel_bookings=1`) inside a `SELECT ... FOR UPDATE` transaction. If deactivating a room with upcoming `confirmed` bookings without confirmation -> `409 Conflict` (`room_has_upcoming_reservations`); with confirmation -> atomically cancels upcoming bookings (`cancelled_by = caller.userId`), notifies affected residents via `MailService`, and redirects `303 /admin/rooms?...#room-{id}`. Inactive rooms disappear from `/reservations` and return `404` on `/rooms/{id}` and `POST /api/reservations`. |
| `POST` | `/admin/rooms/rules` | `AdminRoomController::saveRule` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | Creates or updates (`rule_id`) a `room_booking_rules` row (`target_type=category|room`, all 6 rule keys including `restrict_to_resident_dormitory`, value validation, `is_active`). Campus-wide (`dormitory_id=all`) requires `admin` (`403` for `administration`). Duplicate target+key returns `409`; invalid payload returns `422`; success -> `303 /admin/rooms?...#booking-rules`. Immediately enforced by `ReservationService`. |
| `POST` | `/admin/rooms/rules/{id}/toggle` | `AdminRoomController::toggleRule` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | Flips or sets `room_booking_rules.is_active` (`desired_active=1|0`) inside a transaction (`303 /admin/rooms?...#booking-rules`, `403` on campus-wide/foreign-dorm rule for `administration`, `404` missing). |
| `POST` | `/admin/rooms/rules/{id}/delete` | `AdminRoomController::deleteRule` | `administration` (own dorm), `admin` (`room.manage`) + CSRF | Deletes a `room_booking_rules` row inside a transaction (`303 /admin/rooms?...#booking-rules`, `403` on campus-wide/foreign-dorm rule for `administration`, `404` missing). |
| `*` | *(unmatched path)* | `ErrorHandler` / `DefaultController::notFound` | Public | `404 Not Found` (localized HTML `not-found.html.php` on SSR; localized JSON `{ "error": { "code": "not_found", ... } }` on `/api/*`). |
| `*` | *(wrong HTTP method on known path)* | `ErrorHandler` | Public | `405 Method Not Allowed` with `Allow` header (localized HTML fallback on SSR; localized JSON `{ "error": { "code": "method_not_allowed", ... } }` on `/api/*`). |
| `*` | *(malformed URI / `//...`)* | `ErrorHandler` | Public | `400 Bad Request` (`invalid_uri`, localized HTML on SSR or localized JSON on `/api/*`). |

---

## 2. Target SSR HTML contract

Applies to all browser-rendered HTML pages (`GET` views and traditional `<form method="post">` endpoints):

1. **Post/Redirect/Get (PRG):** Every state-changing HTML form submission (`POST`) returns `303 See Other` on success (and optionally with session flash messages + preserved non-secret old input on validation failure) to prevent duplicate form resubmission on browser reload. Never echo raw passwords back into inputs or logs.
2. **CSRF protection:** Every state-changing HTML `<form>` includes `<input type="hidden" name="csrf_token" value="...">`. Invalid or missing tokens return `403 Forbidden` with a localized error message (never `die()`).
3. **Cache safety on authenticated pages:** Authenticated responses send `Cache-Control: no-store, private` so browser Back after logout does not display stale resident/admin screens (Criterion 24).
4. **Controlled error responses:**
   - Unauthenticated request to a protected SSR page -> `303 See Other` to `/login` (with safe relative return path allowlisted if needed).
   - Authenticated user with insufficient role or failing ownership check -> `403 Forbidden` rendering a styled localized error page.
   - Invalid path/query parameter format (e.g., non-numeric ID or unsupported enum value) -> `400 Bad Request` or `404 Not Found` (Criterion 4).
   - Path exists for a different HTTP method -> `405 Method Not Allowed` with `Allow` header.
   - Unhandled server error in production (`APP_ENV=production`) -> `500 Internal Server Error` generic localized page with zero stack traces, SQL errors, or file paths (Security Bingo `E4`).
5. **Routing coverage (Criterion 4):** Router supports `GET`, `POST`, `PATCH`, `DELETE`, static routes, regex-constrained route patterns, typed `{id}` path parameters, and documented query parameters (e.g., `/rooms?dormitory=DS-4&category=laundry`).

---

## 3. Target REST `/api/*` JSON contract

Applies to all asynchronous endpoints consumed via vanilla ES6+ Fetch API (reservations and admin panel, Criterion 15 & Lab 11):

### Headers & content negotiation
- **Responses:** Always `Content-Type: application/json; charset=utf-8` (except `204 No Content`, which has an empty body) and `Cache-Control: no-store`. Never render PHP HTML views or PHP warnings on `/api/*`.
- **Requests:** State-changing requests (`POST`, `PATCH`, `DELETE`) MUST include:
  - Session cookie (`credentials: 'same-origin'`, default for same-origin `fetch()`).
  - `X-CSRF-Token: <session csrf_token>` header (read from `<meta name="csrf-token" content="...">` rendered in `layout.html.php`).
  - `Content-Type: application/json` for JSON bodies (invalid JSON returns `400`).

### Standard response envelopes

**Success (single resource or list):**
```json
{
  "data": { "id": 42, "status": "confirmed" }
}
```
```json
{
  "data": [
    { "id": 1, "name": "Pralnia A", "dormitory_code": "DS-4" }
  ],
  "meta": {
    "total": 1
  }
}
```

**Success with no body (`DELETE`):** HTTP `204 No Content` (empty body).

**Error (localized via `Translator`):**
```json
{
  "error": {
    "code": "reservation_conflict",
    "message": "Wybrany termin jest już zajęty.",
    "fields": {
      "starts_at": "Termin nakłada się na istniejącą rezerwację."
    }
  }
}
```
*(The `fields` object is included only for `422 Unprocessable Entity` validation errors.)*

### Canonical HTTP status codes

| Status | Error `code` examples | When used |
| --- | --- | --- |
| `200 OK` | — | Successful `GET` or `PATCH` returning updated resource |
| `201 Created` | — | Successful `POST` creating a new resource (with `Location` header when applicable) |
| `204 No Content` | — | Successful `DELETE` or state mutation without payload |
| `400 Bad Request` | `invalid_json`, `invalid_parameter` | Malformed JSON body or invalid path/query syntax |
| `401 Unauthorized` | `unauthenticated` | Missing/expired session on protected `/api/*` route |
| `403 Forbidden` | `forbidden`, `csrf_invalid`, `account_blocked` | Missing/invalid `X-CSRF-Token`, blocked account, wrong role, or non-owned resource |
| `404 Not Found` | `not_found` | Target resource or API route does not exist |
| `405 Method Not Allowed` | `method_not_allowed` | Valid route called with unsupported HTTP method |
| `409 Conflict` | `reservation_conflict`, `duplicate_entry` | Overlapping booking time slot or uniqueness violation |
| `413 Payload Too Large` | `payload_too_large` | JSON body exceeds maximum allowed size (default `64 KiB` in `AppController::readJsonBody()`) |
| `422 Unprocessable Entity` | `validation_failed`, `upload_unsupported_type`, `upload_too_large` | Well-formed payload failing domain validation (field lengths, date order, slot limits, or photo upload rules) |
| `429 Too Many Requests` | `rate_limited` | Login/action rate limit exceeded (with `Retry-After` header) |
| `500 Internal Server Error` | `internal_error` | Unexpected server failure (no internal details leaked) |

---

## 4. Planned MVP route catalog (target state)

Routes below are **planned** unless marked `(Exists)` in Section 1. Exact payload fields are refined in each section's `architecture.md` before implementation.

### Authentication, locale & shell (SSR)
| Method | Path | Access | Notes |
| --- | --- | --- | --- |
| `GET` | `/login` | Public | Login form (redirects `303 /` if already authenticated) |
| `POST` | `/login` | Public + CSRF | Authenticate via `(dormitory_id, identifier, password)`, rate-limited, audited |
| `GET` | `/register` *(Exists)* | Public | Resident registration form |
| `POST` | `/register` *(Exists)* | Public + CSRF | Create unverified `student` account, Argon2id hash, send verification mail via Mailpit |
| `GET` | `/register/verify` *(Exists)* | Public | Verify single-use SHA-256 e-mail token and activate `student` account |
| `POST` | `/logout` *(Exists)* | Authenticated + CSRF | Destroy session, expire cookie, `303 /login` |
| `POST` | `/locale` *(Exists)* | Public + CSRF | Switch UI language (`pl` / `en`) in session, redirect back (`303`) |
| `GET` | `/` | Authenticated | Resident/staff dashboard (`main.html.php` backed by live DB via `DashboardService` in `SCH-05`) |
| `GET` | `/profile-settings` *(Exists)* | Authenticated (`profile.manage`, self-only) | Extensible profile & account settings page linked from avatar `#profile-menu` (`PROF-01.1`) |
| `POST` | `/profile-settings/password` *(Exists)* | Authenticated (`profile.manage`, self-only) + CSRF | Verify current password, update Argon2id hash, bump `session_version`, rotate session/CSRF -> `303 /profile-settings` (`PROF-02.1`) |
| `POST` | `/profile-settings/delete` *(Exists)* | Authenticated (`profile.manage`, self-only) + CSRF | Verify current password + confirmation, guard last active `admin` (`409`), delete user, destroy session -> `303 /login` (`PROF-02.2`) |

### Reservations & common rooms (SSR + Fetch API)
| Method | Path | Access | Notes |
| --- | --- | --- | --- |
| `GET` | `/reservations` *(Exists)* | Authenticated | SSR page shell for common-room catalog & booking UI (`reservations.js`) |
| `GET` | `/rooms/{id}` *(Exists)* | Authenticated | Validates room ID (`404` if missing) and redirects `303 /reservations?room={id}` |
| `GET` | `/api/rooms` *(Exists)* | Authenticated | JSON list; query params `?dormitory=<code\|id>&category=<slug>&search=<q>&date=YYYY-MM-DD&availability=available\|full\|maintenance` |
| `GET` | `/api/rooms/{id}` *(Exists)* | Authenticated | JSON room details, computed day slots (`?date=YYYY-MM-DD`), and effective booking rules |
| `GET` | `/api/reservations` *(Exists)* | Authenticated | JSON list; query params `?scope=mine\|dorm&date=YYYY-MM-DD&room_id=<id>&status=confirmed\|cancelled\|expired\|completed` |
| `POST` | `/api/reservations` *(Exists)* | Authenticated + CSRF | Create booking inside DB transaction (`201` / `403` / `409` / `422`) |
| `DELETE` | `/api/reservations/{id}` *(Exists)* | Owner or Staff (`porter`/`administration`/`admin`) + CSRF | Cancel booking (`204` / `403` / `404` / `409`) |

### Schedules, duties, directory, announcements & maintenance reports (SSR)
| Method | Path | Access | Notes |
| --- | --- | --- | --- |
| `GET` | `/dormitories` | Authenticated | OSPK dormitory directory (`?campus=Czyzyny` query filter) |
| `GET` | `/announcements` | Authenticated | Dormitory & campus announcements (`?dormitory=...&category=...`) |
| `POST` | `/announcements` | `administration`, `admin` + CSRF | Publish announcement (`303`) |
| `POST` | `/duties/{id}/complete` | Assigned `student` or `administration`/`admin` + CSRF | Confirm cleaning duty completion (`303`) |
| `GET` | `/reports` | Authenticated | Own maintenance reports (`student`) or dormitory/all reports (staff) |
| `POST` | `/reports` | Authenticated + CSRF (`multipart/form-data`) | Submit maintenance fault report with optional photo upload (`UploadService`) |
| `POST` | `/reports/{id}/status` | `porter`, `administration`, `admin` + CSRF | Update fault report status (`303`) |

### Notifications & staff communication (SSR)
| Method | Path | Access | Notes |
| --- | --- | --- | --- |
| `GET` | `/notifications` | Authenticated | Resident/staff notification inbox |
| `POST` | `/notifications/{id}/read` | Owner + CSRF | Mark notification as read (`303`) |
| `GET` | `/staff/messages` | `porter`, `administration`, `admin` | Staff-to-staff shift communication log |
| `POST` | `/staff/messages` | `porter`, `administration`, `admin` + CSRF | Send operational message to staff (`303`) |

### Administration panel (SSR + Fetch API — Lab 11 aligned)
| Method | Path | Access | Notes |
| --- | --- | --- | --- |
| `GET` | `/admin/users` *(Exists)* | `administration`, `admin` | SSR page shell for async user management (`admin-users.js`) |
| `GET` | `/api/admin/users` *(Exists)* | `administration`, `admin` | JSON user list (scoped to own-dorm `student` accounts for `administration`, global for `admin`; `?dormitory=...&role=...&status=...&q=...&page=...&per_page=...`) |
| `PATCH` | `/api/admin/users/{id}/block` *(Exists)* | `administration` (students in own dorm), `admin` (non-self) + CSRF | Toggle `is_blocked` (`{ "is_blocked": true, "reason": "..." }`) -> `200` |
| `PATCH` | `/api/admin/users/{id}/role` *(Exists)* | `admin` (non-self) + CSRF | Change user role (`{ "role": "..." }`) -> `200` |
| `DELETE` | `/api/admin/users/{id}` *(Exists)* | `admin` (non-self) + CSRF | Delete account -> `204` (`403` on self-delete or insufficient role) |
| `GET` | `/admin/rooms` *(Exists)* | `administration`, `admin` | Common-room availability, metadata, rules, photo & deactivation management page (`ADM-02.1`–`ADM-02.3`) |
| `POST` | `/admin/rooms/{id}/availability` *(Exists)* | `administration` (own dorm), `admin` + CSRF | Toggle `common_rooms.availability_status` (`available` / `maintenance`) -> `303` (`ADM-02.1`) |
| `POST` | `/admin/rooms/{id}/metadata` *(Exists)* | `administration` (own dorm), `admin` + CSRF | Update room `name`, `location`, `description`, `capacity`, `slot_minutes` -> `303` / `422` (`ADM-02.1`) |
| `POST` | `/admin/rooms/{id}/photo` *(Exists)* | `administration` (own dorm), `admin` + CSRF (`multipart/form-data`) | Upload/replace room photo via `UploadService('rooms')` -> `303` / `422` (`ADM-02.2`) |
| `POST` | `/admin/rooms/rules` *(Exists)* | `administration` (own dorm), `admin` + CSRF | Create or edit `room_booking_rules` row -> `303` / `409` / `422` (`ADM-02.1`) |
| `POST` | `/admin/rooms/rules/{id}/toggle` *(Exists)* | `administration` (own dorm), `admin` + CSRF | Toggle `room_booking_rules.is_active` -> `303` (`ADM-02.1`) |
| `POST` | `/admin/rooms/rules/{id}/delete` *(Exists)* | `administration` (own dorm), `admin` + CSRF | Delete `room_booking_rules` row -> `303` (`ADM-02.1`) |
| `POST` | `/admin/rooms/{id}/status` *(Exists)* | `administration` (own dorm), `admin` + CSRF | Soft-deactivate / reactivate `common_rooms.is_active` with transactional upcoming-booking handling (`ADM-02.3`) |
