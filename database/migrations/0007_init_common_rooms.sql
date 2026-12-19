-- Create common_rooms and room_booking_rules tables for RES-01.1 (PostgreSQL 18).
-- Forward-only, idempotent-guarded migration.

CREATE TABLE IF NOT EXISTS common_rooms (
    id BIGSERIAL PRIMARY KEY,
    dormitory_id BIGINT NOT NULL REFERENCES dormitories(id) ON DELETE RESTRICT,
    code VARCHAR(64) NOT NULL UNIQUE,
    room_number VARCHAR(24) NOT NULL,
    name VARCHAR(120) NOT NULL,
    category VARCHAR(32) NOT NULL CHECK (
        category IN ('laundry', 'billiards', 'tabletennis', 'cinema', 'boardgames', 'chillout', 'study', 'other')
    ),
    location VARCHAR(120) NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    capacity INTEGER NOT NULL DEFAULT 1 CHECK (capacity > 0),
    slot_minutes INTEGER NOT NULL DEFAULT 120 CHECK (slot_minutes IN (30, 60, 90, 120, 180, 240)),
    availability_status VARCHAR(24) NOT NULL DEFAULT 'available' CHECK (
        availability_status IN ('available', 'maintenance')
    ),
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    photo_path VARCHAR(255),
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_common_rooms_code_nonempty CHECK (btrim(code) <> ''),
    CONSTRAINT chk_common_rooms_name_nonempty CHECK (btrim(name) <> '')
);

CREATE INDEX IF NOT EXISTS idx_common_rooms_dormitory_category
    ON common_rooms (dormitory_id, category);

CREATE INDEX IF NOT EXISTS idx_common_rooms_active_status
    ON common_rooms (is_active, availability_status);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_trigger
        WHERE tgname = 'trg_common_rooms_set_updated_at'
          AND tgrelid = 'common_rooms'::regclass
    ) THEN
        CREATE TRIGGER trg_common_rooms_set_updated_at
            BEFORE UPDATE ON common_rooms
            FOR EACH ROW
            EXECUTE FUNCTION set_updated_at();
    END IF;
END
$$;

CREATE TABLE IF NOT EXISTS room_booking_rules (
    id BIGSERIAL PRIMARY KEY,
    dormitory_id BIGINT REFERENCES dormitories(id) ON DELETE CASCADE,
    room_id BIGINT REFERENCES common_rooms(id) ON DELETE CASCADE,
    category VARCHAR(32) CHECK (
        category IS NULL OR category IN ('laundry', 'billiards', 'tabletennis', 'cinema', 'boardgames', 'chillout', 'study', 'other')
    ),
    rule_key VARCHAR(64) NOT NULL CHECK (
        rule_key IN (
            'max_duration_hours',
            'max_daily_hours',
            'max_weekly_bookings',
            'min_advance_minutes',
            'max_advance_days',
            'restrict_to_resident_dormitory'
        )
    ),
    rule_value VARCHAR(64) NOT NULL CHECK (btrim(rule_value) <> ''),
    description VARCHAR(255) NOT NULL DEFAULT '',
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_room_booking_rules_scope CHECK (
        NOT (room_id IS NOT NULL AND category IS NOT NULL)
    )
);

CREATE UNIQUE INDEX IF NOT EXISTS uq_room_booking_rules_room_key
    ON room_booking_rules (room_id, rule_key)
    WHERE room_id IS NOT NULL;

CREATE UNIQUE INDEX IF NOT EXISTS uq_room_booking_rules_cat_dorm_key
    ON room_booking_rules (COALESCE(dormitory_id, 0), category, rule_key)
    WHERE room_id IS NULL AND category IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_room_booking_rules_active
    ON room_booking_rules (is_active, category, room_id);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_trigger
        WHERE tgname = 'trg_room_booking_rules_set_updated_at'
          AND tgrelid = 'room_booking_rules'::regclass
    ) THEN
        CREATE TRIGGER trg_room_booking_rules_set_updated_at
            BEFORE UPDATE ON room_booking_rules
            FOR EACH ROW
            EXECUTE FUNCTION set_updated_at();
    END IF;
END
$$;
