# Notifications & Staff Communication Architecture (`NOTIF`)

## Overview

Provides the resident/staff in-app notification inbox (`/notifications`), a reusable cross-module `NotificationService` facade, shift-to-shift operational staff messaging (`/staff/messages`), and CRON-driven reminders for cleaning duties and in-app alerts.

---

## 1. Planned Submodules

### In-App Notifications & Shared `NotificationService` (`NOTIF-01.1`)
- **Migration (`0014_init_notifications.sql`):** `notifications` table:
  - `id BIGSERIAL PRIMARY KEY`
  - `user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE`
  - `type VARCHAR(40) NOT NULL` (`reservation_reminder`, `reservation_cancelled`, `duty_reminder`, `announcement`, `report_status`, `system`)
  - `title VARCHAR(160) NOT NULL`, `body TEXT NOT NULL`, `link_url VARCHAR(255) NULL` (validated internal relative path)
  - `read_at TIMESTAMPTZ NULL`, `created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP`
  - Partial index `idx_notifications_user_unread ON notifications(user_id, created_at DESC) WHERE read_at IS NULL` for fast navbar/dashboard badge counts.
- **Reusable `App\Service\NotificationService`:**
  - `notifyUser(int $userId, string $type, string $title, string $body, ?string $linkUrl = null, bool $alsoEmail = false): Notification`
  - `notifyDormitoryResidents(int $dormitoryId, string $type, string $title, string $body, ?string $linkUrl = null): int`
  - `countUnreadForUser(int $userId): int` (consumable by `DashboardService` / `navigation.php`)
  - `markAsRead(Caller $caller, int $notificationId): void` (enforces `ACTION_NOTIFICATION_READ`)
- **Controller & View:** `NotificationController` (`GET /notifications`, `POST /notifications/{id}/read`, optional `POST /notifications/read-all` with CSRF + PRG `303 /notifications`) + `public/views/notifications.html.php` (using `partials/flash.php` and `partials/state-empty.php`).

### Staff-to-Staff Shift Communication (`/staff/messages`, `NOTIF-02.1`)
- **Migration (`0015_init_staff_messages.sql`):** `staff_messages` table:
  - `dormitory_id BIGINT NOT NULL REFERENCES dormitories(id) ON DELETE CASCADE`
  - `sender_id BIGINT NULL REFERENCES users(id) ON DELETE SET NULL`
  - `recipient_id BIGINT NULL REFERENCES users(id) ON DELETE CASCADE` (`NULL` = dormitory staff channel shared across shifts)
  - `subject VARCHAR(160) NOT NULL`, `body TEXT NOT NULL`, `is_read BOOLEAN NOT NULL DEFAULT FALSE`, `created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP`
- **Access & Scoping:** Protected by route `roles => ['porter', 'administration', 'admin']` + `Authorization::ACTION_STAFF_MESSAGE_USE`:
  - `porter` and `administration` read/send exclusively within `caller.dormitoryId`.
  - `admin` may filter and post across any `DS-1`–`DS-4` dormitory.
  - `student` receives `403 Forbidden`.

### CRON Duty Reminders & In-App Notification Hook (`NOTIF-03.1`)
- Reuses `App\Service\CronJobRunner` extracted in `INFRA-06.3`:
  - Adds `DutyCronService` (`job_name = 'cleaning_duties'`) finding `cleaning_duties` where `status = 'pending'`, `due_date <= tomorrow` (via `CampusClock`), `assigned_user_id IS NOT NULL`, `users.is_blocked = FALSE`, and `reminder_sent_at IS NULL`; sends localized Mailpit e-mail + in-app notification via `NotificationService`, stamping `reminder_sent_at` atomically.
  - Extends `ReservationCronService` to also emit an in-app `reservation_reminder` notification via `NotificationService` alongside `MailService::send()`.
  - Invoked from `bin/cron-reservations.php` (or unified CLI `bin/cron-run.php` scheduled in Docker Compose `cron` service).

---

## 2. Shared Dependencies

- **Mandatory:** `INFRA-06.1` (`MailService`), `INFRA-06.2` (`cron_runs`), `INFRA-06.3` (`AppController` flash/query helpers, `CampusClock`, `CronJobRunner`), `AUTH-03.1` (`Authorization`).
- **For `NOTIF-03.1`:** `SCH-03.1` (`cleaning_duties`).
