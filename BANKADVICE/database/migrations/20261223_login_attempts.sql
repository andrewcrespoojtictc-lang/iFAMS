BEGIN;

CREATE TABLE IF NOT EXISTS public.login_attempts (
    attempt_key CHAR(64) PRIMARY KEY,
    failed_attempts INTEGER NOT NULL DEFAULT 0,
    window_started_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    locked_until TIMESTAMPTZ NULL
);

COMMIT;
