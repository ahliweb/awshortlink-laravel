-- Patch for EXISTING databases upgrading from v1.3.x to v1.4.0 (fresh installs get this from 0010_*.sql / 0020_*.sql).
--
-- Enforces the creator-ownership rule of ADR-0009 (a non-owner sees/changes only links they created; owner accounts see
-- all) at the PostgreSQL layer too, as defense in depth (RLS-030):
--   1. shortlink.ctx_link_scope_is_own()          reads the transaction-local `app.link_scope` ('own' | 'all').
--   2. shortlink.ctx_actor_is_owner_account()     SECURITY DEFINER owner-account predicate (same semantics as
--                                                  App\Domain\Links\LinkOwnership::isOwnerAccount()).
--   3. RESTRICTIVE policies rls_030_*_creator_scope on links, link_destinations, link_approvals, link_daily_stats,
--      link_qr_assets and abuse_reports. They only bite when `app.link_scope` = 'own'; unset/'all' (public resolver,
--      migrator, scheduler, system context, review/triage contexts) is unrestricted.
--
-- APPLY THIS PATCH BEFORE DEPLOYING THE v1.4.0 CODE. Code without the patch keeps working (the setting is simply
-- ignored) but the database layer would not enforce the rule, and the security posture check reports unhealthy.
-- Rollback: DROP POLICY rls_030_*_creator_scope on the six tables (see docs/postgresql-rls-design.md); the code keeps
-- enforcing ADR-0009 at the application and query boundaries.
--
-- Idempotent (run it twice safely). Run as the table owner / migrator (or the single connection user on shared hosting):
--   psql -v ON_ERROR_STOP=1 -h HOST -U USER -d DB -f database/sql/patches/20261106_link_creator_rls_v1.4.0.sql
-- Works in both modes: dedicated roles (policies TO awshortlink_app; objects created as awshortlink_owner when the
-- running user may assume that role) and single-user hosting (policies TO PUBLIC; objects owned by the running user).
-- In single-user mode the SECURITY DEFINER function runs as that user, so it must be able to read users,
-- user_role_assignments and roles under the policies that exist there; if it cannot, owner accounts are treated as
-- ordinary creators at the database layer (fail closed), never as a wider scope.
BEGIN;

-- Create objects as the schema owner whenever possible so the SECURITY DEFINER function runs with owner privileges.
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner')
       AND pg_has_role(current_user, 'awshortlink_owner', 'MEMBER') THEN
        EXECUTE 'SET LOCAL ROLE awshortlink_owner';
    END IF;
END
$$;

CREATE OR REPLACE FUNCTION shortlink.ctx_link_scope_is_own() RETURNS boolean
LANGUAGE sql STABLE
SET search_path = pg_catalog
AS $fn$
    SELECT coalesce(current_setting('app.link_scope', true), '') = 'own'
$fn$;

CREATE OR REPLACE FUNCTION shortlink.ctx_actor_is_owner_account() RETURNS boolean
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = pg_catalog
AS $fn$
    SELECT EXISTS (
               SELECT 1 FROM shortlink.users u
               WHERE u.id = shortlink.ctx_actor()
                 AND u.status = 'active'
                 AND u.is_protected_owner = true
           )
        OR EXISTS (
               SELECT 1
               FROM shortlink.user_role_assignments ura
               JOIN shortlink.roles r ON r.id = ura.role_id
               JOIN shortlink.users u ON u.id = ura.user_id
               WHERE ura.user_id = shortlink.ctx_actor()
                 AND u.status = 'active'
                 AND r.key = 'platform_owner'
                 AND r.status = 'active'
                 AND ura.revoked_at IS NULL
                 AND ura.valid_from <= now()
                 AND (ura.valid_until IS NULL OR ura.valid_until > now())
           )
$fn$;

DO $$
DECLARE
    grantee text := CASE WHEN EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app')
                         THEN 'awshortlink_app' ELSE 'PUBLIC' END;
    own_cond text := 'NOT (SELECT shortlink.ctx_link_scope_is_own())
        OR creator_id = (SELECT shortlink.ctx_actor())
        OR (SELECT shortlink.ctx_actor_is_owner_account())';
    child_cond text;
    pol text;
    t text;
BEGIN
    IF grantee <> 'PUBLIC' THEN
        EXECUTE 'REVOKE ALL ON FUNCTION shortlink.ctx_actor_is_owner_account() FROM PUBLIC';
        EXECUTE format('GRANT EXECUTE ON FUNCTION shortlink.ctx_actor_is_owner_account() TO %I', grantee);
    END IF;

    EXECUTE 'DROP POLICY IF EXISTS rls_030_links_creator_scope ON shortlink.links';
    EXECUTE format(
        'CREATE POLICY rls_030_links_creator_scope ON shortlink.links AS RESTRICTIVE FOR ALL TO %s
         USING (%s) WITH CHECK (%s)', grantee, own_cond, own_cond);

    FOREACH t IN ARRAY ARRAY['link_destinations', 'link_approvals', 'link_daily_stats', 'link_qr_assets', 'abuse_reports'] LOOP
        pol := 'rls_030_' || t || '_creator_scope';
        child_cond := format(
            'NOT (SELECT shortlink.ctx_link_scope_is_own())
        OR (SELECT shortlink.ctx_actor_is_owner_account())
        OR EXISTS (SELECT 1 FROM shortlink.links l WHERE l.id = %I.link_id)', t);
        EXECUTE format('DROP POLICY IF EXISTS %I ON shortlink.%I', pol, t);
        EXECUTE format(
            'CREATE POLICY %I ON shortlink.%I AS RESTRICTIVE FOR ALL TO %s USING (%s) WITH CHECK (%s)',
            pol, t, grantee, child_cond, child_cond);
    END LOOP;
END
$$;

RESET ROLE;

COMMIT;
