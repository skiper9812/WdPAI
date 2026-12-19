# schedules-info todo

Section: `schedules-info` (`SCH`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: none · Branch: `feat/sch-01-dormitories-directory` (create branch from `main` before starting; complete mandatory `INFRA-06.3` first) · Next step: `SCH-01.1` (extend `dormitories` contacts migration + `/dormitories` directory).

## Steps

### SCH-01 Dormitory contact details & OSPK directory (`/dormitories`)
- [ ] SCH-01.1 Add migration `0010_extend_dormitories_contacts.sql` (`porter_phone`, `internal_phone`, `manager_name`, `office_hours`, `council_room`, `council_email`, `photo_path`, `updated_at` + `set_updated_at()` trigger), update `Dormitory` / `DormitoryRepository` / `database/seed.sql` / `database/dump.sql`, and implement SSR `GET /dormitories` (`ACTION_DORMITORY_READ`, `?campus=` filter)
  - Files: `database/migrations/0010_extend_dormitories_contacts.sql`, `database/seed.sql`, `database/dump.sql`, `src/Model/Dormitory.php`, `src/Repository/DormitoryRepository.php`, `src/controllers/DormitoryController.php`, `src/Container.php`, `public/index.php`, `public/views/dormitories.html.php`, `public/css/schedules.css`, `lang/pl.php`, `lang/en.php`, `docs/database/schema.md`, `docs/contracts/http-contract.md`
  - Done when: `bin/migrate.php --seed` is idempotent, `database/dump.sql` clean-imports cleanly, `/dormitories` displays live contact details for `DS-1`–`DS-4` in PL/EN and Light/Dark modes, and `php -l` passes
  - Depends on: `INFRA-06.3`, `AUTH-03.1`

### SCH-02 Dormitory & campus announcements (`/announcements`)
- [ ] SCH-02.1 Add migration `0011_init_announcements.sql`, `Announcement` model, `AnnouncementRepository`, `AnnouncementService`, and SSR `GET`/`POST /announcements` (`ACTION_ANNOUNCEMENT_READ`, `ACTION_ANNOUNCEMENT_PUBLISH` with CSRF + PRG `303`, `?dormitory=&category=` filters, `dormitory_id IS NULL` campus-wide publishing restricted to `admin`)
  - Files: `database/migrations/0011_init_announcements.sql`, `database/seed.sql`, `database/dump.sql`, `src/Model/Announcement.php`, `src/Repository/AnnouncementRepository.php`, `src/Service/AnnouncementService.php`, `src/controllers/AnnouncementController.php`, `src/Container.php`, `public/index.php`, `public/views/announcements.html.php`, `public/css/schedules.css`, `lang/pl.php`, `lang/en.php`, `docs/database/schema.md`, `docs/contracts/http-contract.md`
  - Done when: residents see campus-wide + own-dorm announcements, `administration` publishes for own dorm only, `admin` publishes for any dorm or campus-wide, and unauthorized `POST` returns `403`
  - Depends on: `INFRA-06.3`, `SCH-01.1`

### SCH-03 Resident cleaning duties (`cleaning_duties`)
- [ ] SCH-03.1 Add migration `0012_init_cleaning_duties.sql` (`users.segment` + `cleaning_duties` with `status CHECK ('pending','completed','verified')`, `reminder_sent_at`, and `set_updated_at()` trigger), `CleaningDuty*` classes, `POST /duties/{id}/complete` (`ACTION_DUTY_COMPLETE` + CSRF + PRG `303`), and staff duty assignment/verification (`ACTION_DUTY_MANAGE`)
  - Files: `database/migrations/0012_init_cleaning_duties.sql`, `database/seed.sql`, `database/dump.sql`, `src/Model/CleaningDuty.php`, `src/Repository/CleaningDutyRepository.php`, `src/Service/CleaningDutyService.php`, `src/controllers/DutyController.php`, `src/Container.php`, `public/index.php`, `lang/pl.php`, `lang/en.php`, `docs/database/schema.md`, `docs/contracts/http-contract.md`
  - Done when: assigned `student` can mark own duty `completed` (foreign duty -> `403`), `administration` (own dorm) / `admin` can assign and mark `verified`, and `porter` cannot complete/manage (`403`)
  - Depends on: `INFRA-06.3`, `SCH-01.1`

### SCH-04 Maintenance fault reports with photo upload (`/reports`)
- [ ] SCH-04.1 Add migration `0013_init_maintenance_reports.sql`, `MaintenanceReport*` classes, SSR `GET`/`POST /reports` (`multipart/form-data`, CSRF, optional photo upload via `UploadService::storeImage(..., 'reports')` with rollback cleanup), and `POST /reports/{id}/status` (`porter`/`administration`/`admin`, `ACTION_REPORT_UPDATE_STATUS`)
  - Files: `database/migrations/0013_init_maintenance_reports.sql`, `database/seed.sql`, `database/dump.sql`, `src/Model/MaintenanceReport.php`, `src/Repository/MaintenanceReportRepository.php`, `src/Service/MaintenanceReportService.php`, `src/controllers/MaintenanceReportController.php`, `src/Container.php`, `public/index.php`, `public/views/reports.html.php`, `public/css/schedules.css`, `lang/pl.php`, `lang/en.php`, `docs/database/schema.md`, `docs/contracts/http-contract.md`
  - Done when: residents can submit fault reports with valid JPEG/PNG/WebP photos (spoofed/oversized files rejected `422`), students see own reports only, and staff update report statuses within their dormitory scope
  - Depends on: `INFRA-06.3`, `INFRA-07.1`, `SCH-01.1`

### SCH-05 Two-stage live backend for main dashboard (`DashboardService` + `dashboard.js`)
- [ ] SCH-05.1 **Stage 1 — Core Live Dashboard (`RES` + Dormitory Contacts + Weekly Strip):** Create `AgendaItem` DTO, `DashboardService`, and external `defer` `public/scripts/dashboard.js` (using `api-client.js`); inject `DashboardService` into `DashboardController::index()` to replace static placeholders in `sidebar.php` (live porter/manager/office/council details from `SCH-01.1`), `rooms.php` (live common-room categories & today's availability counts from `ReservationService`), and `schedule.php` (live Mon–Sun week strip via `CampusClock` + user's confirmed reservations from `RES` + interactive filter pills and day-column filtering)
  - Files: `src/Model/AgendaItem.php`, `src/Service/DashboardService.php`, `src/controllers/DashboardController.php`, `src/Container.php`, `public/views/main.html.php`, `public/views/partials/schedule.php`, `public/views/partials/rooms.php`, `public/views/partials/sidebar.php`, `public/scripts/dashboard.js`, `public/css/main.css`, `lang/pl.php`, `lang/en.php`
  - Done when: `/` renders real dormitory contacts, real room availability from DB, and real upcoming reservations in the live Mon–Sun calendar with working client-side filters, zero FOUC, zero `innerHTML`, and `php -l` / `node --check` passing
  - Depends on: `INFRA-06.3`, `RES-05.2`, `SCH-01.1`
- [ ] SCH-05.2 **Stage 2 — Full Dashboard Aggregation (Announcements, Duties & Notification Badge):** Extend `DashboardService` and `dashboard.js` to feed live pinned/latest announcements (`SCH-02.1`) into `sidebar.php`, merge `CleaningDuty` rows (`SCH-03.1`) into `AgendaItem[]` inside `schedule.php` (enabling the `"Dyżury / Duties"` filter and completion action), and surface unread notification count (`NOTIF-01.1`, gracefully defaulting to `0` if absent)
  - Files: `src/Service/DashboardService.php`, `src/controllers/DashboardController.php`, `src/Container.php`, `public/views/partials/schedule.php`, `public/views/partials/sidebar.php`, `public/views/partials/navigation.php`, `public/scripts/dashboard.js`, `lang/pl.php`, `lang/en.php`
  - Done when: zero static sample items remain on `/`, announcements/duties/reservations all render from PostgreSQL according to caller role and dormitory, and empty states render cleanly using shared `partials/state-empty.php`
  - Depends on: `SCH-05.1`, `SCH-02.1`, `SCH-03.1` *(optional enhancement: `NOTIF-01.1`)*

## Open questions
- [ ] **Staff action buttons in `sidebar.php` (`"Zadzwoń na portiernię"` / `"Zgłoś gościa"`):** Decide during `SCH-05.1` whether `"Zadzwoń na portiernię"` becomes a `<a href="tel:...">` link using live `dormitories.porter_phone` and whether `"Zgłoś gościa"` links to `/reports` (or stays a disabled non-MVP placeholder like *Finanse*/*Wnioski*).

## Handoff log
### 2026-12-19 · Planning & Generalization Pass
- Done: Created `docs/sections/schedules-info/{AGENTS.md,architecture.md,schedules-info_todo.md}` covering `SCH-01` (dormitory contacts & `/dormitories`), `SCH-02` (`/announcements`), `SCH-03` (`cleaning_duties`), `SCH-04` (`/reports` + `UploadService('reports')`), and a two-stage live dashboard plan (`SCH-05.1` for `RES` + dormitory contacts + `CampusClock` weekly strip, followed by `SCH-05.2` for announcements + duties + unread badge).
- Next conversation needs to know: Complete mandatory `INFRA-06.3` first; then start `SCH-01.1` on branch `feat/sch-01-dormitories-directory`.
