-- AW Shortlink database patch: cross-process API key rate limit (issue #109).
--
-- Adds the fixed-window counter used by OpsAndSecurityService::authenticateApiToken() to shortlink.api_credentials
-- (fresh installs get the same columns from database/sql/rls/0010_schema_and_tables.sql):
--   rate_window_start  start of the current one-minute window (NULL until the first request)
--   rate_window_hits   accepted requests counted in that window
-- No new table, no new policy, no function: the columns sit under the existing rls_022_apikeys_* policies and the
-- table-level grants of the runtime role, so the patch is the same on a role-separated install and on single-user
-- hosting. It creates no SECURITY DEFINER function, so it does not touch the ADR-0011 maintenance pattern.
--
-- Apply BEFORE database/sql/patches/20261206_rls_single_user_maintenance.sql so that patch (#99) stays the last one
-- applied. It is order-independent technically (DDL on two columns), the order only keeps the documented sequence.
-- Run as the table owner / migrator (single-user hosting: the one connection user, which owns the tables), over a direct
-- (non-pooled) connection, in ONE transaction:
--   psql -v ON_ERROR_STOP=1 -1 -h HOST -U USER -d DB -f database/sql/patches/20261207_api_key_rate_limit.sql
-- Idempotent: a second run changes nothing. Reads and writes no data rows (existing keys start with counter 0).
-- Rollback: docs/deployment-no-ssh.md, "Patch #109".

DO $role$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner')
       AND pg_has_role(current_user, 'awshortlink_owner', 'MEMBER') THEN
        EXECUTE 'SET LOCAL ROLE awshortlink_owner';
    END IF;
END
$role$;

ALTER TABLE shortlink.api_credentials ADD COLUMN IF NOT EXISTS rate_window_start timestamptz;
ALTER TABLE shortlink.api_credentials ADD COLUMN IF NOT EXISTS rate_window_hits integer NOT NULL DEFAULT 0;

DO $chk$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM pg_constraint
        WHERE conrelid = 'shortlink.api_credentials'::regclass AND conname = 'api_credentials_rate_window_hits_check'
    ) THEN
        ALTER TABLE shortlink.api_credentials
            ADD CONSTRAINT api_credentials_rate_window_hits_check CHECK (rate_window_hits >= 0);
    END IF;
END
$chk$;
