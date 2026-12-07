#!/usr/bin/env bash
# Aktifkan/reset akun admin terlindungi di server (dijalankan dari KOMPUTER LOKAL).
# Password diketik lokal (tersembunyi) dan dikirim lewat stdin SSH (tanpa TTY remote).
# Pakai: SSH_HOST=... REMOTE_DIR=... ./scripts/activate-admin.sh [email]
set -euo pipefail
: "${SSH_HOST:?set SSH_HOST (ssh config alias or user@host)}"
: "${REMOTE_DIR:?set REMOTE_DIR (home-relative or absolute target directory, e.g. web/example.org/public_html/buka)}"
EMAIL="${1:-owner@ahliweb.com}"

read -rsp "Password baru untuk ${EMAIL} (min 12 karakter): " PW; echo
read -rsp "Ulangi password: " PW2; echo
[[ "${PW}" == "${PW2}" && ${#PW} -ge 12 ]] || { echo "Password tidak cocok atau < 12 karakter." >&2; exit 1; }

printf '%s\n' "${PW}" | ssh -o ConnectTimeout=15 "${SSH_HOST}" "cd '${REMOTE_DIR}' && php artisan admin:bootstrap '${EMAIL}' --stdin --reset"
unset PW PW2
