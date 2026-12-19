# System Architecture — Portal Mieszkańca Domów Studenckich PK

Overview of the containerized modular-monolith architecture across sections. Each section's `docs/sections/<section>/architecture.md` covers local design decisions and owned files. Product scope and course criteria live in [`docs/product/prd.md`](./product/prd.md) and [`docs/product/evaluation-criteria.md`](./product/evaluation-criteria.md); accepted technical decisions live in [`docs/decisions.md`](./decisions.md).

---

## 1. Component diagram

> **Exists vs Planned:** Items marked `(planned)` do not exist in `src/` or `docker/` yet — see [`docs/project-status.md`](./project-status.md) for the exact live file inventory.

```text
┌──────────────────────────── Browser ────────────────────────────────┐
│  SSR HTML5 views (public/views/*.html.php + partials/)              │
│  Custom CSS (tokens.css, globals.css, login.css, main.css)          │
│  Vanilla ES6+ JS:                                                   │
│    • Anti-FOUC theme bootstrap (pre-CSS in <head>) + theme.js       │
│    • External defer modules: login.js, reservations.js,             │
│      admin-users.js (planned) calling /api/* via Fetch API          │
└───────────────────────────────┬─────────────────────────────────────┘
                                │ HTTP (dev :8080) / HTTPS via Caddy (prod, planned)
┌──────────────────── Nginx (docker/nginx/) ──────────────────────────┐
│  Serves static assets from /app/public/ (css, scripts, img, uploads)│
│  Forwards dynamic routes via try_files -> /index.php (FastCGI :9000)│
└───────────────────────────────┬─────────────────────────────────────┘
                                │ FastCGI (php:9000 on pg-network)
┌──────────────── PHP 8.3-FPM Application (public/ & src/) ───────────┐
│  Front Controller: public/index.php (session + error/shutdown hook) │
│  Composition Root / DI Container: src/Container.php                 │
│  Router & HTTP Errors: src/Routing.php, src/Http/ErrorHandler.php   │
│  Guards: Session, default-on CSRF (SSR + /api/* X-CSRF-Token),      │
│          per-request DB principal + is_blocked, 4-role Authorization│
│                                                                     │
│  Controllers (src/controllers/):                                    │
│    • SSR: SecurityController, DashboardController, LocaleController │
│    • REST JSON /api/*: ReservationsApi, AdminUsersApi (planned)     │
│  Services (src/Service/):                                           │
│    • Active: AuthService (+ AuthResult), Translator (lang/pl|en.php)│
│    • Planned: ReservationService, MailService,                      │
│      UploadService (finfo + volume), RateLimiter, AuditLog          │
│  Domain Models (src/Model/): Dormitory, User, ...                   │
│  Repositories / DAO (src/Repository/): PDO prepared statements      │
└───────┬───────────────────────┬────────────────────────┬────────────┘
        │ PDO (pg-network)      │ SMTP :1025 (planned)   │ Disk volume (planned)
┌───────▼──────────┐   ┌────────▼─────────┐    ┌─────────▼──────────┐
│  PostgreSQL 18   │   │ Mailpit (dev) /  │    │  Uploads volume    │
│  (service: db)   │   │ SMTP relay (prod)│    │  (non-executable)  │
└───────▲──────────┘   └────────▲─────────┘    └────────────────────┘
        │                       │
┌───────┴───────────────────────┴─────────────────────────────────────┐
│  CRON Job Runner (planned: bin/cron-reservations.php in php image)  │
│  • Expires overdue reservations • Sends upcoming booking/duty mail  │
└─────────────────────────────────────────────────────────────────────┘
```

- **Strict dependency direction:** `public/index.php` -> `Routing` -> `Controller` -> `Service` (planned) -> `Repository` -> `Database (PDO)`. Models (`src/Model/`) are pure value/entity objects free of PDO and HTTP globals. Views (`public/views/`) render escaped PHP variables and never run SQL or mutate session state.
- **Modular monolith:** All domain sections share one PHP codebase and one PostgreSQL 18 database, separated by namespaces, dedicated repositories/services, and section ownership rules in `docs/sections/<section>/AGENTS.md`.

---

## 2. Cross-section flows

| Flow | Path | Status | Sections |
| --- | --- | --- | --- |
| **Login & session bootstrap** | `GET/POST /login` -> `SecurityController` -> `AuthService` -> `UserRepository::findForAuthentication()` -> `PASSWORD_ARGON2ID` + transparent rehash + `is_blocked` check -> `session_regenerate_id(true)` + CSRF rotation -> `303 /` | Exists (rate-limit & audit queued in `AUTH-05`) | `auth-rbac`, `ui-shell` |
| **Safe logout** | `POST /logout` (Authenticated + CSRF) -> `AuthService::destroySession()` (clear `$_SESSION` + expire cookie) -> `303 /login` | Exists | `auth-rbac`, `ui-shell` |
| **Resident registration & welcome e-mail** | `GET/POST /register` (CSRF) -> server validation -> `PASSWORD_ARGON2ID` -> `UserRepository` -> `MailService` -> Mailpit (`:1025`) | Planned | `auth-rbac`, `platform-infra` |
| **Common-room & laundry reservations (Fetch API)** | `/reservations` SSR shell -> `fetch('/api/rooms?...')` + `fetch('/api/reservations', POST/DELETE + X-CSRF-Token)` -> transactional overlap check -> JSON `201`/`204`/`409` -> DOM update | Exists (`RES-01`–`RES-05`) | `reservations`, `ui-shell`, `auth-rbac` |
| **Admin user management & blocking (Fetch API)** | `/admin/users` SSR shell -> `fetch('/api/admin/users')` + `PATCH /{id}/block` / `DELETE /{id}` (`X-CSRF-Token`) -> RBAC check (`admin`) -> immediate session rejection for blocked user | Planned | `admin-panel`, `auth-rbac`, `ui-shell` |
| **Photo uploads (rooms & fault reports)** | Multipart `POST` (CSRF) -> `UploadService` (size, `finfo` MIME, allowlisted extension, random filename) -> uploads volume -> relative path stored in PostgreSQL | Planned | `platform-infra`, `reservations`, `schedules-info` |
| **CRON reminders & reservation expiry** | Scheduled `php bin/cron-reservations.php` -> expire overdue rows -> query unreminded bookings/duties -> `MailService` -> log run idempotently in `cron_runs` | Planned | `platform-infra`, `notifications-comms`, `reservations` |
| **Theme & PL/EN i18n** | Pre-CSS anti-FOUC script sets `<html data-theme>` -> `POST /locale` stores `pl`/`en` in session -> `Translator` loads `lang/pl.php` or `lang/en.php` for views, validation, and errors | Partial (`Translator`, `lang/pl\|en.php`, `POST /locale` exist; anti-FOUC fix & nav switcher planned in `UI-01`/`UI-03`) | `ui-shell`, `platform-infra` |

---

## 3. Key architectural decisions

Full ADR table with rejected alternatives lives in [`docs/decisions.md`](./decisions.md).

1. **Plain OOP PHP 8.3 MVC + Composition Root (ADR-002):** No web frameworks; controllers receive shared services and repositories from one Composition Root instantiated in `public/index.php` (satisfies mandatory OOP grading rule and Security Bingo `D1`).
2. **Dual HTTP contract — SSR + REST `/api/*` (ADR-004):** Traditional HTML pages use SSR templates with Post/Redirect/Get (`303 See Other`); interactive reservation and admin panels use JSON `/api/*` endpoints via Fetch API with `X-CSRF-Token`.
3. **Server-side sessions & default-deny RBAC (ADR-003, `auth-rbac`):** Sessions use PHP server storage with `HttpOnly`, `SameSite=Lax`, and `Secure` (on HTTPS). Every protected route checks authentication, `is_blocked`, role, and dormitory/resource ownership server-side.
4. **Argon2id password hashing (ADR-003):** Standardize on `PASSWORD_ARGON2ID` (verified in the running PHP 8.3 container before replacing the initial bcrypt demo hashes) with `password_verify()` and `password_needs_rehash()`.
5. **Centralized PL/EN PHP catalogs (ADR-006):** All user-facing copy, validation errors, and API error messages resolve through `lang/pl.php` and `lang/en.php` via a single `Translator` service.
6. **Dedicated non-executable upload storage & safe files:** Uploaded room and fault-report photos are validated with `finfo`, renamed randomly, stored outside `src/` in a mounted volume, and served with script execution disabled in Nginx.
7. **Production deployment separation:** Local development uses `docker-compose.yaml` (with Mailpit, pgAdmin, and bind mounts); production uses `compose.production.yaml` + `Caddyfile` (automatic HTTPS, `display_errors=0`, `--no-dev`, no pgAdmin/Mailpit exposed).

---

## 4. Data model & HTTP contracts

- **Physical schema & ERD:** [`docs/database/schema.md`](./database/schema.md) — currently **6 tables** (`dormitories`, `users`, `common_rooms`, `room_booking_rules`, `reservations`, `schema_migrations`) + `v_active_reservations` view managed via `database/migrations/`, `src/Database/MigrationRunner.php` + `bin/migrate.php`, idempotent `database/seed.sql`, clean-import `database/dump.sql`, and fresh-volume `docker/db/init/001..003`, with planned migrations extending to the full MVP schema.
- **HTTP & API contract:** [`docs/contracts/http-contract.md`](./contracts/http-contract.md) — live verified routes, target SSR/PRG/CSRF rules, and `/api/*` JSON envelope and status code rules.

---

## 5. Where knowledge goes

- **Always-on agent rules:** [`AGENTS.md`](../AGENTS.md)
- **Product scope & 36 graded criteria:** [`docs/product/prd.md`](./product/prd.md) and [`docs/product/evaluation-criteria.md`](./product/evaluation-criteria.md)
- **Accepted architectural decisions:** [`docs/decisions.md`](./decisions.md)
- **Verified code inventory (Exists vs Planned):** [`docs/project-status.md`](./project-status.md)
- **Todo & PR templates:** [`docs/workflow-templates.md`](./workflow-templates.md)
- **Database schema & ERD:** [`docs/database/schema.md`](./database/schema.md)
- **HTTP / REST contract:** [`docs/contracts/http-contract.md`](./contracts/http-contract.md)
- **Section rules, design, RBAC/security, and active step plans:** `docs/sections/<section>/AGENTS.md`, `architecture.md`, `<section>_todo.md` (plus `permissions.md` and `security.md` under `docs/sections/auth-rbac/`).
