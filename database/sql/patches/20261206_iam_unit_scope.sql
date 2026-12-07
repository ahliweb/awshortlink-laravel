-- AW Shortlink v1.5.5 database patch: IAM unit scope (issue #85, issue #87 item 3, DEC-029).
--
-- Apply BEFORE deploying the v1.5.5 code, as the table owner/migrator (operator identity, never the runtime role) or,
-- on single-user shared hosting (installed by scripts/deploy-ssh.sh), as that single connection user; over a direct
-- (non-pooled) connection, in ONE transaction (-1). Takes no variables:
--   psql -v ON_ERROR_STOP=1 -1 -h HOST -U USER -d DB -f database/sql/patches/20261206_iam_unit_scope.sql
-- Re-runnable: a second run changes nothing.
--
-- Why it is needed (the application code alone is not enough):
--   1. Force-revoking the sessions of a staff account ("Cabut sesi", also done by suspend, MFA and password reset)
--      is an UPDATE ... WHERE user_id = ... on shortlink.sessions. PostgreSQL also applies the SELECT policy to such an
--      UPDATE, and rls_004 (correctly) lets only the session owner and global actors SELECT sessions, because
--      sessions.id is the bearer token. For an Admin Unit the revocation therefore silently touched 0 rows. The new
--      SECURITY DEFINER function shortlink.revoke_user_sessions(uuid) revokes the sessions of ONE user when the caller
--      is that user, is global, or the target has an active membership/assignment in the caller's units, and never
--      returns or exposes a session id.
--   2. rls_003 (users SELECT/UPDATE) recognises a user as belonging to a unit only through a membership. A user that
--      holds an active role assignment in the unit but no membership row was invisible to that unit's admin. The two
--      policies now also accept an active assignment whose unit_id is in the caller's units.
-- No data is changed. Runtime roles stay non-owner without BYPASSRLS. Rollback: docs/deployment-no-ssh.md,
-- "Upgrade v1.5.x to v1.5.5".

DO $role$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner')
       AND pg_has_role(current_user, 'awshortlink_owner', 'MEMBER') THEN
        EXECUTE 'SET LOCAL ROLE awshortlink_owner';
    END IF;
END
$role$;

-- 1. revoke_user_sessions(uuid)
CREATE OR REPLACE FUNCTION shortlink.revoke_user_sessions(p_user uuid) RETURNS integer
LANGUAGE plpgsql
SECURITY DEFINER
SET search_path = shortlink, pg_catalog
AS $$
DECLARE
    v_rows integer;
BEGIN
    IF shortlink.ctx_actor() IS NULL THEN
        RETURN 0;
    END IF;
    IF NOT (
        p_user = shortlink.ctx_actor()
        OR shortlink.ctx_is_global()
        OR EXISTS (SELECT 1 FROM shortlink.user_unit_memberships m
                   WHERE m.user_id = p_user AND m.unit_id = ANY (shortlink.ctx_unit_ids()))
        OR EXISTS (SELECT 1 FROM shortlink.user_role_assignments a
                   WHERE a.user_id = p_user AND a.revoked_at IS NULL AND a.unit_id = ANY (shortlink.ctx_unit_ids()))
    ) THEN
        RETURN 0;
    END IF;
    UPDATE shortlink.sessions SET revoked_at = now() WHERE user_id = p_user AND revoked_at IS NULL;
    GET DIAGNOSTICS v_rows = ROW_COUNT;
    RETURN v_rows;
END;
$$;

DO $grants$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app') THEN
        EXECUTE 'REVOKE ALL ON FUNCTION shortlink.revoke_user_sessions(uuid) FROM PUBLIC';
        EXECUTE 'GRANT EXECUTE ON FUNCTION shortlink.revoke_user_sessions(uuid) TO awshortlink_app';
    END IF;
END
$grants$;

-- 2. users SELECT/UPDATE: membership OR active assignment inside the caller's units
--    (TO awshortlink_app, or TO PUBLIC on single-user hosting)
DO $pol$
DECLARE
    grantee text := CASE WHEN EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app')
                         THEN 'awshortlink_app' ELSE 'PUBLIC' END;
    cond text := 'id = shortlink.ctx_actor()
        OR shortlink.ctx_is_global()
        OR EXISTS (
            SELECT 1 FROM shortlink.user_unit_memberships m
            WHERE m.user_id = shortlink.users.id
              AND m.unit_id = ANY (shortlink.ctx_unit_ids())
        )
        OR EXISTS (
            SELECT 1 FROM shortlink.user_role_assignments a
            WHERE a.user_id = shortlink.users.id
              AND a.revoked_at IS NULL
              AND a.unit_id = ANY (shortlink.ctx_unit_ids())
        )';
BEGIN
    EXECUTE 'DROP POLICY IF EXISTS rls_003_users_select ON shortlink.users';
    EXECUTE format('CREATE POLICY rls_003_users_select ON shortlink.users FOR SELECT TO %s USING (%s)', grantee, cond);
    EXECUTE 'DROP POLICY IF EXISTS rls_003_users_update ON shortlink.users';
    EXECUTE format('CREATE POLICY rls_003_users_update ON shortlink.users FOR UPDATE TO %s USING (%s) WITH CHECK (%s)', grantee, cond, cond);
END
$pol$;
