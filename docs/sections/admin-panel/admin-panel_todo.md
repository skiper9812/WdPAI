# admin-panel todo

Section: `admin-panel` (`ADM`) · Archive: [`history.md`](./history.md) *(contains completed `ADM-01.1`–`ADM-02.3` & handoffs)*.

## Current state
Task completed: ADM-03.4 · Branch: `docs/adm-03-sync-docs` (implemented on this branch as requested; commit `public/scripts/admin-rooms.js`, `public/views/admin-rooms.html.php`, and `docs/sections/admin-panel/admin-panel_todo.md`, then merge via **Create a merge commit**) · Next step: optional `ADM-03.5` (backend hardening) or `ADM-03.6` (frontend DRY refactor).

## Steps

### ADM-03 Post-merge fixes, hardening & cleanup
- [x] ADM-03.1 **(MUST-FIX)** Fix room-deactivation e-mail delivery and JS `409` TOCTOU confirmation bypass (`fix/adm-03-deactivation-fixes`)
  - Replace non-existent `$this->mailService->sendPlainText(...)` in `RoomRuleService::notifyAffectedResidents()` with `$this->mailService->send($email, $subject, $body)` and log transport failures via sanitized `error_log` instead of silently swallowing errors
  - Update `#admin-room-status-confirm` in `public/scripts/admin-rooms.js` to set `confirm_cancel_bookings = upcomingCount > 0 ? '1' : '0'` so zero-count dialogs still hit the server `409 room_has_upcoming_reservations` gate if a booking lands concurrently
  - Files: `src/Service/RoomRuleService.php`, `public/scripts/admin-rooms.js`, `docs/sections/admin-panel/admin-panel_todo.md`, `docs/sections/admin-panel/history.md`
  - Done when: deactivating a room with an upcoming confirmed booking delivers the cancellation notice in Mailpit (`http://localhost:8025`), and a concurrent booking created after opening a 0-booking dialog triggers `409` with the inline confirmation banner instead of silent cancellation
  - Depends on: `ADM-02.3`
- [x] ADM-03.2 **(SHOULD-FIX)** Sync root and section documentation, contracts, and schema prose with live `ADM-01.1`–`ADM-02.3` implementation (`docs/adm-03-sync-docs`)
  - Move `ADM-02.3` (`POST /admin/rooms/{id}/status`) from Planned to Exists and update i18n count (`893` -> `912`) in `AGENTS.md` and `docs/project-status.md`
  - Update `README.md` to move `ADM-01`–`ADM-02` to implemented features, add all 13 live `/admin/*` and `/api/admin/*` routes to the active routes table, and sync service/i18n counts
  - Fix `docs/sections/admin-panel/architecture.md` (remove non-existent `PATCH /api/admin/rooms/{id}/active`, add `POST /admin/rooms/{id}/status` to `AdminRoomController`, document actual `409` + `confirm_cancel_bookings=1` + `MailService` flow, mark `AuditLogRepository` as active required dependency) and `docs/sections/admin-panel/AGENTS.md` Rule 6 (`admin_user_*` canonical event names)
  - Update `docs/contracts/http-contract.md` (add `404` on `PATCH /api/admin/users/{id}/block` & `/role`, `403`/`404` on `/admin/rooms/{id}/metadata` & `/photo`, `ADM-02.1–ADM-02.3` tag) and `docs/database/schema.md` Section 1 `users` table prose (`session_version` from `0006` and `0005` token columns)
  - Files: `AGENTS.md`, `README.md`, `docs/project-status.md`, `docs/contracts/http-contract.md`, `docs/database/schema.md`, `docs/sections/admin-panel/architecture.md`, `docs/sections/admin-panel/AGENTS.md`, `docs/sections/admin-panel/admin-panel_todo.md`
  - Done when: all listed docs accurately match `public/index.php`, `lang/{pl,en}.php`, `AuditLogRepository`, and `database/dump.sql`
  - Depends on: `ADM-03.1`
- [x] ADM-03.3 **(SHOULD-FIX)** Fix HTML5 validity, WCAG 2.1 AA accessibility, focus management, and 4-stat mobile responsiveness on `/admin/users` and `/admin/rooms` (`fix/adm-03-wcag-responsive`)
  - Remove invalid empty `<div class="admin-summary-divider">` children from `<dl class="admin-summary-box">` in both admin views and render separators via CSS
  - Fix 4-stat `.admin-summary-box` layout on `/admin/rooms` for `375px` mobile (2×2 grid or `flex-wrap`, wrapping/centered labels) and wider desktop sizing
  - Add `id="admin-user-role-{id}"` and `name="role"` to inline role `<select>` in `admin-users.html.php` and `admin-users.js`
  - Make `.admin-dialog` scrollable on short viewports / 200% zoom (`max-height: calc(100dvh - 24px); overflow-y: auto`)
  - Restore keyboard focus in `admin-users.js` after role change, filter reset, error retry, and pagination button clicks
  - Output initial SSR `hidden`/`disabled` attributes on `#rule-dormitory-group`, `#rule-category-group`, and `#rule-room-group` in `admin-rooms.html.php` (eliminating CLS and no-JS field conflicts)
  - Add explicit `:disabled` styles (and `:not(:disabled):hover` guards) for `.admin-file-input` and `.ui-btn`
  - Add `id="room-title-{id}"` + `aria-labelledby` on room `<article>` cards and contextual accessible names (`aria-label` / `.sr-only`) on repeated per-card/per-row action buttons
  - Files: `public/views/admin-users.html.php`, `public/views/admin-rooms.html.php`, `public/scripts/admin-users.js`, `public/css/admin.css`, `public/css/globals.css`
  - Done when: both admin views pass browser checks at `375px`/`768px`/`1280px+` in Dark/Light modes and `PL`/`EN`, keyboard-only navigation preserves focus, and HTML `<dl>` / form checks are clean
  - Depends on: `ADM-02.3`
- [x] ADM-03.4 **(SHOULD-FIX)** Enforce client-side photo upload form submission guard on `/admin/rooms` (`fix/adm-03-photo-upload-validation`)
  - Wire a `submit` handler on `form[data-room-photo-form]` in `public/scripts/admin-rooms.js` to block missing, unsupported-type, or `> 5 MiB` uploads with localized inline error in `#room-photo-error-{id}`, `aria-invalid="true"`, and focus on the file input (preventing raw Nginx `413` responses on `> 10 MiB` files)
  - Revoke created `previewObjectUrls` on `pagehide`
  - Files: `public/scripts/admin-rooms.js`
  - Done when: submitting empty, `.gif`, or `> 5 MiB` photo forms is blocked client-side with localized error feedback and valid JPEG/PNG/WebP uploads succeed cleanly
  - Depends on: `ADM-02.2`
- [ ] ADM-03.5 **(OPTIONAL)** Backend hardening for room management, clock determinism, and moderation edge cases (`refactor/adm-03-backend-hardening`)
  - Evaluate and implement selected items: upcoming-bookings warning/handling when toggling `maintenance`; bind `:now::timestamptz` to `cancelled_at` in `ReservationRepository::cancelUpcomingConfirmedForRoom()` for deterministic `CampusClock::fixed()` PHPUnit tests; bilingual PL+EN cancellation e-mail body in `RoomRuleService::notifyAffectedResidents()`; restrict `lockActiveAdminIds()` to `admin` targets in `AdminUserService`; decide on `403` vs documented `404` for `administration` missing-ID lookups; allow editing non-target fields of rules bound to inactive rooms; optional migration `0013` for room/rule audit events
  - Files: `src/Service/RoomRuleService.php`, `src/Service/AdminUserService.php`, `src/Repository/ReservationRepository.php`, `lang/pl.php`, `lang/en.php` *(plus optional migration `0013` & `AuditLogRepository.php`)*
  - Done when: selected items pass `verify-dod.mjs` and Docker integration checks with `http-contract.md` / `schema.md` synced
  - Depends on: `ADM-03.1`
- [ ] ADM-03.6 **(OPTIONAL)** Frontend DRY refactor and CSS token cleanup for admin views (`refactor/adm-03-frontend-cleanup`)
  - Split `public/views/admin-rooms.html.php` (1,338 lines) into focused partials (`public/views/partials/admin/section-tabs.php` shared with `admin-users.html.php`, `room-card.php`, `booking-rules.php`, `room-dialogs.php`)
  - Remove 9 unused `$i18nPayload` keys in `admin-users.html.php` and unused `.admin-page-btn.is-disabled` selector in `admin.css`
  - Refactor `admin-rooms.js` to use `api.readJsonDataset()` for rule edit data, remove English fallback literals, clear `?edit_rule=` via `history.replaceState` on cancel, and deduplicate `<dialog>` confirmation boilerplate
  - Replace hardcoded hero/summary hex colors in `admin.css` with `tokens.css` variables *(coordinate input border WCAG 1.4.11 contrast with `UI-05.1`)*
  - Files: `public/views/admin-rooms.html.php`, `public/views/admin-users.html.php`, `public/views/partials/admin/*.php`, `public/scripts/admin-rooms.js`, `public/css/admin.css`
  - Done when: `verify-dod.mjs` passes with zero regressions across `/admin/users` and `/admin/rooms` in Dark/Light modes and `PL`/`EN`
  - Depends on: `ADM-03.3`, `ADM-03.4`

## Open questions
- [x] **Upcoming reservations when deactivating a room (`ADM-02.3`):** Resolved — returns `409 Conflict` (`room_has_upcoming_reservations`) unless `confirm_cancel_bookings=1` is explicitly confirmed (via `<dialog>` or inline `409` fallback form), then atomically cancels upcoming `confirmed` bookings and notifies affected residents via `MailService`.

## Handoff log
### 2026-12-30 · ADM-03.4
- Done: Added `submit` validation guard on `form[data-room-photo-form]` in `public/scripts/admin-rooms.js` (reusing shared `getPhotoValidationError()` and `setPhotoFieldError()` helpers across `change` and `submit`) to block missing files, unsupported types, and `> 5 MiB` files with localized inline errors in `#room-photo-error-{id}`, `aria-invalid="true"`, `aria-describedby` updates, and focus on the file input; added `photoRequiredClient` (`upload.error.no_file`) to `$i18nPayload` in `public/views/admin-rooms.html.php`; added `pagehide` listener to revoke all `previewObjectUrls`. Verified via `node .agents/scripts/verify-dod.mjs` (`GREEN`), `docker compose exec -T php php -l public/views/admin-rooms.html.php`, and live browser checks on `http://localhost:8080/admin/rooms` (empty submit, `.gif`, `> 5 MiB` blocked with localized errors & focus; valid PNG clears error and passes submit guard; 0 JS console errors).
- Next conversation needs to know: `ADM-03.4` was implemented on branch `docs/adm-03-sync-docs` per user request. Commit `public/scripts/admin-rooms.js`, `public/views/admin-rooms.html.php`, and `docs/sections/admin-panel/admin-panel_todo.md`, merge into `main` via **Create a merge commit**, and optionally proceed to `ADM-03.5` or `ADM-03.6`.

### 2026-12-30 · ADM-03.3
- Done: Removed invalid `.admin-summary-divider` children from `<dl class="admin-summary-box">` in `public/views/admin-users.html.php` and `public/views/admin-rooms.html.php` (rendered via CSS `::before` in `public/css/admin.css`); added `.admin-summary-box--rooms` (`520px` desktop width, 2×2 grid on `<= 860px` mobile with centered wrapping labels); added `id="admin-user-role-{id}"` and `name="role"` to inline role `<select>` in `admin-users.html.php` and `public/scripts/admin-users.js`; made `.admin-dialog` scrollable (`max-height: calc(100dvh - 24px); overflow-y: auto`); restored keyboard focus in `admin-users.js` after role change, filter reset, error retry, and pagination clicks; added initial SSR `hidden`/`disabled` attributes on `#rule-dormitory-group`, `#rule-category-group`, and `#rule-room-group` in `admin-rooms.html.php`; added `:disabled` and `:not(:disabled):hover` guards on `.admin-file-input` and `.ui-btn` (`public/css/globals.css`); added `id="room-title-{id}"` + `aria-labelledby` on room `<article>` cards and contextual `.sr-only` names on repeated per-card/per-row action buttons. Verified via `node .agents/scripts/verify-dod.mjs` (`GREEN`) and live browser checks on `/admin/users` and `/admin/rooms` (`375px`/`768px`/`1280px`, Dark/Light, `PL`/`EN`, 0 console errors, focus restoration & SSR state verified).
- Next conversation needs to know: `ADM-03.3` was implemented on branch `docs/adm-03-sync-docs` per user request. Commit the updated files (`public/views/admin-users.html.php`, `public/views/admin-rooms.html.php`, `public/scripts/admin-users.js`, `public/css/admin.css`, `public/css/globals.css`, `docs/sections/admin-panel/admin-panel_todo.md`), merge into `main` via **Create a merge commit**, and proceed to `ADM-03.4` (`fix/adm-03-photo-upload-validation`).

### 2026-12-30 · ADM-03.2
- Done: Synced `AGENTS.md`, `README.md`, `docs/project-status.md`, `docs/contracts/http-contract.md`, `docs/database/schema.md`, `docs/sections/admin-panel/architecture.md`, `docs/sections/admin-panel/AGENTS.md`, and `docs/sections/admin-panel/admin-panel_todo.md` with live `ADM-01.1`–`ADM-02.3` + `ADM-03.1` code (`POST /admin/rooms/{id}/status` moved to Exists, 912-key PL/EN i18n count, all 13 live `/admin/*` & `/api/admin/*` routes in `README.md`, removed non-existent `PATCH /api/admin/rooms/{id}/active`, canonical `admin_user_*` audit events, `403`/`404` status codes in `http-contract.md`, and `0005`–`0006` `users` columns in `schema.md`).
- Next conversation needs to know: Create branch `docs/adm-03-sync-docs` from `main` (after merging `ADM-03.1`), commit the 8 updated doc files, and merge via **Create a merge commit** before starting `ADM-03.3` (`fix/adm-03-wcag-responsive`).

### 2026-12-30 · ADM-03.1
- Done: Replaced non-existent `MailService::sendPlainText()` in `RoomRuleService::notifyAffectedResidents()` with `MailService::send($email, $subject, $body)` plus sanitized `error_log` reporting on `false` return and caught `Throwable` (`LogSanitizer::redactAndSanitize`), and updated `#admin-room-status-confirm` in `public/scripts/admin-rooms.js` (`parseUpcomingCount`) to set `confirm_cancel_bookings` to `'1'` only when `upcomingCount > 0` (`'0'` otherwise). Verified via `node .agents/scripts/verify-dod.mjs --migrations` (`GREEN`), PHP SMTP/exception log test (`event=deactivation_mail_failed` / `deactivation_mail_exception` with secret redaction), live Chrome + PostgreSQL + Mailpit TOCTOU & cancellation tests (`409` banner on concurrent booking, `303` deactivation + UTF-8 Mailpit e-mail, `upcomingCount > 0` direct confirmation + Mailpit e-mail, clean room reactivation, 0 JS errors), and 3 read-only reviewers (`security-auditor` PASS, `contract-checker` CONSISTENT, `ui-standards-reviewer` COMPLIANT).
- Next conversation needs to know: Create branch `fix/adm-03-deactivation-fixes` from `main`, commit the pending `admin-panel_todo.md` & `history.md` docs together with `RoomRuleService.php` & `admin-rooms.js`, and merge via **Create a merge commit** before starting `ADM-03.2` (`docs/adm-03-sync-docs`).
- Fragile / not covered: PHPUnit unit tests remain planned under `INFRA-08.1`; reviewer optional hardening notes (skipping blocked/unverified users in `notifyAffectedResidents()`, `expected_upcoming_count` check for non-zero dialogs, and `MailService::logError()` `LogSanitizer` delegation) remain optional backlog ideas for `ADM-03.5`.

### 2026-12-30 · Post-merge ADM audit (`ADM-03.1`–`ADM-03.6` queued)
- Done: Audited merged `ADM-01.1`–`ADM-02.3` (`main` @ `6f0123e`) across backend, frontend, DB, contracts, and docs; archived completed `ADM-01`–`ADM-02` steps & handoffs to [`history.md`](./history.md) and queued 6 independent follow-up tasks (`ADM-03.1` MUST-FIX, `ADM-03.2`–`ADM-03.4` SHOULD-FIX, `ADM-03.5`–`ADM-03.6` OPTIONAL) in `admin-panel_todo.md`.
- Next conversation needs to know: Start with `ADM-03.1` — create branch `fix/adm-03-deactivation-fixes` from `main` and commit the already-pending `admin-panel_todo.md` & `history.md` changes together with the `ADM-03.1` fixes (`MailService::sendPlainText()` -> `send()` and JS unconditional `confirm_cancel_bookings=1` TOCTOU bypass). Each subsequent `ADM-03.*` task is scoped for its own conversation, branch, and PR (`Create a merge commit`).
