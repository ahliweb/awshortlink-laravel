#!/usr/bin/env bash
# ==============================================================================
# AW Shortlink — Deploy otomatis via SSH (dijalankan dari KOMPUTER LOKAL)
# Prompt kredensial dilakukan lokal (tanpa TTY remote), lalu dikirim lewat stdin
# SSH; tidak ada kredensial di argumen perintah, riwayat shell, maupun Git.
#
# HANYA UNTUK INSTALASI PERTAMA (database kosong, .env belum ada).
# UNTUK UPGRADE instalasi yang sudah berjalan pakai: bash scripts/upgrade-ssh.sh <tag> GO
# (tidak mengimpor SQL, tidak menulis .env, tidak mengubah APP_KEY, ada backup dan penjaga patch DB).
# RESET_SCHEMA=1 MENGHAPUS SEMUA DATA PRODUKSI dan menuntut frasa konfirmasi diketik manual.
#
# Pakai:  ./scripts/deploy-ssh.sh            (upload + import SQL + buat .env)
#         SKIP_SQL=1 ./scripts/deploy-ssh.sh (upload + .env saja)
# ==============================================================================
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
: "${SSH_HOST:?set SSH_HOST (ssh config alias or user@host)}"
: "${REMOTE_DIR:?set REMOTE_DIR (home-relative or absolute target directory, e.g. web/example.org/public_html)}"
BASE_URL="${BASE_URL:?set BASE_URL (URL publik instalasi, mis. https://host atau https://host/buka)}"; BASE_URL="${BASE_URL%/}"
export BASE_URL
# Base path = path component of BASE_URL ('' di akar domain, '/buka' untuk subfolder); satu sumber dengan APP_URL aplikasi.
BASE_PATH="${BASE_URL#*://}"; if [[ "${BASE_PATH}" == */* ]]; then BASE_PATH="/${BASE_PATH#*/}"; BASE_PATH="${BASE_PATH%/}"; else BASE_PATH=""; fi
BASE_PATH_RE="${BASE_PATH//./\\.}"
ZIP="${ROOT_DIR}/build/awshortlink_release.zip"
SQL="${ROOT_DIR}/build/database_import.sql"
SSH_OPTS=(-o ConnectTimeout=15 -o ServerAliveInterval=15 -o ServerAliveCountMax=4)

RESET_PHRASE="HAPUS-SEMUA-DATA-PRODUKSI"
if [[ "${RESET_SCHEMA:-0}" == "1" ]]; then
  echo "PERINGATAN: RESET_SCHEMA=1 menjalankan DROP SCHEMA shortlink CASCADE = SEMUA data produksi hilang." >&2
  echo "Untuk upgrade jangan pakai skrip ini (gunakan scripts/upgrade-ssh.sh)." >&2
  [[ -t 0 ]] || { echo "Konfirmasi harus diketik interaktif; dibatalkan." >&2; exit 1; }
  read -rp "Ketik persis ${RESET_PHRASE} untuk melanjutkan: " RESET_CONFIRM
  [[ "${RESET_CONFIRM}" == "${RESET_PHRASE}" ]] || { echo "Frasa tidak cocok; dibatalkan, tidak ada yang diubah." >&2; exit 1; }
fi

[[ -f "${ZIP}" && -f "${SQL}" ]] || bash "${ROOT_DIR}/scripts/build-release-zip.sh"

echo "==> [1/5] Upload paket ke ${SSH_HOST}:${REMOTE_DIR}"
scp -q "${SSH_OPTS[@]}" "${ZIP}" "${SQL}" "${SSH_HOST}:${REMOTE_DIR}/"
ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_DIR}' && unzip -oq awshortlink_release.zip && rm -f awshortlink_release.zip && chmod 600 database_import.sql && chmod +x configure-env.sh && mkdir -p storage/logs storage/framework/cache && chmod -R u+rwX,g+rwX storage"

echo "==> [2/5] Masukkan akses PostgreSQL (hanya diketik di sini)"
read -rp "Host [127.0.0.1]: " DB_HOST; DB_HOST="${DB_HOST:-127.0.0.1}"
read -rp "Port [5432]: " DB_PORT; DB_PORT="${DB_PORT:-5432}"
read -rp "Nama database: " DB_NAME
read -rp "Username database: " DB_USER
read -rsp "Password database: " DB_PASS; echo
[[ -n "${DB_NAME}" && -n "${DB_USER}" && -n "${DB_PASS}" ]] || { echo "Nama/user/password wajib diisi." >&2; exit 1; }
case "${DB_NAME}${DB_USER}${DB_HOST}" in *[\<\>\ ]*) echo "Input tidak valid (jangan pakai <placeholder> atau spasi)." >&2; exit 1;; esac

# Kirim kredensial lewat stdin (bukan argumen). Password tidak boleh mengandung newline.
send_creds() { printf '%s\n%s\n%s\n%s\n%s\n' "${DB_HOST}" "${DB_PORT}" "${DB_NAME}" "${DB_USER}" "${DB_PASS}"; }

echo "==> [3/5] Uji koneksi PostgreSQL"
send_creds | ssh "${SSH_OPTS[@]}" "${SSH_HOST}" 'IFS= read -r H; IFS= read -r P; IFS= read -r D; IFS= read -r U; IFS= read -r W; PGPASSWORD="$W" psql -h "$H" -p "$P" -U "$U" -d "$D" -tAc "select current_user||'"'"' @ '"'"'||current_database()"' \
  || { echo "Koneksi gagal: periksa nama DB/user/password." >&2; exit 1; }

if [[ "${SKIP_SQL:-0}" != "1" ]]; then
  echo "==> [4/5] Import database_import.sql"
  # Shared hosting: user biasa tidak bisa CREATE ROLE, sehingga role awshortlink_* tidak ada dan
  # "CREATE POLICY ... TO awshortlink_app" gagal. Jika role tidak ada, kebijakan RLS dialihkan
  # ke PUBLIC (tetap FORCE RLS + konteks transaksi; user DB tunggal = runtime).
  # Kebijakan role pemilik yang aslinya "true" menjadi syarat mode pemeliharaan (app.rls_maintenance), bukan
  # "TO PUBLIC USING (true)" (#99).
  # Import berjalan dalam SATU transaksi (-1): gagal = rollback bersih, aman diulang.
  # Jika skema 'shortlink' sudah ada (sisa import gagal), set RESET_SCHEMA=1 untuk menghapusnya dulu.
  REMOTE_SCRIPT="$(cat <<'REMOTE'
IFS= read -r H; IFS= read -r P; IFS= read -r D; IFS= read -r U; IFS= read -r W
export PGPASSWORD="$W" LC_ALL=C
cd "$REMOTE_DIR"
PSQL="psql -h $H -p $P -U $U -d $D -v ON_ERROR_STOP=1 -q"
if [ "$RESET_SCHEMA" = "1" ]; then $PSQL -c 'DROP SCHEMA IF EXISTS shortlink CASCADE;'; fi
EXISTS=$($PSQL -tAc "select count(*) from pg_namespace where nspname='shortlink'")
if [ "$EXISTS" != "0" ]; then
  echo "Skema 'shortlink' sudah ada. Jalankan ulang dengan RESET_SCHEMA=1 (menghapus skema tsb)." >&2; exit 3
fi
# >>> single-user-transform (dibaca apa adanya oleh tests/27_single_user_hosting_rls_smoke.php; baca stdin, tulis stdout)
single_user_transform() {
  # 1) Kebijakan terikat role pemilik/migrator/backup yang aslinya USING/WITH CHECK (true) TIDAK boleh menjadi
  #    "TO PUBLIC ... (true)" (issue #99, ADR-0011): predikatnya menjadi syarat mode pemeliharaan eksplisit.
  # 2) Setelah itu semua kebijakan "TO awshortlink_<role>" dialihkan ke PUBLIC (user DB tunggal = runtime).
  sed -E \
    -e '/^CREATE POLICY .* TO awshortlink_(owner|migrator|backup)( |;)/ s/\(true\)/((SELECT shortlink.ctx_maintenance()))/g' \
    -e 's/ TO awshortlink_(app|resolver|owner|migrator|backup)\b/ TO PUBLIC/g'
}
# <<< single-user-transform
HAS_ROLE=$($PSQL -tAc "select count(*) from pg_roles where rolname='awshortlink_app'")
if [ "$HAS_ROLE" = "0" ]; then
  echo "Role awshortlink_* tidak tersedia -> mode user tunggal (policy TO PUBLIC; kebijakan pemilik bersyarat mode pemeliharaan)"
  single_user_transform < database_import.sql | $PSQL -1 -o /dev/null
else
  $PSQL -1 -o /dev/null -f database_import.sql
fi
echo "Import OK: $($PSQL -tAc "select count(*) from shortlink.permissions") permissions, $($PSQL -tAc "select count(*) from shortlink.links") links"
REMOTE
)"
  send_creds | ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "$(printf 'RESET_SCHEMA=%q REMOTE_DIR=%q bash -c %q' "${RESET_SCHEMA:-0}" "${REMOTE_DIR}" "${REMOTE_SCRIPT}")" \
    || { echo "Import gagal. Lihat pesan di atas (jika skema sudah ada: RESET_SCHEMA=1 ./scripts/deploy-ssh.sh)." >&2; exit 1; }
else
  echo "==> [4/5] Import SQL dilewati (SKIP_SQL=1)"
fi

echo "==> [5/5] Buat .env (chmod 600) & verifikasi"
# configure-env.sh membaca: host, port, db, user, pass, 'N' (role terpisah), APP_URL (= BASE_URL; path-nya menjadi base path)
{ send_creds; printf 'N\n%s\n' "${BASE_URL}"; } | ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_DIR}' && ./configure-env.sh" | tail -n 12

head_code() { curl -s -o /dev/null -I -w '%{http_code}' --max-redirs 0 "$1" || true; }
echo "    / -> HTTP $(head_code "${BASE_URL}/") (harapan 200)"
echo "    /.env -> HTTP $(head_code "${BASE_URL}/.env") (harapan 403)"
# Slug uji: SMOKE_SLUGS="a b c" atau, bila kosong, sampai 3 slug publik yang ditautkan di beranda (HEAD, tanpa menambah klik).
SMOKE_SLUGS="${SMOKE_SLUGS:-$(curl -s --max-redirs 0 "${BASE_URL}/" | grep -oE "href=\"(https?://[^\"/]+)?${BASE_PATH_RE}/[A-Za-z0-9_-]+/?\"" | sed -E "s#^href=\"(https?://[^\"/]+)?${BASE_PATH_RE}/##; s#/?\"\$##" | grep -viE '^(admin|laporan|docs|api|assets|cari|static|livewire)$' | awk '!s[$0]++' | head -n 3 | tr '\n' ' ' || true)}"
if [[ -z "${SMOKE_SLUGS// /}" ]]; then
  echo "    tidak ada slug publik untuk diuji (belum ada tautan di beranda)"
else
  for slug in ${SMOKE_SLUGS}; do
    echo "    /${slug} -> HTTP $(head_code "${BASE_URL}/${slug}") (harapan 302)"
  done
fi
unset DB_PASS
echo "Selesai. Harapan: / = 200, slug = 302, .env = 403."

