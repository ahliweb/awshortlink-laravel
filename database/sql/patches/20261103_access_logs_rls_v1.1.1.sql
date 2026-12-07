-- Patch for EXISTING databases upgrading from v1.1.0 to v1.1.1 (fresh installs get this from 0020_*.sql).
--
-- 1. link_access_logs SELECT becomes unit-scoped (was: any authenticated actor could read every unit's telemetry).
-- 2. Adds the global-context-only DELETE policy required by the retention purge in `schedule:run`.
--
-- Idempotent. Run as the table owner / migrator (or the single connection user on shared hosting), e.g.:
--   psql -v ON_ERROR_STOP=1 -h HOST -U USER -d DB -f database/sql/patches/20261103_access_logs_rls_v1.1.1.sql
-- Works in both modes: dedicated roles (policies TO awshortlink_app) and single-user hosting (policies TO PUBLIC).
BEGIN;

DO $$
DECLARE
    grantee text := CASE WHEN EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app')
                         THEN 'awshortlink_app' ELSE 'PUBLIC' END;
BEGIN
    EXECUTE 'DROP POLICY IF EXISTS rls_023_access_logs_select ON shortlink.link_access_logs';
    EXECUTE format(
        'CREATE POLICY rls_023_access_logs_select ON shortlink.link_access_logs FOR SELECT TO %s
         USING (EXISTS (SELECT 1 FROM shortlink.links l WHERE l.id = link_access_logs.link_id))', grantee);

    EXECUTE 'DROP POLICY IF EXISTS rls_023_access_logs_delete ON shortlink.link_access_logs';
    EXECUTE format(
        'CREATE POLICY rls_023_access_logs_delete ON shortlink.link_access_logs FOR DELETE TO %s
         USING (shortlink.ctx_is_global())', grantee);
END
$$;

COMMIT;
