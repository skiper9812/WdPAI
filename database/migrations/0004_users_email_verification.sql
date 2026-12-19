-- Add e-mail verification columns, constraints, and partial token index to users.
-- Forward-only, idempotent-guarded migration for AUTH-04.1 (PostgreSQL 18).

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS email_verified_at TIMESTAMPTZ,
    ADD COLUMN IF NOT EXISTS email_verification_token_hash VARCHAR(64),
    ADD COLUMN IF NOT EXISTS email_verification_expires_at TIMESTAMPTZ;

-- Backfill existing seeded/pre-existing accounts so they remain able to sign in.
UPDATE users
SET email_verified_at = COALESCE(email_verified_at, created_at)
WHERE email_verified_at IS NULL
  AND email_verification_token_hash IS NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_verification_token_pair'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_verification_token_pair
            CHECK (
                (email_verification_token_hash IS NULL AND email_verification_expires_at IS NULL)
                OR (email_verification_token_hash IS NOT NULL AND email_verification_expires_at IS NOT NULL)
            );
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'chk_users_verification_token_hash_format'
          AND conrelid = 'users'::regclass
    ) THEN
        ALTER TABLE users
            ADD CONSTRAINT chk_users_verification_token_hash_format
            CHECK (
                email_verification_token_hash IS NULL
                OR email_verification_token_hash ~ '^[a-f0-9]{64}$'
            );
    END IF;
END
$$;

CREATE INDEX IF NOT EXISTS idx_users_email_verification_token_hash
    ON users (email_verification_token_hash)
    WHERE email_verification_token_hash IS NOT NULL;
