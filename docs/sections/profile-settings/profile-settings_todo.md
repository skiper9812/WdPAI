# profile-settings todo

Section: `profile-settings` (`PROF`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: none · Branch: `feat/prof-01-profile-settings-shell` (create branch from `main` before starting; complete mandatory `INFRA-06.3` first) · Next step: `PROF-01.1` (avatar dropdown link, extensible `/profile-settings` SSR page & `ACTION_PROFILE_MANAGE`).

## Steps

### PROF-01 Avatar menu integration & extensible `/profile-settings` shell
- [ ] PROF-01.1 Add `Authorization::ACTION_PROFILE_MANAGE` (`profile.manage`, self-only) + `permissions.md` sync, add the localized `/profile-settings` entry link inside `<details id="profile-menu">` in `public/views/partials/navigation.php`, and build the responsive Light/Dark bilingual `GET /profile-settings` shell (`ProfileController::index`, `public/views/profile-settings.html.php`, `public/css/profile-settings.css`, `public/scripts/profile-settings.js`) with modular sections: Account Overview, Security & Password, Preferences / Future Extensions container, and Danger Zone
  - Files: `src/Auth/Authorization.php`, `src/controllers/ProfileController.php`, `src/Container.php`, `public/index.php`, `public/views/partials/navigation.php`, `public/views/profile-settings.html.php`, `public/css/profile-settings.css`, `public/scripts/profile-settings.js`, `lang/pl.php`, `lang/en.php`, `docs/sections/auth-rbac/permissions.md`, `docs/contracts/http-contract.md`
  - Done when: authenticated users reach `/profile-settings` from the avatar dropdown on desktop & mobile, unauthenticated requests redirect `303 /login`, sections render cleanly in PL/EN and Dark/Light modes without FOUC or horizontal overflow, and `php -l` / `node --check` pass
  - Depends on: `INFRA-06.3`, `AUTH-03.1`, `UI-03.1`

### PROF-02 Password change & safe account self-deletion
- [ ] PROF-02.1 Implement `ProfileService::changePassword()` and `POST /profile-settings/password` (CSRF, `ACTION_PROFILE_MANAGE`, current-password `password_verify()`, shared `8–128` letter+digit policy, `PASSWORD_ARGON2ID` rehash, `session_version` increment to evict other sessions, `session_regenerate_id(true)` + CSRF rotation, optional Mailpit security alert e-mail, PRG `303 /profile-settings` flash)
  - Files: `src/Service/ProfileService.php`, `src/Repository/UserRepository.php`, `src/controllers/ProfileController.php`, `src/Container.php`, `public/index.php`, `public/views/profile-settings.html.php`, `lang/pl.php`, `lang/en.php`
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
### 2026-12-19 · Planning & Generalization Pass
- Done: Created `docs/sections/profile-settings/{AGENTS.md,architecture.md,profile-settings_todo.md}` defining the avatar-dropdown `/profile-settings` workspace (`PROF-01.1`), self-service password change with `session_version` bump (`PROF-02.1`), safe account self-deletion with last-admin safeguard (`PROF-02.2`), and an extensible `#preferences` section for future growth.
- Next conversation needs to know: Complete mandatory `INFRA-06.3` first; then start `PROF-01.1` on branch `feat/prof-01-profile-settings-shell`.
