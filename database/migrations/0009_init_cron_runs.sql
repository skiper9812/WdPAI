-- Create cron_runs operational log table for INFRA-06.2 (PostgreSQL 18).
-- Forward-only, idempotent-guarded migration.

CREATE TABLE IF NOT EXISTS cron_runs (
    id BIGSERIAL PRIMARY KEY,
    job_name VARCHAR(80) NOT NULL,
    started_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at TIMESTAMPTZ,
    status VARCHAR(20) NOT NULL DEFAULT 'running' CHECK (
        status IN ('running', 'success', 'partial', 'failed')
    ),
    expired_count INTEGER NOT NULL DEFAULT 0 CHECK (expired_count >= 0),
    reminders_sent INTEGER NOT NULL DEFAULT 0 CHECK (reminders_sent >= 0),
    error_summary VARCHAR(1000) NOT NULL DEFAULT '',
    CONSTRAINT chk_cron_runs_finished_after_start CHECK (
        finished_at IS NULL OR finished_at >= started_at
    )
);

CREATE INDEX IF NOT EXISTS idx_cron_runs_job_started
    ON cron_runs (job_name, started_at DESC);
