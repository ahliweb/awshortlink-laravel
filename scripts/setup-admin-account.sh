#!/usr/bin/env bash
# ==============================================================================
# AW Shortlink — Atur / Reset Password & MFA Akun Admin di Server
# Dijalankan langsung dari komputer lokal melalui koneksi SSH.
# ==============================================================================

set -euo pipefail

: "${SSH_HOST:?set SSH_HOST (ssh config alias or user@host)}"
: "${REMOTE_DIR:?set REMOTE_DIR (home-relative or absolute target directory, e.g. web/example.org/public_html)}"

echo "=================================================================="
echo "   AW SHORTLINK - PENGATURAN AKUN ADMIN "
echo "   Server Target: ${SSH_HOST}"
echo "=================================================================="
echo ""

read -rp "1. Masukkan Email Akun: " ADMIN_EMAIL
: "${ADMIN_EMAIL:?email akun wajib diisi}"

while true; do
    read -rsp "2. Masukkan Kata Sandi Baru (minimal 12 karakter): " PASS1
    echo ""
    if [[ ${#PASS1} -lt 12 ]]; then
        echo "   [!] Kata sandi harus minimal 12 karakter. Silakan coba lagi."
        continue
    fi
    read -rsp "3. Ulangi Kata Sandi Baru: " PASS2
    echo ""
    if [[ "${PASS1}" != "${PASS2}" ]]; then
        echo "   [!] Kata sandi tidak cocok. Silakan coba lagi."
        continue
    fi
    break
done

echo ""
echo "==> Mendaftarkan kata sandi & mengaktifkan MFA di server ${SSH_HOST}..."

RESULT=$(printf '%s\n' "${PASS1}" | ssh "${SSH_HOST}" "cd '${REMOTE_DIR}' && php artisan admin:bootstrap '${ADMIN_EMAIL}' --reset --stdin")

echo ""
echo "=================================================================="
echo "   AKUN BERHASIL DIKONFIGURASI!"
echo "=================================================================="
echo "${RESULT}"
echo "=================================================================="
echo ""
echo "Langkah selanjutnya:"
echo "1. Buka aplikasi Authenticator (Google Authenticator / Aegis / 2FAS / Bitwarden)."
echo "2. Masukkan 'Secret' yang tertera di atas untuk akun ${ADMIN_EMAIL}."
echo "3. Buka halaman login admin:"
echo "   <APP_URL>/admin/login   (APP_URL dari .env, mis. https://s.ahliweb.com/admin/login)"
echo "4. Masukkan Email, Kata Sandi yang baru saja Anda buat, dan 6 digit kode dari aplikasi Authenticator."
echo "=================================================================="

