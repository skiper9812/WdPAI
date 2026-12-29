# WdPAI Evaluation Criteria & Lab Matrix

> **Sources:** [WdPAI Evaluation Criteria (`content/39`)](https://ii.pk.edu.pl/~awidlak/content/39) · [WdPAI 26/27 Subject & Labs 1–15 (`subject/16`)](https://ii.pk.edu.pl/~awidlak/subject/16) · **Verified:** 2026-12-14

## 1. Mandatory pass condition & grading scale

> **Hard pass condition (Warunek konieczny):** The backend **must be written in an object-oriented way (OOP)**. A project with a procedural/structural backend receives **`2.0`** automatically and the remaining criteria are not scored. Wrapping standalone functions inside arbitrary classes does not satisfy OOP.

- **36 criteria**, each scored `1` pt (working, verifiable, demonstrated), `0.5` pt (incomplete, unstable, or poorly documented), or `0` pts (missing, broken, or not demonstrable).
- Percentage formula: `(earned_points / 36) × 100%`.

| Points | Percentage | Grade |
| --- | --- | --- |
| `34 – 36` | `94 – 100%` | **5.0** |
| `29.5 – 33.5` | `81 – 93%` | **4.5** |
| `26 – 29` | `71 – 80%` | **4.0** |
| `22 – 25.5` | `61 – 70%` | **3.5** |
| `18.5 – 21.5` | `51 – 60%` | **3.0** |
| `0 – 18` | `< 51%` | **2.0** |

## 2. Full 36-criterion traceability matrix

Status legend (verified against live code): **Exists** (working and meets full 1-pt bar), **Partial** (foundation exists, gaps remain), **Planned** (not yet implemented).

| # | Criterion (Official PL) | 1-point condition (summary) | Lab | Portal Mieszkańca DS PK implementation & demo evidence | Section | Status |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | **Dokumentacja w README.md** | Complete 14-section README: problem, features, setup, requirements, demo creds, real screenshots (5 mobile + 5 web), app flow, architecture, Mermaid ERD, tests, WCAG, Security Bingo, CRON/mail, deploy link. | 1, 14, 15 | Root `README.md` currently contains `"# WdPAI"` only; full 14-section README built as features stabilize (`INFRA-09`). | `INFRA` | Planned |
| 2 | **Docker** | Reproducible `docker compose up --build`; service-name networking; PostgreSQL data persisted in volume; ports & env vars documented; works on clean environment. | 1, 13, 14 | `docker-compose.yaml` runs `server`, `db`, `php`, `mailpit`, `pgadmin-wdpai` on `pg-network` with `pg-data:/var/lib/postgresql`, `db` healthcheck, `depends_on`, `APP_ENV`/`MAIL_*` passthrough, `.dockerignore`, hardened `portal.ini` + `entrypoint.sh`, and hardened `nginx.conf`. **Gap:** full setup/port docs in `README.md` (`INFRA-09.2`). | `INFRA` | Partial |
| 3 | **Architektura aplikacji** | Clear separation of responsibilities (MVC); README documents layers and dependency direction; controllers do not mix SQL, HTML, and business logic. | 2, 8 | MVC layers (`public/index.php`, `Routing`, `controllers/`, `Model/`, `Repository/`, `public/views/`). **Gap:** add `Service/` layer, DI composition root, and remove direct `new Repository()` calls in controllers. | `INFRA` | Partial |
| 4 | **Routing** | HTTP method + path matching; static route, regex pattern, validated path `{id}` parameter, useful query parameter; invalid/missing IDs return controlled `400` or `404`. | 2, 6, 11 | `src/Routing.php` supports `GET`/`POST` and numeric `{id}`. **Gap:** add `PATCH`/`DELETE`, explicit regex & query-param routes (e.g., `/rooms?dormitory=...&category=...`), controlled `400`/`404`/`405`. | `INFRA` | Partial |
| 5 | **Obiektowy backend** | Classes, objects, encapsulation, strict types, clear interfaces between controllers/services/repositories; procedural code limited to entry point & config. | 6, 8 | `declare(strict_types=1)`, PSR-4 autoloading, typed `User`/`Dormitory` models and repositories. **Gap:** introduce Service layer, interfaces where useful, and DI composition root. | `INFRA` | Partial |
| 6 | **Diagram ERD w Mermaid** | Up-to-date Mermaid `erDiagram` directly in `README.md` showing tables, PKs, FKs, key columns, and cardinalities matching the physical DB schema. | 7, 14 | Drafted in `docs/database/schema.md`; must be mirrored and kept synced in `README.md` as migrations land. | `INFRA` | Partial |
| 7 | **Git** | Systematic small logical commits, clear Conventional Commit messages, no single bulk commit, working code merged to `main` via PR **Create a merge commit** (never squash). | 1, 15 | Branch-per-task workflow + `.agents/hooks/guard-commands.mjs` blocking squash/force-push. | `INFRA` | Partial |
| 8 | **Realizacja tematu** | Matches registered topic, executes core resident & staff end-to-end flows with real DB persistence (not static mockups). | 1–15 | Login reads real DB (`dormitories`, `users`), but dashboard partials are currently static HTML; full reservations, duties, announcements, reports, and admin panel planned. | All | Partial |
| 9 | **HTML** | Semantic valid HTML5; shared layout/header/nav/footer partials; labeled forms, proper input types, clear error messages. | 2, 3, 6 | Shared `layout.html.php` + 7 partials in `public/views/partials/`. **Gap:** fix hidden checkbox in `login.html.php`, add `aria-describedby`/`aria-invalid`, wire live forms. | `UI` | Partial |
| 10 | **PostgreSQL** | Real PostgreSQL usage; externalized env config; parameterized PDO queries; controlled mapping to objects; demonstrable live query. | 7, 8 | PostgreSQL 18 + PDO (`ATTR_EMULATE_PREPARES => false`) in `src/Database.php` (fail-fast env validation, zero fallback creds), `UserRepository`, `DormitoryRepository`. | `INFRA` | Exists |
| 11 | **Złożoność bazy danych** | Multiple related normalized tables, proper PK/FK/CHECK/UNIQUE constraints, appropriate column types, no obvious redundancy or anomalies. | 7 | Currently only 2 tables (`dormitories`, `users`). Target MVP adds `common_rooms`, `reservations`, `cleaning_duties`, `announcements`, `maintenance_reports`, `notifications`, `staff_messages`, `auth_audit_logs`, `cron_runs`. | `INFRA` | Partial |
| 12 | **Eksport bazy do pliku .sql** | Up-to-date `.sql` dump in repo recreating schema + safe demo data; clean import on an empty DB without real personal data or secrets. | 7, 14 | Only initial `docker/db/init/001..003` exist; full clean-import `database/dump.sql` + migration runner planned (`INFRA-04`). | `INFRA` | Planned |
| 13 | **PHP** | Modern supported PHP 8.3, strict type declarations, proper error handling, zero warnings/notices in normal flows. | 6, 8 | PHP 8.3-FPM Alpine with `declare(strict_types=1)`. **Gap:** centralized exception/error handling (`display_errors=0` in prod), remove Lab 2 leftovers and debug payloads. | `INFRA` | Partial |
| 14 | **JavaScript** | Real client-side behavior: form validation, event handling, intentional DOM manipulation; modular external `defer` scripts (not one pasted snippet). | 10 | `public/scripts/theme.js` exists; `login.html.php` has inline `<script>` (must move to external `defer` `/scripts/login.js`); modular scripts for reservations, admin users, forms planned. | `UI` | Partial |
| 15 | **Fetch API (AJAX)** | At least one justified `GET` and `POST` (plus `PATCH`/`DELETE`) via Fetch API without reload; handles JSON, HTTP statuses, loading/success/error states, DOM updates. | 11 | Planned for (1) common-room/laundry reservations (`RES`) and (2) admin user management & blocking (`ADM`, matching Lab 11). | `RES`, `ADM` | Planned |
| 16 | **Design** | Cohesive, readable, domain-appropriate UI with consistent typography, palette, spacing, and components; styles in CSS sheets (no ad-hoc inline styles). | 3, 5 | Figma-based `tokens.css`, `globals.css`, `login.css`, `main.css` implemented; extend cleanly to new views without inline styles. | `UI` | Partial |
| 17 | **Responsywność** | At least 5 key views work cleanly on mobile, tablet, and desktop with no horizontal overflow or overlapping elements. | 3, 5 | Login & dashboard have responsive breakpoints (`360px`/`860px`/`1120px`); extend & verify across >= 5 MVP views (`login`, `dashboard`, `reservations`, `schedule/duties`, `maintenance/admin`). | `UI` | Partial |
| 18 | **Tryb dark/light mode** | `data-theme` on `<html>`, persisted in `localStorage`, initial fallback to `prefers-color-scheme`, short script in `<head>` **before CSS** preventing FOUC. | 5 | `tokens.css` & `theme.js` implement `data-theme` + `localStorage` + `prefers-color-scheme`. **Gap:** `theme.js` is currently loaded *after* CSS in `layout.html.php` (causes FOUC); move anti-FOUC script before CSS (`UI-01`). | `UI` | Partial |
| 19 | **Zgodność z WCAG** | Full keyboard operability, visible focus, image `alt`, form labels, sufficient contrast; README contains Lighthouse/axe/WAVE report with date, score, screenshot, and fixed issues. | 5, 14 | Partial (`aria-label` on buttons, `button:focus-visible`). **Gap:** hidden checkbox in `login.html.php`, `a:focus-visible`, skip link, contrast check, formal Lighthouse/axe/WAVE audit report (`UI-05`, `UI-06`). | `UI` | Partial |
| 20 | **Logowanie** | DB-backed login, non-plaintext password verification (`password_verify`), safe generic error messages, redirect & identity restoration on success. | 9 | Implemented in `SecurityController::login()` + `UserRepository`. **Gap:** migrate bcrypt demo hashes to `PASSWORD_ARGON2ID`, add `is_blocked` check, rate limit, timing-safe dummy verify, remove `$debugPayload`. | `AUTH` | Partial |
| 21 | **Sesja użytkownika** | Auth state persists across pages; `session_regenerate_id(true)` on login; secure cookie flags (`HttpOnly`, `SameSite`, `Secure` on HTTPS); client data never trusted for permissions. | 9, 12 | `public/index.php` sets cookie params (`httponly`, `samesite=Lax`, `secure=$isHttps`) and `SecurityController` regenerates ID. **Gap:** per-request DB revalidation (`role`, `is_blocked`) and `DashboardController` auth guard. | `AUTH` | Partial |
| 22 | **Uprawnienia użytkowników** | Backend enforces permissions before every protected operation (hiding HTML buttons is not security); unauthorized direct requests return `401` or `403`. | 9, 12 | `AppController::requireLogin()` exists but is **not called** by `DashboardController`; default-deny RBAC guard + ownership checks planned (`AUTH-01`, `AUTH-03`). | `AUTH` | Planned |
| 23 | **Role użytkowników** | At least 2 meaningful roles persisted in DB / enforced by backend, demonstrable on separate accounts. | 9 | 4 roles (`student`, `porter`, `administration`, `admin`) exist in `002_create_users.sql` and `003_seed_demo.sql`. **Gap:** enforce distinct capabilities across routes and UI views. | `AUTH` | Partial |
| 24 | **Wylogowywanie** | Invalidates session data and expires session cookie; pressing Back or replaying protected URLs does not restore access. | 9, 12 | Currently `GET /logout` destroys session without CSRF, without expiring cookie, and uses `302`. **Gap:** switch to `POST /logout` + CSRF + cookie expiration + `Cache-Control: no-store` (`AUTH-01`). | `AUTH` | Partial |
| 25 | **Widoki, wyzwalacze, funkcje lub transakcje** | At least one PostgreSQL view, trigger, function, or transaction driven by a real domain scenario, committed in migrations/dump and shown in demo. | 7, 8 | Planned: transactional reservation booking (conflict lock/check), PostgreSQL `updated_at` trigger + reporting view (`v_active_reservations` / dormitory availability summary) in migrations & dump. | `INFRA`, `RES` | Planned |
| 26 | **Akcje na referencjach** | SQL `JOIN` queries across related tables + deliberate `ON DELETE` / `ON UPDATE` foreign-key actions (`RESTRICT`/`CASCADE`/`SET NULL`) with documented rationale. | 7, 8 | `UserRepository` joins `users` + `dormitories`; `users.dormitory_id` uses `ON DELETE RESTRICT`. Extend across all planned tables with documented FK policies in `docs/database/schema.md`. | `INFRA` | Partial |
| 27 | **Bezpieczeństwo — Security Bingo** | Implement & document Lab 12 Security Bingo (`A1–E5`) including password hashing, prepared statements, validation, output escaping, server authz, CSRF, safe upload; README includes evidence table for every marked cell. | 12 | Tracked in `docs/sections/auth-rbac/security.md` (all 25 cells `A1–E5` audited); full evidence table to be mirrored in `README.md`. | `AUTH` | Partial |
| 28 | **Brak replikacji kodu** | Shared logic extracted into reusable services, helpers, repositories, and template partials; no duplicated queries, validations, or large HTML blocks. | 8, 14 | Shared `layout.html.php`, `partials/`, `Repository` base class exist; enforce DRY across services, validators, and JSON response helpers. | All | Partial |
| 29 | **Czystość i przejrzystość kodu** | Clear English names, short methods, PSR-12 formatting, no dead code or debug artifacts, predictable layout, why-not-what comments. | 6, 8, 14 | **Gaps to clean:** remove `$debugPayload` `console.log`, Lab 2 leftovers (`DefaultController::index`, `ProjectController`, `home`/`projects`/`project` views), and Polish comment in `Routing.php`. | All | Partial |
| 30 | **Tłumaczenia** | At least Polish (`PL`) and English (`EN`) from a centralized translation catalog (not scattered strings); switching language also translates validation and error messages. | 14 | Planned: `lang/pl.php`, `lang/en.php`, `Translator` service, locale switcher in navigation, dynamic `<html lang>`, localized JS labels (`INFRA-05`, `UI-03`). | `INFRA`, `UI` | Planned |
| 31 | **Testy jednostkowe** | Runnable isolated, repeatable unit tests for core backend logic covering happy and error paths, with documented command. | 14 | Planned for Phase 4 (`phpunit/phpunit` in `require-dev`, run via `docker compose exec -T php vendor/bin/phpunit`; ADR-007). | `INFRA` | Planned |
| 32 | **CRON** | Justified recurring job (reminders + expiring overdue reservations), documented schedule/command/test steps, writes logs, safe/idempotent on rerun. | 1, 13 | Planned: CLI PHP job (`bin/cron-reservations.php`) running on schedule inside container / cron service, expiring overdue reservations and sending reminders idempotently (`INFRA-06`, `NOTIF`). | `INFRA`, `NOTIF` | Planned |
| 33 | **PHP Mailer** | Sends useful e-mails over SMTP (PHPMailer or equivalent SMTP client) configured from env vars, handles failures cleanly, local demo uses Mailpit (`localhost:8025`). | 13 | `mailpit` container exists in `docker-compose.yaml`; `MAIL_*` vars exist in `.env.example`. **Gap:** pass `MAIL_*` to `php`, build `MailService` (`INFRA-06`) for welcome + reminder e-mails. | `INFRA`, `NOTIF` | Partial |
| 34 | **Upload zdjęcia** | Backend checks size, real MIME (`finfo`), allowed extension; assigns random unique filename; saves outside executable code in dedicated upload volume; DB stores relative path/URL only. | 13 | Infrastructure active (`INFRA-07.1`): `UploadService` (`5 MiB`/`4096×4096 px`, `finfo` + `getimagesize`, random filenames, `rooms`/`reports`, traversal-safe `delete()`) + `uploads-data` volume (`rw` on `php`, `:ro` on `server`) + hardened Nginx `/uploads/` static allowlist. **Gap:** wire into room photo upload (`ADM-02.2`) & fault report form (`SCH-04.1`). | `INFRA`, `ADM`, `SCH` | Partial |
| 35 | **Zmienne w .env lub Key Vault** | No hardcoded secrets/tokens/env config in code or Git; safe `.env.example` tracked; production uses env vars / secret manager. | 1, 13, 14 | `.env` gitignored, `.env.example` placeholders tracked, `.agents/hooks/guard-secrets.mjs` active, and `src/Database.php` fails fast on missing DB env vars with zero fallback credentials. **Gap:** production secrets setup & documentation (`INFRA-09`). | `INFRA` | Partial |
| 36 | **Deploy** | Publicly reachable production deployment matching `main`, with production config, live DB, uploads, and env vars; URL and deployment steps in `README.md`. | 14 | Planned: `compose.production.yaml` + `Caddyfile` (automatic HTTPS) + VPS/public deployment documented in `README.md` (`INFRA-09`). | `INFRA` | Planned |

## 3. WdPAI 26/27 Lab 1–15 syllabus reference (`subject/16`)

| Lab | Official topic (PL) | Primary project sections |
| --- | --- | --- |
| **Lab 1** | Wstęp, konfiguracja środowiska Git, Docker, IDE (`1 Wstęp`, `2 Konfiguracja Dockera`, `3 Git`) | `INFRA` |
| **Lab 2** | Etapy tworzenia aplikacji. Prototyp (Figma) i podstawowy szkielet MVC: routing, wzorce regex, parametry ścieżki, kontrolery, widoki, autoloading Composera | `INFRA`, `UI` |
| **Lab 3** | Stylowanie CSS (zmienne CSS, responsywny interfejs) | `UI` |
| **Lab 4** | Vibe coding. AI. Model Ollama w projekcie *(Ollama commented out in `docker-compose.yaml`; Antigravity workflow used for structured AI-assisted development)* | `INFRA` |
| **Lab 5** | CSS ciąg dalszy. Theme data (`data-theme`), tryb dark/light mode i WCAG | `UI` |
| **Lab 6** | PHP w praktyce: formularze, żądania HTTP, walidacja danych, przekierowania i obsługa błędów | `INFRA`, `AUTH` |
| **Lab 7** | PostgreSQL: model relacyjny, diagram ERD, SQL i połączenie z PHP przez PDO | `INFRA` |
| **Lab 8** | Obiektowy PHP i warstwa danych: modele, repozytoria (DAO), CRUD i mapowanie obiektów | `INFRA`, `RES`, `SCH` |
| **Lab 9** | Autentykacja i sesja: rejestracja, logowanie, role, uprawnienia i wylogowanie | `AUTH` |
| **Lab 10** | JavaScript: DOM, zdarzenia i dynamiczna walidacja formularzy | `UI`, `RES`, `ADM` |
| **Lab 11** | Fetch API (AJAX): JSON, endpointy API i komunikacja frontend–backend (`GET`/`PATCH`/`DELETE` + CSRF) | `RES`, `ADM` |
| **Lab 12** | Bezpieczeństwo aplikacji: Security Bingo (`A1–E5`), CSRF, XSS, SQL Injection i bezpieczne sesje | `AUTH` |
| **Lab 13** | Usługi dodatkowe: upload plików, Mailpit (e-mail powitalny), CRON, konfiguracja `.env` | `INFRA`, `NOTIF`, `RES`, `SCH` |
| **Lab 14** | Finalizacja projektu: testy jednostkowe, końcowy audyt WCAG, tłumaczenia (PL/EN), dokumentacja, eksport bazy (`.sql`) i deploy (`compose.production.yaml` + `Caddyfile`) | `INFRA`, `UI` |
| **Lab 15** | Ewaluacja projektu (`Kryteria ewaluacji projektu` — 36 kryteriów) | All |

## 4. Mandatory `README.md` structure (14 sections) & pre-submission check

Required sections verbatim from `content/39`:
1. `# Nazwa projektu` + `## Autorzy i zakres odpowiedzialności`
2. `## Opis problemu i główne funkcje`
3. `## Zrzuty ekranu` (minimum **5 mobile** + **5 desktop/web** screenshots of the real running app, not Figma mockups)
4. `## Architektura`
5. `## Diagram ERD bazy danych` (Mermaid `erDiagram` block synced with live DB)
6. `## Routing / endpointy`
7. `## Uruchomienie przez Docker`
8. `## Zmienne środowiskowe`
9. `## Import bazy i dane demonstracyjne`
10. `## Testy`
11. `## Raport WCAG` (tool, date, score, screenshot, fixed issues)
12. `## Security Bingo` (evidence table for every marked cell `A1–E5`)
13. `## Zadanie CRON i wysyłka e-mail`
14. `## Deploy` (live URL + production setup summary)

### Clean-clone pre-submission checklist
- Final working version is on `main` (merged via PRs with merge commits, never squashed).
- Repository contains zero real passwords, tokens, `.env`, or production secrets.
- Fresh clone -> copy `.env.example` to `.env` -> `docker compose up --build` succeeds cleanly.
- Database schema and safe demo data import cleanly onto an empty database.
- Demo accounts for distinct roles log in, pass core flows, pass unit tests, and match documented evidence.
