# AGENTS.md — `notifications-comms` (`NOTIF`)

Local rules for resident/staff in-app notifications, shared cross-module notification delivery (`NotificationService`), staff-to-staff shift communication (`/staff/messages`), and CRON duty/notification reminders. Inherits all rules from root [`AGENTS.md`](../../../AGENTS.md), [`docs/contracts/http-contract.md`](../../contracts/http-contract.md), and [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md).

## Scope

- **Task ID prefix:** `NOTIF`
- **WdPAI criteria covered:** `#6`/`#10`/`#11`/`#12` PostgreSQL migrations/constraints/dump, `#20`/`#21`/`#22`/`#23` Sessions, RBAC, Validation, CSRF, `#26` Referential integrity (`ON DELETE CASCADE`/`SET NULL`), `#29` CRON & Mailpit e-mail reminders, `#30` Bilingual PL/EN UI.
- **Out of scope:** Real-time WebSockets / SSE push streams (explicitly out of MVP in root `AGENTS.md`), SMS/push mobile gateways, and student-to-student chat.

## Read before starting

- [`docs/product/prd.md`](../../product/prd.md)
- [`docs/database/schema.md`](../../database/schema.md) and [`docs/contracts/http-contract.md`](../../contracts/http-contract.md)
- [`docs/sections/auth-rbac/permissions.md`](../auth-rbac/permissions.md)
- [`docs/sections/platform-infra/architecture.md`](../platform-infra/architecture.md)
- Section docs: [`architecture.md`](./architecture.md) and [`notifications-comms_todo.md`](./notifications-comms_todo.md)

## Owned paths

- **Migrations:** `database/migrations/0014_init_notifications.sql`, `database/migrations/0015_init_staff_messages.sql` *(planned)*
- **Models:** `src/Model/Notification.php`, `src/Model/StaffMessage.php` *(planned)*
- **Repositories:** `src/Repository/NotificationRepository.php`, `src/Repository/StaffMessageRepository.php` *(planned)*
- **Services:** `src/Service/NotificationService.php`, `src/Service/StaffMessageService.php`, `src/Service/DutyCronService.php` *(planned; integrates with `CronJobRunner` & `ReservationCronService`)*
- **Controllers:** `src/controllers/NotificationController.php`, `src/controllers/StaffMessageController.php` *(planned)*
- **Views & CSS:** `public/views/notifications.html.php`, `public/views/staff-messages.html.php`, `public/css/notifications.css` *(planned)*

## Section rules

1. **Mandatory shared prerequisites:** Require `INFRA-06.3` (`AppController` flash/query helpers, `CampusClock`, `CronJobRunner`). Never duplicate advisory locking or `cron_runs` bookkeeping.
2. **Strict owner & staff RBAC:**
   - `/notifications` and `POST /notifications/{id}/read`: strictly owner-scoped via `Authorization::ACTION_NOTIFICATION_READ` (`['userId' => $notification->userId()]`); foreign IDs MUST return `403` (never leak foreign titles/bodies).
   - `/staff/messages` (`GET`/`POST`): strictly restricted to `porter`, `administration`, and `admin` via `Authorization::ACTION_STAFF_MESSAGE_USE` (`['dormitoryId' => $targetDormId]`). `student` MUST always receive `403`.
3. **Reusable `NotificationService` boundary:** Keep `NotificationService` lightweight and DI-injectable (`notifyUser()`, `notifyDormitoryResidents()`, `countUnread()`) so `RES`, `SCH`, `ADM`, and CRON jobs can emit in-app notifications without writing SQL against `notifications`.
4. **Safe internal `link_url` validation:** Validate `notifications.link_url` (when non-null) as a safe internal relative path (`/^\/(?!\/)/`, rejecting control bytes and backslashes) so clicking a notification can never trigger open redirects or `javascript:` XSS.
5. **Idempotent CRON reminders (`NOTIF-03.1`):** Mark `cleaning_duties.reminder_sent_at` only after delivery succeeds inside `FOR UPDATE SKIP LOCKED` transactions under `CronJobRunner`, guaranteeing zero duplicate reminders on immediate rerun.
