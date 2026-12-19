# admin-panel todo

Section: `admin-panel` (`ADM`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: none · Branch: `feat/adm-01-admin-panel` (create branch from `main` before starting; complete mandatory `INFRA-06.3` first) · Next step: `ADM-01.1` (user management `/admin/users` + `/api/admin/users/*`).

## Steps

### ADM-01 User management & blocking (`/admin/users`)
- [ ] ADM-01.1 Implement `/admin/users` SSR shell and `/api/admin/users/*` Fetch API endpoints (`ACTION_ADMIN_USERS_LIST`, `ACTION_ADMIN_USERS_BLOCK`, `ACTION_ADMIN_USERS_DELETE`, `ACTION_ADMIN_USERS_CHANGE_ROLE`) with `X-CSRF-Token`, dormitory scoping for `administration`, `session_version` bump on block, shared `public/scripts/api-client.js`, and optional `AuditLogRepository` hook
  - Files: `src/Service/AdminUserService.php`, `src/Repository/UserRepository.php`, `src/controllers/AdminController.php`, `src/controllers/ApiAdminController.php`, `src/Container.php`, `public/index.php`, `public/views/admin-users.html.php`, `public/css/admin.css`, `public/scripts/admin-users.js`, `lang/pl.php`, `lang/en.php`
  - Done when: `admin` (global, non-self) and `administration` (own dorm `student` accounts only) can filter/list/block users via Fetch API, blocked users are evicted on next request, `403` triggers on unauthorized roles/cross-dorm/self actions, and `password_hash` is never returned
  - Depends on: `AUTH-03.1`, `INFRA-06.3`

### ADM-02 Common-room management (`/admin/rooms`)
- [ ] ADM-02.1 Implement `/admin/rooms` management page (`ACTION_ROOM_MANAGE` scoped to own `dormitoryId` for `administration` and global for `admin`) to:
  - Toggle room operational availability (`available` / `maintenance`) and edit room metadata (`capacity`, `slot_minutes`, `description`)
  - Add, edit, toggle, and remove `room_booking_rules` — both numeric limits (`max_duration_hours`, `max_daily_hours`, `max_weekly_bookings`, `min_advance_minutes`, `max_advance_days`) and policy rules (`restrict_to_resident_dormitory`)
  - Files: `src/Service/RoomRuleService.php`, `src/Repository/CommonRoomRepository.php`, `src/controllers/AdminRoomController.php`, `src/Container.php`, `public/index.php`, `public/views/admin-rooms.html.php`, `public/css/admin.css`, `public/scripts/admin-rooms.js`, `lang/pl.php`, `lang/en.php`, `docs/contracts/http-contract.md`
  - Done when: staff (`administration` for own dorm, `admin` for any dorm) can switch `available`/`maintenance` and manage booking rules, and `/reservations` immediately reflects updated availability and enforces the rules server-side
  - Depends on: `RES-01.1`, `RES-02.1`, `INFRA-06.3`
- [ ] ADM-02.2 Implement safe room photo upload & replacement on `/admin/rooms` (`POST /admin/rooms/{id}/photo`, `multipart/form-data`, CSRF, `ACTION_ROOM_MANAGE`) using `UploadService::storeImage(..., 'rooms')` and old-upload cleanup via `UploadService::delete()`
  - Files: `src/controllers/AdminRoomController.php`, `src/Service/RoomRuleService.php`, `src/Repository/CommonRoomRepository.php`, `public/index.php`, `public/views/admin-rooms.html.php`, `lang/pl.php`, `lang/en.php`, `docs/contracts/http-contract.md`
  - Done when: valid JPEG/PNG/WebP uploads save to `/uploads/rooms/<random>.<ext>`, render on `/admin/rooms` and `/reservations`, replacing a photo cleans up the previous `/uploads/rooms/*` file (leaving `/img/*` untouched), and spoofed/oversized files return localized `422` errors
  - Depends on: `ADM-02.1`, `INFRA-07.1`
- [ ] ADM-02.3 Implement room soft-deactivation & reactivation (`common_rooms.is_active`, `POST /admin/rooms/{id}/status` with CSRF + `ACTION_ROOM_MANAGE`) inside a `SELECT ... FOR UPDATE` transaction with explicit handling of upcoming `confirmed` reservations
  - Files: `src/Service/RoomRuleService.php`, `src/Repository/CommonRoomRepository.php`, `src/Repository/ReservationRepository.php`, `src/controllers/AdminRoomController.php`, `public/index.php`, `public/views/admin-rooms.html.php`, `public/scripts/admin-rooms.js`, `lang/pl.php`, `lang/en.php`, `docs/contracts/http-contract.md`
  - Done when: deactivated rooms disappear from resident `/reservations` catalog and cannot be booked (`404`/`409`), historical `reservations` remain intact (`ON DELETE RESTRICT`), staff can reactivate disabled rooms, and upcoming bookings are handled safely without silent data loss
  - Depends on: `ADM-02.1`

## Open questions
- [ ] **Upcoming reservations when deactivating a room (`ADM-02.3`):** Decide whether deactivation should **block** with a `409` warning until bookings are cancelled manually, or offer an explicit `"Deactivate & cancel upcoming bookings"` confirmation that cancels active bookings and notifies affected residents via `MailService` / `NotificationService`.

## Handoff log
### 2026-12-19 · Planning & Generalization Pass
- Done: Created `docs/sections/admin-panel/{AGENTS.md,architecture.md}`, added mandatory `INFRA-06.3` prerequisite dependency (`AppController` helpers, `CampusClock`, `api-client.js`), and split `ADM-02` into three focused steps: `ADM-02.1` (availability & booking rules), `ADM-02.2` (room photo upload via `UploadService('rooms')`), and `ADM-02.3` (room soft-deactivation `is_active` toggle).
- Next conversation needs to know: Complete `INFRA-06.3` first; then start `ADM-01.1` on branch `feat/adm-01-admin-panel`.
### 2026-12-19 · Planning
- Done: Added `ADM-02.1` covering admin/administration management of common-room availability (`available`/`maintenance`/`disabled`) and configurable booking rules (numeric caps + cross-dormitory restrictions such as own-dorm-only laundry), aligned with `RES-01.1`/`RES-02.1` in `docs/sections/reservations/reservations_todo.md` and `http-contract.md`.
