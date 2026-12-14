# Product Requirements Document (PRD) — Portal Mieszkańca Domów Studenckich PK

> **Version:** 1.0 · **Product:** Portal Mieszkańca Domów Studenckich Politechniki Krakowskiej (OSPK Czyżyny) · **Owner:** Solo developer (WdPAI 26/27)

## Version history

| Version | Change | Reason |
| --- | --- | --- |
| 1.0 | Initial MVP scope, 4-role model, explicit exclusions, and course-criterion feature mapping | Phase 2 baseline aligned with WdPAI 26/27 evaluation criteria (`docs/product/evaluation-criteria.md`) and Figma prototype. |

## 1. Problem

- Dormitory life at Politechnika Krakowska (DS-1 Rumcajs, DS-2 Leon, DS-3 Bartek, DS-4 Balon in the Czyżyny campus) relies on fragmented channels: paper sign-up sheets at the porter's desk (*portiernia*) for laundry and common rooms, printed cleaning-duty rosters in corridors, bulletin boards for administrative announcements, and verbal/phone maintenance reporting.
- Residents lack a single up-to-date view of room availability, their upcoming bookings, segment cleaning duties, and urgent dormitory notices.
- Dormitory staff (porters, dormitory administration, and system administrators) lack a unified digital workflow to manage common-room bookings, publish notices, track maintenance issues with photographic evidence, communicate between shifts, and block abusive or moved-out accounts.

## 2. Goals and success metrics

| Goal | Success metric |
| --- | --- |
| Self-service common-room & laundry booking without double-booking | A resident reserves or cancels a laundry/recreation slot via Fetch API without full page reload; conflicting time slots are rejected transactionally with HTTP `409`. |
| Clear daily hub for resident duties, announcements, and fault reports | Authenticated residents see their own dormitory context, upcoming reservations, segment cleaning duties, notices, and can submit fault reports with a verified photo attachment. |
| Role-scoped staff operations and account governance | Porters, dormitory administration, and system admins perform only actions allowed by the server-side RBAC matrix (`docs/sections/auth-rbac/permissions.md`), including blocking/unblocking users via Fetch API. |
| Automated reminders & lifecycle hygiene | A scheduled CRON job sends upcoming reservation/duty reminder e-mails (Mailpit in dev) and expires overdue reservations idempotently with execution logs. |

**Non-goals for MVP:** online rent/deposit payments, formal academic-year housing applications, institutional SSO integration, or real-time WebSocket chat.

## 3. Users and core needs

Role identifiers are verified against `docker/db/init/002_create_users.sql` and must not be renamed without updating SQL migrations, the RBAC matrix, and HTTP contracts together.

| Role | Who | Primary need |
| --- | --- | --- |
| **Student** (`student`) | Resident accommodated in a PK dormitory | Reserve laundry and common rooms, track upcoming bookings and segment cleaning duties, read announcements, report room faults with photos, and receive notifications. |
| **Porter** (`porter`) | 24/7 front-desk staff (*portiernia*) assigned to a dormitory | Check active room reservations and key handovers, inspect resident/guest notices, acknowledge fault reports, and coordinate shift handoffs with staff. |
| **Administration** (`administration`) | Dormitory management office staff | Manage common-room catalog and photos, publish dormitory announcements, assign/verify cleaning duties, review maintenance reports, and moderate resident accounts. |
| **Admin** (`admin`) | System administrator of OSPK | Full governance across all dormitories: user and role management, account blocking/unblocking/deletion via Fetch API panel, global announcements, and operational oversight. |

## 4. MVP scope, course feature mapping, and exclusions

### In MVP

- **Authentication, registration, sessions & RBAC (`AUTH`):**
  - Dormitory-scoped login (`dormitory_id` + `identifier` + `password`) with `PASSWORD_ARGON2ID` hashing, session regeneration, secure cookie flags, login rate limiting, and audit logging.
  - Resident registration with server-side validation, CSRF protection, and welcome e-mail via SMTP/Mailpit. *(Account activation vs admin approval details are tracked as an open question in `docs/sections/auth-rbac/auth-rbac_todo.md`.)*
  - Safe `POST /logout` with CSRF verification, session destruction, and cookie expiration.
  - Server-side default-deny RBAC across all 4 roles (`student`, `porter`, `administration`, `admin`) and immediate `is_blocked` enforcement.
- **Dormitory directory & UI shell (`UI`, `SCH`):**
  - Figma-aligned dark/light UI (`data-theme` on `<html>`, `localStorage`, `prefers-color-scheme`, anti-FOUC bootstrap before CSS in `<head>`), responsive across mobile, tablet, and desktop (`>= 5` core views), WCAG 2.1 AA compliant.
  - Bilingual interface (**Polish `PL` + English `EN`**) driven by centralized PHP translation catalogs (`lang/pl.php`, `lang/en.php`) covering views, navigation, validation, and error messages.
  - Resident dashboard showing live user identity, dormitory details, upcoming bookings, duties, common rooms, and announcements.
- **Common-room & laundry reservations (`RES`):**
  - Browse common rooms and laundry facilities across OSPK dormitories (filterable by dormitory/category via query parameters).
  - Create, inspect, and cancel reservations asynchronously via **Fetch API** (`GET`/`POST`/`DELETE` returning JSON, with loading/empty/error states and PostgreSQL transactional overlap checks).
  - Administration/admin management of common-room definitions including **photo uploads**.
- **Schedules, duties, directory & maintenance reports (`SCH`):**
  - Resident weekly schedule combining reservations and segment cleaning duties (with completion confirmation).
  - Dormitory directory (addresses, porter phone numbers, office hours, regulations links) and administration announcements.
  - Maintenance / fault reporting by residents with optional **photo upload** attachment.
- **Notifications, staff communication, Mailpit & CRON (`NOTIF`, `INFRA`):**
  - In-app resident notifications and staff-to-staff operational messages (`porter`, `administration`, `admin`).
  - Transactional e-mail delivery via `MailService` over SMTP (Mailpit in local dev) for registration welcome and reservation/duty reminders.
  - Idempotent **CRON job** sending upcoming reservation/cleaning-duty reminders and automatically expiring overdue/unclaimed reservations with structured execution logs.
- **Administration panel (`ADM`):**
  - Admin user directory powered by **Fetch API** (`GET /api/admin/users`, `PATCH /api/admin/users/{id}/block`, `DELETE /api/admin/users/{id}` with CSRF header and role checks).
  - Management of rooms, announcements, and maintenance report statuses.

### Agreed WdPAI course feature mapping

| Course capability | Criterion | Portal Mieszkańca DS PK implementation |
| --- | --- | --- |
| **Photo upload** | #34 | Photos of common rooms (admin/administration) and fault/maintenance reports (residents), validated server-side (`finfo` MIME, size, extension), stored under a dedicated upload volume with random filenames; DB stores relative path only. |
| **CRON + Mailpit/SMTP** | #32, #33 | Scheduled CLI job sending reservation & cleaning-duty reminders via `MailService` (SMTP / Mailpit) and expiring overdue reservations; idempotent with run logging. Registration also triggers a welcome e-mail. |
| **Fetch API (AJAX)** | #15 | (1) Common-room & laundry reservations (`GET` availability/list, `POST` booking, `DELETE` cancel) and (2) Admin user management panel (`GET` users, `PATCH` block/unblock, `DELETE` user) without page reload. |
| **Bilingual UI (i18n)** | #30 | Centralized PHP catalogs `lang/pl.php` and `lang/en.php` served by a `Translator` service, switching both UI copy and validation/error messages cleanly. |

### Out of MVP (do not implement unless explicitly requested)

| Excluded feature | Reason | UI handling |
| --- | --- | --- |
| Financial management & rent payments (*Finanse i Opłaty*) | Out of solo one-semester scope; requires billing/payment gateway integration. | Existing Figma nav tabs and rent metric card stay non-functional placeholders until authorized. |
| Formal housing applications (*Wnioski i Formularze*) | Managed externally by university housing office (*Dział Spraw Studenckich*). | Existing Figma nav tab and recruitment link stay non-functional placeholders. |
| Microsoft 365 PK & `login.gov.pl` / mObywatel SSO | Requires institutional Azure AD / national eID registration unavailable for course projects. | Existing Figma SSO buttons on `/login` stay clearly marked non-functional placeholders. |
| Real-time WebSockets / live chat | Polling/SSR + Fetch API covers reservations and notifications without extra server daemons. | Standard HTTP SSR + Fetch API only. |

## 5. Core flows

1. **Resident onboarding & sign-in:** Resident registers (receiving a welcome e-mail in Mailpit) or logs in with dormitory + identifier + password -> server verifies Argon2id hash & `is_blocked = false`, regenerates session ID -> redirects (`303`) to `/` showing personalized resident data.
2. **Common-room / laundry booking:** Resident opens Reservations -> selects dormitory/room and time slot -> Fetch API `POST /api/reservations` runs a transactional conflict check in PostgreSQL -> updates the calendar/list in DOM without page reload (`201` on success, `409` on overlap).
3. **Fault reporting with photo:** Resident opens fault report form -> attaches a photo (JPEG/PNG/WebP) -> server validates size, real MIME (`finfo`), and extension, writes a random filename to the upload volume, stores the relative path in PostgreSQL -> visible to porter and administration.
4. **CRON reminder & expiry cycle:** Scheduled CRON script runs inside the `php` container -> marks overdue reservations as `expired`, finds upcoming bookings/duties not yet reminded, sends e-mails via `MailService` (Mailpit), records reminder timestamps and run log safely for idempotent reruns.
5. **Admin user moderation:** Admin opens `/admin/users` -> Fetch API `GET /api/admin/users` renders users via DOM API (`textContent`) -> Admin clicks Block/Unblock (`PATCH`) or Delete (`DELETE`) with `X-CSRF-Token` -> blocked user is denied on their very next request.

## 6. Key user stories

| Story | Priority | User-visible acceptance criterion |
| --- | --- | --- |
| As a resident, I want to reserve a laundry or recreation slot and see conflicts immediately so I never double-book a room. | Must | Booking updates the UI without full reload; overlapping slots return a localized conflict message (`409`) without altering existing bookings. |
| As a resident, I want to report a room fault with a photo so maintenance staff see the issue clearly. | Must | Valid image uploads render on the report detail view; invalid file types or oversized files are rejected with a localized validation error. |
| As a resident, I want to switch between Polish/English and Dark/Light modes without flicker so the portal is comfortable to use. | Must | Theme persists across reloads with zero FOUC; switching `PL`/`EN` translates navigation, forms, and error messages. |
| As an admin, I want to block or remove an account without reloading the page so revoked users immediately lose access. | Must | Fetch API `PATCH`/`DELETE` updates the row in place; the blocked user receives `403`/forced sign-out on their next request. |
| As a porter/administrator, I want upcoming bookings and duties reminded automatically and overdue bookings expired so schedules stay clean. | Must | Running the CRON command logs processed counts, delivers reminder messages in Mailpit, and does not send duplicates on immediate re-execution. |

## 7. Quality expectations

- **Clean OOP PHP 8.3 backend** (mandatory WdPAI pass condition): strict separation of Front Controller, Router, Controllers, Services, Models, Repositories/DAO, and Views; `declare(strict_types=1)` and PSR-12.
- **No frameworks or unapproved packages:** plain PHP 8.3, vanilla ES6+ JavaScript, custom CSS using `public/css/tokens.css`, PostgreSQL 18 via PDO prepared statements.
- **Security by design:** full Security Bingo (`A1–E5`) coverage documented with verifiable evidence, default-deny RBAC, CSRF on all state changes, escaped output, zero secrets committed.
- **Accessibility & responsiveness:** WCAG 2.1 AA keyboard navigation, visible focus, labels, alt text, and contrast across mobile (`375px`), tablet (`768px`), and desktop (`1280px+`) on at least 5 core views.
- **Reproducible delivery:** clean-clone startup via `docker compose up --build`, repeatable `.sql` import, PHPUnit tests (Phase 4), and production deployment via `compose.production.yaml` + `Caddyfile`.

## 8. Assumptions, constraints, and risks

- **Developer & timeline:** solo developer, WdPAI 26/27 semester (Labs 1–15).
- **Environment:** PHP runs exclusively inside Docker (`php:8.3-fpm-alpine`), PostgreSQL 18 in `db`, Nginx in `server`, local SMTP in `mailpit`.
- **Risks:**
  - *Scope creep from Figma prototype screens (`Finanse`, `Wnioski`, SSO)* -> keep non-MVP controls explicitly disabled/placeholder and track strict MVP boundaries in section `*_todo.md` files.
  - *Double-booking race conditions* -> enforce overlap checks inside PostgreSQL transactions (locking or exclusion constraints) rather than naive read-then-write PHP checks.
  - *Data loss on Docker restart* -> mount the `pg-data` named volume on the `db` service (currently unmounted in `docker-compose.yaml`; tracked in `INFRA-02`).
  - *Git squash penalty* -> enforce `--no-ff` / "Create a merge commit" via hooks and PR template.

## 9. Acceptance criteria for MVP release

1. Clean clone + `.env` from `.env.example` + `docker compose up --build` starts all services and loads schema + safe demo data.
2. Demo accounts for `student`, `porter`, `administration`, and `admin` authenticate via Argon2id, enforce role permissions (`401`/`403`), and log out cleanly via `POST /logout`.
3. End-to-end reservation booking/cancellation and admin user blocking work over Fetch API with JSON and CSRF protection.
4. Room/fault photo uploads, CRON reminders + overdue expiration, Mailpit e-mail capture, PL/EN translations, Dark/Light anti-FOUC theme, and WCAG audit pass verification.
5. PHPUnit tests pass, `README.md` covers all 14 required course sections (including Mermaid ERD, WCAG report, Security Bingo table, 5 mobile + 5 desktop screenshots), and production deployment is live and documented.

## 10. Domain glossary

| Term | Meaning |
| --- | --- |
| **OSPK** (*Osiedle Studenckie PK*) | Politechnika Krakowska Student Campus housing the dormitories (Czyżyny). |
| **DS** (*Dom Studencki*) | Student dormitory building (`DS-1 Rumcajs`, `DS-2 Leon`, `DS-3 Bartek`, `DS-4 Balon`). |
| **Portiernia** (`porter`) | 24/7 dormitory reception/front desk handling keys, guest registry, and emergency reports. |
| **Segment** | Shared dormitory suite (e.g., `4C2`) sharing a kitchen and bathroom with rotating resident cleaning duties (*dyżur czystości*). |
| **Identifier** (*Identyfikator kwaterunkowy*) | Login identifier unique within a dormitory (`(dormitory_id, identifier)`), such as student album number or staff login. |
| **Security Bingo (`A1–E5`)** | 5×5 WdPAI Lab 12 application-security checklist graded under Criterion 27. |
