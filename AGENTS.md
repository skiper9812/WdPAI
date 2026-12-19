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

- **Exists (verified):** Docker Compose (`server`, `db`, `php`, `mailpit`, `pgadmin-wdpai`); Composer PSR-4 autoloader (`App\Controller\` -> `src/controllers/`, `App\` -> `src/`); front controller `public/index.php` (PHP session bootstrap with proxied-HTTPS `Secure` flag, DI Composition Root wiring, error/shutdown handlers); `src/Container.php` (lazy singleton DI container including `Authorization` & `AuthService`); `src/Auth/{Caller,Authorization}.php` (immutable per-request caller facts + pure default-deny 24-action × 4-role RBAC/ownership policy matching `permissions.md`); `src/Routing.php` (`GET`/`POST`/`PATCH`/`DELETE`/`HEAD`, typed `{id}` / regex `{name:regex}` params, query parsing, authoritative `enforceAccess()` guard running lazy per-request DB principal & `is_blocked` revalidation, default-on CSRF for `POST`/`PATCH`/`DELETE` across SSR forms and `/api/*` `X-CSRF-Token`, canonical `roles`, policy `action` via `Authorization::can()`, `$caller` controller injection, `setCallerResolver()` for tests, `405 Method Not Allowed` + `Allow`); `src/Http/{HttpException,ErrorHandler}.php` (localized Dual HTTP SSR + styled `403`/`404` pages + JSON `/api/*` errors & redacted `500` logging); `src/Service/Translator.php` + `lang/{pl,en}.php` (centralized 276-key PL/EN i18n catalog & session locale); `src/Service/{AuthService,AuthResult}.php` (`PASSWORD_ARGON2ID` hashing, transparent `password_needs_rehash()` upgrades, post-password `is_blocked` enforcement, session establishment/teardown, and per-request DB principal revalidation); `src/Database.php` (PDO factory + singleton, fail-fast env validation); incremental PostgreSQL 18 migration & dump pipeline (`src/Database/MigrationRunner.php`, CLI `bin/migrate.php` with `schema_migrations`, advisory lock, per-file transactions, `--status`/`--seed`/`--force`, `database/migrations/0001..0003` including `users.is_blocked` + `set_updated_at()` trigger, idempotent Argon2id `database/seed.sql`, and clean-import UTF-8 `database/dump.sql`); `AppController` (`Translator` + `Authorization` DI, session, `isHttpsRequest`, `caller`/`requireCaller`/`can`/`authorize`/`requireRole`/fail-closed `requireLogin`, `verifyCsrfToken`/`requireFormCsrf`/`requireApiCsrf`/`requireCsrf`, JSON/query helpers, `normalizeUserViewContext`, `render` injecting `$currentPath`/`$currentUser`); `LocaleController` (`POST /locale` + route/controller CSRF + open-redirect protection); `SecurityController` (DI `DormitoryRepository`/`AuthService`/`Translator`/`Authorization`, `GET`/`POST /login` with `403` inline CSRF/`account_blocked`, `422`, `401` + Argon2id rehash + CSRF rotation, `POST /logout` + `ACTION_AUTH_LOGOUT` + route/controller CSRF + cookie expiry + `303 /login`); `DashboardController` (DI `AuthService`/`Translator`/`Authorization`, live principal without `password_hash`, authenticated `/` and `/main` with `ACTION_DASHBOARD_VIEW` and `Cache-Control: no-store, private`); `DefaultController` (`notFound`, `forbidden`, localized fallback error pages); `Dormitory` & `User` models (with blocking fields, encapsulated hash, `withoutPasswordHash()`, redacted `__debugInfo()`) and DI repositories (`UserRepository::findForAuthentication()` vs `findAuthPrincipalById()` omitting `password_hash` per Security Bingo `C5`, plus `updatePasswordHash()`); initial SQL scripts `docker/db/init/001..003` (`dormitories`, base `users`, Argon2id demo seed); Figma-based localized login (zero inline JS, external `defer` `public/scripts/login.js`, `.sr-only` remember-me checkbox, `aria-invalid`/`aria-describedby` error wiring, disabled non-MVP SSO placeholders, `POST /locale` switcher beside `#theme-toggle`), bilingual authenticated dashboard views/partials (avatar-triggered `#profile-menu` dropdown with `POST /locale` + `POST /logout` CSRF forms enhanced by `public/scripts/nav-menu.js`, live user context, role-gated staff/admin links, disabled non-MVP Figma tabs, `DS-3 Bartek` synced with DB seed, top-level `<footer>` landmark), styled `403`/`404` views (`forbidden.html.php`, `not-found.html.php`, `partials/status-page.php`), reusable SSR/Fetch state partials (`partials/{flash,state-loading,state-empty,state-error}.php`), `public/views/layout.html.php` (`<meta name="csrf-token">`, dynamic `<html lang>`, pre-CSS anti-FOUC `public/scripts/theme-init.js`, deferred `public/scripts/theme.js` & conditional `public/scripts/nav-menu.js`), and `public/css/tokens.css` + `public/css/globals.css`; core docs, contracts, and initial 3 section folders (`platform-infra`, `auth-rbac`, `ui-shell`) in `docs/`; Antigravity hooks (`.agents/hooks.json`, `.agents/hooks/*.mjs`), 5 skills (`.agents/skills/*/SKILL.md`), and 4 canonical reviewer profiles (`.agents/subagents/*.md`); `.env.example`, `.gitignore`, `.geminiignore`, `.dockerignore`. *(All Lab 2 leftover routes, controllers, and views have been removed.)*
- **Planned (does not exist yet):** `/api/admin/*` user/room JSON controllers, login rate limiting/length caps/dummy verify/audit log (`AUTH-05`), CRON job (`INFRA-06.2`), photo uploads (`INFRA-07.1`), PHPUnit (`require-dev`, Phase 4), WCAG report, `compose.production.yaml` + `Caddyfile`, and full 14-section `README.md`. Do not import or describe planned items as existing.

> **Module inventory:** see `docs/project-status.md` for detailed integration status.

## Repository map

```text
public/         Web root: index.php (front controller), views/ (+ partials/), css/ (tokens.css, globals.css, ...), scripts/, img/
src/            PHP 8.3 OOP backend: Container.php, Routing.php, Database.php, Auth/, Database/, Http/, controllers/, Service/, Model/, Repository/
bin/            CLI entrypoints: migrate.php (incremental SQL migration & seed runner)
database/       PostgreSQL 18 schema & exports: migrations/ (0001..0002), seed.sql, dump.sql
lang/           Bilingual PL/EN translation catalogs: pl.php, en.php
docker/         Dockerfiles & config: nginx/ (nginx.conf), php/ (php:8.3-fpm-alpine), db/ (postgres:18-alpine, init/001..003)
.agents/        Antigravity native setup: hooks.json, hooks/*.mjs, skills/*/SKILL.md, subagents/*.md
docs/           product/, architecture.md, decisions.md, project-status.md, workflow-templates.md, database/, contracts/, sections/
```

## Commands & Definition of Done

PHP runs inside the Docker `php` container (do not assume host `php`). Antigravity hooks run on the host via Node.js.

- **Start / rebuild stack:** `docker compose up -d --build` (or `docker compose up -d`)
- **Validate Compose:** `docker compose config`
- **Current DoD (every PHP edit):**
  ```sh
  docker compose exec -T php php -l <changed-file.php>
  ```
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
| Reservations | `RES` | Common rooms & laundry catalog, booking/cancellation (Fetch API), conflict transactions, room photos | Incremental -> `docs/sections/reservations/` |
| Schedules & info | `SCH` | Resident schedule, cleaning duties, dormitory directory, announcements, documents | Incremental -> `docs/sections/schedules-info/` |
| Notifications & comms | `NOTIF` | Resident notifications, staff-to-staff messaging, Mailpit/CRON reminders | Incremental -> `docs/sections/notifications-comms/` |
| Admin panel | `ADM` | Admin/porter/administration management (users, blocking, rooms, moderation) | Incremental -> `docs/sections/admin-panel/` |
