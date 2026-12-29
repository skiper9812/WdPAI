-- Create auth_audit_logs table for AUTH-05.1 (Security Bingo A4 & E5, PostgreSQL 18).
-- Forward-only, idempotent-guarded migration.
-- NEVER stores passwords, password hashes, session IDs, or CSRF tokens.

CREATE TABLE IF NOT EXISTS auth_audit_logs (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
    actor_user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
    dormitory_id BIGINT REFERENCES dormitories(id) ON DELETE SET NULL,
    event_type VARCHAR(40) NOT NULL CHECK (
        event_type IN (
            'login_success',
            'login_failed',
            'login_blocked',
            'login_unverified',
            'login_rate_limited',
            'login_input_rejected',
            'logout',
            'password_reset_requested',
            'password_reset_completed',
            'magic_login_requested',
            'magic_login_completed',
            'admin_user_blocked',
            'admin_user_unblocked',
            'admin_user_role_changed',
            'admin_user_deleted'
        )
    ),
    identifier_attempted VARCHAR(64) CHECK (
        identifier_attempted IS NULL OR btrim(identifier_attempted) <> ''
    ),
    ip_address VARCHAR(45) NOT NULL CHECK (btrim(ip_address) <> ''),
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    details VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_auth_audit_logs_account_window
    ON auth_audit_logs (dormitory_id, LOWER(identifier_attempted), created_at DESC)
    WHERE identifier_attempted IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_auth_audit_logs_ip_window
    ON auth_audit_logs (ip_address, created_at DESC);

CREATE INDEX IF NOT EXISTS idx_auth_audit_logs_user_created
    ON auth_audit_logs (user_id, created_at DESC)
    WHERE user_id IS NOT NULL;

CREATE INDEX IF NOT EXISTS idx_auth_audit_logs_event_created
    ON auth_audit_logs (event_type, created_at DESC);
