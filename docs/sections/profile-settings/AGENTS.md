# AGENTS.md — `profile-settings` (`PROF`)

Local rules for the authenticated user profile & account settings section (`/profile-settings`, accessible from the avatar `#profile-menu` dropdown). Inherits all rules from root [`AGENTS.md`](../../../AGENTS.md), [`docs/contracts/http-contract.md`](../../contracts/http-contract.md), and [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md).

## Scope

- **Task ID prefix:** `PROF`
- **WdPAI criteria covered:** `#9` Semantic HTML partials, `#17`/`#18`/`#19` Responsive Dark/Light WCAG 2.1 AA UI, `#20`/`#21`/`#22`/`#23`/`#24` Session hardening, self-only RBAC, password policy validation, CSRF, `no-store` cache headers, `#26` Referential integrity on account deletion, `#30` Bilingual PL/EN UI, plus Security Bingo `B3`/`B4`/`C2`/`C5`/`D2`/`E2`/`E5`.
- **Out of scope:** Admin moderation of *other* users' accounts (owned by `admin-panel` / `ADM`), unauthenticated forgot/reset password flow (owned by `auth-rbac` / `AUTH`), and external SSO account linking.

## Read before starting

- [`docs/contracts/http-contract.md`](../../contracts/http-contract.md)
- [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md) and [`docs/sections/auth-rbac/security.md`](../auth-rbac/security.md)
- [`docs/sections/ui-shell/AGENTS.md`](../ui-shell/AGENTS.md)
- Section docs: [`architecture.md`](./architecture.md) and [`profile-settings_todo.md`](./profile-settings_todo.md)

## Owned paths

- **Service:** `src/Service/ProfileService.php` *(exists: `PROF-02.1` `changePassword()`, `PROF-02.2` `deleteAccount()`, `PROF-02.3` re-auth rate limiting + `SQLSTATE 23503` -> `409`; collaborates with `AuthService`, `UserRepository`, `RateLimiter`, `MailService`, and `AuditLogRepository`)*
- **Controller:** `src/controllers/ProfileController.php` *(exists: `PROF-01.1` `GET /profile-settings`, `PROF-02.1` `POST /profile-settings/password`, `PROF-02.2` `POST /profile-settings/delete`, `PROF-02.3` `429` + `Retry-After` & `currentPath => '/profile-settings'`)*
- **Views, CSS & JS:** `public/views/profile-settings.html.php` *(exists, `PROF-01.1`–`PROF-02.2`)*, `public/css/profile-settings.css` *(exists, `PROF-01.1`)*, `public/scripts/profile-settings.js` *(exists, `PROF-01.1`–`PROF-02.2`; navigation entry link in `public/views/partials/navigation.php`)*

## Section rules

1. **Mandatory shared prerequisites:** Require `INFRA-06.3` (`AppController::setFlash()`/`pullFlash()`, `syncAuthenticatedUser()`, `public/scripts/api-client.js`) and `AUTH-02.1`/`AUTH-03.1` (`PASSWORD_ARGON2ID`, `session_version`, `Authorization`).
2. **Strictly self-only access:** Every `/profile-settings*` route MUST operate exclusively on `$caller->userId` (never accept a client-supplied `user_id` parameter). Always emit `Cache-Control: no-store, private`.
3. **Re-authentication on sensitive mutations:** Both password changes (`POST /profile-settings/password`) and account self-deletion (`POST /profile-settings/delete`) MUST verify the caller's current password via `UserRepository::findForAuthenticationById($caller->userId)` + `password_verify()`, enforce CSRF (`403`), and never echo submitted passwords back into HTML or logs.
4. **Session invalidation & rotation:**
   - On successful password change: hash with `PASSWORD_ARGON2ID`, increment `users.session_version` (evicting all other sessions), update `$_SESSION['user']['session_version']`, call `session_regenerate_id(true)`, and rotate the CSRF token (`B3`).
   - On successful self-deletion: guard against deleting the last active `admin` account, run inside a PDO transaction, destroy the session + expire `PHPSESSID` cookie (`AuthService::destroySession()`), and redirect `303 /login`.
5. **Extensible section layout:** Structure `profile-settings.html.php` into clean semantic sections/cards (Account Overview, Security & Password, Preferences / Future Extensions, Danger Zone) so future settings (notification preferences, persisted `preferred_locale`, active sessions, contact details) can be added without refactoring the shell.
6. **Zero inline JS / strict XSS & WCAG:** Load password-visibility toggles and delete-confirmation modal logic from external `defer` `public/scripts/profile-settings.js` with `textContent` only and full keyboard/screen-reader accessibility.
