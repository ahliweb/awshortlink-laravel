#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${ROOT_DIR}"

echo "==> [CI 1/5] Starting PostgreSQL 18.7 test service & applying role separation..."
docker compose -f compose.test.yml up -d --wait
PG_CONTAINER="$(docker compose -f compose.test.yml ps -q postgres-test)"
docker exec -i "${PG_CONTAINER}" psql -v ON_ERROR_STOP=1 -U postgres -d awshortlink_test < database/sql/rls/0001_roles.sql >/dev/null

echo "==> [CI 2/5] Running PHP Syntax Lint on app/, config/, bootstrap/, public/, tests/..."
docker run --rm -v "${ROOT_DIR}:/app" -w /app -u "$(id -u):$(id -g)" ${PHP_IMAGE:-awshortlink-php:local} bash -c '
  find app bootstrap config public tests -name "*.php" -print0 | xargs -0 -n1 php -l >/dev/null
  php -l artisan >/dev/null
  php scripts/lint-format-strings.php app
'
echo "    [OK] PHP syntax lint clean."

echo "==> [CI 3/5] Running OpenAPI 3.1.0 + AsyncAPI 3.0.0 Contract & Mock Server Verification..."
"${NODE_BIN:-node}" design/mock-server/verify-contract.mjs

echo "==> [CI 4/5] Running PostgreSQL 18 RLS, RBAC/ABAC, Resolver, Audit, QR, CSV, SSRF & HTTP Smoke Suite..."
bash scripts/smoke.sh

echo "==> [CI 5/6] Building Immutable Release Artifact (SBOM + SHA256SUMS) & Rehearsing PostgreSQL Backup/Restore..."
bash scripts/build-artifact.sh
bash scripts/rehearse-backup-restore.sh

echo "==> [CI 6/6] Running Post-Deployment Synthetic Verification & Initial Slugs Probe (#26)..."
bash scripts/post-deploy-verify.sh

echo "==> [CI COMPLETE: ALL GATES & SUITES GREEN]"

