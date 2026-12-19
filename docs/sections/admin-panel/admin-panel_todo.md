# admin-panel todo

Section: `admin-panel` (`ADM`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: none · Branch: `feat/adm-01-admin-panel` (create branch from `main` before starting) · Next step: `ADM-01.1` (user management `/admin/users` + `/api/admin/users/*`).

## Steps

### ADM-01 User management & blocking (`/admin/users`)
- [ ] ADM-01.1 Implement `/admin/users` SSR shell and `/api/admin/users/*` Fetch API endpoints (`ACTION_ADMIN_USERS_LIST`, `ACTION_ADMIN_USERS_BLOCK`, `ACTION_ADMIN_USERS_DELETE`, `ACTION_ADMIN_USERS_CHANGE_ROLE`) with CSRF and dormitory scoping for `administration`
  - Files: `src/controllers/AdminController.php`, `src/controllers/ApiAdminController.php`, `public/views/admin-users.html.php`, `public/scripts/admin-users.js`, `public/index.php`
  - Done when: `admin` and `administration` (own dorm) can list/block users via Fetch API with `403` on unauthorized roles/cross-dorm access
  - Depends on: `AUTH-03.1`

### ADM-02 Common-room availability & booking rules management (`/admin/rooms`)
- [ ] ADM-02.1 Implement `/admin/rooms` management page (`GET`/`POST /admin/rooms`, `ACTION_ROOM_MANAGE` scoped to own `dormitoryId` for `administration` and global for `admin`) to:
  - Toggle room availability (`available` / `maintenance` / `disabled`) and schedule maintenance windows
  - Add, edit, and remove room/category booking rules — both simple logical limits (e.g., `max_duration_hours <= X`, `max_daily_hours <= Y`) and advanced policy rules (e.g., blocking laundry reservations from other dormitories than the resident's own DS)
  - Upload/update room photos via `UploadService`
  - Files: `src/controllers/AdminRoomController.php`, `src/Service/RoomRuleService.php`, `src/Repository/CommonRoomRepository.php`, `public/views/admin-rooms.html.php`, `public/scripts/admin-rooms.js`, `public/index.php`, `docs/contracts/http-contract.md`
  - Done when: staff (`administration` for own dorm, `admin` for any dorm) can change room availability and add/edit/delete booking rules, and `/reservations` immediately reflects updated availability and enforces the rules server-side
  - Depends on: `RES-01.1`, `RES-02.1`, `INFRA-07` (`UploadService`)

## Handoff log
### 2026-12-19 · Planning
- Done: Added `ADM-02.1` covering admin/administration management of common-room availability (`available`/`maintenance`/`disabled`) and configurable booking rules (numeric caps + cross-dormitory restrictions such as own-dorm-only laundry), aligned with `RES-01.1`/`RES-02.1` in `docs/sections/reservations/reservations_todo.md` and `http-contract.md`.
