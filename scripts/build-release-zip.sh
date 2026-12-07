#!/usr/bin/env bash
# ==============================================================================
# Build ZIP Package for Manual Deployment
# Target: document root of the install (domain root by default) or a subdirectory of it.
# BASE_URL (optional, default https://s.ahliweb.com): public URL of the install. Its path is the base path and sets
# RewriteBase in the root .htaccess ('/' at the domain root, '/buka/' for https://example.org/buka).
# ==============================================================================

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BUILD_DIR="${ROOT_DIR}/build"
STAGING_DIR="${BUILD_DIR}/staging_release"
ZIP_FILE="${BUILD_DIR}/awshortlink_release.zip"
BASE_URL="${BASE_URL:-https://s.ahliweb.com}"; BASE_URL="${BASE_URL%/}"
# Base path = path component of BASE_URL ('' di akar domain, '/buka' untuk subfolder); satu sumber dengan APP_URL aplikasi.
BASE_PATH="${BASE_URL#*://}"; if [[ "${BASE_PATH}" == */* ]]; then BASE_PATH="/${BASE_PATH#*/}"; BASE_PATH="${BASE_PATH%/}"; else BASE_PATH=""; fi
BASE_PATH_RE="${BASE_PATH//./\\.}"
[[ -z "${BASE_PATH}" || "${BASE_PATH}" =~ ^(/[A-Za-z0-9][A-Za-z0-9._-]*)+$ ]] || { echo "BASE_URL punya path tidak valid: '${BASE_PATH}'." >&2; exit 2; }
REWRITE_BASE="${BASE_PATH}/"

# WITH_IMPORT_SQL=1 (default, first install via deploy-ssh.sh): include database_import.sql, dumped from the
# local CI test database. WITH_IMPORT_SQL=0 (upgrade package, used by upgrade-ssh.sh): no import SQL in the zip, so
# the build does not depend on the test container and no schema/seed dump is uploaded to production.
WITH_IMPORT_SQL="${WITH_IMPORT_SQL:-1}"
[[ "${WITH_IMPORT_SQL}" == "0" || "${WITH_IMPORT_SQL}" == "1" ]] || { echo "WITH_IMPORT_SQL must be 0 or 1." >&2; exit 2; }
if [[ "${WITH_IMPORT_SQL}" == "1" ]]; then
    echo "==> 1. Generating latest PostgreSQL import file..."
    "${ROOT_DIR}/scripts/generate-shared-hosting-sql.sh"
else
    echo "==> 1. Import SQL skipped (WITH_IMPORT_SQL=0: upgrade package without schema/seed dump)"
    # A stale import file must not be paired with this zip by deploy-ssh.sh (it rebuilds when the file is missing).
    rm -f "${BUILD_DIR}/database_import.sql"
fi

echo "==> 2. Preparing staging directory: ${STAGING_DIR}..."
rm -rf "${STAGING_DIR}" "${ZIP_FILE}"
mkdir -p "${STAGING_DIR}"

echo "==> 3. Copying application source tree..."
cp -r "${ROOT_DIR}/app" "${STAGING_DIR}/"
cp -r "${ROOT_DIR}/bootstrap" "${STAGING_DIR}/"
cp -r "${ROOT_DIR}/config" "${STAGING_DIR}/"
cp -r "${ROOT_DIR}/database" "${STAGING_DIR}/"
cp "${ROOT_DIR}/artisan" "${STAGING_DIR}/"
cp "${ROOT_DIR}/composer.json" "${STAGING_DIR}/"
if [[ -f "${ROOT_DIR}/composer.lock" ]]; then
    cp "${ROOT_DIR}/composer.lock" "${STAGING_DIR}/"
fi
if [[ -d "${ROOT_DIR}/vendor" ]]; then
    cp -r "${ROOT_DIR}/vendor" "${STAGING_DIR}/"
fi
if [[ -f "${ROOT_DIR}/.env.example" ]]; then
    cp "${ROOT_DIR}/.env.example" "${STAGING_DIR}/"
fi

# Copy index.php from public/ directly into the root of the install
cp "${ROOT_DIR}/public/index.php" "${STAGING_DIR}/index.php"

# Also copy public/ directory if any assets exist
if [[ -d "${ROOT_DIR}/public" ]]; then
    mkdir -p "${STAGING_DIR}/public"
    cp -r "${ROOT_DIR}/public"/* "${STAGING_DIR}/public/" 2>/dev/null || true
fi
# Public static assets are served from <base>/assets/ (favicon, QR logo); ship them at that path so production does not
# depend on a hand-uploaded copy.
if [[ -d "${ROOT_DIR}/public/assets" ]]; then
    cp -r "${ROOT_DIR}/public/assets" "${STAGING_DIR}/assets"
fi

# Copy interactive env configurator and database SQL dump
cp "${ROOT_DIR}/scripts/configure-env.sh" "${STAGING_DIR}/configure-env.sh"
chmod +x "${STAGING_DIR}/configure-env.sh"
if [[ "${WITH_IMPORT_SQL}" == "1" ]]; then
    cp "${BUILD_DIR}/database_import.sql" "${STAGING_DIR}/database_import.sql"
fi

echo "==> 4. Placing Apache & LiteSpeed .htaccess security guards..."
# Root .htaccess of the install (@@REWRITE_BASE@@ is replaced below with the base path derived from BASE_URL)
cat << 'EOF' > "${STAGING_DIR}/.htaccess"
# ==============================================================================
# AW Shortlink — Apache / LiteSpeed Directives for the install root (domain root or subdirectory)
# ==============================================================================

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase @@REWRITE_BASE@@

    # Security: Deny direct HTTP access to configuration, secrets, metadata and internal source files
    RewriteRule ^(\.env.*|artisan|VERSION|composer\.(json|lock)|.*\.(sql|sh|md|log|json|lock|txt|ini|bak|old|orig|swp|dist|zip|gz|tgz|tar|dump))$ - [F,L,NC]
    RewriteRule ^(\.git|app|bootstrap|config|database|tests|storage|vendor|scripts|public)(/.*)?$ - [F,L,NC]

    # Security: only the front controller executes. Any other .php file (a leftover maintenance script, a stray
    # upload) is denied instead of being run by the PHP handler. The condition lets the internal rewrite to
    # index.php below through.
    RewriteCond %{REQUEST_FILENAME} !/index\.php$
    RewriteRule \.php$ - [F,L,NC]

    # Pass Authorization Header to PHP
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Normalize trailing slash for directories
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Route all requests inside the install to index.php
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>

# Block sensitive files even if mod_rewrite is bypassed
<FilesMatch "^(\.env|\.git|composer\.|artisan|VERSION$|.*\.(sql|sh|md|log|json|lock|txt|ini|bak|old|orig|swp|dist|zip|gz|tgz|tar|dump)$)">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>

# Only the front controller may execute, even if mod_rewrite is bypassed
<FilesMatch "^(?!index\.php$).+\.php$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>

# Prevent directory indexing
Options -Indexes
EOF

sed -i "s#@@REWRITE_BASE@@#${REWRITE_BASE}#" "${STAGING_DIR}/.htaccess"

# Subfolder guard .htaccess (Fail-closed)
GUARD_CONTENT='<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>'

echo "${GUARD_CONTENT}" > "${STAGING_DIR}/app/.htaccess"
echo "${GUARD_CONTENT}" > "${STAGING_DIR}/bootstrap/.htaccess"
echo "${GUARD_CONTENT}" > "${STAGING_DIR}/config/.htaccess"
echo "${GUARD_CONTENT}" > "${STAGING_DIR}/database/.htaccess"
if [[ -d "${STAGING_DIR}/vendor" ]]; then
    echo "${GUARD_CONTENT}" > "${STAGING_DIR}/vendor/.htaccess"
fi

# Create storage directory structure with permissions
mkdir -p "${STAGING_DIR}/storage/logs" "${STAGING_DIR}/storage/framework/cache"
echo "${GUARD_CONTENT}" > "${STAGING_DIR}/storage/.htaccess"

echo "==> 5. Creating ZIP package: ${ZIP_FILE}..."
(
    cd "${STAGING_DIR}"
    zip -r -q "${ZIP_FILE}" . -x ".*" -i "*"
)

# Also ensure hidden files like .htaccess are included in zip
(
    cd "${STAGING_DIR}"
    zip -q "${ZIP_FILE}" .htaccess app/.htaccess bootstrap/.htaccess config/.htaccess database/.htaccess storage/.htaccess $([[ -f vendor/.htaccess ]] && echo "vendor/.htaccess" || true)
)

SHA256=$(sha256sum "${ZIP_FILE}" | cut -d' ' -f1)
SIZE=$(du -h "${ZIP_FILE}" | cut -f1)

echo ""
echo "=================================================================="
echo "   RELEASE ZIP PACKAGE CREATED SUCCESSFULLY"
echo "=================================================================="
echo "File        : ${ZIP_FILE}"
echo "Ukuran      : ${SIZE}"
echo "SHA-256     : ${SHA256}"
echo "Base URL    : ${BASE_URL} (RewriteBase ${REWRITE_BASE})"
echo "=================================================================="

rm -rf "${STAGING_DIR}"

