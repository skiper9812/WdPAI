---
name: add-mail-or-cron
description: Add or update bilingual SMTP transactional e-mails via MailService (Mailpit in dev) or idempotent CLI CRON jobs using PostgreSQL advisory locks, FOR UPDATE SKIP LOCKED, cron_runs audit logging, and the Docker Compose cron service.
---

# Skill: `add-mail-or-cron`

## 1. Purpose and when to use
Use this skill whenever adding or modifying:
- Transactional e-mail flows sent via [`src/Service/MailService.php`](../../../src/Service/MailService.php) (registration verification, password reset, magic login, reservation/duty reminders, security notices, room deactivation notices — WdPAI Criterion 33).
- Scheduled background CLI jobs under `bin/cron-*.php` / `src/Service/*CronService.php` executed by the Docker `cron` service (`docker-compose.yaml`) and logged in `cron_runs` (WdPAI Criterion 32).

## 2. Required context before starting
1. Read [`docs/sections/platform-infra/architecture.md`](../../../docs/sections/platform-infra/architecture.md) and the target section's `AGENTS.md` / `architecture.md` (e.g., `notifications-comms`, `auth-rbac`, `profile-settings`, `admin-panel`).
2. Inspect live [`src/Service/MailService.php`](../../../src/Service/MailService.php), [`src/Service/ReservationCronService.php`](../../../src/Service/ReservationCronService.php), [`bin/cron-reservations.php`](../../../bin/cron-reservations.php), and [`docker-compose.yaml`](../../../docker-compose.yaml).
3. Inspect [`src/Container.php`](../../../src/Container.php) and [`lang/pl.php`](../../../lang/pl.php) / [`lang/en.php`](../../../lang/en.php).

## 3. Step-by-step procedure

### A. Adding a transactional e-mail (`MailService`)
1. **Use DI-injected `MailService` & `Translator`:**
   - Receive `MailService` and `Translator` via constructor injection from `src/Container.php` (never instantiate `MailService::fromEnv()` inside actions or services).
2. **Localize both subject and body (`PL` + `EN`):**
   - Add matching keys to both `lang/pl.php` and `lang/en.php` (e.g., `mail.<feature>.subject`, `mail.<feature>.body_text`, optional `mail.<feature>.body_html`), then verify 1:1 key & `:placeholder` parity via:
     ```sh
     docker compose exec -T php php bin/check-i18n.php
     ```
   - Escape dynamic values inserted into HTML e-mail bodies with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
3. **Never leak secrets or crash user flows on transport failure:**
   - `MailService::send()` returns `bool` (`false` on invalid recipient, header-injection attempt, or SMTP error) and logs sanitized diagnostics without credentials. Handle `false` gracefully — never expose raw SMTP errors or passwords to end users (Security Bingo `A3`, `E4`).
   - For security links (verification, password reset, magic login): generate high-entropy `random_bytes(32)`, persist **only** the `hash('sha256', $token)` digest + expiry TTL in PostgreSQL, and send the raw token exclusively in the e-mail link (never log the link or token).
4. **Verify in Mailpit (`http://localhost:8025`):**
   - Trigger the flow against `http://localhost:8080` and verify delivery, UTF-8 Polish diacritics, subject, and links in Mailpit Web UI or Mailpit REST API (`http://localhost:8025/api/v1/messages`).

### B. Adding or extending an idempotent CLI CRON job
1. **Keep the CLI entrypoint thin (`bin/cron-*.php`):**
   - Guard strictly with `if (PHP_SAPI !== 'cli') { http_response_code(403); exit(1); }`.
   - Support `--help` and strictly validated CLI flags (exit `2` on invalid flags), resolve the service from `Container::createDefault()`, and print concise structured `stdout` status lines.
2. **Enforce idempotency & concurrency safety in PostgreSQL:**
   - Acquire a PostgreSQL session advisory lock (`pg_try_advisory_lock`) and always release it in `finally` (returning `status = 'skipped_locked'` with exit `0` when already held). Once `INFRA-06.3` extracts `CronJobRunner`, reuse `CronJobRunner` instead of duplicating lock/`cron_runs` boilerplate.
   - Always exclude blocked accounts (`users.is_blocked = FALSE`) and missing/unverified e-mails when selecting reminder recipients.
   - Process each reminder inside its own short PDO transaction using `SELECT ... FOR UPDATE SKIP LOCKED` and checking `reminder_sent_at IS NULL`; update `reminder_sent_at = CURRENT_TIMESTAMP` **only after** `MailService::send()` (and optional `NotificationService::notifyUser()`) succeeds so a transient failure retries safely on the next run while successful sends never duplicate.
   - Record every locked execution in `cron_runs` (`job_name`, `started_at`, `finished_at`, `status` in `'running'|'success'|'partial'|'failed'`, `expired_count`, `reminders_sent`, `error_summary` truncated & sanitized without secrets).
3. **Schedule in `docker-compose.yaml` `cron` service:**
   - Wire new jobs into the `cron` service crontab (or unified runner script), verify with `docker compose config --quiet`, and test manual invocation + immediate zero-duplicate rerun inside Docker.

## 4. Rules and common pitfalls
- **No external mail libraries without ADR approval:** Reuse the zero-dependency `src/Service/MailService.php` SMTP client (ADR-008 / `INFRA-06.1`).
- **No `GET` side effects from e-mail links (`A2`):** Links sent by e-mail for password reset or magic login MUST render a confirmation/form page on `GET` and mutate state/log in only on `POST` + CSRF.
- **Campus timezone consistency:** Use `Europe/Warsaw` (via `CampusClock` once `INFRA-06.3` lands) when formatting dates/times in e-mails.

## 5. Verification checklist (DoD)
- [ ] `node .agents/scripts/verify-dod.mjs --cron` (including `php -l` and `bin/check-i18n.php`) passes.
- [ ] Test e-mail arrives in Mailpit (`http://localhost:8025`) with intact UTF-8 PL/EN characters and valid links.
- [ ] For CRON jobs: first manual run processes eligible rows and logs `cron_runs`; immediate second run sends `0` duplicate e-mails; concurrent lock exits cleanly with `skipped_locked`.
- [ ] Zero passwords, tokens, or `.env` values appear in logs or `cron_runs.error_summary`.
