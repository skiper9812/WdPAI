# AGENTS.md — `schedules-info` (`SCH`)

Local rules for dormitory directory & contacts, announcements, cleaning duties, maintenance fault reports, and the live resident/staff dashboard aggregation (`DashboardService`). Inherits all rules from root [`AGENTS.md`](../../../AGENTS.md), [`docs/contracts/http-contract.md`](../../contracts/http-contract.md), and [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md).

## Scope

- **Task ID prefix:** `SCH`
- **WdPAI criteria covered:** `#4` Routing & query filters, `#6`/`#10`/`#11`/`#12` PostgreSQL migrations/constraints/dump, `#9` Semantic HTML partials, `#14` Vanilla JS (`dashboard.js`), `#20`/`#21`/`#22`/`#23` Sessions, RBAC, Validation, CSRF, `#25`/`#26` Triggers & referential integrity (`ON DELETE`), `#30` Bilingual PL/EN UI, `#34` Maintenance report photo upload (`SCH-04.1`).
- **Out of scope:** Financial/payment history, housing applications, room booking writes (owned by `reservations` / `RES`), notification delivery infrastructure (owned by `notifications-comms` / `NOTIF`), and admin user/room moderation (owned by `admin-panel` / `ADM`).

## Read before starting

- [`docs/product/prd.md`](../../product/prd.md)
- [`docs/database/schema.md`](../../database/schema.md) and [`docs/contracts/http-contract.md`](../../contracts/http-contract.md)
- [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md)
- [`docs/sections/reservations/architecture.md`](../reservations/architecture.md)
- Section docs: [`architecture.md`](./architecture.md) and [`schedules-info_todo.md`](./schedules-info_todo.md)

## Owned paths

- **Migrations:** `database/migrations/0010_extend_dormitories_contacts.sql`, `0011_init_announcements.sql`, `0012_init_cleaning_duties.sql`, `0013_init_maintenance_reports.sql` *(planned)*
- **Models & DTOs:** `src/Model/Announcement.php`, `src/Model/CleaningDuty.php`, `src/Model/MaintenanceReport.php`, `src/Model/AgendaItem.php` *(planned; extends `src/Model/Dormitory.php`)*
- **Repositories:** `src/Repository/AnnouncementRepository.php`, `src/Repository/CleaningDutyRepository.php`, `src/Repository/MaintenanceReportRepository.php` *(planned; extends `src/Repository/DormitoryRepository.php`)*
- **Services:** `src/Service/AnnouncementService.php`, `src/Service/CleaningDutyService.php`, `src/Service/MaintenanceReportService.php`, `src/Service/DashboardService.php` *(planned)*
- **Controllers:** `src/controllers/DormitoryController.php`, `src/controllers/AnnouncementController.php`, `src/controllers/DutyController.php`, `src/controllers/MaintenanceReportController.php` *(planned; wires `src/controllers/DashboardController.php`)*
- **Views, CSS & JS:** `public/views/dormitories.html.php`, `public/views/announcements.html.php`, `public/views/reports.html.php`, `public/css/schedules.css`, `public/scripts/dashboard.js` *(planned; wires live DB data into `public/views/partials/{schedule,rooms,sidebar}.php`)*

## Section rules

1. **Mandatory shared prerequisites:** All `SCH` steps require `INFRA-06.3` (`AppController::queryEnum()`, `queryDate()`, `setFlash()`/`pullFlash()`, `syncAuthenticatedUser()`, `CampusClock`, and `public/scripts/api-client.js`). Do not duplicate timezone constants or flash session logic.
2. **Default-deny RBAC:** Enforce `Authorization::can()` using exact canonical `$resource` keys from `permissions.md` (`dormitory.read`, `announcement.read`/`publish`, `duty.read`/`complete`/`manage`, `report.create`/`read`/`update-status`). Note `dormitoryId === null` on announcements means campus-wide (readable by all, publishable by `admin` only).
3. **Thin `DashboardController` via `DashboardService`:** `DashboardController::index()` MUST NOT inject 5+ repositories or assemble raw SQL directly. All aggregation for `main.html.php` lives in read-only `DashboardService` returning typed view models (`AgendaItem`, category room cards, dormitory contacts, announcements, unread badge count).
4. **Safe fault photo uploads (`SCH-04.1`):** Delegate all image validation, random naming, storage under `/uploads/reports/`, and rollback cleanup to `UploadService` (`INFRA-07.1`).
5. **Preserve Figma CSS & WCAG:** Keep existing Polish Figma CSS class names in `public/views/partials/{schedule,rooms,sidebar}.php` and `public/css/main.css` intact when wiring live DB data; build any dynamic DOM in `dashboard.js` exclusively via `textContent` / `document.createElement` (`api-client.js`).
6. **Migration & dump discipline:** Every new migration MUST reuse `set_updated_at()` on mutable tables, enforce explicit `ON DELETE` policies (`schema.md`), update `database/seed.sql`, and re-export UTF-8 LF `database/dump.sql`.
