# Schedules, Info & Live Dashboard Architecture (`SCH`)

## Overview

Covers dormitory directory & porter/administration contacts, official announcements, resident cleaning duties, maintenance fault reporting (with optional photo upload), and the two-stage live backend behind `DashboardController::index()` (`public/views/main.html.php`).

---

## 1. Domain Submodules

### Dormitory Directory & Contact Details (`SCH-01.1`)
- **Migration (`0010_extend_dormitories_contacts.sql`):** Extends `dormitories` with `porter_phone`, `internal_phone`, `manager_name`, `office_hours`, `council_room`, `council_email`, `photo_path`, and `updated_at` (with `trg_dormitories_set_updated_at` -> `set_updated_at()`).
- **Flow:** `DormitoryController::index()` (`GET /dormitories`, `ACTION_DORMITORY_READ`, optional `?campus=` filter) renders `public/views/dormitories.html.php` using `DormitoryRepository` — replacing hardcoded porter/manager/council strings previously in `sidebar.php`.

### Announcements (`SCH-02.1`)
- **Migration (`0011_init_announcements.sql`):** `announcements` table (`dormitory_id REFERENCES dormitories(id) ON DELETE CASCADE` where `NULL` = campus-wide, `author_id REFERENCES users(id) ON DELETE SET NULL`, `title`, `body`, `category`, `is_pinned`, `published_at`, `created_at`, `updated_at` + `set_updated_at()`).
- **Flow:** `AnnouncementController` (`GET /announcements` with `?dormitory=&category=` via `AppController::queryEnum()`, `POST /announcements` + CSRF + `ACTION_ANNOUNCEMENT_PUBLISH` -> PRG `303 /announcements`). Optionally notifies targeted residents via `NotificationService` once `NOTIF-01.1` lands.

### Cleaning Duties (`SCH-03.1`)
- **Migration (`0012_init_cleaning_duties.sql`):** Adds optional `users.segment VARCHAR(20)` (if not already present) and `cleaning_duties` (`dormitory_id ON DELETE RESTRICT`, `assigned_user_id ON DELETE SET NULL`, `verified_by ON DELETE SET NULL`, `segment`, `due_date`, `status CHECK ('pending','completed','verified')`, `completed_at`, `reminder_sent_at`, `created_at`, `updated_at` + `set_updated_at()`).
- **Flow:** `DutyController` exposes `POST /duties/{id}/complete` (`ACTION_DUTY_COMPLETE`: assigned `student` or own-dorm `administration`/`admin` -> PRG `303`) and staff assignment/verification endpoints (`ACTION_DUTY_MANAGE`).

### Maintenance Fault Reports (`SCH-04.1`)
- **Migration (`0013_init_maintenance_reports.sql`):** `maintenance_reports` (`dormitory_id ON DELETE RESTRICT`, `reporter_id ON DELETE SET NULL`, `handled_by ON DELETE SET NULL`, `title`, `description`, `location`, `status CHECK ('open','in_progress','resolved','rejected')`, `photo_path`, `resolved_at`, `created_at`, `updated_at` + `set_updated_at()`).
- **Flow:** `MaintenanceReportController`:
  - `GET /reports`: `student` sees own reports (`reporter_id = caller.userId`); `porter`/`administration` see own dormitory; `admin` sees all (filterable by `?status=&dormitory=`).
  - `POST /reports` (`multipart/form-data`, CSRF, `ACTION_REPORT_CREATE`): validates input lengths, optionally stores photo via `UploadService::storeImage(..., 'reports')` (`INFRA-07.1`) with rollback cleanup on DB error, redirects `303 /reports`.
  - `POST /reports/{id}/status` (CSRF, `ACTION_REPORT_UPDATE_STATUS`): `porter`/`administration`/`admin` updates status (`in_progress`/`resolved`/`rejected`, setting `handled_by` and `resolved_at`), optionally triggers `NotificationService::notifyUser()` once `NOTIF-01.1` lands.

---

## 2. Two-Stage Live Dashboard (`SCH-05.1` & `SCH-05.2`)

`DashboardController::index()` stays thin by delegating data composition to read-only **`App\Service\DashboardService`** registered in `Container`:

- **Shared `AgendaItem` DTO (`src/Model/AgendaItem.php`):** Normalized read model for [`schedule.php`](../../../public/views/partials/schedule.php) representing any calendar entry (`type`: `'laundry' | 'recreation' | 'duty'`, `isMine: bool`, `date: 'Y-m-d'`, `timeLabel`, `durationLabel`, `status`, `title`, `location`, `actionUrl`, `actionLabel`).
- **Stage 1 (`SCH-05.1`) — Core Live Dashboard (`RES` + Dormitory Contacts):**
  - Wires `DashboardService` with `CampusClock`, `DormitoryRepository`, `CommonRoomRepository`, `ReservationRepository`, and `ReservationService`.
  - Replaces static placeholders in:
    - `sidebar.php` (top card): real dormitory porter phones (`internal_phone`, `porter_phone`), manager name, office hours, and council room/e-mail from `SCH-01.1`.
    - `rooms.php`: real category summary cards computed from active `common_rooms` & today's `ReservationService` availability (free slots / maintenance badges, real dormitory tags).
    - `schedule.php`: live Mon–Sun week strip computed via `CampusClock` with real dot indicators and user's confirmed upcoming reservations from `RES`, enhanced by external `defer` `public/scripts/dashboard.js` (client-side category filter pills + day-column selection using `api-client.js` helpers, zero `innerHTML`).
- **Stage 2 (`SCH-05.2`) — Full Dashboard Aggregation (Announcements, Duties & Notification Badge):**
  - Extends `DashboardService` with `AnnouncementRepository`, `CleaningDutyRepository`, and optional `NotificationRepository` (gracefully defaulting unread count to `0` if `NOTIF-01.1` is not yet deployed).
  - Replaces remaining placeholders in:
    - `sidebar.php` (bottom card): top 2–3 pinned/latest dormitory & campus-wide announcements from `SCH-02.1` + live alert dot.
    - `schedule.php`: merges `CleaningDuty` items (`SCH-03.1`) into `AgendaItem[]` so the `"Dyżury / Duties"` filter and weekly dots reflect real duties with inline completion CSRF action or link.
    - `navigation.php` / `mobile-nav.php`: optional unread notifications badge count once `NOTIF-01.1` is live.

---

## 3. Shared Dependencies

- **Mandatory:** `INFRA-06.3` (`AppController` query/flash/session helpers, `CampusClock`, `public/scripts/api-client.js`), `AUTH-03.1` (`Authorization`), `RES-05.2` (for `SCH-05.1`).
- **Task-specific:** `INFRA-07.1` (`UploadService`) for `SCH-04.1`; `NOTIF-01.1` (`NotificationService` / unread badge) as optional integration in `SCH-02.1`, `SCH-04.1`, and `SCH-05.2`.
