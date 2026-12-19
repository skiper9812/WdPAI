---
name: add-db-migration
description: Add a numbered PostgreSQL 18 SQL migration with normalized PK/FK/CHECK/UNIQUE constraints, deliberate ON DELETE/ON UPDATE policies, triggers/views/transactions, clean .sql dump export, and synced Mermaid ERD documentation.
---

# Skill: `add-db-migration`

## 1. Purpose and when to use
Use this skill whenever adding or altering PostgreSQL 18 tables, columns, constraints, indexes, triggers, views, functions, or demo seed data, or when updating `database/dump.sql` and Mermaid ERD diagrams (WdPAI Criteria 6, 10, 11, 12, 25, 26).

## 2. Required context before starting
1. Read [`docs/database/schema.md`](../../../docs/database/schema.md) (verified current schema, planned MVP tables, FK policies, planned triggers/views/transactions, and migration convention).
2. Read [`docs/sections/platform-infra/AGENTS.md`](../../../docs/sections/platform-infra/AGENTS.md) and [`docs/sections/platform-infra/architecture.md`](../../../docs/sections/platform-infra/architecture.md).
3. Inspect live SQL files in `docker/db/init/`, `database/migrations/`, `bin/migrate.php`, and `database/seed.sql` before writing DDL.

## 3. Step-by-step procedure
1. **Verify physical schema & create next forward-only migration:**
   - Never modify an already-applied migration once committed; create the next sequential file `database/migrations/NNNN_<short_english_description>.sql` (tracked in `schema_migrations` by `src/Database/MigrationRunner.php` / `bin/migrate.php`).
   - Keep `docker/db/init/001..003` aligned with documented bootstrap behavior; remember `/docker-entrypoint-initdb.d` runs **only** when the `pg-data` PostgreSQL volume is empty.
2. **Write normalized PostgreSQL 18 DDL (Criteria 10, 11, 26):**
   - Use `BIGSERIAL PRIMARY KEY`, `TIMESTAMPTZ` for timestamps, explicit `NOT NULL`, `UNIQUE`, and `CHECK` constraints.
   - Preserve the 4 canonical role IDs (`'student'`, `'porter'`, `'administration'`, `'admin'`) unless migrations, `docs/sections/auth-rbac/permissions.md`, and `docs/contracts/http-contract.md` are updated together.
   - Define explicit `REFERENCES ... ON DELETE <RESTRICT|CASCADE|SET NULL>` (and `ON UPDATE` when applicable) on every foreign key, matching the business rationale in [`docs/database/schema.md`](../../../docs/database/schema.md).
   - Add targeted indexes for foreign keys and frequent `JOIN`/`WHERE` filters (e.g., `(room_id, starts_at, ends_at)` for reservation overlap queries, `(dormitory_id, created_at)` for announcements/audit logs).
3. **Add PostgreSQL views, triggers, functions, or transactional locks when driven by the domain (Criterion 25):**
   - **Trigger:** Attach `BEFORE UPDATE` trigger invoking `set_updated_at()` on mutable domain tables (`users`, `common_rooms`, `room_booking_rules`, `reservations`, `maintenance_reports`, etc.).
   - **View:** Create/update reporting `JOIN` views (e.g., active `v_active_reservations` joining `reservations`, `common_rooms`, `dormitories`, and `users`) for resident schedules, porter checks, and CRON reminder queries.
   - **Transaction / concurrency safety:** For concurrent invariants (e.g., preventing double-booked rooms), pair schema constraints (`CHECK (ends_at > starts_at)` and `btree_gist` `EXCLUDE USING gist` such as `excl_reservations_no_overlap`) with PDO transactions using `SELECT ... FOR UPDATE` inside the repository/service.
4. **Maintain clean, idempotent demo seed data:**
   - Keep demo data separate from schema DDL (`database/seed.sql` / `docker/db/init/003_seed_demo.sql`) using `ON CONFLICT DO NOTHING`.
   - Use strictly fictional/synthetic demo records (zero real personal data, zero production secrets; `PASSWORD_ARGON2ID` password hashes).
   - Keep dormitory names consistent (`DS-1 Rumcajs`, `DS-2 Leon`, `DS-3 Bartek`, `DS-4 Balon`).
5. **Apply migration & refresh clean `.sql` dump (Criterion 12):**
   - Run `docker compose exec -T php php bin/migrate.php` (and `--seed` when demo rows changed), then re-run immediately to verify idempotency and inspect `docker compose exec -T php php bin/migrate.php --status`.
   - Export a clean, UTF-8 without BOM, LF `database/dump.sql` via the cross-platform helper (never use Windows PowerShell `>` redirection, which corrupts `dump.sql` to UTF-16LE/CRLF):
     ```sh
     node .agents/scripts/export-dump.mjs
     ```
   - Smoke-test `database/dump.sql` against a clean ephemeral empty database (never wipe the active DB volume without explicit owner confirmation).
6. **Sync Mermaid ERD & PHP repositories (Criteria 6, 10, 26):**
   - Update the **Verified Current ERD** (`erDiagram`) and column/FK documentation in [`docs/database/schema.md`](../../../docs/database/schema.md) AND mirror it in root [`README.md`](../../../README.md).
   - Update corresponding `src/Model/` entities and `src/Repository/` PDO queries (`INNER JOIN` / `LEFT JOIN`, bound params, explicit column lists).

## 4. Rules and common pitfalls
- **Destructive action guardrail (`AGENTS.md` Rule 10):** NEVER run `DROP TABLE`, `DROP DATABASE`, `TRUNCATE`, or `docker compose down -v` without explicit repository-owner confirmation (`.agents/hooks/guard-commands.mjs` gates these).
- **Secret hygiene:** Never read `.env` or hardcode DB passwords in SQL scripts or `src/Database.php`. Use environment variables injected inside the `db` / `php` containers.
- **No `SELECT *` for user/auth data:** Keep `password_hash` isolated to authentication-only queries (Security Bingo `C5`).

## 5. Verification checklist (DoD)
- [ ] Forward-only numbered PostgreSQL 18 SQL file added with PK, FK (`ON DELETE` rationale), `CHECK`/`UNIQUE` constraints, and indexes.
- [ ] Any domain trigger, view, or transaction lock matches [`docs/database/schema.md`](../../../docs/database/schema.md) and handles conflicts cleanly.
- [ ] Migration applied and confirmed idempotent (`php bin/migrate.php --status`); `database/dump.sql` refreshed via `node .agents/scripts/export-dump.mjs` (UTF-8 without BOM, LF) and clean-import verified.
- [ ] Mermaid `erDiagram` in [`docs/database/schema.md`](../../../docs/database/schema.md) and root [`README.md`](../../../README.md) matches physical PostgreSQL tables and cardinalities.
- [ ] `node .agents/scripts/verify-dod.mjs --migrations` passes (including `php -l` and `dump.sql` encoding check; plus PHPUnit in Phase 4+).
