#!/usr/bin/env bash
# Menjalankan alur tangkap layar secara lokal dan berulang, dari nol sampai berkas PNG + manifest.json:
#   1. menyiapkan database uji PostgreSQL TERISOLASI (default awshortlink_test_capture) di kontainer postgres-test;
#   2. memigrasikan skema dan mengisi data SINTETIS (tools/dokumen-formal/siapkan-data.php);
#   3. menyalakan aplikasi sebagai instalasi di AKAR domain (APP_URL tidak diatur: bawaan https://s.ahliweb.com, base path kosong,
#      sehingga tangkapan memakai URL akar seperti /admin dan /laporan) dengan `php -S` di dalam kontainer ${PHP_IMAGE:-awshortlink-php:local} (hanya 127.0.0.1);
#   4. menjalankan tools/dokumen-formal/tangkap-layar.mjs (Playwright memakai Chrome sistem);
#   5. menghentikan kontainer server milik run ini (nama kontainer unik; tidak mengirim sinyal ke proses lain).
#
# Pemakaian (dari akar repo atau worktree):
#   bash tools/dokumen-formal/jalankan-lokal.sh
# Lingkungan opsional: PORT (default 18080), DB_DATABASE (wajib berakhiran _capture), VENDOR_DIR (vendor/ checkout utama),
#   PG_CONTAINER (default: kontainer yang menerbitkan port 54328, yaitu postgres-test dari compose.test.yml), OUT_DIR, CHROME_BIN.
#
# Keselamatan: menolak database yang namanya tidak berakhiran _capture, tidak pernah memakai awshortlink_test (CI) atau
# database development/staging/production; kata sandi pengguna sintetis acak per-jalan dan tidak disimpan; kode TOTP
# dihitung di dalam skrip tangkap dan tidak pernah dicetak atau ditulis.
set -euo pipefail

REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$REPO"

PORT="${PORT:-18080}"
DB_DATABASE="${DB_DATABASE:-awshortlink_test_capture}"
case "$DB_DATABASE" in
  *_capture) ;;
  *) echo "Ditolak: DB_DATABASE harus berakhiran _capture (bukan database CI, development, staging, atau production)." >&2; exit 2 ;;
esac
[ "${APP_ENV:-}" = "production" ] && { echo "Ditolak: APP_ENV=production." >&2; exit 2; }

for cmd in docker bun curl openssl; do
  command -v "$cmd" >/dev/null || { echo "Perintah $cmd tidak ditemukan." >&2; exit 2; }
done
if ss -ltn 2>/dev/null | awk '{print $4}' | grep -qE "[:.]${PORT}\$"; then
  echo "Port ${PORT} sudah dipakai. Pilih PORT lain; skrip ini tidak mematikan proses yang bukan miliknya." >&2
  exit 2
fi

# vendor/ ada di checkout utama; worktree hanya punya direktori kosong. Dipasang read-only.
MAIN="$(git -C "$REPO" worktree list --porcelain | awk '/^worktree /{print $2; exit}')"
VENDOR_DIR="${VENDOR_DIR:-$MAIN/vendor}"
[ -f "$VENDOR_DIR/autoload.php" ] || { echo "vendor/autoload.php tidak ada di $VENDOR_DIR (set VENDOR_DIR)." >&2; exit 2; }

# --- 1. Database uji terisolasi -------------------------------------------------------------------------
# Kontainer postgres-test dikenali dari port terbitnya (127.0.0.1:54328), karena nama proyek compose berbeda antara
# checkout utama dan worktree.
PG_CONTAINER="${PG_CONTAINER:-$(docker ps -q --filter publish=54328 | head -1)}"
[ -n "$PG_CONTAINER" ] || { echo "Kontainer postgres-test belum jalan: docker compose -f compose.test.yml up -d --wait (atau set PG_CONTAINER)." >&2; exit 2; }
echo "==> [1/5] Database uji terisolasi: $DB_DATABASE"
if ! docker exec "$PG_CONTAINER" psql -U postgres -Atc "SELECT 1 FROM pg_database WHERE datname='$DB_DATABASE'" | grep -q 1; then
  docker exec "$PG_CONTAINER" psql -U postgres -v ON_ERROR_STOP=1 -qc "CREATE DATABASE \"$DB_DATABASE\""
fi
docker exec -i "$PG_CONTAINER" psql -v ON_ERROR_STOP=1 -U postgres -d "$DB_DATABASE" < database/sql/rls/0001_roles.sql >/dev/null

APP_KEY="base64:$(openssl rand -base64 32)"
CAPTURE_PW="$(openssl rand -hex 16)"
NAME="awshortlink-capture-$$"
php_docker() { # php_docker <argumen docker tambahan...> -- <perintah>
  docker run --network host \
    -e DB_DATABASE="$DB_DATABASE" -e APP_KEY="$APP_KEY" -e TRUSTED_PROXIES=127.0.0.1 -e CAPTURE_PW="$CAPTURE_PW" \
    -e APP_ENV=testing -e ANALYTICS_RAW_EVENTS_ENABLED=true -e ANALYTICS_CLIENT_SCREEN_ENABLED=true \
    -v "$REPO":/app -v "$VENDOR_DIR":/app/vendor:ro -w /app -u "$(id -u):$(id -g)" "$@"
}

# --- 2. Skema + data sintetis ---------------------------------------------------------------------------
echo "==> [2/5] Migrasi skema dan data sintetis"
php_docker --rm ${PHP_IMAGE:-awshortlink-php:local} sh -c 'php tools/dokumen-formal/migrasi.php && php tools/dokumen-formal/siapkan-data.php'

# --- 3. Server aplikasi ---------------------------------------------------------------------------------
CID=""
cleanup() {
  if [ -n "$CID" ]; then
    echo "==> Menghentikan kontainer server milik run ini ($NAME)"
    docker stop "$CID" >/dev/null 2>&1 || true
  fi
}
trap cleanup EXIT
echo "==> [3/5] Menyalakan aplikasi di 127.0.0.1:$PORT (kontainer $NAME)"
CID="$(php_docker -d --rm --name "$NAME" ${PHP_IMAGE:-awshortlink-php:local} php -S "127.0.0.1:$PORT" tools/dokumen-formal/router.php)"
for _ in $(seq 1 40); do
  curl -fsS -o /dev/null "http://127.0.0.1:$PORT/" 2>/dev/null && break
  sleep 0.5
done
curl -fsS -o /dev/null "http://127.0.0.1:$PORT/" || { echo "Server tidak merespons." >&2; exit 1; }

# --- 4. Tangkap layar -----------------------------------------------------------------------------------
echo "==> [4/5] Tangkap layar (Playwright + Chrome sistem)"
M="app/Database/Migrator.php"
# Akun demo non-produksi dibaca dari Migrator.php (sumber yang sama dengan tes); tidak disalin ke berkas lain.
export CAPTURE_PW
export CAPTURE_TOTP_SECRET="$(grep -oP "\\\$defaultSecret = \\\$isDemo \\? '\\K[A-Z2-7]+" "$M")"
export CAPTURE_OWNER_EMAIL="$(grep -oP "':email' => '\\Kowner@[^']+" "$M" | head -1)"
export CAPTURE_OWNER_PW="$(grep -oP "password_hash\\('\\KOwnerAhliweb[^']+" "$M" | head -1)"
export CAPTURE_APPROVER_EMAIL="$(grep -oP "':email' => '\\Ksecurity\\.approver@[^']+" "$M" | head -1)"
export CAPTURE_APPROVER_PW="$(grep -oP "password_hash\\('\\KSecApprover[^']+" "$M" | head -1)"
for v in CAPTURE_TOTP_SECRET CAPTURE_OWNER_EMAIL CAPTURE_OWNER_PW CAPTURE_APPROVER_EMAIL CAPTURE_APPROVER_PW; do
  [ -n "${!v}" ] || { echo "Gagal membaca $v dari $M." >&2; exit 1; }
done
export BASE_URL="http://127.0.0.1:$PORT"
(cd tools/dokumen-formal && { [ -d node_modules/playwright-core ] || bun install --frozen-lockfile; })
bun tools/dokumen-formal/tangkap-layar.mjs

echo "==> [5/5] Selesai. Periksa setiap PNG secara visual (gerbang D3) sebelum dipakai."
