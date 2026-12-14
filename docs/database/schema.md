# Database Schema & ERD — Portal Mieszkańca Domów Studenckich PK

> **Engine:** PostgreSQL 18 (`postgres:18-alpine`, service `db`, port `5432` internal / `${POSTGRES_PORT:-5433}` host).
> **Verified live schema (`docker/db/init/001..003`):** **2 tables** (`dormitories`, `users`).
> **Planned MVP target:** **11 domain/ops tables** + 1 view + `updated_at` trigger + transactional reservation lock + incremental migrations + clean `.sql` dump (`database/dump.sql`).

---

## 1. Verified existing schema (`docker/db/init/001..003`)

Verified line-by-line against `docker/db/init/001_create_dormitories.sql`, `002_create_users.sql`, and `003_seed_demo.sql`.

### `dormitories` (`001_create_dormitories.sql`)
Catalog of Politechnika Krakowska dormitories in the Czyżyny campus.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `code` | `VARCHAR(16)` | `NOT NULL`, `UNIQUE` | Short code: `DS-1`, `DS-2`, `DS-3`, `DS-4` |
| `name` | `VARCHAR(80)` | `NOT NULL` | Dormitory name (`Rumcajs`, `Leon`, `Bartek`, `Balon`) |
| `campus` | `VARCHAR(80)` | `NOT NULL` | Campus name (`Czyżyny`) |
| `address` | `VARCHAR(150)` | `NOT NULL` | Street address |
| `description` | `TEXT` | `NOT NULL`, `DEFAULT ''` | Facilities summary shown on login |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Row creation time |

### `users` (`002_create_users.sql`)
Resident and staff accounts scoped to a primary dormitory.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `dormitory_id` | `BIGINT` | `NOT NULL`, `REFERENCES dormitories(id) ON DELETE RESTRICT` | Prevents deleting a dormitory that still has assigned residents/staff |
| `identifier` | `VARCHAR(64)` | `NOT NULL` | Student album / contract ID or staff login; unique per dormitory |
| `email` | `VARCHAR(255)` | `UNIQUE` (`NULL` allowed) | Institutional/contact e-mail |
| `password_hash` | `TEXT` | `NOT NULL` | Currently bcrypt `$2y$10$` in demo seed; migrating to `PASSWORD_ARGON2ID` (ADR-003) |
| `full_name` | `VARCHAR(120)` | `NOT NULL` | Display name |
| `room_number` | `VARCHAR(20)` | `NULL` | Room/office label (e.g., `330`, `Portiernia`, `Biuro 101`, `NULL` for root admin) |
| `role` | `VARCHAR(20)` | `NOT NULL`, `DEFAULT 'student'`, `CHECK (role IN ('student', 'porter', 'administration', 'admin'))` | Canonical 4-role set |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Row creation time |

- **Unique constraints:** `(dormitory_id, identifier)`, `(email)`.
- **Indexes:** PK on `(id)`, unique indexes above, `idx_users_dormitory_id` on `(dormitory_id)`.

### Seeded demo data (`003_seed_demo.sql`)
- **Dormitories:** `DS-1 Rumcajs` (`ul. Skarżyńskiego 3`), `DS-2 Leon` (`ul. Skarżyńskiego 5`), `DS-3 Bartek` (`ul. Skarżyńskiego 7`), `DS-4 Balon` (`ul. Skarżyńskiego 9`). *(Code mismatch noted: static partials `rooms.php` and `schedule.php` currently display `"DS-3 Akropol"` instead of `"DS-3 Bartek"` — tracked in `UI-03`.)*
- **Demo accounts:** `DS-4` / `123456` (`student`), `DS-4` / `portier1` (`porter`), `DS-1` / `adm1` (`administration`), `DS-4` / `root` (`admin`). All demo passwords are documented in `003_seed_demo.sql` comments and will be re-hashed to Argon2id in `AUTH-02`.

### Verified Current ERD (Mermaid — matches live DB)

```mermaid
erDiagram
    dormitories ||--o{ users : houses

    dormitories {
        bigserial id PK
        varchar code UK
        varchar name
        varchar campus
        varchar address
        text description
        timestamptz created_at
    }

    users {
        bigserial id PK
        bigint dormitory_id FK
        varchar identifier UK
        varchar email UK
        text password_hash
        varchar full_name
        varchar room_number
        varchar role
        timestamptz created_at
    }
```

---

## 2. Planned MVP schema extensions (does not exist yet)

Tables and columns below will be added incrementally through versioned SQL migrations as each section is implemented.

### Planned alterations to existing tables
- **`dormitories`:** `porter_phone VARCHAR(30)`, `internal_phone VARCHAR(16)`, `manager_name VARCHAR(120)`, `office_hours VARCHAR(120)`, `photo_path VARCHAR(255)`, `updated_at TIMESTAMPTZ`.
- **`users`:** `segment VARCHAR(20)`, `is_blocked BOOLEAN NOT NULL DEFAULT FALSE`, `blocked_at TIMESTAMPTZ`, `blocked_by BIGINT REFERENCES users(id) ON DELETE SET NULL`, `blocked_reason VARCHAR(255)`, `preferred_locale VARCHAR(5) NOT NULL DEFAULT 'pl' CHECK (preferred_locale IN ('pl', 'en'))`, `updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP`. *(Optional registration approval column `account_status` pending open question in `auth-rbac_todo.md`.)*

### Planned new tables

| Table | Purpose | Key FKs & `ON DELETE` policy (Criterion 26) |
| --- | --- | --- |
| `common_rooms` | Laundry rooms and recreation spaces bookable across OSPK (`code`, `name`, `category`, `location`, `capacity`, `slot_minutes`, `photo_path`, `is_active`) | `dormitory_id -> dormitories(id) ON DELETE RESTRICT` (cannot drop active dormitory with rooms) |
| `reservations` | Resident room/laundry bookings (`starts_at`, `ends_at`, `status` `CHECK ('confirmed','cancelled','expired','completed')`, `key_pin`, `reminder_sent_at`, `notes`) | `room_id -> common_rooms(id) ON DELETE RESTRICT`; `user_id -> users(id) ON DELETE CASCADE` (removing an account clears their bookings) |
| `cleaning_duties` | Segment cleaning roster (`segment`, `due_date`, `status` `CHECK ('pending','completed','verified')`, `completed_at`, `reminder_sent_at`) | `dormitory_id -> dormitories(id) ON DELETE RESTRICT`; `assigned_user_id -> users(id) ON DELETE SET NULL`; `verified_by -> users(id) ON DELETE SET NULL` |
| `announcements` | Official dormitory or campus-wide notices (`title`, `body`, `category`, `is_pinned`, `published_at`) | `dormitory_id -> dormitories(id) ON DELETE CASCADE` (`NULL` = campus-wide); `author_id -> users(id) ON DELETE SET NULL` (preserve notice history if staff account is removed) |
| `maintenance_reports` | Resident room/facility fault reports with optional photo attachment (`title`, `description`, `location`, `status` `CHECK ('open','in_progress','resolved','rejected')`, `photo_path`, `resolved_at`) | `dormitory_id -> dormitories(id) ON DELETE RESTRICT`; `reporter_id -> users(id) ON DELETE SET NULL`; `handled_by -> users(id) ON DELETE SET NULL` |
| `notifications` | In-app resident & staff alerts (`type`, `title`, `body`, `link_url`, `read_at`) | `user_id -> users(id) ON DELETE CASCADE` |
| `staff_messages` | Operational shift messages between `porter`, `administration`, and `admin` (`subject`, `body`, `is_read`) | `dormitory_id -> dormitories(id) ON DELETE CASCADE`; `sender_id -> users(id) ON DELETE SET NULL`; `recipient_id -> users(id) ON DELETE CASCADE` (`NULL` = dormitory staff channel) |
| `auth_audit_logs` | Security Bingo `E5` failed/blocked login audit & admin moderation events (`event_type`, `identifier_attempted`, `ip_address`, `user_agent`, `created_at` — **never stores passwords**) | `user_id -> users(id) ON DELETE SET NULL`; `dormitory_id -> dormitories(id) ON DELETE SET NULL` |
| `cron_runs` | Idempotent CRON execution log (`job_name`, `started_at`, `finished_at`, `status`, `expired_count`, `reminders_sent`, `error_summary`) | None (standalone operational table) |
| `schema_migrations` | Applied migration registry (`version VARCHAR(64) PK`, `applied_at TIMESTAMPTZ`) | None |

### Planned PostgreSQL DB objects & invariants (Criterion 25)
1. **Transactional reservation booking:** `BEGIN` -> `SELECT id FROM common_rooms WHERE id = :room_id AND is_active = TRUE FOR UPDATE` -> overlap check (`status = 'confirmed' AND starts_at < :ends_at AND ends_at > :starts_at`) -> `INSERT` -> `COMMIT` (prevents race-condition double booking; returns `409 Conflict` on overlap). Optionally backed by a PostgreSQL `btree_gist` `EXCLUDE USING gist` constraint as defense-in-depth.
2. **Trigger function `set_updated_at()`:** `BEFORE UPDATE` trigger keeping `updated_at = CURRENT_TIMESTAMP` consistent across mutable tables (`users`, `common_rooms`, `reservations`, `maintenance_reports`).
3. **Reporting view `v_active_reservations`:** Joins `reservations`, `common_rooms`, `dormitories`, and `users` for active upcoming reservations used by resident schedules, porter key checks, and CRON reminder queries.

### Planned Target MVP ERD (Mermaid)

```mermaid
erDiagram
    dormitories ||--o{ users : houses
    dormitories ||--o{ common_rooms : contains
    dormitories ||--o{ cleaning_duties : schedules
    dormitories ||--o{ announcements : publishes
    dormitories ||--o{ maintenance_reports : tracks
    dormitories ||--o{ staff_messages : scopes
    common_rooms ||--o{ reservations : booked_in
    users ||--o{ reservations : makes
    users ||--o{ cleaning_duties : assigned_to
    users ||--o{ announcements : authors
    users ||--o{ maintenance_reports : reports
    users ||--o{ notifications : receives
    users ||--o{ staff_messages : sends
    users ||--o{ auth_audit_logs : subject_of

    dormitories {
        bigserial id PK
        varchar code UK
        varchar name
        varchar campus
        varchar address
        varchar porter_phone
    }

    users {
        bigserial id PK
        bigint dormitory_id FK
        varchar identifier UK
        varchar email UK
        text password_hash
        varchar full_name
        varchar room_number
        varchar role
        boolean is_blocked
    }

    common_rooms {
        bigserial id PK
        bigint dormitory_id FK
        varchar name
        varchar category
        int capacity
        int slot_minutes
        varchar photo_path
        boolean is_active
    }

    reservations {
        bigserial id PK
        bigint room_id FK
        bigint user_id FK
        timestamptz starts_at
        timestamptz ends_at
        varchar status
        timestamptz reminder_sent_at
    }

    cleaning_duties {
        bigserial id PK
        bigint dormitory_id FK
        bigint assigned_user_id FK
        varchar segment
        date due_date
        varchar status
        timestamptz reminder_sent_at
    }

    announcements {
        bigserial id PK
        bigint dormitory_id FK
        bigint author_id FK
        varchar title
        varchar category
        timestamptz published_at
    }

    maintenance_reports {
        bigserial id PK
        bigint dormitory_id FK
        bigint reporter_id FK
        varchar title
        varchar status
        varchar photo_path
    }

    notifications {
        bigserial id PK
        bigint user_id FK
        varchar type
        varchar title
        timestamptz read_at
    }

    staff_messages {
        bigserial id PK
        bigint dormitory_id FK
        bigint sender_id FK
        bigint recipient_id FK
        varchar subject
        boolean is_read
    }

    auth_audit_logs {
        bigserial id PK
        bigint user_id FK
        varchar event_type
        varchar ip_address
        timestamptz created_at
    }
```

---

## 3. Planned migration & `.sql` export convention (`INFRA-04`)

Because `/docker-entrypoint-initdb.d` runs **only when the PostgreSQL data volume is empty**, adding new tables once `pg-data` is mounted requires an incremental migration strategy:

1. **Bootstrap (`docker/db/init/`):** Keep `001..003` intact for backward compatibility until migrated, or consolidate fresh-boot initialization to run the same ordered migrations.
2. **Incremental migrations (`database/migrations/`):** Numbered, forward-only, idempotent-guarded SQL files (`0001_init_dormitories.sql`, `0002_init_users.sql`, `0003_users_blocking_and_audit.sql`, `0004_common_rooms_and_reservations.sql`, ...) applied by a lightweight PHP CLI runner (`bin/migrate.php`) recording applied filenames in `schema_migrations`.
3. **Development seed (`database/seed.sql`):** Separated from schema migrations, idempotent (`ON CONFLICT DO NOTHING`), containing only fictional/synthetic demo accounts and sample bookings/announcements (never real personal data or production credentials).
4. **Full `.sql` dump (Criterion 12 — `database/dump.sql`):** Regenerated after every schema milestone using `docker compose exec -T db pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner --no-privileges > database/dump.sql` (or verified schema + safe demo data export) and smoke-tested by importing into a clean empty PostgreSQL database.
5. **README sync (Criterion 6):** Mirror the **currently applied** Mermaid `erDiagram` in `README.md` whenever a migration lands so the README ERD always matches the real database.
