# Database Schema & ERD — Portal Mieszkańca Domów Studenckich PK

> **Engine:** PostgreSQL 18 (`postgres:18-alpine`, service `db`, port `5432` internal / `${POSTGRES_PORT:-5433}` host).
> **Verified live schema (`database/migrations/0001..0012` + `schema_migrations`):** **8 tables** (`dormitories`, `users`, `common_rooms`, `room_booking_rules`, `reservations`, `cron_runs`, `auth_audit_logs`, `schema_migrations`) + 1 view (`v_active_reservations`) + `set_updated_at()` triggers + `excl_reservations_no_overlap` (`btree_gist`), Argon2id + reservations idempotent `database/seed.sql`, OOP runner `src/Database/MigrationRunner.php` + CLI `bin/migrate.php`, and clean-import `database/dump.sql`.
> **Planned MVP target:** **5 additional domain/ops tables** (13 total) + 1 view + transactional reservation lock.

---

## 1. Verified existing schema (`database/migrations/0001..0012`, `docker/db/init/001..003`)

Verified line-by-line against `database/migrations/0001_init_dormitories.sql` through `0012_auth_audit_logs_reauth_events.sql`, `src/Database/MigrationRunner.php`, `database/seed.sql`, `database/dump.sql`, and `docker/db/init/001..003`.

### `dormitories` (`0001_init_dormitories.sql` / `001_create_dormitories.sql`)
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

### `users` (`0002_init_users.sql` + `0003_users_blocking.sql` + `0004_users_email_verification.sql` + `0005_users_password_reset_and_magic_login.sql` + `0006_users_session_version.sql` / `002_create_users.sql`)
Resident and staff accounts scoped to a primary dormitory.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `dormitory_id` | `BIGINT` | `NOT NULL`, `REFERENCES dormitories(id) ON DELETE RESTRICT` | Prevents deleting a dormitory that still has assigned residents/staff |
| `identifier` | `VARCHAR(64)` | `NOT NULL` | Student album / contract ID or staff login; unique per dormitory |
| `email` | `VARCHAR(255)` | `UNIQUE` (`NULL` allowed) | Institutional/contact e-mail |
| `password_hash` | `TEXT` | `NOT NULL` | `PASSWORD_ARGON2ID` (`$argon2id$`, ADR-003); transparent `password_needs_rehash()` upgrades on login |
| `full_name` | `VARCHAR(120)` | `NOT NULL` | Display name |
| `room_number` | `VARCHAR(20)` | `NULL` | Room/office label (e.g., `330`, `Portiernia`, `Biuro 101`, `NULL` for root admin) |
| `role` | `VARCHAR(20)` | `NOT NULL`, `DEFAULT 'student'`, `CHECK (role IN ('student', 'porter', 'administration', 'admin'))` | Canonical 4-role set |
| `is_blocked` | `BOOLEAN` | `NOT NULL`, `DEFAULT FALSE` | Immediate session revocation & login denial when `TRUE` (`AUTH-02.1`) |
| `blocked_at` | `TIMESTAMPTZ` | `NULL` | Timestamp when account was blocked |
| `blocked_by` | `BIGINT` | `NULL`, `REFERENCES users(id) ON DELETE SET NULL` | Admin/staff actor who blocked the account; `CHECK (blocked_by IS NULL OR blocked_by <> id)` (`chk_users_blocked_by_not_self`) |
| `blocked_reason` | `VARCHAR(255)` | `NULL` | Optional non-blank reason; `CHECK (blocked_reason IS NULL OR btrim(blocked_reason) <> '')` (`chk_users_blocked_reason_nonempty`) |
| `email_verified_at` | `TIMESTAMPTZ` | `NULL` | Timestamp when e-mail was verified (`NULL` blocks login until verified; backfilled for existing seeded accounts in `0004`) |
| `email_verification_token_hash` | `VARCHAR(64)` | `NULL` | SHA-256 hex digest of single-use verification token (`chk_users_verification_token_hash_format`) |
| `email_verification_expires_at` | `TIMESTAMPTZ` | `NULL` | Verification token expiry (`24h` TTL; `chk_users_verification_token_pair` pairs NULL/NOT NULL with token hash) |
| `password_reset_token_hash` | `VARCHAR(64)` | `NULL` | SHA-256 hex digest of single-use password reset token (`0005`, `chk_users_password_reset_token_hash_format`) |
| `password_reset_expires_at` | `TIMESTAMPTZ` | `NULL` | Password reset token expiry (`60m` TTL; `chk_users_password_reset_token_pair`) |
| `magic_login_token_hash` | `VARCHAR(64)` | `NULL` | SHA-256 hex digest of single-use magic login token (`0005`, `chk_users_magic_login_token_hash_format`) |
| `magic_login_expires_at` | `TIMESTAMPTZ` | `NULL` | Magic login token expiry (`15m` TTL; `chk_users_magic_login_token_pair`) |
| `session_version` | `INTEGER` | `NOT NULL`, `DEFAULT 1` | Incremented on password change/reset and block/role moderation (`0006`, `chk_users_session_version_positive`: `session_version >= 1`) |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Row creation time |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Maintained automatically by `BEFORE UPDATE` trigger `trg_users_set_updated_at` -> `set_updated_at()` |

- **Unique constraints:** `(dormitory_id, identifier)`, `(email)`.
- **Check constraints:** `role IN ('student', 'porter', 'administration', 'admin')`, `chk_users_blocked_by_not_self`, `chk_users_blocked_reason_nonempty`, `chk_users_verification_token_pair`, `chk_users_verification_token_hash_format`, `chk_users_password_reset_token_pair`, `chk_users_password_reset_token_hash_format`, `chk_users_magic_login_token_pair`, `chk_users_magic_login_token_hash_format`, `chk_users_session_version_positive`.
- **Indexes:** PK on `(id)`, unique indexes above, `idx_users_dormitory_id` on `(dormitory_id)`, partial `idx_users_is_blocked` on `(is_blocked) WHERE is_blocked = TRUE`, partial `idx_users_blocked_by` on `(blocked_by) WHERE blocked_by IS NOT NULL`, partial `idx_users_email_verification_token_hash` on `(email_verification_token_hash) WHERE email_verification_token_hash IS NOT NULL`, partial `idx_users_password_reset_token_hash` on `(password_reset_token_hash) WHERE password_reset_token_hash IS NOT NULL`, partial `idx_users_magic_login_token_hash` on `(magic_login_token_hash) WHERE magic_login_token_hash IS NOT NULL`.
- **Trigger (`0003_users_blocking.sql`, Criterion 25):** `trg_users_set_updated_at` (`BEFORE UPDATE ON users FOR EACH ROW EXECUTE FUNCTION set_updated_at()`).

### `schema_migrations` (`src/Database/MigrationRunner.php` / `bin/migrate.php`)
Tracks applied forward-only SQL migration filenames from `database/migrations/`.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `version` | `VARCHAR(128)` | `PRIMARY KEY`, `CHECK (btrim(version) <> '')` | Applied filename (e.g., `0001_init_dormitories.sql`) |
| `applied_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Timestamp when the migration committed |

### `common_rooms` (`0007_init_common_rooms.sql`)
Bookable dormitory spaces (recreation, study, and laundry rooms).

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `dormitory_id` | `BIGINT` | `NOT NULL`, `REFERENCES dormitories(id) ON DELETE RESTRICT` | Dormitory owning the room |
| `code` | `VARCHAR(64)` | `NOT NULL`, `UNIQUE`, `CHECK (btrim(code) <> '')` | URL/API slug (e.g., `ds4-tabletennis`, `ds4-laundry-1`) |
| `room_number` | `VARCHAR(24)` | `NOT NULL` | Physical room number (e.g., `0.14`, `-1.01`) |
| `name` | `VARCHAR(120)` | `NOT NULL`, `CHECK (btrim(name) <> '')` | Display name |
| `category` | `VARCHAR(32)` | `NOT NULL`, `CHECK (category IN ('laundry','billiards','tabletennis','cinema','boardgames','chillout','study','other'))` | Filter category |
| `location` | `VARCHAR(120)` | `NOT NULL`, `DEFAULT ''` | Floor / wing label |
| `description` | `TEXT` | `NOT NULL`, `DEFAULT ''` | Room description |
| `capacity` | `INTEGER` | `NOT NULL`, `DEFAULT 1`, `CHECK (capacity > 0)` | Max people |
| `slot_minutes` | `INTEGER` | `NOT NULL`, `DEFAULT 120`, `CHECK (slot_minutes IN (30,60,90,120,180,240))` | Standard booking slot duration |
| `availability_status` | `VARCHAR(24)` | `NOT NULL`, `DEFAULT 'available'`, `CHECK (availability_status IN ('available','maintenance'))` | Operational state (`full` is computed per day from `reservations`) |
| `is_active` | `BOOLEAN` | `NOT NULL`, `DEFAULT TRUE` | Soft-disable flag |
| `photo_path` | `VARCHAR(255)` | `NULL` | Relative image path |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Row creation time |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Maintained by `trg_common_rooms_set_updated_at` |

### `room_booking_rules` (`0007_init_common_rooms.sql`)
Configurable per-room or per-category booking limits and cross-dormitory restrictions.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `dormitory_id` | `BIGINT` | `NULL`, `REFERENCES dormitories(id) ON DELETE CASCADE` | `NULL` = campus-wide rule |
| `room_id` | `BIGINT` | `NULL`, `REFERENCES common_rooms(id) ON DELETE CASCADE` | Mutually exclusive with `category` |
| `category` | `VARCHAR(32)` | `NULL` | Category-wide rule target |
| `rule_key` | `VARCHAR(64)` | `NOT NULL` | `max_duration_hours`, `max_daily_hours`, `max_weekly_bookings`, `min_advance_minutes`, `max_advance_days`, `restrict_to_resident_dormitory` |
| `rule_value` | `VARCHAR(64)` | `NOT NULL`, `CHECK (btrim(rule_value) <> '')` | Stringified limit or `'true'` |
| `description` | `VARCHAR(255)` | `NOT NULL`, `DEFAULT ''` | Human-readable rule explanation |
| `is_active` | `BOOLEAN` | `NOT NULL`, `DEFAULT TRUE` | Rule toggle |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Row creation time |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Maintained by `trg_room_booking_rules_set_updated_at` |

- **Check constraints:** `chk_room_booking_rules_scope` (`NOT (room_id IS NOT NULL AND category IS NOT NULL)`), `category` allowlist, and `rule_key` allowlist (`6` rule keys).
- **Unique indexes:** `uq_room_booking_rules_room_key` on `(room_id, rule_key) WHERE room_id IS NOT NULL`; `uq_room_booking_rules_cat_dorm_key` on `(COALESCE(dormitory_id, 0), category, rule_key) WHERE room_id IS NULL AND category IS NOT NULL`.

### `reservations` & `v_active_reservations` (`0008_init_reservations.sql`)
Time-slot bookings with `btree_gist` exclusion constraint `excl_reservations_no_overlap` preventing overlapping `'confirmed'` bookings per `room_id`.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `room_id` | `BIGINT` | `NOT NULL`, `REFERENCES common_rooms(id) ON DELETE RESTRICT` | Target common room |
| `user_id` | `BIGINT` | `NOT NULL`, `REFERENCES users(id) ON DELETE CASCADE` | Booking resident/staff |
| `starts_at` | `TIMESTAMPTZ` | `NOT NULL` | Slot start |
| `ends_at` | `TIMESTAMPTZ` | `NOT NULL`, `CHECK (ends_at > starts_at)` | Slot end |
| `status` | `VARCHAR(20)` | `NOT NULL`, `DEFAULT 'confirmed'`, `CHECK (status IN ('confirmed','cancelled','expired','completed'))` | Lifecycle status |
| `key_pin` | `VARCHAR(16)` | `NULL` | Porter key pickup PIN |
| `notes` | `VARCHAR(500)` | `NOT NULL`, `DEFAULT ''` | Optional booking note |
| `cancelled_at` | `TIMESTAMPTZ` | `NULL` | Cancellation timestamp |
| `cancelled_by` | `BIGINT` | `NULL`, `REFERENCES users(id) ON DELETE SET NULL` | Actor who cancelled |
| `reminder_sent_at` | `TIMESTAMPTZ` | `NULL` | Idempotent CRON reminder marker |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Row creation time |
| `updated_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Maintained by `trg_reservations_set_updated_at` |

### `auth_audit_logs` (`0010_init_auth_audit_logs.sql`, extended in `0011_auth_audit_logs_profile_events.sql` and `0012_auth_audit_logs_reauth_events.sql`)
Append-only secret-free security audit log powering DB-backed login & profile re-authentication rate limiting (`RateLimiter`, Security Bingo `A4`) and authentication / moderation auditing (`AuditLogRepository`, Security Bingo `E5`). Never stores passwords, password hashes, session IDs, or CSRF tokens.

| Column | Type | Constraints | Notes |
| --- | --- | --- | --- |
| `id` | `BIGSERIAL` | `PRIMARY KEY` | Surrogate key |
| `user_id` | `BIGINT` | `NULL`, `REFERENCES users(id) ON DELETE SET NULL` | Subject user (`NULL` for unknown account / pre-lookup failure); preserves audit trail if account is deleted |
| `actor_user_id` | `BIGINT` | `NULL`, `REFERENCES users(id) ON DELETE SET NULL` | Optional admin/staff actor for moderation events (`ADM-01.1`) |
| `dormitory_id` | `BIGINT` | `NULL`, `REFERENCES dormitories(id) ON DELETE SET NULL` | Dormitory scope (`NULL` if non-existent/deleted) |
| `event_type` | `VARCHAR(40)` | `NOT NULL`, `CHECK (event_type IN (...))` | `login_success`, `login_failed`, `login_blocked`, `login_unverified`, `login_rate_limited`, `login_input_rejected`, `logout`, `password_reset_requested`, `password_reset_completed`, `magic_login_requested`, `magic_login_completed`, `password_changed`, `account_self_deleted`, `profile_reauth_failed`, `admin_user_blocked`, `admin_user_unblocked`, `admin_user_role_changed`, `admin_user_deleted` |
| `identifier_attempted` | `VARCHAR(64)` | `NULL`, `CHECK (identifier_attempted IS NULL OR btrim(identifier_attempted) <> '')` | Trimmed, UTF-8-scrubbed, redacted attempted identifier |
| `ip_address` | `VARCHAR(45)` | `NOT NULL`, `CHECK (btrim(ip_address) <> '')` | Canonicalized IPv4/IPv6 client IP (`inet_pton`/`inet_ntop`, fallback `'unknown'`) |
| `user_agent` | `VARCHAR(255)` | `NOT NULL`, `DEFAULT ''` | UTF-8-scrubbed, redacted single-line `User-Agent` |
| `details` | `VARCHAR(255)` | `NOT NULL`, `DEFAULT ''` | Non-secret diagnostic metadata (e.g., `scope=account;retry_after=875`) |
| `created_at` | `TIMESTAMPTZ` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Event timestamp |

- **Indexes:** `idx_auth_audit_logs_account_window` on `(dormitory_id, LOWER(identifier_attempted), created_at DESC) WHERE identifier_attempted IS NOT NULL`, `idx_auth_audit_logs_ip_window` on `(ip_address, created_at DESC)`, `idx_auth_audit_logs_user_created` on `(user_id, created_at DESC) WHERE user_id IS NOT NULL`, `idx_auth_audit_logs_event_created` on `(event_type, created_at DESC)`.

### Seeded demo data (`database/seed.sql` & `docker/db/init/003_seed_demo.sql`)
- **Dormitories:** `DS-1 Rumcajs` (`ul. Skarżyńskiego 3`), `DS-2 Leon` (`ul. Skarżyńskiego 5`), `DS-3 Bartek` (`ul. Skarżyńskiego 7`), `DS-4 Balon` (`ul. Skarżyńskiego 9`).
- **Demo accounts:** `DS-4` / `123456` (`student`), `DS-4` / `portier1` (`porter`), `DS-1` / `adm1` (`administration`), `DS-4` / `root` (`admin`). All demo passwords are documented in `database/seed.sql` / `003_seed_demo.sql` comments and hashed with `PASSWORD_ARGON2ID` (`AUTH-02.1`).
- **Common rooms, rules & reservations (`RES-01.1`):** 47 rooms (7 recreation/study rooms + 40 laundry rooms, 10 per DS, with 3 in `maintenance`), 15 category booking rules (including `restrict_to_resident_dormitory` for `laundry`), and 15 sample confirmed reservations (full-day slots for `ds4-laundry-4` and `ds1-laundry-2` + 1 upcoming student booking).

### Verified Current ERD (Mermaid — matches live DB)

```mermaid
erDiagram
    dormitories ||--o{ users : houses
    dormitories ||--o{ common_rooms : contains
    dormitories |o--o{ room_booking_rules : scopes
    dormitories |o--o{ auth_audit_logs : scopes
    users |o--o{ users : blocks
    users |o--o{ auth_audit_logs : subject_of
    users |o--o{ auth_audit_logs : acts_in
    common_rooms |o--o{ room_booking_rules : configures
    common_rooms ||--o{ reservations : booked_in
    users ||--o{ reservations : makes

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
        boolean is_blocked
        timestamptz blocked_at
        bigint blocked_by FK
        varchar blocked_reason
        timestamptz email_verified_at
        varchar email_verification_token_hash
        timestamptz email_verification_expires_at
        varchar password_reset_token_hash
        timestamptz password_reset_expires_at
        varchar magic_login_token_hash
        timestamptz magic_login_expires_at
        integer session_version
        timestamptz created_at
        timestamptz updated_at
    }

    common_rooms {
        bigserial id PK
        bigint dormitory_id FK
        varchar code UK
        varchar room_number
        varchar name
        varchar category
        varchar location
        text description
        integer capacity
        integer slot_minutes
        varchar availability_status
        boolean is_active
        varchar photo_path
        timestamptz created_at
        timestamptz updated_at
    }

    room_booking_rules {
        bigserial id PK
        bigint dormitory_id FK
        bigint room_id FK
        varchar category
        varchar rule_key
        varchar rule_value
        varchar description
        boolean is_active
        timestamptz created_at
        timestamptz updated_at
    }

    reservations {
        bigserial id PK
        bigint room_id FK
        bigint user_id FK
        timestamptz starts_at
        timestamptz ends_at
        varchar status
        varchar key_pin
        varchar notes
        timestamptz cancelled_at
        bigint cancelled_by FK
        timestamptz reminder_sent_at
        timestamptz created_at
        timestamptz updated_at
    }

    schema_migrations {
        varchar version PK
        timestamptz applied_at
    }

    cron_runs {
        bigint id PK
        varchar job_name
        timestamptz started_at
        timestamptz finished_at
        varchar status
        int expired_count
        int reminders_sent
        varchar error_summary
    }

    auth_audit_logs {
        bigserial id PK
        bigint user_id FK
        bigint actor_user_id FK
        bigint dormitory_id FK
        varchar event_type
        varchar identifier_attempted
        varchar ip_address
        varchar user_agent
        varchar details
        timestamptz created_at
    }
```

---

## 2. Planned MVP schema extensions (does not exist yet)

Tables and columns below will be added incrementally through versioned SQL migrations as each section is implemented.

### Planned alterations to existing tables
- **`dormitories`:** `porter_phone VARCHAR(30)`, `internal_phone VARCHAR(16)`, `manager_name VARCHAR(120)`, `office_hours VARCHAR(120)`, `photo_path VARCHAR(255)`, `updated_at TIMESTAMPTZ`.
- **`users`:** `segment VARCHAR(20)`, `preferred_locale VARCHAR(5) NOT NULL DEFAULT 'pl' CHECK (preferred_locale IN ('pl', 'en'))`. *(Blocking columns `is_blocked`/`blocked_at`/`blocked_by`/`blocked_reason`, `updated_at`, and `set_updated_at()` trigger are active since `0003_users_blocking.sql`; optional registration approval column `account_status` pending open question in `auth-rbac_todo.md`.)*

### Planned new tables

| Table | Purpose | Key FKs & `ON DELETE` policy (Criterion 26) |
| --- | --- | --- |
| `cleaning_duties` | Segment cleaning roster (`segment`, `due_date`, `status` `CHECK ('pending','completed','verified')`, `completed_at`, `reminder_sent_at`) | `dormitory_id -> dormitories(id) ON DELETE RESTRICT`; `assigned_user_id -> users(id) ON DELETE SET NULL`; `verified_by -> users(id) ON DELETE SET NULL` |
| `announcements` | Official dormitory or campus-wide notices (`title`, `body`, `category`, `is_pinned`, `published_at`) | `dormitory_id -> dormitories(id) ON DELETE CASCADE` (`NULL` = campus-wide); `author_id -> users(id) ON DELETE SET NULL` (preserve notice history if staff account is removed) |
| `maintenance_reports` | Resident room/facility fault reports with optional photo attachment (`title`, `description`, `location`, `status` `CHECK ('open','in_progress','resolved','rejected')`, `photo_path`, `resolved_at`) | `dormitory_id -> dormitories(id) ON DELETE RESTRICT`; `reporter_id -> users(id) ON DELETE SET NULL`; `handled_by -> users(id) ON DELETE SET NULL` |
| `notifications` | In-app resident & staff alerts (`type`, `title`, `body`, `link_url`, `read_at`) | `user_id -> users(id) ON DELETE CASCADE` |
| `staff_messages` | Operational shift messages between `porter`, `administration`, and `admin` (`subject`, `body`, `is_read`) | `dormitory_id -> dormitories(id) ON DELETE CASCADE`; `sender_id -> users(id) ON DELETE SET NULL`; `recipient_id -> users(id) ON DELETE CASCADE` (`NULL` = dormitory staff channel) |

### Active & planned PostgreSQL DB objects (Criterion 25)
1. **Transactional reservation booking *(Exists, `RES-02.1`)*:** `BEGIN` -> `SELECT ... FOR UPDATE OF cr` on `common_rooms` -> overlap check + `btree_gist` `excl_reservations_no_overlap` constraint -> `INSERT` -> `COMMIT` (`409 reservation_conflict` on overlap).
2. **Trigger function `set_updated_at()` *(Exists)*:** Active on `users`, `common_rooms`, `room_booking_rules`, and `reservations`; reuse on upcoming mutable tables (`maintenance_reports`).
3. **Reporting view `v_active_reservations` *(Exists, `0008_init_reservations.sql`)*:** Joins `reservations`, `common_rooms`, `dormitories`, and `users` for active upcoming reservations used by resident schedules, porter key checks, and CRON reminder queries.

### Planned Target MVP ERD (Mermaid)
*(Shows the 10 relational domain tables; standalone operational tables `schema_migrations` [active] and `cron_runs` [active, `0009_init_cron_runs.sql`] have no foreign keys and are documented above.)*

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

## 3. Active migration & `.sql` export pipeline (`INFRA-04`)

Because `/docker-entrypoint-initdb.d` runs **only when the PostgreSQL data volume is empty**, incremental schema changes use the versioned migration pipeline:

1. **Bootstrap (`docker/db/init/`):** `001..003` provide the initial baseline for fresh-volume Docker bootstrap (`dormitories`, base `users`, synthetic Argon2id demo seed); run `docker compose exec -T php php bin/migrate.php` on fresh volumes to apply incremental migrations `0003+` (including `users.is_blocked`).
2. **Incremental migrations (`database/migrations/` + `src/Database/MigrationRunner.php` + `bin/migrate.php`):** Numbered, forward-only, idempotent-guarded SQL files matching `NNNN_short_english_description.sql` (`0001_init_dormitories.sql`, `0002_init_users.sql`, `0003_users_blocking.sql`, and upcoming `0004_*`, ...). Each pending file executes inside its own PDO transaction under a PostgreSQL session advisory lock and is recorded in `schema_migrations`.
   - Run pending migrations: `docker compose exec -T php php bin/migrate.php`
   - Run pending migrations + idempotent demo seed: `docker compose exec -T php php bin/migrate.php --seed`
   - Read-only status check: `docker compose exec -T php php bin/migrate.php --status`
3. **Development seed (`database/seed.sql`):** Separated from schema migrations, idempotent (`ON CONFLICT ... DO NOTHING`), containing only fictional/synthetic demo accounts and dormitories (never real personal data or production credentials).
4. **Full `.sql` dump (Criterion 12 — `database/dump.sql`):** Regenerated after every schema milestone inside the `db` container as UTF-8 LF (using `pg_dump -f` + `docker cp` on Windows to avoid PowerShell UTF-16 redirection) with `--clean --if-exists --no-owner --no-privileges` and smoke-tested with `psql -v ON_ERROR_STOP=1` against an ephemeral empty PostgreSQL 18 database.
5. **README sync (Criterion 6):** Mirror the **currently applied** Mermaid `erDiagram` in `README.md` once `INFRA-09.2` authors the 14-section README so it always matches the real database.
