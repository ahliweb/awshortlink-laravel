#!/usr/bin/env bash
set -euo pipefail

# Build Immutable Release Artifact, CycloneDX 1.5 SBOM & SHA256SUMS (#21, #24, #43)
ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT_DIR}/build"
STAGE_DIR="${BUILD_DIR}/stage"
ARTIFACT_TAR="${BUILD_DIR}/awshortlink-release.tar.gz"
SBOM_FILE="${BUILD_DIR}/sbom.cdx.json"
SUMS_FILE="${BUILD_DIR}/SHA256SUMS"

mkdir -p "${BUILD_DIR}"
rm -rf "${STAGE_DIR}"
mkdir -p "${STAGE_DIR}"

# Copy production-only runtime files (no .env, no .git, no tests, no compose.test.yml)
cp -R "${ROOT_DIR}/app" "${STAGE_DIR}/app"
cp -R "${ROOT_DIR}/bootstrap" "${STAGE_DIR}/bootstrap"
cp -R "${ROOT_DIR}/config" "${STAGE_DIR}/config"
cp -R "${ROOT_DIR}/database" "${STAGE_DIR}/database"
cp -R "${ROOT_DIR}/public" "${STAGE_DIR}/public"
cp "${ROOT_DIR}/artisan" "${STAGE_DIR}/artisan"
cp "${ROOT_DIR}/composer.json" "${STAGE_DIR}/composer.json"
cp "${ROOT_DIR}/.env.example" "${STAGE_DIR}/.env.example"

# Verify forbidden files are absent from stage
for forbidden in ".env" ".git" "tests" "compose.test.yml"; do
  if [ -e "${STAGE_DIR}/${forbidden}" ]; then
    echo "ERROR: Forbidden file/directory ${forbidden} found in release stage!" >&2
    exit 1
  fi
done

# Create deterministic tar.gz bundle
tar --sort=name --mtime='UTC 2026-11-01' --owner=0 --group=0 --numeric-owner \
    -czf "${ARTIFACT_TAR}" -C "${STAGE_DIR}" .

# Generate CycloneDX 1.5 SBOM
cat > "${SBOM_FILE}" <<'EOF'
{
  "bomFormat": "CycloneDX",
  "specVersion": "1.5",
  "version": 1,
  "metadata": {
    "timestamp": "2026-11-01T00:00:00Z",
    "component": {
      "type": "application",
      "name": "ahliweb/awshortlink-laravel",
      "version": "@APP_VERSION@",
      "description": "AW Shortlink (PostgreSQL-Only + Compulsory RLS)"
    }
  },
  "components": [
    {
      "type": "framework",
      "name": "laravel/framework",
      "version": "13.x",
      "purl": "pkg:composer/laravel/framework@13.0"
    },
    {
      "type": "library",
      "name": "filament/filament",
      "version": "5.x",
      "purl": "pkg:composer/filament/filament@5.0"
    },
    {
      "type": "application",
      "name": "postgresql",
      "version": "18.7",
      "description": "PostgreSQL runtime engine with compulsory Row-Level Security"
    }
  ]
}
EOF

sed -i "s/@APP_VERSION@/$(tr -d "[:space:]" < "${ROOT_DIR}/VERSION")/" "${SBOM_FILE}"
(cd "${BUILD_DIR}" && sha256sum "$(basename "${ARTIFACT_TAR}")" "$(basename "${SBOM_FILE}")" > "${SUMS_FILE}")
rm -rf "${STAGE_DIR}"

echo "[OK] Built immutable artifact: ${ARTIFACT_TAR}"
echo "[OK] Generated CycloneDX SBOM: ${SBOM_FILE}"
echo "[OK] Generated SHA256SUMS: ${SUMS_FILE}"

