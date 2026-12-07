#!/usr/bin/env bash
# Satu perintah: membangun Panduan Pengguna dan SOP (MD, HTML, PDF) dari profil, VERSION, dan tangkapan layar.
# Jalankan dari akar repo: bash scripts/generate-dokumen-formal.sh
# Lingkungan: PROFIL_DOKUMEN (profil lain), CHROME_BIN (Chrome/Chromium). Perlu python3 + Pillow, poppler-utils.
set -euo pipefail
cd "$(dirname "$0")/.."
python3 scripts/generate-manual.py
python3 scripts/generate-sop.py
python3 scripts/generate-lembar-pengesahan.py
