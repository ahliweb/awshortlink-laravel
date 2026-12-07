# -*- coding: utf-8 -*-
"""
Pustaka bersama generator dokumen formal (panduan PDF dan SOP PDF) AW Shortlink.

Dipakai oleh scripts/generate-manual.py dan scripts/generate-sop.py. Semua identitas organisasi, pejabat, status
dokumen, dasar hukum, dan versi aplikasi dibaca dari berkas, tidak ditulis di kode:

  - docs/dokumen-formal.profil.json   (atau jalur di variabel lingkungan PROFIL_DOKUMEN)
  - VERSION                           (versi aplikasi; harus sama dengan produk.versi di profil)
  - docs/screenshots/manifest.json    (tangkapan layar, peran, kotak sorotan)
  - config/permissions.php, config/shortlink.php, app/Database/Migrator.php (angka dan aturan nyata)

Chrome/Chromium dicari dari CHROME_BIN, lalu PATH. Berkas sementara dibuat di direktori sementara per eksekusi.
"""

import base64
import html
import io
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile

from PIL import Image

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), ".."))
DOCS = os.path.join(ROOT, "docs")

BULAN = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus",
         "September", "Oktober", "November", "Desember"]
ROMAWI = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX", "X", "XI", "XII"]

# Penanda tempat kosong. Dokumen berstatus draf memakai tanda kurung siku yang sengaja mencolok; dokumen yang sudah
# disahkan hanya memakai titik-titik (tanpa kurung siku dan tanpa keterangan), untuk diisi tangan oleh pejabat.
KOSONG = "[ ...... ]"
KOSONG_RESMI = "......"


def kosong(resmi):
    """Penanda tempat kosong menurut status: True (dokumen disahkan) -> '......', False (draf) -> '[ ...... ]'."""
    return KOSONG_RESMI if resmi else KOSONG


def die(msg):
    sys.stderr.write("GALAT: " + msg + "\n")
    sys.exit(1)


# --------------------------------------------------------------------------------------------- profil dan versi

def load_profile():
    path = os.environ.get("PROFIL_DOKUMEN") or os.path.join(DOCS, "dokumen-formal.profil.json")
    if not os.path.isfile(path):
        die("profil tidak ditemukan: " + path)
    with open(path, encoding="utf-8") as f:
        return json.load(f)


def app_version(profil):
    with open(os.path.join(ROOT, "VERSION"), encoding="utf-8") as f:
        ver = f.read().strip().lstrip("v")
    if not re.fullmatch(r"\d+\.\d+\.\d+", ver):
        die("VERSION bukan X.Y.Z: " + ver)
    pv = str(profil.get("produk", {}).get("versi", "")).strip().lstrip("v")
    if pv != ver:
        die("produk.versi di profil (%s) berbeda dari VERSION (%s): perbarui profil dulu (gerbang D9)." % (pv, ver))
    return ver


def tgl_id(iso):
    """'2026-12-05' -> '5 Desember 2026'; nilai bukan tanggal dikembalikan apa adanya sebagai tempat kosong."""
    m = re.fullmatch(r"(\d{4})-(\d{2})-(\d{2})", str(iso or ""))
    if not m:
        return KOSONG
    return "%d %s %s" % (int(m.group(3)), BULAN[int(m.group(2)) - 1], m.group(1))


def is_blank(v):
    t = str(v).strip() if v is not None else ""
    return t == "" or bool(re.search(r"\[[^\]]*\]", t)) or bool(re.fullmatch(r"\.{3,}", t))


def doc_view(profil, jenis="panduan"):
    """Data dokumen untuk satu jenis dokumen. Status diatur per dokumen: `dokumen` berlaku bagi panduan; blok
    `dokumen.sop` (status, urut, tanggal_penetapan, tanggal_efektif) menimpa nilai itu hanya bagi SOP, sehingga
    SOP dapat disahkan sementara panduan tetap draf."""
    dok = dict(profil.get("dokumen", {}))
    sop = dok.pop("sop", None) or {}
    if jenis == "sop":
        dok.update(sop)
    return dok


def status_label(profil, jenis="panduan"):
    """(label, is_draft) untuk jenis dokumen 'panduan' atau 'sop'."""
    st = doc_view(profil, jenis).get("status", "draft")
    return ("DRAF (belum disahkan)", True) if st == "draft" else ("Disahkan", False)


# ---------------------------------------------------------------------------------- data nyata dari kode repo

def read_text(rel):
    with open(os.path.join(ROOT, rel), encoding="utf-8") as f:
        return f.read()


def parse_roles():
    """Peran dari config/permissions.php: {key: {label, permissions:set}} dan jumlah izin."""
    src = read_text("config/permissions.php")
    perm_keys = re.findall(r"'PERM-\d+'\s*=>\s*\['key'\s*=>\s*'([^']+)'", src)
    roles_block = src[src.index("'roles' =>"):]
    roles = {}
    for m in re.finditer(r"'(\w+)'\s*=>\s*\[\s*'label'\s*=>\s*'([^']+)'", roles_block):
        key, label = m.group(1), m.group(2)
        start = m.end()
        nxt = re.search(r"\n        '\w+'\s*=>\s*\[\s*'label'", roles_block[start:])
        body = roles_block[start:start + nxt.start()] if nxt else roles_block[start:]
        pm = re.search(r"'permissions'\s*=>\s*(\[.*?\n            \]|'\*')", body, re.S)
        if pm and pm.group(1) == "'*'":
            perms = set(perm_keys)
        elif pm:
            perms = set(re.findall(r"'([a-z_]+\.[a-z_]+(?:\.[a-z_]+)?)'", pm.group(1)))
        else:
            perms = set()
        roles[key] = {"label": re.sub(r"\s*\((Protected|Approver)\)", "", label), "permissions": perms}
    return roles, len(perm_keys)


def parse_units():
    """Hitung unit seed dari app/Database/Migrator.php: unit akar (kode dari Branding) ditambah unit contoh."""
    src = read_text("app/Database/Migrator.php")
    contoh = re.findall(r"\[self::UNIT_(?!ROOT\b)[A-Z_]+,\s*'[A-Z0-9_]+',\s*'[^']+'\]", src)
    return {"total": 1 + len(contoh)}


def parse_config():
    src = read_text("config/shortlink.php")

    def num(key, default=None):
        m = re.search(r"'%s'\s*=>\s*(?:max\(1,\s*\(int\)\s*\(getenv\('[A-Z_]+'\)\s*\?:\s*)?(\d+)" % key, src)
        return int(m.group(1)) if m else default

    reserved = re.search(r"'reserved_slugs'\s*=>\s*\[(.*?)\]", src, re.S)
    return {
        "k": num("cohort_suppression_threshold", 10),
        "retensi_log_hari": num("access_log_retention_days", 90),
        "retensi_harian_bulan": num("retention_daily_months", 13),
        "sesi_diam_menit": num("session_idle_minutes", 30),
        "sesi_maks_menit": num("session_absolute_minutes", 480),
        "slug_dicadangkan": re.findall(r"'([^']+)'", reserved.group(1)) if reserved else [],
    }


def parse_auth_limits():
    src = read_text("app/Support/AuthRateLimiter.php")
    mx = re.search(r"MAX_ATTEMPTS\s*=\s*(\d+)", src)
    dc = re.search(r"DECAY_SECONDS\s*=\s*(\d+)", src)
    return {"maks_percobaan": int(mx.group(1)), "kunci_menit": int(dc.group(1)) // 60}


# --------------------------------------------------------------------------------------- tangkapan layar

class Shots:
    def __init__(self):
        path = os.path.join(DOCS, "screenshots", "manifest.json")
        if not os.path.isfile(path):
            die("manifest tangkapan layar tidak ada: " + path)
        with open(path, encoding="utf-8") as f:
            self.manifest = json.load(f)
        self.by_id = {t["id"]: t for t in self.manifest["tangkapan"]}
        self.used = []

    def count(self):
        return len(self.manifest["tangkapan"])

    def get(self, sid):
        if sid not in self.by_id:
            die("tangkapan layar tidak ada di manifest: " + sid)
        return self.by_id[sid]

    def box(self, sid, label):
        shot = self.get(sid)
        for b in shot["kotak"]:
            if b["label"] == label:
                return b
        low = label.lower()
        for b in shot["kotak"]:
            if low in b["label"].lower():
                return b
        die("kotak '%s' tidak ada di %s (ada: %s)" % (label, sid, "; ".join(b["label"] for b in shot["kotak"])))

    def image_path(self, sid):
        p = os.path.join(DOCS, "screenshots", self.get(sid)["berkas"])
        if not os.path.isfile(p):
            die("berkas gambar tidak ada: " + p)
        return p


def _jpeg_b64(img, max_w, quality=82):
    if img.width > max_w:
        img = img.resize((max_w, round(img.height * max_w / img.width)), Image.LANCZOS)
    buf = io.BytesIO()
    img.convert("RGB").save(buf, "JPEG", quality=quality, optimize=True)
    return base64.b64encode(buf.getvalue()).decode("ascii")


def png_b64(path):
    with open(path, "rb") as f:
        return base64.b64encode(f.read()).decode("ascii")


def figure_html(shots, sid, caption, marks, crop, number, alt, max_h_mm=None):
    """Satu gambar dengan penanda bernomor. marks = [(nomor_langkah, label_kotak), ...].

    crop: None (layar penuh), 'auto' (potong ke kotak yang dipakai plus ruang), atau (x, y, w, h) piksel viewport.
    Koordinat kotak dalam piksel viewport; gambar mobile berukuran dua kali (skala piksel 2).
    """
    shot = shots.get(sid)
    shots.used.append(sid)
    vw, vh = shot["viewport"]["lebar"], shot["viewport"]["tinggi"]
    img = Image.open(shots.image_path(sid))
    sx = img.width / vw
    sy = img.height / vh
    boxes = [(n, shots.box(sid, lb)) for n, lb in marks]

    if crop == "auto":
        if boxes:
            x0 = min(b["x"] for _, b in boxes)
            y0 = min(b["y"] for _, b in boxes)
            x1 = max(b["x"] + b["w"] for _, b in boxes)
            y1 = max(b["y"] + b["h"] for _, b in boxes)
            mw = max(vw * 0.5, (x1 - x0) + 140)
            mh = max(vh * 0.5, (y1 - y0) + 100)
            ratio = vw / vh
            if mw / mh < ratio:
                mw = mh * ratio
            else:
                mh = mw / ratio
            cx, cy = (x0 + x1) / 2, (y0 + y1) / 2
            cw, ch = min(mw, vw), min(mh, vh)
            cx0 = min(max(cx - cw / 2, 0), vw - cw)
            cy0 = min(max(cy - ch / 2, 0), vh - ch)
            crop = (cx0, cy0, cw, ch)
        else:
            crop = None
    if crop is None:
        crop = (0, 0, vw, vh)
    cx0, cy0, cw, ch = crop
    cimg = img.crop((round(cx0 * sx), round(cy0 * sy), round((cx0 + cw) * sx), round((cy0 + ch) * sy)))
    is_mobile = vw < 800
    b64 = _jpeg_b64(cimg, 700 if is_mobile else 1500)

    parts = []
    for n, b in boxes:
        pad = 0 if (b["w"] >= 60 and b["h"] >= 30) else 8
        x, y, w, h = b["x"] - pad, b["y"] - pad, b["w"] + 2 * pad, b["h"] + 2 * pad
        lx, ly = (x - cx0) / cw * 100, (y - cy0) / ch * 100
        lw, lh = w / cw * 100, h / ch * 100
        lx, ly = max(lx, 0), max(ly, 0)
        mxp, myp = min(max(lx, 1.8), 98), min(max(ly, 3.2), 96)
        parts.append('<span class="hl" aria-hidden="true" style="left:%.2f%%;top:%.2f%%;width:%.2f%%;height:%.2f%%"></span>'
                     '<span class="mk" aria-hidden="true" style="left:%.2f%%;top:%.2f%%">%d</span>' % (lx, ly, lw, lh, mxp, myp, n))
    style = "aspect-ratio:%d/%d;" % (cimg.width, cimg.height)
    if is_mobile:
        style += "max-width:62mm;"
    elif max_h_mm:
        style += "max-width:%dmm;" % round(max_h_mm * cimg.width / cimg.height)
    legend = ""
    if marks:
        items = "".join('<li><span class="mkl">%d</span> %s</li>' % (n, html.escape(lb)) for n, lb in marks)
        legend = '<ul class="legend" aria-label="Arti penanda angka">%s</ul>' % items
    return ('<figure class="fig"><div class="shot" style="%s"><img src="data:image/jpeg;base64,%s" alt="%s">%s</div>'
            '<figcaption><strong>Gambar %d.</strong> %s%s</figcaption></figure>'
            % (style, b64, html.escape(alt), "".join(parts), number, inline_html(caption), legend))


# --------------------------------------------------------------------------------------------- penulisan teks

def inline_html(text):
    t = html.escape(text, quote=False)
    t = re.sub(r"`([^`]+)`", r"<code>\1</code>", t)
    t = re.sub(r"\*\*([^*]+)\*\*", r"<strong>\1</strong>", t)
    t = re.sub(r"(?<![\w*])_([^_]+)_(?![\w*])", r"<em>\1</em>", t)
    return t


def slugify(text):
    s = re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")
    return s or "bagian"


# ------------------------------------------------------------------------------------------------ Chrome

def find_chrome():
    c = os.environ.get("CHROME_BIN")
    if c and os.path.exists(c):
        return c
    for name in ("google-chrome", "google-chrome-stable", "chromium", "chromium-browser", "chrome"):
        p = shutil.which(name)
        if p:
            return p
    die("Chrome/Chromium tidak ditemukan; set CHROME_BIN.")


def html_to_pdf(html_text, pdf_out):
    chrome = find_chrome()
    with tempfile.TemporaryDirectory(prefix="dokumen-formal-") as tmp:
        hp = os.path.join(tmp, "in.html")
        with open(hp, "w", encoding="utf-8") as f:
            f.write(html_text)
        tmp_pdf = os.path.join(tmp, "out.pdf")
        cmd = [chrome, "--headless=new", "--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage",
               "--no-pdf-header-footer", "--generate-pdf-document-outline", "--export-tagged-pdf",
               "--user-data-dir=" + os.path.join(tmp, "profil"),
               "--print-to-pdf=" + tmp_pdf, "file://" + hp]
        r = subprocess.run(cmd, stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=300)
        if not os.path.isfile(tmp_pdf) or os.path.getsize(tmp_pdf) < 1000:
            die("Chrome gagal membuat PDF: " + r.stderr.decode("utf-8", "replace")[-500:])
        shutil.copyfile(tmp_pdf, pdf_out)


def pdf_pages(pdf):
    out = subprocess.run(["pdfinfo", pdf], stdout=subprocess.PIPE, text=True, check=True).stdout
    return int(re.search(r"Pages:\s+(\d+)", out).group(1))


def pdf_page_text(pdf, n):
    return subprocess.run(["pdftotext", "-f", str(n), "-l", str(n), "-layout", pdf, "-"],
                          stdout=subprocess.PIPE, text=True, check=True).stdout


def write(path, text):
    with open(path, "w", encoding="utf-8") as f:
        f.write(text)
