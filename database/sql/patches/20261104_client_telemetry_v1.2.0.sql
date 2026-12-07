-- Patch for EXISTING databases upgrading from v1.1.1 to v1.2.0 (fresh installs get this from 0010_* and 0030_*).
--
-- Adds client-side visit telemetry to link_access_logs:
--   screen_resolution  e.g. '1920x1080' or '1366x768 @2x' (set once by the visit beacon)
--   location_source    'device' (browser geolocation, user-consented, rounded to ~1 km), 'edge' (proxy/CDN geo header), 'none'
-- and the narrow SECURITY DEFINER function shortlink.set_access_log_client_data() used by the beacon endpoint.
--
-- Idempotent. Run as the table owner / migrator (or the single connection user on shared hosting), e.g.:
--   psql -v ON_ERROR_STOP=1 -h HOST -U USER -d DB -f database/sql/patches/20261104_client_telemetry_v1.2.0.sql
-- Dedicated-roles mode grants EXECUTE to awshortlink_resolver/awshortlink_app when those roles exist; on single-user
-- hosting the connecting user owns the function and needs no grant.
BEGIN;

ALTER TABLE shortlink.link_access_logs ADD COLUMN IF NOT EXISTS screen_resolution text;
ALTER TABLE shortlink.link_access_logs ADD COLUMN IF NOT EXISTS location_source text;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'link_access_logs_location_source_check') THEN
        ALTER TABLE shortlink.link_access_logs
            ADD CONSTRAINT link_access_logs_location_source_check
            CHECK (location_source IS NULL OR location_source IN ('device', 'edge', 'none'));
    END IF;
END
$$;

-- Narrow SECURITY DEFINER function used by the visit beacon (/buka/api/v1/telemetry/beacon).
-- The resolver role has INSERT-only access to link_access_logs; this is the ONLY way it can enrich a row, and only
-- (a) the row's own screen resolution, once, and (b) a consented device location rounded to ~1 km, once, for rows
-- younger than 15 minutes. The beacon endpoint additionally requires an HMAC capability token bound to the row id.
CREATE OR REPLACE FUNCTION shortlink.set_access_log_client_data(
    p_id uuid,
    p_screen text DEFAULT NULL,
    p_lat numeric DEFAULT NULL,
    p_lon numeric DEFAULT NULL
) RETURNS boolean
LANGUAGE plpgsql
SECURITY DEFINER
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

REVOKE ALL ON FUNCTION shortlink.set_access_log_client_data(uuid, text, numeric, numeric) FROM PUBLIC;
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_resolver') THEN
        GRANT EXECUTE ON FUNCTION shortlink.set_access_log_client_data(uuid, text, numeric, numeric) TO awshortlink_resolver;
    END IF;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app') THEN
        GRANT EXECUTE ON FUNCTION shortlink.set_access_log_client_data(uuid, text, numeric, numeric) TO awshortlink_app;
    END IF;
END
$$;

COMMIT;
