#!/usr/bin/env bash
# ==============================================================================
# AW Shortlink — Production Environment Interactive Setup Script (Linux)
# Menghasilkan file .env aman dengan hak akses chmod 600 dan menguji koneksi DB.
# ==============================================================================

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TARGET_DIR="${SCRIPT_DIR}"
if [[ -f "${SCRIPT_DIR}/../config/database.php" ]]; then
    TARGET_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
fi

ENV_FILE="${TARGET_DIR}/.env"

echo ""
echo "=================================================================="
echo "   AW SHORTLINK - KONFIGURASI DATABASE & ENVIRONMENT (.env)"
echo "=================================================================="
echo ""

# 1. Input Database Credentials
read -rp "1. Masukkan Host Database PostgreSQL [Default: 127.0.0.1]: " DB_HOST_INPUT
DB_HOST="${DB_HOST_INPUT:-127.0.0.1}"

read -rp "2. Masukkan Port Database PostgreSQL [Default: 5432]: " DB_PORT_INPUT
DB_PORT="${DB_PORT_INPUT:-5432}"

while true; do
    read -rp "3. Masukkan Nama Database (contoh: awshortlink): " DB_DATABASE
    if [[ -n "${DB_DATABASE}" ]]; then
        break
    fi
    echo "   [!] Nama database tidak boleh kosong."
done

while true; do
    read -rp "4. Masukkan Username Database PostgreSQL: " DB_USERNAME
    if [[ -n "${DB_USERNAME}" ]]; then
        break
    fi
    echo "   [!] Username database tidak boleh kosong."
done

while true; do
    read -rsp "5. Masukkan Password Database PostgreSQL: " DB_PASSWORD
    echo ""
    if [[ -n "${DB_PASSWORD}" ]]; then
        break
    fi
    echo "   [!] Password database tidak boleh kosong."
done

# 2. Advanced: Role Separation (Optional)
echo ""
read -rp "Gunakan user terpisah untuk resolver & migrator? (y/N) [Default: N]: " USE_ADVANCED_ROLES
USE_ADVANCED_ROLES="${USE_ADVANCED_ROLES:-N}"

DB_RESOLVER_USER="${DB_USERNAME}"
DB_RESOLVER_PASS="${DB_PASSWORD}"
DB_MIGRATOR_USER="${DB_USERNAME}"
DB_MIGRATOR_PASS="${DB_PASSWORD}"

if [[ "${USE_ADVANCED_ROLES}" =~ ^[Yy]$ ]]; then
    read -rp "   Username Resolver: " DB_RESOLVER_USER
    read -rsp "   Password Resolver: " DB_RESOLVER_PASS
    echo ""
    read -rp "   Username Migrator: " DB_MIGRATOR_USER
    read -rsp "   Password Migrator: " DB_MIGRATOR_PASS
    echo ""
fi

# 3. Application Settings
echo ""
echo "   Path pada APP_URL menjadi base path aplikasi: kosong = akar domain (bawaan);"
echo "   instalasi di subfolder memakai path, mis. https://example.org/buka."
read -rp "6. Masukkan APP_URL [Default: https://s.ahliweb.com]: " APP_URL_INPUT
APP_URL="${APP_URL_INPUT:-https://s.ahliweb.com}"
APP_URL="${APP_URL%/}"
APP_HOST="${APP_URL#*://}"
APP_HOST="${APP_HOST%%/*}"
APP_HOST="${APP_HOST%%:*}"

# 4. APP_KEY: pakai ulang kunci .env yang sudah ada (token CAPTCHA/telemetri ditandatangani dengannya);
#    buat kunci baru hanya bila tidak ada, kosong, atau kurang dari 32 byte.
APP_KEY=""
KEY_ACTION="generated"
if [[ -f "${ENV_FILE}" ]]; then
    BACKUP_FILE="${ENV_FILE}.bak-$(date +%Y%m%d%H%M%S)"
    cp -p "${ENV_FILE}" "${BACKUP_FILE}"
    chmod 600 "${BACKUP_FILE}"
    echo "[OK] .env lama dicadangkan ke: ${BACKUP_FILE} (chmod 600)"
    EXISTING_KEY="$(grep -E '^APP_KEY=' "${ENV_FILE}" | tail -n 1 | cut -d= -f2- | tr -d '"'"'"'\r' || true)"
    if [[ "${EXISTING_KEY}" == base64:* ]]; then
        KEY_BYTES="$(printf '%s' "${EXISTING_KEY#base64:}" | base64 -d 2>/dev/null | wc -c || echo 0)"
    else
        KEY_BYTES="${#EXISTING_KEY}"
    fi
    if [[ -n "${EXISTING_KEY}" && "${KEY_BYTES}" -ge 32 ]]; then
        APP_KEY="${EXISTING_KEY}"
        KEY_ACTION="reused"
    fi
fi
if [[ -z "${APP_KEY}" ]]; then
    if command -v php >/dev/null 2>&1; then
        APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
    elif command -v openssl >/dev/null 2>&1; then
        APP_KEY="base64:$(openssl rand -base64 32)"
    else
        APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    fi
fi
if [[ "${KEY_ACTION}" == "reused" ]]; then
    echo "[OK] APP_KEY lama dipakai ulang (tidak diubah)."
else
    echo "[OK] APP_KEY baru dibuat (tidak ada kunci valid sebelumnya)."
fi

# 5. Write .env file
cat << EOF > "${ENV_FILE}"
# ==============================================================================
# AW Shortlink — Production Environment (.env)
# AW Shortlink
# ==============================================================================

APP_NAME="AW Shortlink"
APP_ENV=production
APP_KEY=${APP_KEY}
APP_DEBUG=false
APP_URL=${APP_URL}
APP_TIMEZONE="Asia/Jakarta"
APP_LOCALE=id

# ------------------------------------------------------------------------------
# PostgreSQL Database Configuration (Mandatory PostgreSQL-only)
# ------------------------------------------------------------------------------
DB_CONNECTION=pgsql
DB_HOST=${DB_HOST}
DB_PORT=${DB_PORT}
DB_DATABASE=${DB_DATABASE}
DB_USERNAME=${DB_USERNAME}
DB_PASSWORD=${DB_PASSWORD}
DB_SCHEMA=shortlink
DB_SSLMODE=prefer

# Dedicated Least-Privilege Roles (Falls back to default DB credentials if identical)
DB_RESOLVER_HOST=${DB_HOST}
DB_RESOLVER_PORT=${DB_PORT}
DB_RESOLVER_DATABASE=${DB_DATABASE}
DB_RESOLVER_USERNAME=${DB_RESOLVER_USER}
DB_RESOLVER_PASSWORD=${DB_RESOLVER_PASS}

DB_MIGRATOR_HOST=${DB_HOST}
DB_MIGRATOR_PORT=${DB_PORT}
DB_MIGRATOR_DATABASE=${DB_DATABASE}
DB_MIGRATOR_USERNAME=${DB_MIGRATOR_USER}
DB_MIGRATOR_PASSWORD=${DB_MIGRATOR_PASS}

# ------------------------------------------------------------------------------
# Logging & Session
# ------------------------------------------------------------------------------
LOG_CHANNEL=daily
LOG_LEVEL=info
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_DOMAIN=${APP_HOST}
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

# ------------------------------------------------------------------------------
# Proxy trust & privacy (v1.1.1)
# ------------------------------------------------------------------------------
# Cloudflare edge ranges so the real visitor IP is used by the login throttle (see scripts/cloudflare-ips.sh).
# Leave EMPTY if the site is not behind a proxy you control. Forged forwarding headers are ignored either way.
TRUSTED_PROXIES=
# Per-visitor telemetry (<base>/admin/links/{id}/analytics): off by default; IP is truncated unless FULL_IP=true.
ANALYTICS_RAW_EVENTS_ENABLED=false
ANALYTICS_STORE_FULL_IP=false
ANALYTICS_ACCESS_LOG_RETENTION_DAYS=90
EOF

chmod 600 "${ENV_FILE}"
echo ""
echo "[OK] File .env berhasil dibuat di: ${ENV_FILE}"
echo "[OK] Izin file diset ke 600 (rw-------) untuk keamanan maksimal."

# 6. Test database connection
echo ""
echo "==> Menguji koneksi database PostgreSQL..."
if command -v php >/dev/null 2>&1; then
    TEST_RESULT=$(php -r "
        try {
            \$dsn = 'pgsql:host=${DB_HOST};port=${DB_PORT};dbname=${DB_DATABASE};options=\'--client_encoding=UTF8\'';
            \$pdo = new PDO(\$dsn, '${DB_USERNAME}', '${DB_PASSWORD}', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            \$stmt = \$pdo->query('SELECT current_database(), current_user, version()');
            \$row = \$stmt->fetch(PDO::FETCH_ASSOC);
            echo 'SUCCESS|' . \$row['current_database'] . '|' . \$row['current_user'];
        } catch (Throwable \$e) {
            echo 'FAIL|' . \$e->getMessage();
        }
    " 2>/dev/null || echo "FAIL|Eksekusi PHP gagal")

    STATUS=$(echo "${TEST_RESULT}" | cut -d'|' -f1)
    if [[ "${STATUS}" == "SUCCESS" ]]; then
        CONNECTED_DB=$(echo "${TEST_RESULT}" | cut -d'|' -f2)
        CONNECTED_USER=$(echo "${TEST_RESULT}" | cut -d'|' -f3)
        echo "    [SUKSES] Koneksi PostgreSQL berhasil!"
        echo "    - Database : ${CONNECTED_DB}"
        echo "    - User     : ${CONNECTED_USER}"
    else
        ERROR_MSG=$(echo "${TEST_RESULT}" | cut -d'|' -f2-)
        echo "    [PERINGATAN] Gagal menyambung ke database: ${ERROR_MSG}"
        echo "    Pastikan:"
        echo "    1. Database '${DB_DATABASE}' sudah dibuat di panel hosting."
        echo "    2. User '${DB_USERNAME}' memiliki hak akses ke database tersebut."
        echo "    3. File SQL 'database_import.sql' sudah di-import ke database."
        echo "    Anda dapat menjalankan ulang skrip ini kapan saja: ./configure-env.sh"
    fi
else
    echo "    [INFO] PHP CLI tidak terdeteksi di PATH saat ini, lewati uji koneksi otomatis."
fi

echo ""
echo "Konfigurasi selesai!"
echo "=================================================================="

