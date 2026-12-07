#!/usr/bin/env bash
# ==============================================================================
# AW Shortlink - UPGRADE via SSH (dijalankan operator dari KOMPUTER LOKAL)
#
# Hanya untuk meng-upgrade instalasi yang SUDAH berjalan. Skrip ini:
#   - TIDAK mengimpor SQL, TIDAK menulis/mengubah .env, TIDAK menyentuh APP_KEY;
#   - menolak jalan bila ada patch DB baru yang belum diterapkan (exit 3);
#   - membuat backup direktori aplikasi (termasuk .env) sebelum mengubah apa pun.
# Instalasi pertama memakai scripts/deploy-ssh.sh (jangan dipakai untuk upgrade).
#
# Pakai (setelah persetujuan rilis untuk tag tsb):
#   bash scripts/upgrade-ssh.sh <tag> GO            contoh: v1.5.0 GO
# Opsi lingkungan:
#   SSH_HOST (wajib)   REMOTE_DIR (wajib)
#   BASE_URL (wajib, mis. https://s.ahliweb.com atau https://host/buka)
#   PATCHES_APPLIED=1   pernyataan operator bahwa patch DB sudah diterapkan
#   DRY_RUN=1           hanya langkah lokal a dan c; wajib DEPLOYED_VERSION=x.y.z;
#                       tanpa ssh/scp/curl. SKIP_BUILD=1 melewati build zip.
# Kode keluar: 0 sukses, 1 gagal/peringatan, 2 argumen salah, 3 patch DB belum diterapkan.
# ==============================================================================
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TAG="${1:-}"
CONFIRM="${2:-}"
if [[ -z "${TAG}" || "${CONFIRM}" != "GO" ]]; then
  echo "Pakai: bash $0 <tag> GO   (contoh: v1.5.0 GO) setelah Gate 15 ditandatangani. Tidak ada yang dijalankan." >&2
  exit 2
fi
[[ "${TAG}" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "Format tag harus vX.Y.Z, bukan '${TAG}'." >&2; exit 2; }
NEW_VER="${TAG#v}"

: "${SSH_HOST:?set SSH_HOST (ssh config alias or user@host)}"
: "${REMOTE_DIR:?set REMOTE_DIR (home-relative or absolute target directory, e.g. web/example.org/public_html)}"
BASE_URL="${BASE_URL:?set BASE_URL (URL publik instalasi, mis. https://host atau https://host/buka)}"
BASE_URL="${BASE_URL%/}"
export BASE_URL
# Base path = path component of BASE_URL ('' di akar domain, '/buka' untuk subfolder); satu sumber dengan APP_URL aplikasi.
BASE_PATH="${BASE_URL#*://}"; if [[ "${BASE_PATH}" == */* ]]; then BASE_PATH="/${BASE_PATH#*/}"; BASE_PATH="${BASE_PATH%/}"; else BASE_PATH=""; fi
BASE_PATH_RE="${BASE_PATH//./\\.}"
DRY_RUN="${DRY_RUN:-0}"
SKIP_BUILD="${SKIP_BUILD:-0}"
PATCHES_APPLIED="${PATCHES_APPLIED:-0}"
ZIP="${ROOT_DIR}/build/awshortlink_release.zip"
STAMP="$(date +%Y%m%d%H%M%S)"
SSH_OPTS=(-o ConnectTimeout=15 -o ServerAliveInterval=15 -o ServerAliveCountMax=4 -o BatchMode=yes)
REMOTE_PARENT="$(dirname "${REMOTE_DIR}")"
REMOTE_BASENAME="$(basename "${REMOTE_DIR}")"

[[ "${DRY_RUN}" == "1" ]] && echo "*** DRY_RUN=1: hanya langkah lokal (a, c); tidak ada ssh/scp/curl ***"

# ---- a. Pemeriksaan lokal -----------------------------------------------------
echo "==> [a] Cek checkout lokal dan artefak"
if [[ "${DRY_RUN}" == "1" ]]; then
  echo "    (DRY_RUN) syarat 'checkout tepat di ${TAG}' dilewati"
else
  head_tag="$(git -C "${ROOT_DIR}" describe --exact-match --tags HEAD 2>/dev/null || true)"
  [[ "${head_tag}" == "${TAG}" ]] || { echo "Checkout tidak tepat di ${TAG} (HEAD: '${head_tag:-bukan tag}')." >&2; exit 1; }
  [[ -z "$(git -C "${ROOT_DIR}" status --porcelain)" ]] || { echo "Working tree tidak bersih." >&2; exit 1; }
  echo "    checkout di ${TAG}, bersih"
fi
git -C "${ROOT_DIR}" rev-parse --verify --quiet "${TAG}^{commit}" >/dev/null || { echo "Tag ${TAG} tidak ada secara lokal." >&2; exit 1; }

if [[ "${SKIP_BUILD}" == "1" ]]; then
  echo "    build dilewati (SKIP_BUILD=1)"
  [[ "${DRY_RUN}" == "1" ]] || { [[ -f "${ZIP}" ]] || { echo "SKIP_BUILD=1 tetapi ${ZIP} tidak ada." >&2; exit 1; }; }
else
  # Upgrade package: no import SQL, so no dependency on the local CI test container and no schema/seed upload.
  WITH_IMPORT_SQL=0 bash "${ROOT_DIR}/scripts/build-release-zip.sh" >/dev/null
  if unzip -Z1 "${ZIP}" | grep -qx 'database_import.sql'; then
    echo "The upgrade zip unexpectedly contains database_import.sql." >&2; exit 1
  fi
fi
if [[ -f "${ZIP}" ]]; then
  SHA="$(sha256sum "${ZIP}" | cut -d' ' -f1)"
  echo "    SHA256 artefak: ${SHA}   (catat di Gate 15)"
  zip_ver="$(unzip -p "${ZIP}" config/shortlink.php | grep -o "'app_version' => '[0-9.]*'" | grep -o "[0-9][0-9.]*" | head -n1 || true)"
  [[ "${zip_ver}" == "${NEW_VER}" ]] || { echo "app_version di zip ('${zip_ver}') != ${NEW_VER}." >&2; exit 1; }
  echo "    app_version di zip = ${zip_ver}"
elif [[ "${DRY_RUN}" == "1" ]]; then
  echo "    (DRY_RUN) tidak ada zip; cek checksum dan app_version zip dilewati"
fi

# ---- b. Pra-cek remote (baca saja) --------------------------------------------
if [[ "${DRY_RUN}" == "1" ]]; then
  DEPLOYED_VERSION="${DEPLOYED_VERSION:-}"
  [[ -n "${DEPLOYED_VERSION}" ]] || { echo "DRY_RUN=1 butuh DEPLOYED_VERSION=x.y.z." >&2; exit 2; }
  echo "==> [b] (DRY_RUN) versi terpasang diambil dari env: ${DEPLOYED_VERSION}"
else
  echo "==> [b] Cek produksi saat ini (baca saja)"
  out="$(ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_DIR}' && test -f .env && test -f config/shortlink.php && grep -o \"'app_version' => '[0-9.]*'\" config/shortlink.php")" \
    || { echo ".env atau config/shortlink.php tidak ada di ${REMOTE_DIR}: ini bukan instalasi berjalan; hentikan." >&2; exit 1; }
  DEPLOYED_VERSION="$(echo "${out}" | grep -o "[0-9][0-9.]*" | head -n1)"
  [[ -n "${DEPLOYED_VERSION}" ]] || { echo "Tidak bisa membaca app_version terpasang." >&2; exit 1; }
  echo "    terpasang: v${DEPLOYED_VERSION} -> target ${TAG}"
fi
[[ "${DEPLOYED_VERSION}" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "DEPLOYED_VERSION '${DEPLOYED_VERSION}' tidak valid." >&2; exit 2; }
OLD_TAG="v${DEPLOYED_VERSION}"

# ---- c. Penjaga patch DB --------------------------------------------------------
echo "==> [c] Penjaga patch DB (${OLD_TAG}..${TAG})"
git -C "${ROOT_DIR}" rev-parse --verify --quiet "${OLD_TAG}^{commit}" >/dev/null \
  || { echo "Tag ${OLD_TAG} tidak ada secara lokal (git fetch --tags di checkout yang sah); tidak bisa menilai patch DB. Berhenti." >&2; exit 1; }
PATCHES="$(git -C "${ROOT_DIR}" diff --name-only "${OLD_TAG}" "${TAG}" -- database/sql/patches/)"
if [[ -n "${PATCHES}" ]]; then
  if [[ "${PATCHES_APPLIED}" != "1" ]]; then
    echo "BERHENTI: ada patch DB baru yang HARUS diterapkan lebih dulu sebagai owner/migrator" >&2
    echo "(koneksi langsung, bukan role runtime, sebelum kode di-deploy):" >&2
    while IFS= read -r f; do echo "  - ${f}" >&2; done <<< "${PATCHES}"
    echo "Lihat docs/deployment-no-ssh.md (bagian 'Upgrade with scripts/upgrade-ssh.sh' dan contoh patch v1.4.0)." >&2
    echo "Setelah diterapkan dan diverifikasi, jalankan ulang dengan PATCHES_APPLIED=1. Tidak ada yang diubah." >&2
    exit 3
  fi
  echo "    PATCHES_APPLIED=1: operator menyatakan patch berikut sudah diterapkan:"
  while IFS= read -r f; do echo "      - ${f}"; done <<< "${PATCHES}"
else
  echo "    tidak ada patch DB baru"
fi

if [[ "${DRY_RUN}" == "1" ]]; then
  echo "(DRY_RUN) Akan dilakukan: backup ~/buka-backup-${OLD_TAG}-<ts>.tar.gz, upload ${ZIP##*/}, verifikasi SHA256, unzip -oq,"
  echo "          hapus zip dan database_import.sql, cek .env tetap ada, cek app_version=${NEW_VER}, laporkan sisa unggahan lama,"
  echo "          cek HTTP di ${BASE_URL} (beranda 200; .env, VERSION dan .php selain index.php 403)."
  echo "DRY_RUN selesai: tidak ada perubahan."
  exit 0
fi

# ---- d. Backup ------------------------------------------------------------------
BACKUP="buka-backup-${OLD_TAG}-${STAMP}.tar.gz"
ROLLBACK="ssh ${SSH_HOST} \"cd '${REMOTE_PARENT}' && tar -xzf ~/'${BACKUP}'\""
echo "==> [d] Backup ${REMOTE_BASENAME}/ (termasuk .env) ke ~/${BACKUP} (di luar webroot)"
ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_PARENT}' && tar -czf ~/'${BACKUP}' '${REMOTE_BASENAME}' && chmod 600 ~/'${BACKUP}' && ls -la ~/'${BACKUP}'"

print_rollback() {
  echo
  echo "Rollback berkas bila perlu (mengembalikan v${DEPLOYED_VERSION} dari backup di atas):"
  echo "  ${ROLLBACK}"
  echo "Rollback patch DB (bila ada) mengikuti runbook: docs/deployment-no-ssh.md dan docs/operations-runbook.md."
}
on_exit() {
  local rc=$?
  if [[ ${rc} -ne 0 ]]; then
    echo "GAGAL (kode ${rc}) setelah backup dibuat." >&2
    print_rollback >&2
  fi
}
trap on_exit EXIT

# ---- e. Upload dan ekstrak --------------------------------------------------------
echo "==> [e] Upload, verifikasi checksum, ekstrak (tanpa SQL, .env tidak disentuh)"
scp -q "${SSH_OPTS[@]}" "${ZIP}" "${SSH_HOST}:${REMOTE_DIR}/awshortlink_release.zip"
ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_DIR}' && echo '${SHA}  awshortlink_release.zip' | sha256sum -c --quiet -" \
  || { echo "Checksum di server berbeda; zip dihapus, tidak diekstrak." >&2; ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "rm -f '${REMOTE_DIR}/awshortlink_release.zip'" || true; exit 1; }
echo "    checksum server OK"
new_out="$(ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_DIR}' && unzip -oq awshortlink_release.zip && rm -f awshortlink_release.zip database_import.sql && mkdir -p storage/logs storage/framework/cache && chmod -R u+rwX,g+rwX storage && test -f .env && grep -o \"'app_version' => '[0-9.]*'\" config/shortlink.php")"
remote_new="$(echo "${new_out}" | grep -o "[0-9][0-9.]*" | head -n1)"
[[ "${remote_new}" == "${NEW_VER}" ]] || { echo "app_version di server '${remote_new}' != ${NEW_VER}." >&2; exit 1; }
echo "    .env masih ada; app_version server = ${remote_new}"

# Leftovers: top-level entries in the app directory that the package does not ship (old hand uploads, maintenance
# scripts, stale VERSION). The new .htaccess already denies them over HTTP; they are reported, never deleted.
EXPECTED_TOP="$(unzip -Z1 "${ZIP}" | cut -d/ -f1 | LC_ALL=C sort -u)"
REMOTE_TOP="$(ssh "${SSH_OPTS[@]}" "${SSH_HOST}" "cd '${REMOTE_DIR}' && ls -A1")"
STALE="$(LC_ALL=C comm -13 <(printf '%s\n.env\n' "${EXPECTED_TOP}" | LC_ALL=C sort -u) <(printf '%s\n' "${REMOTE_TOP}" | LC_ALL=C sort -u) | sed '/^$/d' || true)"
if [[ -n "${STALE}" ]]; then
  echo "    PERINGATAN: entri di ${REMOTE_BASENAME}/ yang tidak ada di paket (sisa unggahan lama):"
  while IFS= read -r f; do echo "      - ${f}"; done <<< "${STALE}"
  echo "    Periksa lalu pindahkan keluar webroot (bisa dikembalikan), contoh:"
  echo "      ssh ${SSH_HOST} 'D=~/buka-stale-\$(date +%Y%m%d%H%M%S); mkdir -m 700 \$D && cd ${REMOTE_DIR} && mv <entri> \$D/'"
else
  echo "    tidak ada sisa unggahan lama di ${REMOTE_BASENAME}/"
fi

# ---- f. Verifikasi (HEAD, tanpa mencemari hitungan klik) -------------------------
echo "==> [f] Verifikasi publik (HEAD)"
fail=0
head_code() { curl -s -o /dev/null -I -w '%{http_code}' --max-redirs 0 "$1" || true; }
check() { # path want
  local got; got="$(head_code "${BASE_URL}/$1")"
  printf '    /%-14s -> %s (harapan %s)%s\n' "$1" "${got}" "$2" "$([[ "${got}" == "$2" ]] || echo '  <-- BEDA')"
  [[ "${got}" == "$2" ]] || fail=1
}
check "" 200
check ".env" 403
check "VERSION" 403
check "zz-penjaga-php.php" 403
home_html="$(curl -s --max-redirs 0 "${BASE_URL}/" || true)"

# Header identitas uji X-Actor-Id wajib diabaikan di produksi (#97, THR-028): tanpa cookie, UUID acak (tidak mungkin
# milik pengguna) harus memberi hasil yang sama dengan tanpa header. Tanpa mutasi: GET halaman admin dan POST
# verify-chain tanpa sesi (dijawab 401 sebelum pekerjaan apa pun).
rand_uuid="$(cat /proc/sys/kernel/random/uuid)"
adm_plain="$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-redirs 0 -H 'Accept: text/html' "${BASE_URL}/admin" || true)"
adm_hdr="$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-redirs 0 -H 'Accept: text/html' -H "X-Actor-Id: ${rand_uuid}" "${BASE_URL}/admin" || true)"
vc_hdr="$(curl -s -o /dev/null -w '%{http_code}' --max-redirs 0 -X POST -H 'Accept: application/json' -H "X-Actor-Id: ${rand_uuid}" "${BASE_URL}/api/v1/audit/verify-chain" || true)"
printf '    /admin tanpa header -> %s\n    /admin dengan X-Actor-Id acak -> %s%s\n' "${adm_plain}" "${adm_hdr}" "$([[ "${adm_hdr}" == "${adm_plain}" ]] || echo '  <-- BEDA')"
printf '    POST /api/v1/audit/verify-chain dengan X-Actor-Id acak -> %s (harapan 401)%s\n' "${vc_hdr}" "$([[ "${vc_hdr}" == "401" ]] || echo '  <-- BEDA')"
[[ "${adm_hdr}" == "${adm_plain}" && "${adm_hdr}" == 302\ * && "${vc_hdr}" == "401" ]] || { echo "    <-- BEDA: header X-Actor-Id mungkin diterima di produksi (cek APP_ENV=production di .env)" >&2; fail=1; }
if grep -qF "v${NEW_VER}" <<< "${home_html}"; then
  echo "    beranda memuat v${NEW_VER}"
else
  echo "    <-- BEDA: beranda tidak memuat v${NEW_VER}" >&2; fail=1
fi
slugs="$(grep -oE "href=\"(https?://[^\"/]+)?${BASE_PATH_RE}/[A-Za-z0-9_-]+/?\"" <<< "${home_html}" | sed -E "s#^href=\"(https?://[^\"/]+)?${BASE_PATH_RE}/##; s#/?\"\$##" | grep -viE '^(admin|laporan|docs|api|assets|cari|static|livewire)$' | awk '!s[$0]++' | head -n 3 || true)"
if [[ -z "${slugs}" ]]; then
  echo "    tidak ada slug publik di beranda; cek 302 slug dilewati"
else
  while IFS= read -r s; do check "${s}" 302; done <<< "${slugs}"
fi

print_rollback
trap - EXIT
if [[ "${fail}" -ne 0 ]]; then
  echo "SELESAI DENGAN PERINGATAN: ada pemeriksaan yang tidak sesuai harapan. Periksa sebelum melanjutkan; pertimbangkan rollback." >&2
  exit 1
fi
echo "SELESAI: ${TAG} terpasang. Cek footer panel admin menunjukkan ${TAG}."
