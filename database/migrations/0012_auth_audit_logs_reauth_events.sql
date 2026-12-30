-- Extend auth_audit_logs.event_type CHECK constraint with profile_reauth_failed (PROF-02.3).
-- Forward-only, idempotent-guarded migration (PostgreSQL 18).

DO $$
DECLARE
    constraint_name TEXT;
BEGIN
    SELECT con.conname INTO constraint_name
    FROM pg_constraint con
    INNER JOIN pg_attribute att
        ON att.attrelid = con.conrelid
       AND att.attnum = ANY (con.conkey)
    WHERE con.conrelid = 'auth_audit_logs'::regclass
      AND con.contype = 'c'
      AND att.attname = 'event_type'
    LIMIT 1;

    IF constraint_name IS NOT NULL THEN
        EXECUTE format('ALTER TABLE auth_audit_logs DROP CONSTRAINT %I', constraint_name);
    END IF;

    ALTER TABLE auth_audit_logs
        ADD CONSTRAINT chk_auth_audit_logs_event_type
        CHECK (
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
                'password_changed',
                'account_self_deleted',
                'profile_reauth_failed',
                'admin_user_blocked',
                'admin_user_unblocked',
                'admin_user_role_changed',
                'admin_user_deleted'
            )
        );
END
$$;
