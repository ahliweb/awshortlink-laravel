#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Generator SOP Pengelolaan Layanan Tautan Pendek Resmi (AW Shortlink), kerangka SOP internal organisasi (13 unsur).

SATU PERINTAH (dari akar repo, idempoten):

    python3 scripts/generate-sop.py             # SOP saja
    bash scripts/generate-dokumen-formal.sh     # panduan dan SOP sekaligus

Masukan  : docs/dokumen-formal.profil.json (organisasi, pejabat, nomor, tanggal, dasar hukum, status), VERSION,
           scripts/sop_konten.py (prosedur sebagai data), config/shortlink.php (angka retensi dan sesi).
Keluaran : docs/sop-pengelolaan-tautan.md              (sumber kanonik, diagram Mermaid, tanpa versi)
           docs/sop-pengelolaan-tautan-vX.Y.Z.html     (HTML mandiri)
           docs/sop-pengelolaan-tautan-vX.Y.Z.pdf      (A4 lanskap, dicetak Chrome)
Lingkungan: PROFIL_DOKUMEN, CHROME_BIN.

Status diatur per dokumen: blok `dokumen.sop` di profil (lihat L.doc_view). Berstatus draf: tempat kosong tampil "[ ...... ]" dan
tanda DRAFT ada di setiap halaman. Berstatus disahkan: tanpa penanda draf, tempat kosong hanya "......" (tanpa kurung siku dan tanpa
keterangan). AI tidak menetapkan nomor, tidak menandatangani, dan tidak mengisi stempel; tanggal berasal dari keputusan pemilik di profil.
"""

import html
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import dokumen_formal_lib as L  # noqa: E402
from sop_konten import procedures  # noqa: E402

BASENAME = "sop-pengelolaan-tautan"
JUDUL_SOP = "Pengelolaan Layanan Tautan Pendek Resmi (AW Shortlink)"

# Geometri diagram alir (mm). Semua baris bertinggi tetap agar konektor SVG sejajar dengan tabel.
W_NO, W_KEL, W_WAKTU, W_OUT, W_KET, LW, RH, HEAD_H = 8, 30, 15, 27, 30, 28, 17, 10
PAGE_W = 277
HW = 11  # setengah lebar simbol
HH = {"start": 4, "end": 4, "process": 4.6, "decision": 6.2, "document": 4.6}
OFFS = [0, -1.3, 1.3, -2.4, 2.4]


def esc(t):
    return html.escape(t, quote=True)


def svg_text(cx, cy, label, size=2.15, weight=600):
    lines = label.split("\n") if "\n" in label else wrap(label, 15)
    y0 = cy - (len(lines) - 1) * size * 0.55
    return "".join('<text x="%.2f" y="%.2f" text-anchor="middle" dominant-baseline="central" font-size="%.2f" font-weight="%d">%s</text>'
                   % (cx, y0 + i * size * 1.1, size, weight, esc(ln)) for i, ln in enumerate(lines))


def wrap(text, n):
    words, lines, cur = text.split(), [], ""
    for w in words:
        if len((cur + " " + w).strip()) <= n:
            cur = (cur + " " + w).strip()
        else:
            lines.append(cur)
            cur = w
    if cur:
        lines.append(cur)
    return lines


def symbol(typ, cx, cy, label):
    hh = HH[typ]
    if typ in ("start", "end"):
        shape = '<rect x="%.2f" y="%.2f" width="%d" height="%d" rx="%d" class="sym"/>' % (cx - HW, cy - hh, 2 * HW, 2 * hh, hh)
    elif typ == "decision":
        shape = '<polygon points="%.2f,%.2f %.2f,%.2f %.2f,%.2f %.2f,%.2f" class="sym"/>' % (
            cx, cy - hh, cx + HW + 0.5, cy, cx, cy + hh, cx - HW - 0.5, cy)
    elif typ == "document":
        x0, x1, y0, y1 = cx - HW, cx + HW, cy - hh, cy + hh
        shape = '<path d="M%.2f %.2f H%.2f V%.2f Q%.2f %.2f %.2f %.2f T%.2f %.2f Z" class="sym"/>' % (
            x0, y0, x1, y1 - 1.2, cx + HW / 2, y1 + 2.2, cx, y1 - 0.6, x0, y1 - 1.2)
    else:
        shape = '<rect x="%.2f" y="%.2f" width="%d" height="%d" class="sym"/>' % (cx - HW, cy - hh, 2 * HW, 2 * hh)
    return shape + svg_text(cx, cy, label)


def flow_svg(proc, uid):
    steps = proc["steps"]
    n_l = len(proc["lanes"])
    by_no = {s["no"]: (i, s) for i, s in enumerate(steps)}
    w, h = n_l * LW, len(steps) * RH
    cx = lambda lane: lane * LW + LW / 2
    cy = lambda row: row * RH + RH / 2
    parts = ['<defs><marker id="ar%s" viewBox="0 0 6 6" refX="5.4" refY="3" markerUnits="userSpaceOnUse" markerWidth="2.2" markerHeight="2.2" orient="auto">'
             '<path d="M0 0 L6 3 L0 6 z" fill="#17232d"/></marker></defs>' % uid]
    for i, s in enumerate(steps):
        parts.append(symbol(s["type"], cx(s["lane"]), cy(i), s["label"]))
    use = {}
    edges = []
    for i, s in enumerate(steps):
        if s["type"] == "end":
            continue
        nxt = s["next"] if s["next"] else [(s["no"] + 1, "")]
        for target, lab in nxt:
            edges.append((i, by_no[target][0], lab))
    for si, di, lab in edges:
        s, d = steps[si], steps[di]
        xs, xd = cx(s["lane"]), cx(d["lane"])
        ys, yd = cy(si), cy(di)
        forward_adj = di == si + 1
        path = ""
        lx = ly = None
        if forward_adj:
            y1, y2 = ys + HH[s["type"]], yd - HH[d["type"]]
            if s["lane"] == d["lane"]:
                path = "M%.2f %.2f V%.2f" % (xs, y1, y2)
            else:
                ym = (y1 + y2) / 2
                path = "M%.2f %.2f V%.2f H%.2f V%.2f" % (xs, y1, ym, xd, y2)
            lx, ly = xs + 2.4, y1 + 1.0
        else:
            direction = 1 if d["lane"] >= s["lane"] else -1
            sx = xs + direction * (HW + (0.5 if s["type"] == "decision" else 0))
            boundary = (s["lane"] + 1) * LW if direction == 1 else s["lane"] * LW
            k = boundary
            off = OFFS[use.get(k, 0) % len(OFFS)]
            use[k] = use.get(k, 0) + 1
            chx = boundary + off
            if d["lane"] > s["lane"]:
                ex = xd - HW - (0.5 if d["type"] == "decision" else 0)
            else:
                ex = xd + HW + (0.5 if d["type"] == "decision" else 0)
            path = "M%.2f %.2f H%.2f V%.2f H%.2f" % (sx, ys, chx, yd, ex)
            lx, ly = sx + direction * 3.2, ys - 1.0
        parts.append('<path d="%s" class="ed" marker-end="url(#ar%s)"/>' % (path, uid))
        if lab:
            parts.append('<text x="%.2f" y="%.2f" text-anchor="middle" font-size="2.1" font-weight="800" class="lb">%s</text>' % (lx, ly, esc(lab)))
    return ('<svg class="flow" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %.1f %.1f" width="%.1fmm" height="%.1fmm" role="img" '
            'aria-label="Diagram alir %s">%s</svg>' % (w, h, w, h, esc(proc["kode"] + " " + proc["judul"]), "".join(parts)))


def est_lines(text, width_mm):
    per = max(8, int(width_mm / 1.12))
    return sum(max(1, -(-len(p) // per)) for p in [text])


def procedure_page(proc, idx, uid):
    n_l = len(proc["lanes"])
    kw = PAGE_W - W_NO - W_KEL - W_WAKTU - W_OUT - W_KET - n_l * LW
    rows = len(proc["steps"])
    cols = "%dmm %dmm %s %dmm %dmm %dmm %dmm" % (W_NO, kw, " ".join("%dmm" % LW for _ in range(n_l)), W_KEL, W_WAKTU, W_OUT, W_KET)
    cells = []
    heads = ["No", "Kegiatan"] + proc["lanes"] + ["Kelengkapan", "Waktu", "Output", "Keterangan"]
    for ht in heads:
        cells.append('<div class="gh">%s</div>' % esc(ht))
    warn = []
    for i, s in enumerate(proc["steps"]):
        cells.append('<div class="gc c">%d</div>' % s["no"])
        cells.append('<div class="gc t"><div>%s</div></div>' % esc(s["kegiatan"]))
        for lane in range(n_l):
            cells.append('<div class="gc lane"></div>')
        cells.append('<div class="gc t"><div>%s</div></div>' % esc(s["kelengkapan"]))
        cells.append('<div class="gc t c"><div>%s</div></div>' % esc(s["waktu"]))
        cells.append('<div class="gc t"><div>%s</div></div>' % esc(s["output"]))
        cells.append('<div class="gc t"><div>%s</div></div>' % esc(s["ket"]))
        for key, txt, wmm in (("kegiatan", s["kegiatan"], kw), ("kelengkapan", s["kelengkapan"], W_KEL), ("output", s["output"], W_OUT), ("ket", s["ket"], W_KET)):
            if est_lines(txt, wmm - 2) > 5:
                warn.append("%s langkah %d (%s) terlalu panjang: %d karakter" % (proc["kode"], s["no"], key, len(txt)))
    for w_ in warn:
        sys.stderr.write("PERINGATAN: " + w_ + "\n")
    svg = '<div class="svgwrap" style="left:%dmm;top:%dmm">%s</div>' % (W_NO + kw, HEAD_H, flow_svg(proc, uid))
    return ('<section class="page proc"><div class="phead"><span><strong>%s</strong> %s</span><span>Pelaksana: %s</span></div>'
            '<p class="tujuan"><strong>Tujuan.</strong> %s <strong>Pencatatan dan pendataan.</strong> %s</p>'
            '<div class="gridwrap"><div class="grid" style="grid-template-columns:%s;grid-template-rows:%dmm repeat(%d,%.1fmm)">%s</div>%s</div>'
            '<p class="legend">Simbol: oval = mulai atau selesai; persegi = kegiatan; belah ketupat = keputusan; bentuk dokumen = keluaran tertulis. '
            'Waktu adalah usulan target dan ditetapkan pejabat penetap saat pengesahan.</p></section>'
            % (esc(proc["kode"]), esc(proc["judul"]), esc("; ".join(proc["lanes"])), esc(proc["tujuan"]), esc(proc["pencatatan"]),
               cols, HEAD_H, rows, RH, "".join(cells), svg))


CSS = """
:root{--brand:#0f766e;--brand-d:#064e4b;--amber:#fbbf24;--amber-d:#b45309;--ink:#0f172a;--muted:#475569;--line:#94a3b8;--red:#9b1c1c;--soft:#e4f3f1}
*{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
@page{size:A4 landscape;margin:10mm 10mm 13mm 10mm;
 @bottom-left{content:"__FOOT__";font:7.5pt Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:#52616d}
 @bottom-right{content:"__HAL__" counter(page) " dari " counter(pages);font:__HALFONT__ 7.5pt Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:__HALCOLOR__}}
html{font-family:Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:var(--ink);font-size:8.6pt;line-height:1.35}
body{margin:0}
@media screen{body{background:#e9eef1}.page{background:#fff;margin:0 auto 8mm;padding:6mm;max-width:297mm}}
.wm{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%) rotate(-28deg);font-size:130pt;font-weight:700;letter-spacing:.08em;
 color:rgba(155,28,28,.075);z-index:0;pointer-events:none;white-space:nowrap}
.page{position:relative;z-index:1;page-break-after:always}.page:last-child{page-break-after:auto}
.kop{display:flex;align-items:center;gap:5mm;border-bottom:1.1mm double var(--brand-d);padding-bottom:2.5mm;margin-bottom:3mm}
.kop img{width:22mm;height:auto}
.kop .tx{flex:1;text-align:center}.kop .a{font-size:11pt;letter-spacing:.06em;text-transform:uppercase}.kop .b{font-size:15pt;font-weight:700;letter-spacing:.04em;text-transform:uppercase}
.kop .c{font-size:8.5pt;color:var(--muted)}
.kop .badge{border:1.4pt solid var(--red);color:var(--red);font-weight:700;padding:1.5mm 3mm;border-radius:1.5mm;font-size:10pt}
h1{font-size:14pt;text-align:center;margin:2mm 0 3mm;text-transform:uppercase;color:var(--brand-d);letter-spacing:.03em}
h2{font-size:11pt;color:var(--brand-d);margin:0 0 2mm;border-left:1.6mm solid var(--amber);padding-left:2.5mm}
table{width:100%;border-collapse:collapse;font-size:8.3pt}
th,td{border:.5pt solid var(--line);padding:1.3mm 2mm;text-align:left;vertical-align:top;background:transparent}
th{background:var(--soft);font-weight:700;color:var(--brand-d)}
table.id th{width:58mm;background:var(--soft)}
td.n{width:8mm;text-align:center}
.kosong{color:var(--red);font-weight:700}
ol.dh{margin:0;padding-left:5mm}ol.dh li{margin:0 0 .6mm}
.note{font-size:8pt;color:var(--muted);margin-top:1mm}
.phead{display:flex;justify-content:space-between;gap:6mm;background:var(--brand-d);color:#fff;padding:1.6mm 3mm;font-size:9pt;border-bottom:1mm solid var(--amber)}
.phead strong{color:var(--amber)}
.tujuan{margin:1.5mm 0 2mm;font-size:8pt}
.gridwrap{position:relative;width:277mm}
.grid{display:grid;width:277mm}
.gh{border:.5pt solid var(--line);background:var(--soft);color:var(--brand-d);font-weight:700;font-size:7.4pt;padding:1mm 1.2mm;display:flex;align-items:center;justify-content:center;text-align:center;overflow:hidden}
.gc{border:.5pt solid var(--line);margin:0 -.5pt -.5pt 0;overflow:hidden;font-size:7.2pt;line-height:1.22;padding:.9mm 1.2mm;min-width:0}
.gc.c{text-align:center}.gc.lane{border-top:none;border-bottom:none;border-left:.3pt dashed #c2ccd1;border-right:.3pt dashed #c2ccd1}
.gc.t>div{overflow:hidden;max-height:100%}
.svgwrap{position:absolute;line-height:0}
svg.flow{display:block;overflow:visible}
svg .sym{fill:#fff;stroke:#17232d;stroke-width:.35}
svg .ed{fill:none;stroke:#17232d;stroke-width:.4}
svg text{font-family:Lato,Roboto,'DejaVu Sans',Arial,sans-serif;fill:#17232d}svg text.lb{fill:#9b1c1c;paint-order:stroke;stroke:#fff;stroke-width:.5}
.legend{font-size:7pt;color:var(--muted);margin:1.5mm 0 0}
.sign{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10mm;margin-top:4mm;width:100%}
.sign .box{min-width:0;border:.6pt solid var(--line);padding:4mm;min-height:92mm}
.sign .ttd{height:34mm;border:.5pt dashed var(--line);margin:3mm 0;display:flex;align-items:center;justify-content:center;color:var(--red);font-weight:700}
"""


def build():
    profil = L.load_profile()
    ver = L.app_version(profil)
    org, dok = profil["organisasi"], profil["dokumen"]
    cfg = L.parse_config()
    dok = L.doc_view(profil, "sop")
    st_label, is_draft = L.status_label(profil, "sop")
    K = L.kosong(not is_draft)
    procs = procedures()
    penetap = next(p for p in profil["pejabat"] if p["peran"] == "penetap")
    pemeriksa = next(p for p in profil["pejabat"] if p["peran"] == "pemeriksa")
    logo = L.png_b64(os.path.join(L.ROOT, org["logo"]))

    nomor_val = K if L.is_blank(dok.get("urut")) or L.is_blank(dok.get("tanggal_efektif")) else None
    pola = dok["pola_nomor"].replace("{kode_instansi}", org["kode_instansi"]).replace("{kode_unit}", org["kode_unit"]) \
        .replace("{urut:3}", "{urut}").replace("{bulan_romawi}", "{bulan romawi}")
    catatan_nomor = ("Nomor diberikan oleh petugas tata naskah." if not is_draft
                     else "Nomor diberikan oleh pejabat atau petugas tata naskah setelah SOP disahkan.")
    # dokumen resmi: tempat kosong hanya titik-titik, tanpa keterangan
    nomor_html = ('<span class="kosong">%s</span><div class="note">Pola nomor: %s. %s</div>' % (esc(nomor_val or ""), esc(pola), catatan_nomor)
                  if is_draft else '<span class="kosong">%s</span>' % esc(nomor_val or ""))
    efektif = '<span class="kosong">%s</span>' % esc(K if L.is_blank(dok.get("tanggal_efektif")) else L.tgl_id(dok["tanggal_efektif"]))
    tgl_tetap = K if L.is_blank(dok.get("tanggal_penetapan")) else L.tgl_id(dok["tanggal_penetapan"])

    def pj(p):
        nm = "%s<br>%s<br>%s" % (esc(p["nama"]), esc(p["pangkat"]), esc(p["identitas"])) if p.get("tampilkan_nama") else ""
        return nm

    dasar = "".join("<li>%s</li>" % esc(x["uraian"]) for x in profil["dasar_hukum"])
    belum = sum(1 for x in profil["dasar_hukum"] if not x.get("diverifikasi_pada"))

    # baris alamat kop: alamat resmi bila sudah ditetapkan di profil, selain itu unit kerja
    baris_kop = org["unit_kerja"] if L.is_blank(org.get("alamat")) else org["alamat"]

    def kop(small=False):
        return ('<div class="kop"><img src="data:image/png;base64,%s" alt="Logo organisasi" width="104" height="104">'
                '<div class="tx"><div class="a">%s</div><div class="b">%s</div><div class="c">%s, %s</div></div>'
                '%s</div>' % (logo, esc(org["nama_induk"]), esc(org["nama"]), esc(baris_kop), esc(org["situs"]), '<div class="badge">DRAFT</div>' if is_draft else ""))

    judul_lengkap = "Standar Operasional Prosedur (SOP) %s" % JUDUL_SOP
    ident_rows = [
        ("1", "Logo dan nama organisasi", "%s<br>%s (unit kerja %s)" % (esc(org["nama_induk"]), esc(org["nama"]), esc(org["unit_kerja"]))),
        ("2", "Nomor SOP", nomor_html),
        ("3", "Tanggal pembuatan", esc(L.tgl_id(dok["tanggal_pembuatan"]))),
        ("4", "Tanggal revisi", "%s <span class=\"note\">(jadwal tinjau ulang, siklus %d bulan)</span>" % (esc(L.tgl_id(dok["tanggal_revisi"])), dok["siklus_tinjau_bulan"])),
        ("5", "Tanggal efektif", efektif),
        ("6", "Disahkan oleh", "<strong>%s</strong><br>Nama: %s<br>%s<br>Tanda tangan dan stempel: <span class=\"kosong\">%s</span>%s" % (
            esc(penetap["jabatan"]), esc(penetap["nama"]), esc(penetap["identitas"]), esc(K), " (lihat Lembar Pengesahan)" if is_draft else "")),
        ("7", "Nama SOP", esc(judul_lengkap) + "<br>Versi aplikasi yang diatur: %s. Versi dokumen: %s. Status: <strong>%s</strong>." % (esc(ver), esc(dok["versi"]), esc(st_label))),
        ("8", "Dasar hukum", "Lihat daftar pada halaman berikutnya (%d butir)." % len(profil["dasar_hukum"])),
        ("9", "Keterkaitan", "Panduan Pengguna AW Shortlink v%s (berkas <code>panduan-sistem-lengkap-v%s.pdf</code>); Runbook Operasi dan Model Ancaman dan Privasi aplikasi; "
                             "ADR-0010 (pengecualian pemisahan tugas bagi admin); ADR-0006 (kontrol ganda pemberian peran sensitif); prosedur P-01 sampai P-05 dalam dokumen ini saling terkait. SOP lain organisasi: <span class=\"kosong\">%s</span>%s" % (esc(ver), esc(ver), esc(K), " (belum ditetapkan)." if is_draft else "")),
        ("10", "Peringatan", "Bila SOP tidak dilaksanakan, tautan resmi dapat disalahgunakan (pengalihan ke situs berbahaya atau penipuan), data pribadi dapat terbuka, "
                             "kepercayaan publik menurun, dan temuan audit muncul. Pelanggaran ditindaklanjuti sesuai ketentuan internal organisasi yang berlaku."),
        ("11", "Kualifikasi pelaksana", "Pegawai atau tenaga yang ditugaskan di unit organisasi; memiliki akun kerja pribadi; mampu memakai komputer dan peramban; "
                                        "telah membaca Panduan Pengguna; penyetuju adalah pejabat yang ditunjuk dan bukan pengaju usulan; akun penyetuju risiko tinggi memakai MFA."),
        ("12", "Peralatan dan perlengkapan", "Komputer atau laptop, peramban mutakhir, sambungan internet, surel kerja, ponsel dengan aplikasi autentikator (bila MFA), "
                                             "alamat portal %s, printer (untuk cetak kode QR)." % esc(profil["produk"]["url_produksi"])),
        ("13", "Pencatatan dan pendataan", "Log audit berantai SHA-256 (setiap perubahan); tabel persetujuan; tabel laporan penyalahgunaan; permintaan peran beserta keputusannya; statistik klik harian disimpan %d bulan; "
                                           "catatan per kunjungan (bila telemetri dinyalakan) dihapus setelah %d hari; permohonan akun diarsipkan admin; catatan pemantauan berkala." % (cfg["retensi_harian_bulan"], cfg["retensi_log_hari"])),
    ]
    ident = "".join('<tr><th scope="row">%s. %s</th><td>%s</td></tr>' % (a, esc(b), c) for a, b, c in ident_rows)
    page1 = ('<section class="page">%s<h1>%s</h1><table class="id"><tbody>%s</tbody></table></section>' % (kop(), esc(judul_lengkap), ident))

    # catatan pemeriksaan dasar hukum adalah catatan kerja draf; dokumen resmi tidak memuatnya (tetap di Lembar Isian)
    catatan_dh = ""
    if is_draft:
        tgl_periksa = L.tgl_id(max([x["diverifikasi_pada"] for x in profil["dasar_hukum"] if x.get("diverifikasi_pada")] or [None]))
        catatan_dh = ('<p class="note">%d dari %d butir dasar hukum telah diperiksa ke sumber resmi (tanggal pemeriksaan terakhir %s); %d butir belum terbukti. '
                      'Butir 3, 9, dan 11 diubah atas keputusan pemilik; menunggu konfirmasi bagian hukum sebelum pengesahan (lihat Lembar Isian Pengesahan).</p>'
                      % (len(profil["dasar_hukum"]) - belum, len(profil["dasar_hukum"]), esc(tgl_periksa), belum))
    page2 = ('<section class="page">%s<h2>Dasar hukum</h2><ol class="dh">%s</ol>%s'
             '<h2 style="margin-top:4mm">Ruang lingkup prosedur</h2><table><thead><tr><th>Kode</th><th>Prosedur</th><th>Pelaksana</th></tr></thead><tbody>%s</tbody></table></section>'
             % (kop(), dasar, catatan_dh,
                "".join("<tr><td>%s</td><td>%s</td><td>%s</td></tr>" % (esc(p["kode"]), esc(p["judul"]), esc("; ".join(p["lanes"]))) for p in procs)))

    pages = "".join(procedure_page(p, i, "p%d" % i) for i, p in enumerate(procs))

    sign = ('<section class="page">%s<h1>Lembar pengesahan</h1><p style="text-align:center">%s<br>Nomor SOP: <span class="kosong">%s</span> &nbsp; Tanggal efektif: <span class="kosong">%s</span></p>'
            '<div class="sign"><div class="box"><strong>Ditetapkan di %s, tanggal <span class="kosong">%s</span></strong><br>%s<div class="ttd">%s</div><strong>%s</strong><br>%s<br>%s</div>'
            '<div class="box"><strong>Diperiksa oleh</strong><br>%s<div class="ttd">%s</div><strong>%s</strong><br>%s<br>%s</div></div>'
            '%s</section>'
            % (kop(), esc(judul_lengkap), esc(nomor_val or ""), esc(K if L.is_blank(dok.get("tanggal_efektif")) else L.tgl_id(dok["tanggal_efektif"])),
               esc(dok["tempat_penetapan"]), esc(tgl_tetap), esc(penetap["jabatan"]), esc(K + " tanda tangan dan stempel" if is_draft else K), esc(penetap["nama"]), esc(penetap["pangkat"]), esc(penetap["identitas"]),
               esc(pemeriksa["jabatan"]), esc(K), esc(pemeriksa["nama"]), esc(pemeriksa["pangkat"]), esc(pemeriksa["identitas"]),
               ('<p class="note">%s</p>' % ("Lembar ini dicetak sebagai draf. Tanda tangan, stempel, nomor SOP, dan tanggal efektif diisi oleh pejabat berwenang setelah SOP disahkan. "
                "Pembuat dokumen (termasuk alat bantu otomatis) tidak menandatangani dan tidak menetapkan nomor atau tanggal.")) if is_draft else ""))

    foot = "%s | SOP %s | aplikasi v%s | dokumen v%s" % (org["nama"], JUDUL_SOP, ver, dok["versi"])
    css = CSS.replace("__FOOT__", foot.replace('"', "'")).replace("}}", "} }")
    if is_draft:
        css = css.replace("__HAL__", "DRAFT: belum disahkan. Halaman ").replace("__HALFONT__", "bold").replace("__HALCOLOR__", "#9b1c1c")
    else:
        css = css.replace("__HAL__", "Halaman ").replace("__HALFONT__", "normal").replace("__HALCOLOR__", "#52616d")
        css += ".kosong{color:var(--ink);font-weight:inherit}.sign .ttd{color:var(--ink);font-weight:400}"
    doc = ('<!DOCTYPE html>\n<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
           '<title>SOP %s v%s</title><style>%s</style></head><body>%s%s%s%s%s</body></html>'
           % (esc(JUDUL_SOP), ver, css, '<div class="wm" aria-hidden="true">DRAFT</div>' if is_draft else "", page1, page2, pages, sign))

    out_pdf = os.path.join(L.DOCS, "%s-v%s.pdf" % (BASENAME, ver))
    out_html = os.path.join(L.DOCS, "%s-v%s.html" % (BASENAME, ver))
    L.html_to_pdf(doc, out_pdf)
    L.write(out_html, doc)

    # ------------------------------------------------------------------------------ Markdown kanonik
    md = ["# %s" % judul_lengkap, "",
          "> **Status: %s.** Versi aplikasi %s. Versi dokumen %s. Sumber kanonik; PDF dan HTML dibangun oleh `scripts/generate-sop.py`." % (st_label, ver, dok["versi"]), "",
          "## Identitas SOP (13 unsur kerangka SOP)", "", "| Unsur | Isi |", "| --- | --- |"]
    def plain(t):
        return re.sub(r"<[^>]+>", " ", t.replace("<br>", "; ")).replace("|", "/").replace("  ", " ").strip()
    for a, b, c in ident_rows:
        md.append("| %s. %s | %s |" % (a, b, plain(c)))
    md += ["", "## Dasar hukum", ""] + ["%d. %s" % (i + 1, x["uraian"]) for i, x in enumerate(profil["dasar_hukum"])]
    md += (["", "_%d dari %d butir belum diverifikasi ke sumber resmi._" % (belum, len(profil["dasar_hukum"]))] if is_draft else []) + [""]
    for p in procs:
        md += ["## %s. %s" % (p["kode"], p["judul"]), "", "**Tujuan.** %s" % p["tujuan"], "", "**Pencatatan dan pendataan.** %s" % p["pencatatan"], "",
               "**Pelaksana:** " + "; ".join(p["lanes"]), "", "```mermaid", "flowchart TD"]
        for s in p["steps"]:
            lab = "%d. %s (%s)" % (s["no"], s["label"], p["lanes"][s["lane"]])
            node = {"start": "([%s])", "end": "([%s])", "decision": "{%s}"}.get(s["type"], "[%s]") % lab.replace('"', "'")
            md.append("    N%d%s" % (s["no"], node))
        for s in p["steps"]:
            if s["type"] == "end":
                continue
            for t, lab in (s["next"] or [(s["no"] + 1, "")]):
                md.append("    N%d -->%s N%d" % (s["no"], ("|%s|" % lab) if lab else "", t))
        md += ["```", "", "| No | Kegiatan | Pelaksana | Kelengkapan | Waktu | Output | Keterangan |", "| --- | --- | --- | --- | --- | --- | --- |"]
        for s in p["steps"]:
            md.append("| %d | %s | %s | %s | %s | %s | %s |" % (s["no"], s["kegiatan"], p["lanes"][s["lane"]], s["kelengkapan"], s["waktu"], s["output"], s["ket"]))
        md.append("")
    md += ["## Lembar pengesahan", "",
           "| Peran | Jabatan | Nama | Identitas | Tanda tangan dan stempel |", "| --- | --- | --- | --- | --- |",
           "| Penetap | %s | %s | %s | %s |" % (penetap["jabatan"], penetap["nama"], penetap["identitas"], K),
           "| Pemeriksa | %s | %s | %s | %s |" % (pemeriksa["jabatan"], pemeriksa["nama"], pemeriksa["identitas"], K),
           "", "Ditetapkan di %s, tanggal %s. Nomor SOP: %s. Tanggal efektif: %s." % (
               dok["tempat_penetapan"], tgl_tetap, nomor_val or K, K if L.is_blank(dok.get("tanggal_efektif")) else L.tgl_id(dok["tanggal_efektif"])), ""]
    L.write(os.path.join(L.DOCS, BASENAME + ".md"), "\n".join(md))
    print("SOP: %s (%d halaman), %s, %s.md" % (out_pdf, L.pdf_pages(out_pdf), out_html, BASENAME))


if __name__ == "__main__":
    build()
