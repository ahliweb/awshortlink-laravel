#!/usr/bin/env bash
set -euo pipefail

# PostgreSQL Backup & Restore Operational Rehearsal (#24, #43, DES-010)
# Uses least-privilege awshortlink_backup role for pg_dump and restores into a clean database,
# then verifies row counts and compulsory RLS policies (pg_policies).

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DUMP_FILE="${ROOT_DIR}/build/awshortlink_backup_rehearsal.dump"
CONTAINER="$(docker compose -f "${ROOT_DIR}/compose.test.yml" ps -q postgres-test)"
RESTORE_DB="awshortlink_restore_test"

mkdir -p "${ROOT_DIR}/build"

# 1. Dump schema shortlink using awshortlink_backup (BYPASSRLS read-only role per DES-010)
docker exec -e PGPASSWORD=awshortlink_backup_pw "${CONTAINER}" \
  pg_dump -h 127.0.0.1 -U awshortlink_backup -d awshortlink_test \
  --schema=shortlink --format=custom --no-owner --no-acl \
  > "${DUMP_FILE}"

# 2. Recreate clean target database and apply role + schema DDL
docker exec "${CONTAINER}" psql -v ON_ERROR_STOP=1 -U postgres -d postgres -c "DROP DATABASE IF EXISTS ${RESTORE_DB};"
docker exec "${CONTAINER}" psql -v ON_ERROR_STOP=1 -U postgres -d postgres -c "CREATE DATABASE ${RESTORE_DB};"
docker exec -i "${CONTAINER}" psql -v ON_ERROR_STOP=1 -U postgres -d "${RESTORE_DB}" < "${ROOT_DIR}/database/sql/rls/0001_roles.sql"
docker exec -i "${CONTAINER}" psql -v ON_ERROR_STOP=1 -U awshortlink_migrator -d "${RESTORE_DB}" < "${ROOT_DIR}/database/sql/rls/0010_schema_and_tables.sql"

# 3. Restore data from custom dump into target database and apply RLS policies & resolver surface
docker exec -i "${CONTAINER}" pg_restore --data-only --disable-triggers --no-owner --no-acl -U postgres -d "${RESTORE_DB}" < "${DUMP_FILE}"
docker exec -i "${CONTAINER}" psql -v ON_ERROR_STOP=1 -U awshortlink_migrator -d "${RESTORE_DB}" < "${ROOT_DIR}/database/sql/rls/0020_enable_rls_and_policies.sql"
docker exec -i "${CONTAINER}" psql -v ON_ERROR_STOP=1 -U awshortlink_migrator -d "${RESTORE_DB}" < "${ROOT_DIR}/database/sql/rls/0030_resolver_view_and_click_fn.sql"

# 4. Verify restored row counts (permissions = 62, roles >= 8) and RLS policy count >= 60
RESTORED_PERMS=$(docker exec "${CONTAINER}" psql -tA -U postgres -d "${RESTORE_DB}" -c "SELECT count(*) FROM shortlink.permissions;")
RESTORED_POLICIES=$(docker exec "${CONTAINER}" psql -tA -U postgres -d "${RESTORE_DB}" -c "SELECT count(*) FROM pg_policies WHERE schemaname = 'shortlink';")
RESTORED_UNPROTECTED=$(docker exec "${CONTAINER}" psql -tA -U postgres -d "${RESTORE_DB}" -c "SELECT count(*) FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = 'shortlink' AND c.relkind = 'r' AND (NOT c.relrowsecurity OR NOT c.relforcerowsecurity);")

if [ "${RESTORED_PERMS}" -ne 62 ]; then
  echo "ERROR: Expected 62 restored permissions, got ${RESTORED_PERMS}" >&2
  exit 1
fi
if [ "${RESTORED_POLICIES}" -lt 60 ]; then
  echo "ERROR: Expected >= 60 restored RLS policies, got ${RESTORED_POLICIES}" >&2
  exit 1
fi
if [ "${RESTORED_UNPROTECTED}" -ne 0 ]; then
  echo "ERROR: Expected 0 unprotected tables in restored DB, got ${RESTORED_UNPROTECTED}" >&2
  exit 1
fi

echo "[OK] Backup & restore rehearsal verified (permissions=${RESTORED_PERMS}, rls_policies=${RESTORED_POLICIES}, unprotected_tables=${RESTORED_UNPROTECTED})"
