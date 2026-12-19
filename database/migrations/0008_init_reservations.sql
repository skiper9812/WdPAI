-- Create reservations table, overlap exclusion constraint, and v_active_reservations view for RES-01.1 (PostgreSQL 18).
-- Forward-only, idempotent-guarded migration.

CREATE EXTENSION IF NOT EXISTS btree_gist;

CREATE TABLE IF NOT EXISTS reservations (
    id BIGSERIAL PRIMARY KEY,
    room_id BIGINT NOT NULL REFERENCES common_rooms(id) ON DELETE RESTRICT,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'confirmed' CHECK (
        status IN ('confirmed', 'cancelled', 'expired', 'completed')
    ),
    key_pin VARCHAR(16),
    notes VARCHAR(500) NOT NULL DEFAULT '',
    cancelled_at TIMESTAMPTZ,
    cancelled_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
    reminder_sent_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_reservations_time_range CHECK (ends_at > starts_at)
);

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'excl_reservations_no_overlap'
          AND conrelid = 'reservations'::regclass
    ) THEN
        ALTER TABLE reservations
            ADD CONSTRAINT excl_reservations_no_overlap
            EXCLUDE USING gist (
                room_id WITH =,
                tstzrange(starts_at, ends_at, '[)') WITH &&
            )
            WHERE (status = 'confirmed');
    END IF;
END
$$;

CREATE INDEX IF NOT EXISTS idx_reservations_room_time
    ON reservations (room_id, starts_at, ends_at);

CREATE INDEX IF NOT EXISTS idx_reservations_user_status
    ON reservations (user_id, status, starts_at);

CREATE INDEX IF NOT EXISTS idx_reservations_cron_reminder
    ON reservations (status, starts_at)
    WHERE status = 'confirmed' AND reminder_sent_at IS NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_trigger
        WHERE tgname = 'trg_reservations_set_updated_at'
          AND tgrelid = 'reservations'::regclass
    ) THEN
        CREATE TRIGGER trg_reservations_set_updated_at
            BEFORE UPDATE ON reservations
            FOR EACH ROW
            EXECUTE FUNCTION set_updated_at();
    END IF;
END
$$;

CREATE OR REPLACE VIEW v_active_reservations AS
SELECT
    r.id,
    r.room_id,
    cr.code AS room_code,
    cr.room_number,
    cr.name AS room_name,
    cr.category AS room_category,
    cr.dormitory_id,
    d.code AS dormitory_code,
    d.name AS dormitory_name,
    r.user_id,
    u.identifier AS user_identifier,
    u.full_name AS user_full_name,
    u.room_number AS user_room_number,
    u.email AS user_email,
    r.starts_at,
    r.ends_at,
    r.status,
    r.key_pin,
    r.reminder_sent_at,
    r.created_at
FROM reservations r
INNER JOIN common_rooms cr ON cr.id = r.room_id
INNER JOIN dormitories d ON d.id = cr.dormitory_id
INNER JOIN users u ON u.id = r.user_id
WHERE r.status = 'confirmed';
