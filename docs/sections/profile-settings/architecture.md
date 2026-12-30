# Profile & Account Settings Architecture (`PROF`)

## Overview

Provides an authenticated self-service settings workspace at `/profile-settings`, linked directly from the avatar-triggered `#profile-menu` dropdown in [`navigation.php`](../../../public/views/partials/navigation.php). Ships with account overview, password modification, and safe account self-deletion, structured cleanly with extension slots for future user preferences.

---

## 1. Navigation Entry Point & Page Structure (`PROF-01.1`)

- **Entry point:** Add a localized link (`profile.nav_link`: *"Ustawienia konta"* / *"Account settings"*) inside `<details id="profile-menu">` in `public/views/partials/navigation.php` (above the locale switcher and `POST /logout` button, available on both desktop and mobile profile menus).
- **Extensible sectioned UI (`public/views/profile-settings.html.php` + `public/css/profile-settings.css`):**
  1. **Account Overview Card:** Read-only verified identity details (`full_name`, `role`, `dormitory_label`, `room_label`, `identifier`, `email`, verification badge).
  2. **Security & Password Section (`#security`):** Current password, new password (matching `AuthService` `8–128` letter+digit policy), confirm new password, with `defer` `profile-settings.js` show/hide toggles.
  3. **Preferences / Extensibility Section (`#preferences`):** Clean modular section container reserved for future self-service controls (e.g., persisted `users.preferred_locale`, e-mail/in-app notification toggles, active-session sign-out, segment/contact preferences) without changing the layout or URL structure.
  4. **Danger Zone Section (`#danger-zone`):** Explicit account self-deletion panel with clear explanation of consequences (permanent removal of room reservations and associated account data via `ON DELETE CASCADE`, immediate session termination), current password verification, and confirmation checkbox.

---

## 2. Backend Layering & Security Flows

### Authorization & Route Contract
- `Authorization::ACTION_PROFILE_MANAGE = 'profile.manage'` *(Exists, `PROF-01.1`)*: `allow-if-owner` for all 4 active roles strictly scoped to `['userId' => $caller->userId]` in `src/Auth/Authorization.php` and synced in `docs/sections/auth-rbac/permissions.md`.
- Routes (`Routing::ACCESS_AUTHENTICATED`, default-on CSRF for `POST`):
  - `GET /profile-settings` -> `ProfileController::index` *(Exists, `PROF-01.1`)*
  - `POST /profile-settings/password` -> `ProfileController::changePassword` *(Exists, `PROF-02.1`)*
  - `POST /profile-settings/delete` -> `ProfileController::deleteAccount` *(Exists, `PROF-02.2`)*

### Password Modification (`PROF-02.1`)
1. `ProfileController::changePassword()` verifies CSRF (`403`), enforces `ACTION_PROFILE_MANAGE`, and reads `current_password`, `new_password`, `new_password_confirm` (capped for `D2`, never preserved in `$oldInput` or logs).
2. `ProfileService::changePassword(Caller $caller, ...)` enforces DB-backed re-authentication rate limiting via `RateLimiter::checkReauthAttempt()` (`429` + `Retry-After` after 5/user or 20/IP failures in 15 min, skipping Argon2id) and loads the auth record via `UserRepository::findForAuthenticationById($caller->userId)` (separate from `findAuthPrincipalById()` so `password_hash` stays isolated per Security Bingo `C5`):
   - Verifies `current_password` (records `profile_reauth_failed` in `AuditLogRepository` + redacted `error_log`, returning `422` field error on mismatch).
   - Validates `new_password` using the shared `AuthService` password policy (`8–128` chars, letter + digit, confirmation match, must differ from current password -> `422`).
   - Hashes with `PASSWORD_ARGON2ID`, updates `password_hash` and increments `session_version` inside a transaction (`updated_at` maintained by `trg_users_set_updated_at`), clearing any pending reset/magic tokens.
   - Regenerates current session (`session_regenerate_id(true)`), updates `$_SESSION['user']['session_version']`, rotates `$_SESSION['csrf_token']`, optionally sends a localized security alert e-mail via `MailService` and records `password_changed` via `AuditLogRepository`.
   - Sets PRG success flash (`AppController::setFlash()`) and redirects `303 /profile-settings`.

### Account Self-Deletion (`PROF-02.2`)
1. `ProfileController::deleteAccount()` verifies CSRF (`403`), enforces `ACTION_PROFILE_MANAGE`, and requires `current_password` + explicit confirmation flag (`confirm_delete = '1'`).
2. `ProfileService::deleteAccount(Caller $caller, string $currentPassword, bool $confirmed, ...)`:
   - Enforces NUL/UTF-8/`<= 128` caps before Argon2id (`422`), checks confirmation checkbox (`422`), enforces DB-backed re-authentication rate limiting via `RateLimiter::checkReauthAttempt()` (`429` + `Retry-After` before Argon2id), and verifies `current_password` via `password_verify()` (recording `profile_reauth_failed` and returning `422` on mismatch, never echoing submitted password).
   - **Last-admin & FK safeguards:** Inside a transaction (`FOR UPDATE` on `users WHERE role = 'admin' AND is_blocked = FALSE AND email_verified_at IS NOT NULL ORDER BY id ASC`), refuses self-deletion (`409 Conflict`) if the caller is the **only active `admin`** in the system, and catches `SQLSTATE 23503` FK violations cleanly as `409 Conflict`. All other accounts (`student`, `porter`, `administration`, and non-last `admin`) may self-delete.
   - Deletes the `users` row inside the transaction (PostgreSQL FKs cleanly cascade `reservations`/`notifications` and `SET NULL` on `auth_audit_logs`/`users.blocked_by`/`reservations.cancelled_by` per `schema.md`).
   - Records `account_self_deleted` in `AuditLogRepository` (with `NULL` `user_id`/`actor_user_id` and non-secret metadata) inside the transaction.
   - Calls `AuthService::destroySession()` (clears `$_SESSION`, expires `PHPSESSID`) and sends a best-effort farewell confirmation e-mail via `MailService`.
   - `ProfileController::deleteAccount()` starts a clean unauthenticated flash session (`session_start()` + `session_regenerate_id(true)`, preserving UI `locale` and issuing a fresh guest `csrf_token`) to carry the one-time PRG flash on `channel: 'login'` and redirects `303 /login`.

---

## 3. Shared Dependencies

- **Mandatory:** `INFRA-06.3` (`AppController` flash/session helpers, `public/scripts/api-client.js`), `AUTH-02.1`/`AUTH-03.1` (`AuthService`, `Authorization`, `session_version`), `INFRA-06.1` (`MailService`).
- **Optional hooks:** `AUTH-05.1` (`AuditLogRepository`) for security audit events; `UI-05.1` (WCAG contrast/focus pass).
