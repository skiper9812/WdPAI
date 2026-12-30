# Admin Panel Architecture (`ADM`)

## Overview

Provides staff administration workflows for `administration` (scoped to assigned dormitory) and `admin` (global OSPK scope across `DS-1`–`DS-4`), covering asynchronous user management via Fetch API (Lab 11, Criterion 15) and common-room lifecycle management (availability, configurable booking rules, photo uploads, and soft-deactivation).

---

## 1. Modules & Layering (`ADM-01.1`, `ADM-02.1`, `ADM-02.2`, `ADM-02.3` implemented)

### User Management (`ADM-01.1`)
- **Service (`src/Service/AdminUserService.php`):**
  - Lists users via `UserRepository` (strictly omitting `password_hash` and token hashes, Security Bingo `C5`), applying dormitory and `student`-role scope automatically for `administration` and optional `?dormitory=&role=&q=&status=&page=&per_page=` filters via `AppController::queryEnum()` / `queryString()` / `queryInt()`.
  - Toggles `users.is_blocked` (`blocked_at`, `blocked_by`, `blocked_reason`) and increments `users.session_version` inside a transaction (`lockActiveAdminIds()` + `FOR UPDATE OF users`) so active sessions revoke immediately on the next request (`AuthService::revalidateSession()`).
  - Handles `admin`-only account deletion (`DELETE /api/admin/users/{id}`, preventing self-deletion & last-active-`admin` deletion) and role changes (`PATCH /api/admin/users/{id}/role`, `ACTION_ADMIN_USERS_CHANGE_ROLE`).
  - Records moderation events (`admin_user_blocked`, `admin_user_unblocked`, `admin_user_role_changed`, `admin_user_deleted`) to `AuditLogRepository`.
- **Controllers:**
  - `AdminController::users()` (`GET /admin/users`): SSR shell rendering `public/views/admin-users.html.php` with initial scoped dataset, `dormitories`, role metadata, and `<meta name="csrf-token">`.
  - `ApiAdminController`: REST JSON endpoints `GET /api/admin/users`, `PATCH /api/admin/users/{id}/block`, `PATCH /api/admin/users/{id}/role`, `DELETE /api/admin/users/{id}` protected by `X-CSRF-Token` and `Authorization`.
- **Frontend (`public/scripts/admin-users.js`):**
  - Consumes shared `public/scripts/api-client.js` (`window.PortalApi`) from `INFRA-06.3` with `AbortController`, `aria-busy` loading indicators, accessible confirmation dialogs, and `textContent`-only DOM updates.

### Common-Room Availability & Booking Rules (`ADM-02.1`)
- **Service (`src/Service/RoomRuleService.php`):**
  - Updates `common_rooms.availability_status` (`available` / `maintenance`) and core room metadata (`name`, `location`, `description`, `capacity`, `slot_minutes`) scoped via `Authorization::ACTION_ROOM_MANAGE`.
  - Manages `room_booking_rules` rows (create, update, toggle `is_active`, delete) for both numeric caps (`max_duration_hours`, `max_daily_hours`, `max_weekly_bookings`, `min_advance_minutes`, `max_advance_days`) and policy rules (`restrict_to_resident_dormitory`), immediately reflected by `ReservationService`.
- **Controller & View:**
  - `AdminRoomController` (`GET /admin/rooms`, `POST /admin/rooms/{id}/availability`, `POST /admin/rooms/{id}/metadata`, `POST /admin/rooms/{id}/photo`, `POST /admin/rooms/{id}/status`, `POST /admin/rooms/rules`, `POST /admin/rooms/rules/{id}/toggle`, `POST /admin/rooms/rules/{id}/delete`) + `public/views/admin-rooms.html.php` + `public/scripts/admin-rooms.js` (`window.PortalApi` DOM helpers + photo preview + rule form state + accessible `<dialog>` delete/deactivation confirmation).

### Room Photo Upload & Replacement (`ADM-02.2`)
- **Flow:** `POST /admin/rooms/{id}/photo` (`multipart/form-data` + CSRF + `ACTION_ROOM_MANAGE`) -> `UploadService::storeImage($_FILES['photo'], 'rooms')` (`INFRA-07.1`) -> `CommonRoomRepository::updatePhotoPath($id, $relativePath)`.
- **Cleanup invariant:** Roll back and call `UploadService::delete($newPath)` if DB write fails; after DB commit, call `UploadService::delete($oldPath)` only when `$oldPath` resides under `/uploads/rooms/` (preserving seeded static assets in `/img/`).

### Room Deactivation / Soft-Disable (`ADM-02.3`)
- **Flow:** `POST /admin/rooms/{id}/status` protected by CSRF + `ACTION_ROOM_MANAGE`.
- **Integrity:** Toggles `common_rooms.is_active` (`TRUE` <-> `FALSE`) inside a PDO transaction (`SELECT ... FOR UPDATE` on `common_rooms`) without breaking `reservations.room_id ON DELETE RESTRICT`.
- **Upcoming bookings policy:** Counts active future `confirmed` reservations for the room; returns `409 Conflict` (`room_has_upcoming_reservations`) unless `confirm_cancel_bookings=1` is explicitly confirmed (via `<dialog>` or inline `409` fallback form), then atomically cancels upcoming `confirmed` bookings (`cancelled_by = caller.userId`) and notifies affected residents via `MailService::send()` (with optional `NotificationService` hook once `NOTIF-01.1` lands).

---

## 2. Shared Dependencies

- **Mandatory:** `INFRA-06.3` (`AppController` query/flash helpers, `CampusClock`, `public/scripts/api-client.js`), `AUTH-03.1` (`Authorization`), `AUTH-05.1` (`AuditLogRepository`), `RES-01.1`/`RES-02.1` (`common_rooms`, `room_booking_rules`, `CommonRoomRepository`), `INFRA-07.1` (`UploadService`).
- **Optional future hook:** `NOTIF-01.1` (`NotificationService`) for in-app room-deactivation notices.
