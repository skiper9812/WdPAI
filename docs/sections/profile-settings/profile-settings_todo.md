# profile-settings todo

Section: `profile-settings` (`PROF`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: PROF-02.1 · Branch: `feat/prof-02-password-change` (create branch from `main` before committing, then merge via **Create a merge commit**) · Next step: `PROF-02.2` (`ProfileService::deleteAccount()` & `POST /profile-settings/delete`).

## Steps

### PROF-01 Avatar menu integration & extensible `/profile-settings` shell
- [x] PROF-01.1 Add `Authorization::ACTION_PROFILE_MANAGE` (`profile.manage`, self-only) + `permissions.md` sync, add the localized `/profile-settings` entry link inside `<details id="profile-menu">` in `public/views/partials/navigation.php`, and build the responsive Light/Dark bilingual `GET /profile-settings` shell (`ProfileController::index`, `public/views/profile-settings.html.php`, `public/css/profile-settings.css`, `public/scripts/profile-settings.js`) with modular sections: Account Overview, Security & Password, Preferences / Future Extensions container, and Danger Zone
  - Files: `src/Auth/Authorization.php`, `src/controllers/ProfileController.php`, `src/Container.php`, `public/index.php`, `public/views/partials/navigation.php`, `public/views/profile-settings.html.php`, `public/css/profile-settings.css`, `public/scripts/profile-settings.js`, `lang/pl.php`, `lang/en.php`, `docs/sections/auth-rbac/permissions.md`, `docs/contracts/http-contract.md`
  - Done when: authenticated users reach `/profile-settings` from the avatar dropdown on desktop & mobile, unauthenticated requests redirect `303 /login`, sections render cleanly in PL/EN and Dark/Light modes without FOUC or horizontal overflow, and `php -l` / `node --check` pass
  - Depends on: `INFRA-06.3`, `AUTH-03.1`, `UI-03.1`

### PROF-02 Password change & safe account self-deletion
- [x] PROF-02.1 Implement `ProfileService::changePassword()` and `POST /profile-settings/password` (CSRF, `ACTION_PROFILE_MANAGE`, current-password `password_verify()`, shared `8–128` letter+digit policy, `PASSWORD_ARGON2ID` rehash, `session_version` increment to evict other sessions, `session_regenerate_id(true)` + CSRF rotation, optional Mailpit security alert e-mail, PRG `303 /profile-settings` flash)
  - Files: `src/Service/ProfileService.php`, `src/Repository/UserRepository.php`, `src/Repository/AuditLogRepository.php`, `src/Service/AuthService.php`, `src/controllers/ProfileController.php`, `src/Container.php`, `public/index.php`, `public/views/profile-settings.html.php`, `lang/pl.php`, `lang/en.php`, `database/migrations/0011_auth_audit_logs_profile_events.sql`, `database/dump.sql`
  - Done when: valid password change updates Argon2id hash and `session_version`, rejects wrong current password (`422`) or weak/mismatched new password (`422`) without echoing passwords, keeps current session valid while revoking stale sessions, and passes `security-auditor`
  - Depends on: `PROF-01.1`
- [ ] PROF-02.2 Implement `ProfileService::deleteAccount()` and `POST /profile-settings/delete` (CSRF, `ACTION_PROFILE_MANAGE`, current-password `password_verify()`, explicit confirmation checkbox/modal, transactional last-active-`admin` safeguard, FK-safe user deletion, `AuthService::destroySession()` + `PHPSESSID` expiry, optional `AuditLogRepository` + Mailpit notice, PRG `303 /login` flash)
  - Files: `src/Service/ProfileService.php`, `src/Repository/UserRepository.php`, `src/controllers/ProfileController.php`, `public/index.php`, `public/views/profile-settings.html.php`, `public/scripts/profile-settings.js`, `lang/pl.php`, `lang/en.php`
  - Done when: confirmed resident self-deletion removes the user cleanly without violating FK constraints, invalidates the session immediately (`303 /login`), wrong password/missing confirmation returns `422`, and the last active `admin` cannot self-delete
  - Depends on: `PROF-02.1`

## Open questions
- [ ] **Staff self-deletion policy (`PROF-02.2`):** Confirm whether `porter` and `administration` staff may self-delete their own accounts (with the last-active-`admin` safeguard), or whether self-deletion should be restricted to `student` accounts only (requiring `admin` to remove staff accounts via `ADM-01.1`).
- [ ] **Future settings roadmap (post-MVP / incremental `#preferences` section):** Track candidate additions for the extensible `#preferences` container: persisted `users.preferred_locale`, e-mail/in-app reminder opt-in preferences, "Log out all other devices" (`session_version` bump button), and editable contact/room notes.

## Handoff log
### 2026-12-30 · PROF-02.1
- Done: Added `database/migrations/0011_auth_audit_logs_profile_events.sql` (extending `auth_audit_logs.event_type` with `password_changed` & `account_self_deleted`) + `AuditLogRepository::EVENT_PASSWORD_CHANGED` / `EVENT_ACCOUNT_SELF_DELETED` + clean `database/dump.sql` export; added `UserRepository::findForAuthenticationById()` and `updatePasswordAndBumpSessionVersion()`; extracted shared `AuthService::validateNewPasswordPolicy()`; implemented `ProfileService::changePassword()` (`ACTION_PROFILE_MANAGE`, NUL/UTF-8/`<= 128` bounds before Argon2id, `password_verify()`, `PASSWORD_ARGON2ID`, transactional `session_version` bump + secret-free audit log, `establishSession()` session ID & CSRF rotation, localized Mailpit security notice); wired `ProfileController::changePassword()`, `Container`, `POST /profile-settings/password`, `profile-settings.html.php` server-side `422` error rendering without password echoing, and `PL`/`EN` keys (`642` keys in parity); verified via `verify-dod.mjs --all --migrations` (GREEN), live HTTP/DB/Mailpit test suite, and read-only `security-auditor` (`PASS: 0 required`).
- Next conversation needs to know: Start `PROF-02.2` (`ProfileService::deleteAccount()`, `POST /profile-settings/delete`, transactional last-active-`admin` safeguard, `AuthService::destroySession()`, remove `data-preview-only="1"` from `#profile-delete-form`).
- Fragile / not covered: `#profile-delete-form` retains `data-preview-only="1"` until `PROF-02.2`; `PROF-02.1` relies on `AuthService` password policy tests to be added in `AUTH-06.1`.

### 2026-12-29 · PROF-01.1
- Done: Added `Authorization::ACTION_PROFILE_MANAGE` (`profile.manage`, strict self-only `matchesUser(..., 'userId')`) synced with `docs/sections/auth-rbac/permissions.md`; added `users.email` to `UserRepository::findAuthPrincipalById()` (still omitting `password_hash` and tokens); implemented `ProfileController::index()` + `Container` DI + `GET /profile-settings` in `public/index.php`; added localized `/profile-settings` link in `<details id="profile-menu">` (`public/views/partials/navigation.php` + `.profile-menu-link` in `public/css/main.css`); built responsive Light/Dark bilingual `profile-settings.html.php`, `profile-settings.css`, `profile-settings.js` (with `tokens.css`/`globals.css` mask icons and 64 `profile.*` PL/EN keys) covering Account Overview, Security & Password (`#security`), Preferences placeholder (`#preferences`), and Danger Zone (`#danger-zone`).
- Next conversation needs to know: Start `PROF-02.1` (`ProfileService::changePassword()`, `UserRepository::findForAuthenticationById()`, `POST /profile-settings/password`, remove `data-preview-only="1"` from `#profile-password-form`).
- Fragile / not covered: `#profile-password-form` and `#profile-delete-form` currently carry `data-preview-only="1"` (client-side validation + info notice without backend `POST` endpoints until `PROF-02.1`/`PROF-02.2`); live Docker HTTP/UI rendering should be inspected when containers are running.

### 2026-12-19 · Planning & Generalization Pass
- Done: Created `docs/sections/profile-settings/{AGENTS.md,architecture.md,profile-settings_todo.md}` defining the avatar-dropdown `/profile-settings` workspace (`PROF-01.1`), self-service password change with `session_version` bump (`PROF-02.1`), safe account self-deletion with last-admin safeguard (`PROF-02.2`), and an extensible `#preferences` section for future growth.
- Next conversation needs to know: Complete mandatory `INFRA-06.3` first; then start `PROF-01.1` on branch `feat/prof-01-profile-settings-shell`.
