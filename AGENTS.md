# AGENTS.md — Portal Mieszkańca Domów Studenckich PK

Single always-on source of truth for Antigravity (Gemini) in this repository. Section files in `docs/sections/<section>/AGENTS.md` add local rules and never relax a rule stated here.

## Project

**Portal Mieszkańca Domów Studenckich PK** (WdPAI 26/27 course project, solo developer) is a containerized modular-monolith web application for Politechnika Krakowska dormitory residents and staff, built with **plain PHP 8.3 (OOP MVC)**, **vanilla JavaScript (ES6+)**, **custom CSS**, **Nginx**, and **PostgreSQL 18 (PDO)** under Docker Compose.

- **Roles (verified in `docker/db/init/002_create_users.sql`):** `student`, `porter`, `administration`, `admin`. Never rename role IDs without updating SQL migrations, the permission matrix, and HTTP contracts together.
- **MVP scope:** resident/staff authentication (login, resident registration, `POST /logout`, account blocking), dormitory directory, common-room & laundry reservations (SSR + Fetch API), resident schedule/duties/announcements, notifications & staff communication, administration panel, photo uploads, Mailpit/SMTP e-mail, CRON job, PL/EN translations, WCAG compliance, Security Bingo (`A1–E5`), unit tests, and production deployment (`compose.production.yaml` + `Caddyfile`).
- **Out of MVP (do not implement unless explicitly requested):** financial management / payments (*Finanse i Opłaty*), formal housing applications (*Wnioski i Formularze*), Microsoft 365 PK / `login.gov.pl` SSO, and real-time WebSockets. Existing Figma UI controls for those areas stay non-functional placeholders until authorized.

## Sources of truth and priority

| Priority | Source | What it decides |
|---|---|---|
| 1 | `docs/product/prd.md` & `docs/product/evaluation-criteria.md` | MVP boundaries, domain rules, and all 36 graded WdPAI course criteria |
| 2 | `docs/decisions.md` | Accepted ADRs, rejected alternatives, and rationale |
| 3 | `docs/architecture.md`, `docs/contracts/http-contract.md`, `docs/database/schema.md` | Layer boundaries, SSR + REST `/api/*` contracts, and physical DB schema |
| 4 | `docs/sections/<section>/AGENTS.md` & `architecture.md` (`permissions.md`, `security.md`) | Section rules, owned paths, RBAC matrix, threat register |
| 5 | `docs/sections/<section>/<section>_todo.md` | Active step plan, open questions, latest handoff |

- **Verify docs against live code:** Documentation defines **intent and scope**, not live files. Always inspect `public/`, `src/`, and `docker/` before editing; report mismatches rather than blindly overwriting code.

## Exists vs planned

- **Exists (verified):** Docker Compose (`server`, `db`, `php`, `cron`, `mailpit`, `pgadmin-wdpai` + `pg-data` & `uploads-data` volumes); Composer PSR-4 autoloader (`App\Controller\` -> `src/controllers/`, `App\` -> `src/`); front controller `public/index.php` (PHP session bootstrap with proxied-HTTPS `Secure` flag, DI Composition Root wiring, error/shutdown handlers); `src/Container.php` (lazy singleton DI container including `Authorization`, `AuditLogRepository`, `RateLimiter`, `AuthService`, `ProfileService`, `AdminUserService`, `RoomRuleService`, `MailService`, `UploadService`, `CampusClock`, `CronJobRunner`, `ReservationService`, `ReservationCronService`); `src/Auth/{Caller,Authorization}.php` (immutable per-request caller facts + pure default-deny 25-action × 4-role RBAC/ownership policy matching `permissions.md`); `src/Routing.php` (`GET`/`POST`/`PATCH`/`DELETE`/`HEAD`, typed `{id}` / regex `{name:regex}` params, query parsing, authoritative `enforceAccess()` guard running lazy per-request DB principal, `is_blocked`, `email_verified_at`, & `session_version` revalidation, default-on CSRF for `POST`/`PATCH`/`DELETE` across SSR forms and `/api/*` `X-CSRF-Token`, canonical `roles`, policy `action` via `Authorization::can()`, `$caller` controller injection, `setCallerResolver()` for tests, `405 Method Not Allowed` + `Allow`); `src/Http/{HttpException,ErrorHandler}.php` (localized Dual HTTP SSR + styled `403`/`404` pages + JSON `/api/*` errors & `LogSanitizer`-redacted `500` logging); `src/Support/{CampusClock,LogSanitizer}.php` (injectable `Europe/Warsaw` clock + shared UTF-8-scrubbing & secret-redacting log sanitizer); `src/Service/Translator.php` + `lang/{pl,en}.php` (centralized 893-key PL/EN i18n catalog & session locale); `src/Service/{AuthService,AuthResult,RegistrationResult,RateLimiter,ProfileService,AdminUserService,RoomRuleService}.php` (`PASSWORD_ARGON2ID` hashing, transparent `password_needs_rehash()`, `/login` length/NUL/UTF-8 caps `422`, timing-safe dummy Argon2id verify, DB-backed rolling-window `429` + `Retry-After` rate limiting for login & profile password re-authentication, secret-free `auth_audit_logs` + `error_log` auditing, e-mail verification, password reset, magic login, `session_version` revocation, post-password `is_blocked` enforcement, self-service `/profile-settings` password change & transactional account self-deletion with last-active-`admin` and FK `409` safeguards, admin user moderation, and common-room availability/metadata/photo/rule management); `src/Service/MailService.php` (custom socket SMTP client for Mailpit/SMTP); `src/Service/UploadService.php` (safe JPEG/PNG/WebP photo validation & storage into `uploads-data` under `rooms`/`reports`, `5 MiB`/`4096×4096 px` caps, `finfo` + `getimagesize`, random filenames, traversal-/symlink-safe `delete()`/`isManagedPath()`, paired with hardened Nginx `/uploads/` static allowlist + `CSP: default-src 'none'; sandbox`); `src/Service/{CronJobRunner,ReservationService,ReservationCronService}.php` + `bin/cron-reservations.php` (shared PostgreSQL advisory-lock + `cron_runs` harness, transactional `SELECT ... FOR UPDATE` + `btree_gist` reservations, `room_booking_rules`, and idempotent CRON expiry/reminders); `src/Database.php` (PDO factory + singleton, fail-fast env validation); incremental PostgreSQL 18 migration & dump pipeline (`src/Database/MigrationRunner.php`, CLI `bin/migrate.php`, `bin/check-i18n.php`, `database/migrations/0001..0012` + `v_active_reservations` + `set_updated_at()` triggers, idempotent `database/seed.sql`, clean-import UTF-8 LF `database/dump.sql`); controllers (`AppController` with `queryEnum()`, `queryDate()`, unified PRG `setFlash()`/`pullFlash()`, `syncAuthenticatedUser()` returning `403 account_blocked` on `/api/*`, and `clientIpAddress()`/`clientUserAgent()`, `LocaleController`, `SecurityController`, `DashboardController`, `ProfileController`, `ReservationController`, `ApiReservationController`, `AdminController`, `ApiAdminController`, `AdminRoomController`, `DefaultController`), models (`Dormitory`, `User`, `CommonRoom`, `RoomBookingRule`, `Reservation`), and DI repositories (`DormitoryRepository`, `UserRepository`, `CommonRoomRepository`, `ReservationRepository`, `AuditLogRepository`); localized views & external `defer` JS (`login`, `register`, `forgot-password`, `reset-password`, `magic-login`, `main`, `profile-settings`, `reservations`, `admin-users`, `admin-rooms`, `403`/`404`, `layout.html.php` + anti-FOUC `theme-init.js`, shared `api-client.js` (`window.PortalApi` with `formatTemplate()` & `isSafeImageUrl()`/`resolveSafeImageUrl()`) for authenticated views, `tokens.css`, `globals.css`, `admin.css`); Polish 14-section `README.md` (with planned placeholders for Phase 4 artifacts), core docs, contracts, and all 8 section folders in `docs/sections/`; Antigravity hooks (`.agents/hooks.json`, `.agents/hooks/*.mjs`), 6 skills (`.agents/skills/*/SKILL.md`), 5 subagent profiles (`.agents/subagents/*.md`: 4 reviewers + `module-mentor`), and automation helpers (`.agents/scripts/{verify-dod,export-dump}.mjs`); `.env.example`, `.gitignore`, `.geminiignore`, `.dockerignore`.
- **Planned (does not exist yet):** `POST /admin/rooms/{id}/status` soft-deactivation (`ADM-02.3`), `schedules-info` (`SCH-01`–`SCH-05`), `notifications-comms` (`NOTIF-01`–`NOTIF-03`), PHPUnit (`INFRA-08.1` + `AUTH-06.1`), WCAG audit report & 5+5 screenshots (`UI-05`–`UI-06`), and `compose.production.yaml` + `Caddyfile` (`INFRA-09.1`). Do not import or describe planned items as existing.

> **Module inventory:** see `docs/project-status.md` for detailed integration status.

## Repository map

```text
public/         Web root: index.php (front controller), views/ (+ partials/), css/ (tokens.css, globals.css, ...), scripts/, img/
src/            PHP 8.3 OOP backend: Container.php, Routing.php, Database.php, Auth/, Database/, Http/, controllers/, Service/, Model/, Repository/
bin/            CLI entrypoints: migrate.php, cron-reservations.php, check-i18n.php
database/       PostgreSQL 18 schema & exports: migrations/ (0001..0012), seed.sql, dump.sql
lang/           Bilingual PL/EN translation catalogs: pl.php, en.php
docker/         Dockerfiles & config: nginx/ (nginx.conf), php/ (php:8.3-fpm-alpine), db/ (postgres:18-alpine, init/001..003)
.agents/        Antigravity native setup: hooks.json, hooks/*.mjs, scripts/*.mjs, skills/*/SKILL.md, subagents/*.md
docs/           product/, architecture.md, decisions.md, project-status.md, workflow-templates.md, database/, contracts/, sections/
```

## Commands & Definition of Done

PHP runs inside the Docker `php` container (do not assume host `php`). Antigravity hooks run on the host via Node.js.

- **Start / rebuild stack:** `docker compose up -d --build` (or `docker compose up -d`)
- **Validate Compose:** `docker compose config`
- **Current DoD (every edit — unified runner or targeted lint):**
  ```sh
  node .agents/scripts/verify-dod.mjs
  docker compose exec -T php php -l <changed-file.php>
  ```
- **Safe UTF-8 LF DB dump export:** `node .agents/scripts/export-dump.mjs` (never use Windows PowerShell `>` redirection)
- **Phase 4 DoD (pre-approved Option A):** add `phpunit/phpunit` via Composer `require-dev` (updating local `docker-compose.yaml` to install dev deps while keeping `--no-dev` in production) and run `docker compose exec -T php vendor/bin/phpunit`.
- **UI/route verification:** check affected routes on `http://localhost:8080` (valid response + `403`/`404`, dark/light mode, mobile/tablet/desktop) when views or routes change.
- **Honest reporting:** report exact commands run, results, and anything skipped (e.g. Docker container stopped). Never claim a check passed if it was not executed.

## Session workflow

One Antigravity conversation implements one step of one section todo file. Start a new conversation for a new step.

1. **Read startup context:** `.agents/hooks/session-start.mjs` injects the current Git branch, dirty file count, and active `## Current state` from `docs/sections/*/*_todo.md`.
2. **Load minimal context:** open only the target section's `AGENTS.md`, `architecture.md`, active sections of `<section>_todo.md`, and relevant contract files. Do **not** open `history.md` unless tracing past decisions or regressions.
3. **Verify before editing:** inspect the real code files involved; flag mismatches or missing prerequisites instead of guessing.
4. **Implement one step:** touch only the step's files. If scope expands, stop and split the work in `<section>_todo.md`.
5. **Verify & review:** run DoD checks; for auth/security, contract, or UI changes, run the relevant reviewer playbook in `.agents/subagents/`.
6. **Hand off:** tick the step, update `## Current state` cleanly (no `~~...~~` lines), append a concise `## Handoff log` entry (archive completed items to `history.md` when `*_todo.md` exceeds ~15 KB), and propose exact Git commit commands.

## Non-negotiable rules

1. **Plain OOP PHP 8.3, vanilla JS, custom CSS.** No frameworks (Laravel, React, Vue, Bootstrap, Tailwind) and no unapproved Composer/npm packages. Use `declare(strict_types=1)` and PSR-12. Backend must be cleanly object-oriented (mandatory course pass condition): keep routing, controllers, services, models, repositories, and views separated.
2. **PDO prepared statements & Dependency Injection.** Bind all runtime SQL values (`PDO::ATTR_EMULATE_PREPARES => false`); allowlist any dynamic identifiers; avoid `SELECT *` for auth/user queries; wrap multi-write invariants in transactions. Compose shared repositories/services once at the application edge (Security Bingo `D1`) rather than instantiating them inside action methods.
3. **Server-side RBAC (default deny) & Sessions.** Never treat hidden UI elements or client-supplied roles as authorization. Enforce role + dormitory/resource ownership server-side (`401`/`403`). Configure session cookies centrally in `public/index.php` (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS), call `session_regenerate_id(true)` on login, and destroy session + expire cookie on `POST /logout`.
4. **Password hashing & Security Bingo (`A1–E5`).** Standardize on `password_hash(..., PASSWORD_ARGON2ID)` (verify `defined('PASSWORD_ARGON2ID')` inside the running `php` container before replacing the initial bcrypt demo hashes) and `password_verify()`. Never store plaintext/reversible passwords, never reveal account existence on login, enforce input length & password strength rules, rate-limit failed attempts, and audit-log failures without secrets.
5. **CSRF & XSS protection.** Require CSRF tokens on every state-changing form (`POST`) and `X-CSRF-Token` on every state-changing Fetch API request (`POST`/`PATCH`/`DELETE`). Escape all dynamic HTML output with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`. Load page JS from external `defer` files and build dynamic DOM with `textContent`, never raw unescaped `innerHTML`.
6. **Dual HTTP contract (SSR + REST).** Use Post/Redirect/Get (`303 See Other`) for traditional forms; use `application/json` responses (`{ "data": ... }` / `{ "error": "..." }` or `204 No Content`) with accurate HTTP status codes (`400`/`401`/`403`/`404`/`409`/`422`) for `/api/*` endpoints. Never expose stack traces, SQL errors, paths, or secrets to end users (`display_errors=0` in production).
7. **Safe file uploads.** Validate size, real MIME type (`finfo`), and allowed extension server-side; assign a random unique filename; store outside executable source code in a dedicated Docker volume/upload path; save only the relative path/URL in PostgreSQL.
8. **Figma design tokens, themes & WCAG.** Preserve the Figma visual direction and `public/css/tokens.css` variables for light and dark modes (`data-theme` on `<html>`, `localStorage`, `prefers-color-scheme`, anti-FOUC script placed before CSS in `<head>`). Ensure mobile/tablet/desktop responsiveness and WCAG keyboard, label, and contrast compliance.
9. **English code, bilingual UI (`PL` + `EN`).** Files, identifiers, comments, technical docs, commits, and GitHub Pull Request titles are **English** (keep legacy Figma Polish CSS class names untouched until refactored; write all new classes/identifiers in English). GitHub Pull Request descriptions are written in **Polish**. User-facing UI must support **Polish and English** via a centralized translation catalog including validation and error messages (course Criterion 30).
10. **Secrets & destructive-action guardrails.** Never read, print, log, or commit `.env` files, private keys, or credentials (`.env.example` placeholders only). Never run destructive DB or Docker volume commands (`DROP`, `TRUNCATE`, `docker compose down -v`) without explicit owner confirmation.

## Git

Agents **never** commit, push, merge, rebase, switch branches, or open PRs (enforced by `.agents/hooks/guard-commands.mjs`). Always propose exact `git add <specific files>` and `git commit -m "..."` commands (never `git add -A` or `git add .`).

- **Commit format:** Conventional Commits (`feat`, `fix`, `refactor`, `test`, `docs`, `chore`; English, lowercase, imperative, optional scope, e.g. `feat(auth): enforce POST logout with CSRF`).
- **Branches & PRs (graded course rule):** Branch from `main` as `<type>/<task-id>-<short-name>` (e.g. `chore/infra-01-ai-workflow`, `feat/auth-01-logout-csrf`). Keep PR titles and Conventional Commit messages in **English**, and write PR descriptions in **Polish** (see `docs/workflow-templates.md`). Merge into `main` via GitHub Pull Request using **Create a merge commit** (or `git merge --no-ff`). **NEVER squash commits** (`Squash and merge` and `git rebase -i` squashing are forbidden) and never force-push `main`.

## Sections

| Section | Task ID prefix | Scope | Status / Folder |
|---|---|---|---|
| Platform & infra | `INFRA` | Docker, Compose/Deploy, DI, Routing, migrations/dump, Mailpit, CRON, i18n, PHPUnit, README | Active -> `docs/sections/platform-infra/` |
| Auth & RBAC | `AUTH` | Login, registration, `POST /logout`, sessions, CSRF, 4 roles, `is_blocked`, Security Bingo | Active -> `docs/sections/auth-rbac/` |
| UI shell | `UI` | Layout, anti-FOUC theme, `tokens.css`, responsive views (5+5), WCAG, i18n UI | Active -> `docs/sections/ui-shell/` |
| Reservations | `RES` | Common rooms & laundry catalog, booking/cancellation (Fetch API), conflict transactions | Active -> `docs/sections/reservations/` |
| Schedules & info | `SCH` | Dormitory directory, announcements, cleaning duties, maintenance reports, two-stage live dashboard (`DashboardService`) | Active -> `docs/sections/schedules-info/` |
| Notifications & comms | `NOTIF` | Resident notifications (`NotificationService`), staff-to-staff shift messaging, CRON reminders | Active -> `docs/sections/notifications-comms/` |
| Admin panel | `ADM` | Admin/administration management (users, blocking, room availability/rules, room photos, soft-deactivation) | Active -> `docs/sections/admin-panel/` |
| Profile settings | `PROF` | Avatar-menu `/profile-settings` workspace (password change, safe self-deletion, extensible preferences) | Active -> `docs/sections/profile-settings/` |
