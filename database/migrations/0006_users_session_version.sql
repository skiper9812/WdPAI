-- Add session_version to users so password changes immediately invalidate all active sessions.
-- Forward-only, idempotent-guarded migration (PostgreSQL 18).

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS session_version INTEGER NOT NULL DEFAULT 1;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_session_version_positive'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_session_version_positive
            CHECK (session_version >= 1);
    END IF;
END
$$;
