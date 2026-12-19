-- Add password reset and one-time magic login token columns, constraints, and partial indexes to users.
-- Forward-only, idempotent-guarded migration (PostgreSQL 18).

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS password_reset_token_hash VARCHAR(64),
    ADD COLUMN IF NOT EXISTS password_reset_expires_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS magic_login_token_hash VARCHAR(64),
    ADD COLUMN IF NOT EXISTS magic_login_expires_at TIMESTAMPTZ;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_password_reset_token_pair'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_password_reset_token_pair
            CHECK (
                (password_reset_token_hash IS NULL AND password_reset_expires_at IS NULL)
                OR (password_reset_token_hash IS NOT NULL AND password_reset_expires_at IS NOT NULL)
            );
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_password_reset_token_hash_format'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_password_reset_token_hash_format
            CHECK (
                password_reset_token_hash IS NULL
                OR password_reset_token_hash ~ '^[a-f0-9]{64}$'
            );
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_magic_login_token_pair'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_magic_login_token_pair
            CHECK (
                (magic_login_token_hash IS NULL AND magic_login_expires_at IS NULL)
                OR (magic_login_token_hash IS NOT NULL AND magic_login_expires_at IS NOT NULL)
            );
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_magic_login_token_hash_format'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_magic_login_token_hash_format
            CHECK (
                magic_login_token_hash IS NULL
                OR magic_login_token_hash ~ '^[a-f0-9]{64}$'
            );
    END IF;
END
$$;

CREATE INDEX IF NOT EXISTS idx_users_password_reset_token_hash
    ON users (password_reset_token_hash)
    WHERE password_reset_token_hash IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_users_magic_login_token_hash
    ON users (magic_login_token_hash)
    WHERE magic_login_token_hash IS NOT NULL;
