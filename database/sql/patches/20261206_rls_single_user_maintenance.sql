-- AW Shortlink database patch: RLS "maintenance condition" for single-user hosting (issue #99, ADR-0011, DEC-030, THR-027).
--
-- Apply AFTER ALL other patches (the older ones re-create definer functions without the pattern), as the table owner (on single-user shared hosting installed by
-- scripts/deploy-ssh.sh: the one connection user, which owns the tables) or as the owner/migrator identity on a
-- role-separated install; over a direct (non-pooled) connection, in ONE transaction (-1). Takes no variables:
--   psql -v ON_ERROR_STOP=1 -1 -h HOST -U USER -d DB -f database/sql/patches/20261206_rls_single_user_maintenance.sql
-- Re-runnable: a second run changes nothing. It does DDL only: it reads and writes no data rows, so it needs no
-- maintenance session setting itself. Rollback: docs/deployment-no-ssh.md, "Patch #99 untuk hosting satu pengguna".
--
-- Why it is needed:
--   On single-user hosting there are no awshortlink_* roles, so the import rewrote every `TO awshortlink_<role>` policy
--   into `TO PUBLIC`. That also hit the 29 policies rls_owner_migrator_<table>, which exist for the NOLOGIN owner role
--   only and are `USING (true) WITH CHECK (true)`. They became permissive policies for everybody; permissive policies
--   are ORed, so RLS no longer filtered rows for the runtime role (only the restrictive rls_030_* policies still held).
--
-- What it does:
--   1. Creates shortlink.ctx_maintenance() (true only when the setting app.rls_maintenance is 'on').
--   2. Turns the 7 SECURITY DEFINER functions into save/restore wrappers around <name>_impl() functions: the
--      maintenance setting is 'on' only while the wrapped logic runs and is restored on exit. Safe on both topologies.
--      (A `SET app.rls_maintenance` clause on the functions is impossible: PostgreSQL refuses it for non-superusers.)
--      Fails closed (aborts the transaction) if any SECURITY DEFINER function still lacks the pattern.
--   3. SINGLE-USER INSTALLS ONLY (the owner stand-in policies are TO PUBLIC; no role awshortlink_app): rewrites the predicate of each rls_owner_migrator_<table>
--      policy from `true` to `(SELECT shortlink.ctx_maintenance())` for both USING and WITH CHECK. Role-separated
--      installs keep `TO awshortlink_owner USING (true)`: nothing changes there.
-- Runtime roles stay non-owner without BYPASSRLS on role-separated installs; no data is changed.

DO $role$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner')
       AND pg_has_role(current_user, 'awshortlink_owner', 'MEMBER') THEN
        EXECUTE 'SET LOCAL ROLE awshortlink_owner';
    END IF;
END
$role$;

-- 1. maintenance predicate function (same definition as database/sql/rls/0010_schema_and_tables.sql)
CREATE OR REPLACE FUNCTION shortlink.ctx_maintenance() RETURNS boolean
LANGUAGE sql STABLE
SET search_path = pg_catalog
AS $fn$
    SELECT coalesce(current_setting('app.rls_maintenance', true), '') = 'on'
$fn$;

-- 2. SECURITY DEFINER functions: the SQL/plpgsql logic moves unchanged into <name>_impl() (SECURITY INVOKER, not
--    executable by PUBLIC); <name>() stays the SECURITY DEFINER entry point (same signature, owner and grants, which
--    CREATE OR REPLACE keeps) and becomes the save/restore wrapper. Same definitions as database/sql/rls/0010 and 0030.
--    PostgreSQL refuses `SET app.rls_maintenance` on a function for non-superusers, hence the wrapper.

-- ctx_actor_is_owner_account_impl: the unchanged logic (SECURITY INVOKER), created BEFORE its wrapper; same definition as
-- database/sql/rls/0010_schema_and_tables.sql. A v1.5.x database has no _impl functions (v1.5.8 fix: without this
-- block the patch failed with "function shortlink.ctx_actor_is_owner_account_impl() does not exist").
CREATE OR REPLACE FUNCTION shortlink.ctx_actor_is_owner_account_impl() RETURNS boolean
LANGUAGE sql STABLE
SET search_path = pg_catalog
AS $$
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
$$;

-- ctx_actor_is_owner_account: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while ctx_actor_is_owner_account_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
CREATE OR REPLACE FUNCTION shortlink.ctx_actor_is_owner_account() RETURNS boolean
LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
    v_result boolean;
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    v_result := shortlink.ctx_actor_is_owner_account_impl();
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
    RETURN v_result;
END;
$$;

REVOKE ALL ON FUNCTION shortlink.ctx_actor_is_owner_account_impl() FROM PUBLIC;

-- ctx_actor_has_full_link_scope_impl: the unchanged logic (SECURITY INVOKER), created BEFORE its wrapper; same definition as
-- database/sql/rls/0010_schema_and_tables.sql. A v1.5.x database has no _impl functions (v1.5.8 fix: without this
-- block the patch failed with "function shortlink.ctx_actor_has_full_link_scope_impl() does not exist").
CREATE OR REPLACE FUNCTION shortlink.ctx_actor_has_full_link_scope_impl() RETURNS boolean
LANGUAGE sql STABLE
SET search_path = pg_catalog
AS $$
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
                 AND r.key IN ('platform_owner', 'org_admin', 'approver')
                 AND r.status = 'active'
                 AND ura.revoked_at IS NULL
                 AND ura.valid_from <= now()
                 AND (ura.valid_until IS NULL OR ura.valid_until > now())
           )
$$;

-- ctx_actor_has_full_link_scope: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while ctx_actor_has_full_link_scope_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
CREATE OR REPLACE FUNCTION shortlink.ctx_actor_has_full_link_scope() RETURNS boolean
LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
    v_result boolean;
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    v_result := shortlink.ctx_actor_has_full_link_scope_impl();
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
    RETURN v_result;
END;
$$;

REVOKE ALL ON FUNCTION shortlink.ctx_actor_has_full_link_scope_impl() FROM PUBLIC;

-- user_is_sod_exempt_impl: the unchanged logic (SECURITY INVOKER), created BEFORE its wrapper; same definition as
-- database/sql/rls/0010_schema_and_tables.sql. A v1.5.x database has no _impl functions (v1.5.8 fix: without this
-- block the patch failed with "function shortlink.user_is_sod_exempt_impl() does not exist").
CREATE OR REPLACE FUNCTION shortlink.user_is_sod_exempt_impl(p_user uuid) RETURNS boolean
LANGUAGE sql STABLE
SET search_path = pg_catalog
AS $$
    SELECT p_user IS NOT NULL AND (
           EXISTS (
               SELECT 1 FROM shortlink.users u
               WHERE u.id = p_user AND u.status = 'active' AND u.is_protected_owner = true
           )
        OR EXISTS (
               SELECT 1
               FROM shortlink.user_role_assignments ura
               JOIN shortlink.roles r ON r.id = ura.role_id
               JOIN shortlink.users u ON u.id = ura.user_id
               WHERE ura.user_id = p_user
                 AND u.status = 'active'
                 AND r.key IN ('platform_owner', 'org_admin')
                 AND r.status = 'active'
                 AND ura.revoked_at IS NULL
                 AND ura.valid_from <= now()
                 AND (ura.valid_until IS NULL OR ura.valid_until > now())
           ))
$$;

-- user_is_sod_exempt: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while user_is_sod_exempt_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
CREATE OR REPLACE FUNCTION shortlink.user_is_sod_exempt(p_user uuid) RETURNS boolean
LANGUAGE plpgsql STABLE SECURITY DEFINER
SET search_path = pg_catalog
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
    v_result boolean;
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    v_result := shortlink.user_is_sod_exempt_impl(p_user);
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
    RETURN v_result;
END;
$$;

REVOKE ALL ON FUNCTION shortlink.user_is_sod_exempt_impl(uuid) FROM PUBLIC;

-- record_click: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while record_click_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
-- Impl (SECURITY INVOKER; only reachable through the wrapper below):
CREATE OR REPLACE FUNCTION shortlink.record_click_impl(
    p_link_id uuid,
    p_bot_class smallint DEFAULT 0,
    p_channel_code text DEFAULT ''
) RETURNS void
LANGUAGE plpgsql
SET search_path = shortlink, pg_temp
AS $$
DECLARE
    v_unit_id uuid;
    v_safe_channel text;
BEGIN
    IF p_link_id IS NULL OR p_bot_class < 0 OR p_bot_class > 3 THEN
        RAISE EXCEPTION 'Invalid record_click parameters' USING ERRCODE = '22023';
    END IF;

    -- Synthetic health probes (bot_class = 3) are never counted in campaign analytics
    IF p_bot_class = 3 THEN
        RETURN;
    END IF;

    SELECT l.unit_id INTO v_unit_id
    FROM shortlink.links l
    WHERE l.id = p_link_id
      AND l.status = 'active'
      AND l.published_at IS NOT NULL
      AND l.published_at <= now()
      AND (l.expires_at IS NULL OR l.expires_at > now());

    IF v_unit_id IS NULL THEN
        RETURN;
    END IF;

    v_safe_channel := coalesce(regexp_replace(lower(p_channel_code), '[^a-z0-9_-]', '', 'g'), '');

    INSERT INTO shortlink.link_daily_stats (
        link_id,
        unit_id,
        date_utc,
        channel_code,
        valid_clicks,
        suspected_bot,
        rejected,
        updated_at
    )
    VALUES (
        p_link_id,
        v_unit_id,
        (now() AT TIME ZONE 'UTC')::date,
        v_safe_channel,
        CASE WHEN p_bot_class = 0 THEN 1 ELSE 0 END,
        CASE WHEN p_bot_class IN (1, 2) THEN 1 ELSE 0 END,
        0,
        now()
    )
    ON CONFLICT (link_id, date_utc, channel_code)
    DO UPDATE SET
        valid_clicks = shortlink.link_daily_stats.valid_clicks + EXCLUDED.valid_clicks,
        suspected_bot = shortlink.link_daily_stats.suspected_bot + EXCLUDED.suspected_bot,
        updated_at = now();
END;
$$;

CREATE OR REPLACE FUNCTION shortlink.record_click(p_link_id uuid,
    p_bot_class smallint DEFAULT 0,
    p_channel_code text DEFAULT '') RETURNS void
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = shortlink, pg_temp
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    PERFORM shortlink.record_click_impl(p_link_id, p_bot_class, p_channel_code);
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
END;
$$;

REVOKE ALL ON FUNCTION shortlink.record_click_impl(uuid, smallint, text) FROM PUBLIC;

-- set_access_log_client_data: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while set_access_log_client_data_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
-- Impl (SECURITY INVOKER; only reachable through the wrapper below):
CREATE OR REPLACE FUNCTION shortlink.set_access_log_client_data_impl(
    p_id uuid,
    p_screen text DEFAULT NULL,
    p_lat numeric DEFAULT NULL,
    p_lon numeric DEFAULT NULL
) RETURNS boolean
LANGUAGE plpgsql
SET search_path = shortlink, pg_temp
AS $$
DECLARE
    v_rows integer;
BEGIN
    IF p_id IS NULL THEN
        RETURN false;
    END IF;
    IF p_screen IS NOT NULL AND (length(p_screen) > 24 OR p_screen !~ '^[0-9]{3,5}x[0-9]{3,5}( @[0-9](\.[0-9])?x)?$') THEN
        RAISE EXCEPTION 'Invalid screen resolution' USING ERRCODE = '22023';
    END IF;
    IF (p_lat IS NULL) <> (p_lon IS NULL)
       OR (p_lat IS NOT NULL AND (p_lat < -90 OR p_lat > 90 OR p_lon < -180 OR p_lon > 180)) THEN
        RAISE EXCEPTION 'Invalid coordinates' USING ERRCODE = '22023';
    END IF;

    UPDATE shortlink.link_access_logs
       SET screen_resolution = COALESCE(screen_resolution, p_screen),
           latitude = CASE WHEN p_lat IS NOT NULL AND location_source IS DISTINCT FROM 'device'
                           THEN round(p_lat, 2) ELSE latitude END,
           longitude = CASE WHEN p_lon IS NOT NULL AND location_source IS DISTINCT FROM 'device'
                            THEN round(p_lon, 2) ELSE longitude END,
           location_source = CASE WHEN p_lat IS NOT NULL AND location_source IS DISTINCT FROM 'device'
                                  THEN 'device' ELSE location_source END
     WHERE id = p_id
       AND occurred_at > now() - interval '15 minutes';
    GET DIAGNOSTICS v_rows = ROW_COUNT;

    RETURN v_rows = 1;
END;
$$;

CREATE OR REPLACE FUNCTION shortlink.set_access_log_client_data(p_id uuid,
    p_screen text DEFAULT NULL,
    p_lat numeric DEFAULT NULL,
    p_lon numeric DEFAULT NULL) RETURNS boolean
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = shortlink, pg_temp
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
    v_result boolean;
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    v_result := shortlink.set_access_log_client_data_impl(p_id, p_screen, p_lat, p_lon);
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
    RETURN v_result;
END;
$$;

REVOKE ALL ON FUNCTION shortlink.set_access_log_client_data_impl(uuid, text, numeric, numeric) FROM PUBLIC;

-- audit_chain_tail: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while audit_chain_tail_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
-- Impl (SECURITY INVOKER; only reachable through the wrapper below):
CREATE OR REPLACE FUNCTION shortlink.audit_chain_tail_impl() RETURNS text
LANGUAGE plpgsql
SET search_path = shortlink, pg_catalog
AS $$
DECLARE
    v_tail text;
BEGIN
    PERFORM pg_advisory_xact_lock(20261101);
    SELECT row_hash INTO v_tail
    FROM shortlink.link_audit_events
    ORDER BY id DESC
    LIMIT 1;

    RETURN coalesce(v_tail, encode(sha256('AWSHORTLINK-GENESIS-V1'::bytea), 'hex'));
END;
$$;

CREATE OR REPLACE FUNCTION shortlink.audit_chain_tail() RETURNS text
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = shortlink, pg_catalog
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
    v_result text;
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    v_result := shortlink.audit_chain_tail_impl();
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
    RETURN v_result;
END;
$$;

REVOKE ALL ON FUNCTION shortlink.audit_chain_tail_impl() FROM PUBLIC;

-- revoke_user_sessions: SECURITY DEFINER wrapper (ADR-0011, #99). Turns the maintenance setting on ONLY while revoke_user_sessions_impl() runs and
-- restores the previous value on the single exit (an error aborts the statement; the caller's rollback or savepoint
-- restores it). PostgreSQL refuses `SET app.x` on a function definition for non-superusers, hence this pattern. EVERY
-- SECURITY DEFINER function in schema shortlink must follow it (checked by tests/01 and tests/27).
-- Impl (SECURITY INVOKER; only reachable through the wrapper below):
CREATE OR REPLACE FUNCTION shortlink.revoke_user_sessions_impl(p_user uuid) RETURNS integer
LANGUAGE plpgsql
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

CREATE OR REPLACE FUNCTION shortlink.revoke_user_sessions(p_user uuid) RETURNS integer
LANGUAGE plpgsql SECURITY DEFINER
SET search_path = shortlink, pg_catalog
AS $$
DECLARE
    v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '');
    v_result integer;
BEGIN
    PERFORM set_config('app.rls_maintenance', 'on', true);
    v_result := shortlink.revoke_user_sessions_impl(p_user);
    PERFORM set_config('app.rls_maintenance', v_maint_prev, true);
    RETURN v_result;
END;
$$;

REVOKE ALL ON FUNCTION shortlink.revoke_user_sessions_impl(uuid) FROM PUBLIC;

-- 2b. Fail closed if ANY SECURITY DEFINER function of the schema lacks the wrapper pattern (older patches 20261104,
--     20261106, 20261205, 20261206_iam_unit_scope re-create definer functions WITHOUT it; apply this patch after all
--     of them). A definer function without the pattern is not a leak (it simply cannot read rows under the
--     maintenance-conditioned policies on single-user hosting), but it would silently break a feature, so the single
--     transaction is aborted and nothing is changed.
DO $guard$
DECLARE
    v_bad text;
BEGIN
    SELECT string_agg(p.oid::regprocedure::text, ', ') INTO v_bad
    FROM pg_catalog.pg_proc p
    JOIN pg_catalog.pg_namespace n ON n.oid = p.pronamespace
    WHERE n.nspname = 'shortlink'
      AND p.prosecdef
      AND (position('set_config(''app.rls_maintenance'', ''on'', true)' IN p.prosrc) = 0
           OR position('set_config(''app.rls_maintenance'', v_maint_prev, true)' IN p.prosrc) = 0);
    IF v_bad IS NOT NULL THEN
        RAISE EXCEPTION 'SECURITY DEFINER function(s) without the maintenance save/restore pattern: %. Apply the earlier patches first or port the function (ADR-0011).', v_bad;
    END IF;
END
$guard$;

-- 3. single-user installs only: owner/migrator stand-in policies become maintenance-conditioned.
--    "Single-user" is detected on the policies themselves: a role-separated install keeps these policies
--    `TO awshortlink_owner` (roles = {awshortlink_owner}), a single-user install has them `TO PUBLIC`. Only the latter
--    is the bug, so only `PUBLIC` policies are touched (equivalent to "no role awshortlink_app", but also right when the
--    cluster has the roles for another database).
DO $pol$
DECLARE
    pol record;
    v_changed integer := 0;
    v_left text;
BEGIN
    FOR pol IN
        SELECT schemaname, tablename, policyname
        FROM pg_catalog.pg_policies
        WHERE schemaname = 'shortlink'
          AND policyname LIKE 'rls\_owner\_migrator\_%'
          AND permissive = 'PERMISSIVE'
          AND 'public' = ANY (roles)
          AND (btrim(coalesce(qual, '')) = 'true' OR btrim(coalesce(with_check, '')) = 'true')
    LOOP
        EXECUTE format(
            'ALTER POLICY %I ON %I.%I USING ((SELECT shortlink.ctx_maintenance())) WITH CHECK ((SELECT shortlink.ctx_maintenance()))',
            pol.policyname, pol.schemaname, pol.tablename
        );
        v_changed := v_changed + 1;
    END LOOP;
    RAISE NOTICE 'rls_owner_migrator_* policies rewritten to the maintenance predicate: %', v_changed;

    -- Report (never silently accept) any other permissive "true" policy that still applies to PUBLIC. The only
    -- expected ones are the two append-only INSERT policies on link_access_logs.
    SELECT string_agg(policyname, ', ') INTO v_left
    FROM pg_catalog.pg_policies
    WHERE schemaname = 'shortlink'
      AND permissive = 'PERMISSIVE'
      AND 'public' = ANY (roles)
      AND (btrim(coalesce(qual, '')) = 'true' OR btrim(coalesce(with_check, '')) = 'true')
      AND NOT (tablename = 'link_access_logs' AND cmd = 'INSERT');
    IF v_left IS NOT NULL THEN
        RAISE WARNING 'Unexpected permissive "true" policies remain: %. Investigate (docs/deployment-no-ssh.md, Patch #99).', v_left;
    END IF;
END
$pol$;
