# admin-panel history

Archived completed tasks and handoff entries from [`admin-panel_todo.md`](./admin-panel_todo.md).

---

## Archived Steps

### ADM-01 User management & blocking (`/admin/users`)
- [x] ADM-01.1 Implement `/admin/users` SSR shell and `/api/admin/users/*` Fetch API endpoints (`ACTION_ADMIN_USERS_LIST`, `ACTION_ADMIN_USERS_BLOCK`, `ACTION_ADMIN_USERS_DELETE`, `ACTION_ADMIN_USERS_CHANGE_ROLE`) with `X-CSRF-Token`, dormitory scoping for `administration`, `session_version` bump on block, shared `public/scripts/api-client.js`, and optional `AuditLogRepository` hook
  - Files: `src/Service/AdminUserService.php`, `src/Repository/UserRepository.php`, `src/controllers/AdminController.php`, `src/controllers/ApiAdminController.php`, `src/Container.php`, `public/index.php`, `public/views/admin-users.html.php`, `public/css/admin.css`, `public/scripts/admin-users.js`, `lang/pl.php`, `lang/en.php`
  - Done when: `admin` (global, non-self) and `administration` (own dorm `student` accounts only) can filter/list/block users via Fetch API, blocked users are evicted on next request, `403` triggers on unauthorized roles/cross-dorm/self actions, and `password_hash` is never returned
  - Depends on: `AUTH-03.1`, `INFRA-06.3`

### ADM-02 Common-room management (`/admin/rooms`)
- [x] ADM-02.1 Implement `/admin/rooms` management page (`ACTION_ROOM_MANAGE` scoped to own `dormitoryId` for `administration` and global for `admin`) to:
  - Toggle room operational availability (`available` / `maintenance`) and edit room metadata (`name`, `location`, `description`, `capacity`, `slot_minutes`)
  - Add, edit, toggle, and remove `room_booking_rules` — both numeric limits (`max_duration_hours`, `max_daily_hours`, `max_weekly_bookings`, `min_advance_minutes`, `max_advance_days`) and policy rules (`restrict_to_resident_dormitory`)
  - Files: `src/Model/CommonRoom.php`, `src/Model/RoomBookingRule.php`, `src/Service/RoomRuleService.php`, `src/Service/ReservationService.php`, `src/Repository/CommonRoomRepository.php`, `src/controllers/AdminRoomController.php`, `src/Container.php`, `public/index.php`, `public/views/admin-rooms.html.php`, `public/views/admin-users.html.php`, `public/css/admin.css`, `public/scripts/admin-rooms.js`, `lang/pl.php`, `lang/en.php`, `docs/contracts/http-contract.md`
  - Done when: staff (`administration` for own dorm, `admin` for any dorm) can switch `available`/`maintenance` and manage booking rules, and `/reservations` immediately reflects updated availability and enforces the rules server-side
  - Depends on: `RES-01.1`, `RES-02.1`, `INFRA-06.3`
- [x] ADM-02.2 Implement safe room photo upload & replacement on `/admin/rooms` (`POST /admin/rooms/{id}/photo`, `multipart/form-data`, CSRF, `ACTION_ROOM_MANAGE`) using `UploadService::storeImage(..., 'rooms')` and old-upload cleanup via `UploadService::delete()`
  - Files: `src/controllers/AdminRoomController.php`, `src/Service/RoomRuleService.php`, `src/Repository/CommonRoomRepository.php`, `public/index.php`, `public/views/admin-rooms.html.php`, `public/scripts/admin-rooms.js`, `lang/pl.php`, `lang/en.php`, `docs/contracts/http-contract.md`
  - Done when: valid JPEG/PNG/WebP uploads save to `/uploads/rooms/<random>.<ext>`, render on `/admin/rooms` and `/reservations`, replacing a photo cleans up the previous `/uploads/rooms/*` file (leaving `/img/*` untouched), and spoofed/oversized files return localized `422` errors
  - Depends on: `ADM-02.1`, `INFRA-07.1`
- [x] ADM-02.3 Implement room soft-deactivation & reactivation (`common_rooms.is_active`, `POST /admin/rooms/{id}/status` with CSRF + `ACTION_ROOM_MANAGE`) inside a `SELECT ... FOR UPDATE` transaction with explicit handling of upcoming `confirmed` reservations
  - Files: `src/Service/RoomRuleService.php`, `src/Repository/CommonRoomRepository.php`, `src/Repository/ReservationRepository.php`, `src/controllers/AdminRoomController.php`, `public/index.php`, `public/views/admin-rooms.html.php`, `public/scripts/admin-rooms.js`, `lang/pl.php`, `lang/en.php`, `docs/contracts/http-contract.md`
  - Done when: deactivated rooms disappear from resident `/reservations` catalog and cannot be booked (`404`/`409`), historical `reservations` remain intact (`ON DELETE RESTRICT`), staff can reactivate disabled rooms, and upcoming bookings are handled safely without silent data loss
  - Depends on: `ADM-02.1`

---

## Archived Handoff log

### 2026-12-30 · ADM-02.3
- Done: Implemented `POST /admin/rooms/{id}/status` (`AdminRoomController::updateActiveStatus`, `RoomRuleService::updateActiveStatus`, `CommonRoomRepository::updateIsActive`, `ReservationRepository::countUpcomingConfirmedByRoomIds` / `countUpcomingConfirmedByRoom` / `cancelUpcomingConfirmedForRoom`, `Container.php`, `public/index.php`) with CSRF + `ACTION_ROOM_MANAGE`, `SELECT ... FOR UPDATE` transaction on `common_rooms`, `409` confirmation gate + atomic cancellation + best-effort `MailService` notices for upcoming `confirmed` reservations, 4th summary stat & `inactive` filter in `admin-rooms.html.php` / `admin.css`, accessible `<dialog id="admin-room-status-dialog">` in `admin-rooms.js`, and 19 PL/EN keys in `lang/{pl,en}.php`. Verified via `verify-dod.mjs` (GREEN), 14/14 Docker PHP/PostgreSQL integration assertions, and 3 read-only reviewers (`security-auditor` PASS, `contract-checker`, `ui-standards-reviewer`) with all required fixes applied.
- Next conversation needs to know: `admin-panel` (`ADM-01.1`–`ADM-02.3`) merged via PR #32; post-merge audit queued `ADM-03.1`–`ADM-03.6` (note: `RoomRuleService::notifyAffectedResidents()` calls undefined `MailService::sendPlainText()` and `admin-rooms.js` unconditionally sets `confirm_cancel_bookings=1` — tracked in `ADM-03.1`).
- Fragile / not covered: Live visual browser screenshot check of `/admin/rooms` in Dark/Light modes was not run in this session; PHPUnit unit tests remain planned under `INFRA-08.1`.

### 2026-12-30 · ADM-02.1 & ADM-02.2
- Done: Implemented `/admin/rooms` SSR view + PRG endpoints (`POST /admin/rooms/{id}/availability`, `/metadata`, `/photo`, `POST /admin/rooms/rules`, `/toggle`, `/delete`) with `RoomBookingRule` model, extended `CommonRoom` & `CommonRoomRepository`, `RoomRuleService`, `AdminRoomController`, DI wiring in `Container.php` & `public/index.php`, admin section tabs across `admin-users.html.php`/`admin-rooms.html.php`, responsive Dark/Light CSS (`admin.css`), `admin-rooms.js` (`window.PortalApi`, client photo preview & validation, dynamic rule form, `<dialog>` delete confirmation), 160 PL/EN translation keys (`admin.nav.*`, `admin.rooms.*`), and `ReservationService::localizeRoom()`/`localizeReservation()` preservation of custom DB-edited room metadata. Verified via `verify-dod.mjs --migrations` (GREEN), 47/47 live HTTP/PostgreSQL/Nginx/UploadService integration assertions, live Chrome browser checks (`1280px`/`768px`/`375px`, Dark/Light anti-FOUC, PL/EN), and 3 read-only reviewers (`security-auditor`, `contract-checker`, `ui-standards-reviewer`) with all required fixes and browser visual polish applied.
- Next conversation needs to know: Create branch `feat/adm-02-admin-rooms` from `main` before committing, then proceed with `ADM-02.3` (`common_rooms.is_active` soft-deactivation & upcoming reservations policy). Note: `browser` audit also flagged minor pre-existing shell items (`UI-05.1` light-mode `.legal-copy` contrast `3.37:1`, `/favicon.ico` 404, and `admin-users.html.php` inline role `<select>` `id`/`name` attrs) left outside this step's scope.

### 2026-12-30 · ADM-01.1
- Done: Implemented `/admin/users` SSR view and `/api/admin/users`, `PATCH /api/admin/users/{id}/block`, `PATCH /api/admin/users/{id}/role`, `DELETE /api/admin/users/{id}` with `AdminUserService`, `AdminController`, `ApiAdminController`, extended `UserRepository`/`DormitoryRepository`, DI wiring in `Container.php` & `public/index.php`, PL/EN `admin.users.*` translations (85 keys each), Figma-aligned responsive desktop table / mobile card UI (`admin.css`, `admin-users.html.php`, `--mask-unlock`), and `admin-users.js` (`window.PortalApi`, `AbortController`, `textContent`-only DOM, native `<dialog>` modals with focus restoration). Verified via `verify-dod.mjs` (GREEN), 50/50 PostgreSQL integration assertions, and 3 read-only reviewers (`ui-standards-reviewer`, `contract-checker`, `security-auditor`) with all required fixes resolved.
- Next conversation needs to know: Branch `feat/adm-01-admin-panel` is ready to commit and merge via **Create a merge commit**; next step is `ADM-02.1` (`/admin/rooms` availability & `room_booking_rules`).
- Fragile / not covered: Live visual browser screenshot check in `375px`/`768px`/`1280px+` and Dark/Light themes was not automated in this session — owner should spot-check `http://localhost:8080/admin/users` as `admin` and `adm1`; PHPUnit unit tests remain planned under `INFRA-08.1`.

### 2026-12-19 · Planning & Generalization Pass
- Done: Created `docs/sections/admin-panel/{AGENTS.md,architecture.md}`, added mandatory `INFRA-06.3` prerequisite dependency (`AppController` helpers, `CampusClock`, `api-client.js`), and split `ADM-02` into three focused steps: `ADM-02.1` (availability & booking rules), `ADM-02.2` (room photo upload via `UploadService('rooms')`), and `ADM-02.3` (room soft-deactivation `is_active` toggle).
- Next conversation needs to know: Complete `INFRA-06.3` first; then start `ADM-01.1` on branch `feat/adm-01-admin-panel`.

### 2026-12-19 · Planning
- Done: Added `ADM-02.1` covering admin/administration management of common-room availability (`available`/`maintenance`/`disabled`) and configurable booking rules (numeric caps + cross-dormitory restrictions such as own-dorm-only laundry), aligned with `RES-01.1`/`RES-02.1` in `docs/sections/reservations/reservations_todo.md` and `http-contract.md`.
