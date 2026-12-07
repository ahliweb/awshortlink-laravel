-- 0030_resolver_view_and_click_fn.sql: Isolated public resolver surface & bounded click counter (ALG-003, ALG-005, DES-003, DES-011)
-- Owned by awshortlink_owner; awshortlink_resolver has SELECT on the view and EXECUTE on record_click() only.

SET ROLE awshortlink_owner;
SET search_path = shortlink, pg_catalog;

DROP VIEW IF EXISTS shortlink.public_resolvable_links;
CREATE VIEW shortlink.public_resolvable_links WITH (security_barrier = true) AS
SELECT
    l.id AS id,
    l.id AS link_id,
    l.unit_id,
    l.namespace,
    l.slug_normalized AS slug,
    l.title,
    l.visibility,
    l.retired_public_message,
    CASE
        WHEN l.status = 'active'
             AND l.published_at <= now()
             AND (l.expires_at IS NULL OR l.expires_at > now())
             AND d.id IS NOT NULL
        THEN 'active'
        WHEN (l.status = 'archived' OR (l.status = 'active' AND l.expires_at <= now()))
             AND l.retired_public_message = true
        THEN 'retired'
        ELSE 'unavailable'
    END AS status,
    CASE
        WHEN l.status = 'active'
             AND l.published_at <= now()
             AND (l.expires_at IS NULL OR l.expires_at > now())
        THEN d.url_canonical
        ELSE NULL
    END AS target_url,
    l.expires_at
FROM shortlink.links l
LEFT JOIN shortlink.link_destinations d
       ON d.id = l.current_destination_id
      AND d.link_id = l.id
      AND d.status = 'current'
WHERE l.published_at IS NOT NULL;

REVOKE ALL ON shortlink.public_resolvable_links FROM PUBLIC;
GRANT SELECT ON shortlink.public_resolvable_links TO awshortlink_resolver, awshortlink_app, awshortlink_backup;

-- Narrow SECURITY DEFINER function for bounded daily click aggregation (DES-011)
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


REVOKE ALL ON FUNCTION shortlink.record_click(uuid, smallint, text) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION shortlink.record_click(uuid, smallint, text) TO awshortlink_resolver, awshortlink_app;

-- Narrow SECURITY DEFINER function used by the visit beacon (/buka/api/v1/telemetry/beacon).
-- The resolver role has INSERT-only access to link_access_logs; this is the ONLY way it can enrich a row, and only
-- (a) the row's own screen resolution, once, and (b) a consented device location rounded to ~1 km, once, for rows
-- younger than 15 minutes. The beacon endpoint additionally requires an HMAC capability token bound to the row id.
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


REVOKE ALL ON FUNCTION shortlink.set_access_log_client_data(uuid, text, numeric, numeric) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION shortlink.set_access_log_client_data(uuid, text, numeric, numeric) TO awshortlink_resolver, awshortlink_app;

-- Narrow SECURITY DEFINER function to serialize hash-chain appends and return ONLY the latest row_hash
-- without exposing cross-unit audit payloads to unit-scoped transactions (#18).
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


REVOKE ALL ON FUNCTION shortlink.audit_chain_tail() FROM PUBLIC;
GRANT EXECUTE ON FUNCTION shortlink.audit_chain_tail() TO awshortlink_app;

-- v1.5.5 (DEC-029, issue #85): force-revoke the sessions of ONE user inside the caller's unit scope without letting
-- unit-scoped transactions read `shortlink.sessions` (its id column is the bearer token, so rls_004 keeps SELECT to the
-- owner of the session and global actors; an UPDATE ... WHERE user_id = ... also needs SELECT visibility, which made
-- "cabut sesi" a silent no-op for an Admin Unit). The target must be the caller, or the caller must be global, or the
-- target must have an active membership or assignment in the caller's units (app.unit_ids). Returns the revoked count.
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


REVOKE ALL ON FUNCTION shortlink.revoke_user_sessions(uuid) FROM PUBLIC;
GRANT EXECUTE ON FUNCTION shortlink.revoke_user_sessions(uuid) TO awshortlink_app;

RESET ROLE;
