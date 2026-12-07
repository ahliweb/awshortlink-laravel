#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUTPUT_SQL="${ROOT_DIR}/build/database_import.sql"
TMP_DUMP="${ROOT_DIR}/build/tmp_inserts.sql"

# The import file is dumped from the local CI test database (compose.test.yml, filled by scripts/ci.sh). Fail early
# with an actionable message instead of a cryptic docker error when it is not there. Production upgrades do not need
# this file at all: scripts/upgrade-ssh.sh builds with WITH_IMPORT_SQL=0.
fail_source() {
  echo "ERROR: $1" >&2
  echo "       This step dumps the schema from the local postgres-test container (compose.test.yml)." >&2
  echo "       Run 'bash scripts/ci.sh' on the commit/tag being built, then retry." >&2
  echo "       Upgrading a running install does not need it: scripts/upgrade-ssh.sh builds with WITH_IMPORT_SQL=0." >&2
  rm -f "${TMP_DUMP}"
  exit 1
}

CONTAINER="$(docker compose -f "${ROOT_DIR}/compose.test.yml" ps -q postgres-test 2>/dev/null || true)"
[[ -n "${CONTAINER}" ]] || fail_source "postgres-test container is not running."

SCHEMA_OK="$(docker exec -e PGPASSWORD=awshortlink_backup_pw "${CONTAINER}" \
  psql -X -h 127.0.0.1 -U awshortlink_backup -d awshortlink_test -tAc "SELECT to_regclass('shortlink.links') IS NOT NULL" 2>/dev/null || true)"
[[ "${SCHEMA_OK}" == "t" ]] || fail_source "postgres-test is running but the shortlink schema or the awshortlink_backup role is not loaded."

mkdir -p "${ROOT_DIR}/build"

echo "==> Exporting clean PostgreSQL SQL dump from ${CONTAINER}..."
if ! docker exec -e PGPASSWORD=awshortlink_backup_pw "${CONTAINER}" \
  pg_dump -h 127.0.0.1 -U awshortlink_backup -d awshortlink_test \
  --schema=shortlink --no-owner --no-privileges --inserts \
  | grep -v -E '^\\(un)?restrict' > "${TMP_DUMP}"; then
  fail_source "pg_dump from postgres-test failed."
fi
grep -q '^CREATE TABLE shortlink\.links ' "${TMP_DUMP}" || fail_source "the dump does not contain shortlink.links (incomplete schema)."

cat << 'EOF' > "${OUTPUT_SQL}"
-- ==============================================================================
-- AW Shortlink Production Database Import for Shared & Dedicated Hosting
-- Compatible with PostgreSQL 14, 15, 16, 17, 18
-- Target Schema: shortlink
-- Includes: DDL, RLS Policies, Functions, Views, and Seed Data (Permissions,
--           Roles, Initial Admin, and Initial Links)
-- ==============================================================================

SET statement_timeout = 0;
SET lock_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SET check_function_bodies = false;
SET client_min_messages = warning;
SET row_security = off;

-- Ensure schema exists
CREATE SCHEMA IF NOT EXISTS shortlink;
SET search_path TO shortlink, public;

-- Optional: Attempt creation of role separation (silently skipped on shared hosting where unprivileged)
DO $$
BEGIN
    BEGIN
        IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner') THEN
            CREATE ROLE awshortlink_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
        END IF;
    EXCEPTION WHEN insufficient_privilege THEN NULL; END;

    BEGIN
        IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app') THEN
            CREATE ROLE awshortlink_app LOGIN PASSWORD 'awshortlink_app_pw' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
        END IF;
    EXCEPTION WHEN insufficient_privilege THEN NULL; END;

    BEGIN
        IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_resolver') THEN
            CREATE ROLE awshortlink_resolver LOGIN PASSWORD 'awshortlink_resolver_pw' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
        END IF;
    EXCEPTION WHEN insufficient_privilege THEN NULL; END;
END
$$;

EOF

# Append dump body without duplicated schema creation statement.
# SECURITY: the test DB holds well-known demo passwords + TOTP secret for the two protected accounts.
# Strip them: accounts ship as 'invited' with NULL credentials; activate with `php artisan admin:bootstrap <email>`.
sed -E \
    -e 's/CREATE SCHEMA shortlink;/CREATE SCHEMA IF NOT EXISTS shortlink;/' \
    -e "/^INSERT INTO shortlink\.users VALUES \('00000000-0000-7000-8000-00000000000[12]'/ s/'\\\$2y\\\$[^']*', '[A-Z2-7]+', '[^']*', 'active'/NULL, NULL, NULL, 'invited'/" \
    "${TMP_DUMP}" >> "${OUTPUT_SQL}"

if grep -q -E 'JBSWY3DPEHPK3PXP|\$2y\$' "${OUTPUT_SQL}"; then
    echo "ERROR: demo credentials still present in ${OUTPUT_SQL}" >&2
    rm -f "${OUTPUT_SQL}" "${TMP_DUMP}"
    exit 1
fi

cat << 'EOF' >> "${OUTPUT_SQL}"

-- ==============================================================================
-- Finalize Permissions and Ownership Grants
-- ==============================================================================
DO $$
BEGIN
    -- Grant full privileges on shortlink schema to the current connection user
    EXECUTE format('GRANT ALL ON SCHEMA shortlink TO %I', CURRENT_USER);
    EXECUTE format('GRANT ALL ON ALL TABLES IN SCHEMA shortlink TO %I', CURRENT_USER);
    EXECUTE format('GRANT ALL ON ALL SEQUENCES IN SCHEMA shortlink TO %I', CURRENT_USER);
    EXECUTE format('GRANT ALL ON ALL FUNCTIONS IN SCHEMA shortlink TO %I', CURRENT_USER);

    -- If dedicated application role exists, grant app runtime privileges
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app') THEN
        GRANT USAGE ON SCHEMA shortlink TO awshortlink_app;
        GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA shortlink TO awshortlink_app;
        GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA shortlink TO awshortlink_app;
        GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA shortlink TO awshortlink_app;
    END IF;

    -- If dedicated resolver role exists, grant anonymous resolver privileges
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_resolver') THEN
        GRANT USAGE ON SCHEMA shortlink TO awshortlink_resolver;
        GRANT SELECT ON shortlink.public_resolvable_links TO awshortlink_resolver;
        GRANT EXECUTE ON FUNCTION shortlink.record_click(uuid, smallint, text) TO awshortlink_resolver;
    END IF;
END
$$;

SET search_path TO shortlink, public;
-- Import completed successfully.
EOF

rm -f "${TMP_DUMP}"
echo "[OK] Generated standalone SQL import file: ${OUTPUT_SQL} ($(wc -l < "${OUTPUT_SQL}") lines, $(du -h "${OUTPUT_SQL}" | cut -f1))"
