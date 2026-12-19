# notifications-comms todo

Section: `notifications-comms` (`NOTIF`) · Archive: `history.md` *(created when completed tasks are archived)*.

## Current state
Task completed: none · Branch: `feat/notif-01-notifications-inbox` (create branch from `main` before starting; complete mandatory `INFRA-06.3` first) · Next step: `NOTIF-01.1` (notifications migration, reusable `NotificationService`, and `/notifications` inbox).

## Steps

### NOTIF-01 Resident/staff notification inbox & shared `NotificationService` (`/notifications`)
- [ ] NOTIF-01.1 Add migration `0014_init_notifications.sql` (with partial unread index), `Notification` model, `NotificationRepository`, reusable `NotificationService` (`notifyUser()`, `notifyDormitoryResidents()`, `countUnreadForUser()`, `markAsRead()` with safe internal `link_url` validation), and SSR `GET /notifications` + `POST /notifications/{id}/read` (`ACTION_NOTIFICATION_READ` + CSRF + PRG `303`)
  - Files: `database/migrations/0014_init_notifications.sql`, `database/seed.sql`, `database/dump.sql`, `src/Model/Notification.php`, `src/Repository/NotificationRepository.php`, `src/Service/NotificationService.php`, `src/controllers/NotificationController.php`, `src/Container.php`, `public/index.php`, `public/views/notifications.html.php`, `public/css/notifications.css`, `lang/pl.php`, `lang/en.php`, `docs/database/schema.md`, `docs/contracts/http-contract.md`
  - Done when: authenticated users view own notifications and mark them read (`303 /notifications`), foreign notification IDs return `403`, unsafe `link_url` values are rejected, and `NotificationService` is injectable from `Container` for `RES`/`SCH`/`ADM`/`CRON`
  - Depends on: `INFRA-06.3`, `AUTH-03.1`

### NOTIF-02 Staff-to-staff operational shift log (`/staff/messages`)
- [ ] NOTIF-02.1 Add migration `0015_init_staff_messages.sql`, `StaffMessage` model, `StaffMessageRepository`, `StaffMessageService`, and SSR `GET`/`POST /staff/messages` (`roles => ['porter', 'administration', 'admin']`, `ACTION_STAFF_MESSAGE_USE`, CSRF + PRG `303`)
  - Files: `database/migrations/0015_init_staff_messages.sql`, `database/seed.sql`, `database/dump.sql`, `src/Model/StaffMessage.php`, `src/Repository/StaffMessageRepository.php`, `src/Service/StaffMessageService.php`, `src/controllers/StaffMessageController.php`, `src/Container.php`, `public/index.php`, `public/views/staff-messages.html.php`, `public/css/notifications.css`, `lang/pl.php`, `lang/en.php`, `docs/database/schema.md`, `docs/contracts/http-contract.md`
  - Done when: `porter` and `administration` read/send operational messages scoped to own dormitory, `admin` can filter/send for any dormitory, and `student` receives `403` on both `GET` and `POST`
  - Depends on: `INFRA-06.3`, `AUTH-03.1`

### NOTIF-03 CRON cleaning-duty reminders & in-app notification delivery
- [ ] NOTIF-03.1 Implement `DutyCronService` on top of shared `CronJobRunner` (`INFRA-06.3`) for upcoming `cleaning_duties` (`reminder_sent_at`), wire in-app `NotificationService` delivery alongside `MailService` for both reservation and duty reminders, and verify zero-duplicate idempotency in Docker Compose `cron` service
  - Files: `src/Service/DutyCronService.php`, `src/Service/ReservationCronService.php`, `bin/cron-reservations.php`, `src/Container.php`, `lang/pl.php`, `lang/en.php`
  - Done when: manual CRON run delivers Mailpit e-mails + inserts in-app `notifications` for upcoming reservations and duties, logs both jobs cleanly in `cron_runs`, and immediate rerun produces `0` duplicates
  - Depends on: `INFRA-06.2`, `INFRA-06.3`, `SCH-03.1`, `NOTIF-01.1`

## Open questions
- [ ] **Bulk "Mark all as read" button (`NOTIF-01.1`):** Confirm adding `POST /notifications/read-all` (CSRF + PRG `303`) alongside per-item `POST /notifications/{id}/read` for better resident UX.

## Handoff log
### 2026-12-19 · Planning & Generalization Pass
- Done: Created `docs/sections/notifications-comms/{AGENTS.md,architecture.md,notifications-comms_todo.md}` with shared `NotificationService` (`NOTIF-01.1`), staff shift messaging (`NOTIF-02.1`), and `CronJobRunner`-based duty & in-app CRON reminders (`NOTIF-03.1`), all anchored on mandatory `INFRA-06.3`.
- Next conversation needs to know: Complete mandatory `INFRA-06.3` first; then start `NOTIF-01.1` on branch `feat/notif-01-notifications-inbox`.
