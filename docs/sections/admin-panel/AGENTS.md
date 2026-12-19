# AGENTS.md — `admin-panel` (`ADM`)

Local rules for the administration panel section (user moderation, common-room availability & booking rules, room photo uploads, and room deactivation). Inherits all rules from root [`AGENTS.md`](../../../AGENTS.md), [`docs/contracts/http-contract.md`](../../contracts/http-contract.md), and [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md).

## Scope

- **Task ID prefix:** `ADM`
- **WdPAI criteria covered:** `#15` Fetch API async JSON management (Lab 11), `#21` Role-based server-side authorization (`administration` vs `admin`), `#22` Input validation, `#23` CSRF (`X-CSRF-Token` + form tokens), `#26` Referential integrity on user/room actions, `#30` Bilingual PL/EN UI, `#34` Safe room photo upload (`ADM-02.2`).
- **Out of scope:** Financial/payment administration, external SSO directory sync, and student self-service profile settings (owned by `profile-settings` / `PROF`).

## Read before starting

- [`docs/contracts/http-contract.md`](../../contracts/http-contract.md)
- [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md) and [`docs/sections/auth-rbac/security.md`](../auth-rbac/security.md)
- [`docs/sections/reservations/architecture.md`](../reservations/architecture.md)
- Section docs: [`architecture.md`](./architecture.md) and [`admin-panel_todo.md`](./admin-panel_todo.md)

## Owned paths

- `src/Service/AdminUserService.php` *(planned)*, `src/Service/RoomRuleService.php` *(planned)*
- `src/controllers/AdminController.php` *(planned)*, `src/controllers/ApiAdminController.php` *(planned)*, `src/controllers/AdminRoomController.php` *(planned)*
- `public/views/admin-users.html.php` *(planned)*, `public/views/admin-rooms.html.php` *(planned)*
- `public/css/admin.css` *(planned)*
- `public/scripts/admin-users.js` *(planned)*, `public/scripts/admin-rooms.js` *(planned)*

## Section rules

1. **Mandatory shared prerequisites:** Reuse `AppController::queryEnum()`, `AppController::setFlash()`/`pullFlash()`, and `public/scripts/api-client.js` (`window.PortalApi`) delivered in `INFRA-06.3`. Never re-implement CSRF Fetch wrappers or manual `innerHTML` rendering.
2. **Strict default-deny RBAC & dormitory scoping:**
   - Every route MUST check `Authorization::can()` server-side (`ACTION_ADMIN_USERS_LIST`, `ACTION_ADMIN_USERS_BLOCK`, `ACTION_ADMIN_USERS_DELETE`, `ACTION_ADMIN_USERS_CHANGE_ROLE`, `ACTION_ROOM_MANAGE`).
   - `administration` is strictly scoped to its own `caller.dormitoryId` and may block/unblock `student` accounts only (never staff, never cross-dorm, never delete or change roles).
   - `admin` has global scope across `DS-1`–`DS-4` but MUST NEVER self-block, self-delete, or self-demote (`target.id !== caller.userId`).
3. **Never expose `password_hash` or auth tokens:** User listing/moderation DTOs MUST omit `password_hash`, verification/reset/magic token hashes, and internal secrets (Security Bingo `C5`).
4. **Safe room photo uploads (`ADM-02.2`):** Always delegate file validation, random naming, storage under `/uploads/rooms/`, and old-file cleanup to `UploadService` (`INFRA-07.1`). If the DB update fails, delete the newly written file; if the DB update succeeds, delete the replaced `/uploads/rooms/*` file (never delete static seed images in `/img/*`).
5. **Safe room deactivation (`ADM-02.3`):** Never hard-delete rooms referenced by `reservations` (`ON DELETE RESTRICT`). Toggle `common_rooms.is_active = FALSE` inside a transaction with explicit handling of upcoming confirmed bookings (and optional resident notification once `NOTIF-01.1` exists).
6. **Audit trail:** Log moderation actions (`user_blocked`, `user_unblocked`, `user_deleted`, `role_changed`) via `AuditLogRepository` once `AUTH-05.1` lands.
