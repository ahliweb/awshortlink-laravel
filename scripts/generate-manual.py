#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Generator Panduan Pengguna AW Shortlink ("Portal Tautan Resmi") untuk organisasi pemilik deployment (contoh: AhliWeb).

SATU PERINTAH (dari akar repo, idempoten, aman diulang):

    python3 scripts/generate-manual.py          # panduan saja
    bash scripts/generate-dokumen-formal.sh     # panduan dan SOP sekaligus

Masukan  : docs/dokumen-formal.profil.json, VERSION, docs/screenshots/manifest.json + PNG,
           config/permissions.php, config/shortlink.php, app/Database/Migrator.php (angka dan aturan dihitung).
Keluaran : docs/panduan-sistem-lengkap.md              (sumber kanonik, tanpa versi, mudah di-diff)
           docs/panduan-sistem-lengkap-vX.Y.Z.html     (HTML mandiri, gambar tertanam)
           docs/panduan-sistem-lengkap-vX.Y.Z.pdf      (A4 potret, dicetak Chrome)
Lingkungan: PROFIL_DOKUMEN (jalur profil lain), CHROME_BIN (Chrome/Chromium). Perlu poppler-utils (pdfinfo, pdftotext).

Isi bab ada di scripts/panduan_konten.py; pustaka bersama di scripts/dokumen_formal_lib.py.
Aplikasi tidak pernah ditulis di sini: nama organisasi, pejabat, status, dan versi berasal dari profil dan VERSION.
"""

import glob
import html
import os
import re
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import dokumen_formal_lib as L  # noqa: E402
from panduan_konten import build_content  # noqa: E402

JUDUL_PRODUK = "Portal Tautan Resmi"
BASENAME = "panduan-sistem-lengkap"


_IK = {
    "sebelum": '<path d="M9 4h6v3H9z"/><path d="M7 5.5H5v15h14v-15h-2"/><path d="M9 14l2 2 4-4.5"/>',
    "hasil": '<circle cx="12" cy="12" r="9"/><path d="M8 12.3l3 3 5-6"/>',
    "perhatikan": '<path d="M12 3.5l10 17.5H2z"/><path d="M12 10v5"/><path d="M12 18v.4"/>',
    "penting": '<path d="M12 3.5l10 17.5H2z"/><path d="M12 10v5"/><path d="M12 18v.4"/>',
    "gagal": '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
    "info": '<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5"/><path d="M12 7.8v.4"/>',
    "tips": '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 00-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0012 3z"/>',
}


def ikon(kind, size=""):
    return ('<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" '
            'stroke-linejoin="round" aria-hidden="true" focusable="false">%s</svg>' % _IK.get(kind, _IK["info"]))


class Doc:
    def __init__(self, shots):
        self.nodes = []
        self.shots = shots
        self.fig_no = 0
        self.ch_no = 0
        self.toc = []  # (level, nomor, judul, id)

    # ------------------------------------------------------------------ struktur
    def h1(self, text):
        self.ch_no += 1
        hid = "bab-%d" % self.ch_no
        self.toc.append((1, "%d." % self.ch_no, text, hid))
        self.nodes.append(("h1", "%d. %s" % (self.ch_no, text), hid))

    def h2(self, text, toc=True):
        hid = L.slugify(text) + "-%d" % len(self.nodes)
        if toc:
            self.toc.append((2, "", text, hid))
        self.nodes.append(("h2", text, hid))

    def p(self, text):
        self.nodes.append(("p", text))

    def ul(self, items):
        self.nodes.append(("ul", items))

    def ol(self, items, start=1):
        self.nodes.append(("ol", items, start))

    def table(self, headers, rows, cls=""):
        self.nodes.append(("table", headers, rows, cls))

    def box(self, kind, title, items):
        self.nodes.append(("box", kind, title, items))

    def qa(self, q, a):
        self.nodes.append(("qa", q, a))

    def fig(self, sid, caption, marks, crop="auto", alt=None):
        self.fig_no += 1
        self.nodes.append(("fig", sid, caption, marks, crop, self.fig_no, alt))

    # ------------------------------------------------------------------ satu tugas lengkap
    def task(self, tujuan, siapa, sebelum, blocks, hasil, perhatikan, gagal, extra_figs=None):
        self.nodes.append(("meta", [("Tujuan", tujuan), ("Siapa", siapa)]))
        if sebelum:
            self.box("sebelum", "Sebelum mulai", sebelum)
        self.h2("Langkah-langkah", toc=False)
        n = 0
        refs = {}
        for blk in blocks:
            if blk[0] == "steps":
                items = []
                start = n + 1
                for s in blk[1]:
                    n += 1
                    items.append(s["text"])
                    if s["ref"]:
                        refs[s["ref"]] = n
                self.nodes.append(("steps", items, start))
            else:
                _, sid, cap, marks, crop = blk
                resolved = []
                for ref, label in marks:
                    num = ref if isinstance(ref, int) else refs.get(ref)
                    if num is None:
                        L.die("referensi langkah '%s' tidak dikenal pada %s" % (ref, sid))
                    resolved.append((num, label))
                self.fig(sid, cap, resolved, crop)
        self.box("hasil", "Hasil yang terlihat", [hasil])
        self.box("perhatikan", "Perhatikan", perhatikan)
        self.box("gagal", "Jika gagal", gagal)
        for sid, cap, marks, crop in (extra_figs or []):
            self.fig(sid, cap, marks, crop)

    # ------------------------------------------------------------------ Markdown
    def to_md(self, head_md, toc_md):
        out = [head_md, toc_md]
        for nd in self.nodes:
            k = nd[0]
            if k == "h1":
                out.append("\n## %s\n" % nd[1])
            elif k == "h2":
                out.append("\n### %s\n" % nd[1])
            elif k == "p":
                out.append(nd[1] + "\n")
            elif k == "ul":
                out.append("\n".join("- " + i for i in nd[1]) + "\n")
            elif k == "ol":
                out.append("\n".join("%d. %s" % (nd[2] + i, t) for i, t in enumerate(nd[1])) + "\n")
            elif k == "steps":
                out.append("\n".join("%d. %s" % (nd[2] + i, t) for i, t in enumerate(nd[1])) + "\n")
            elif k == "meta":
                out.append("\n".join("**%s:** %s  " % (a, b) for a, b in nd[1]) + "\n")
            elif k == "table":
                hdr = "| " + " | ".join(nd[1]) + " |\n| " + " | ".join("---" for _ in nd[1]) + " |\n"
                out.append(hdr + "\n".join("| " + " | ".join(str(c).replace("|", "\\|") for c in r) + " |" for r in nd[2]) + "\n")
            elif k == "box":
                lines = "\n".join("> - " + i for i in nd[3]) if len(nd[3]) > 1 else "> " + nd[3][0]
                out.append("> **%s**\n%s\n" % (nd[2], lines))
            elif k == "qa":
                out.append("**%s**  \n%s\n" % (nd[1], nd[2]))
            elif k == "fig":
                _, sid, cap, marks, crop, no, alt = nd
                shot = self.shots.get(sid)
                legend = "; ".join("%d = %s" % (m[0], m[1]) for m in marks)
                out.append("![%s](screenshots/%s)\n\n*Gambar %d. %s%s*\n" % (
                    alt or shot["deskripsi"].split(".")[0], shot["berkas"], no, cap,
                    (" Penanda: " + legend + ".") if legend else ""))
        return "\n".join(out)

    # ------------------------------------------------------------------ HTML
    def to_html(self):
        out = []
        for nd in self.nodes:
            k = nd[0]
            if k == "h1":
                mh = re.match(r"^(\d+\.)\s+(.*)$", nd[1])
                if mh:
                    out.append('<h1 id="%s"><span class="hn">%s</span><span>%s</span></h1>' % (nd[2], mh.group(1), L.inline_html(mh.group(2))))
                else:
                    out.append('<h1 id="%s">%s</h1>' % (nd[2], L.inline_html(nd[1])))
            elif k == "h2":
                out.append('<h2 id="%s">%s</h2>' % (nd[2], L.inline_html(nd[1])))
            elif k == "p":
                out.append("<p>%s</p>" % L.inline_html(nd[1]))
            elif k == "ul":
                out.append("<ul>%s</ul>" % "".join("<li>%s</li>" % L.inline_html(i) for i in nd[1]))
            elif k == "ol":
                out.append('<ol start="%d">%s</ol>' % (nd[2], "".join("<li>%s</li>" % L.inline_html(i) for i in nd[1])))
            elif k == "steps":
                out.append('<ol class="steps" start="%d" style="counter-reset:step %d">%s</ol>' % (
                    nd[2], nd[2] - 1, "".join("<li>%s</li>" % L.inline_html(i) for i in nd[1])))
            elif k == "meta":
                out.append('<dl class="meta">%s</dl>' % "".join(
                    "<dt>%s</dt><dd>%s</dd>" % (a, L.inline_html(b)) for a, b in nd[1]))
            elif k == "table":
                cls = nd[3]
                th = "".join('<th scope="col">%s</th>' % L.inline_html(h) for h in nd[1])
                tb = "".join("<tr>%s</tr>" % "".join("<td>%s</td>" % L.inline_html(str(c)) for c in r) for r in nd[2])
                out.append('<table class="%s"><thead><tr>%s</tr></thead><tbody>%s</tbody></table>' % (cls, th, tb))
            elif k == "box":
                _, kind, title, items = nd
                body = ("<ul>%s</ul>" % "".join("<li>%s</li>" % L.inline_html(i) for i in items)) if len(items) > 1 \
                    else "<p>%s</p>" % L.inline_html(items[0])
                out.append('<aside class="box %s"><p class="bt">%s%s</p>%s</aside>' % (kind, ikon(kind), html.escape(title), body))
            elif k == "qa":
                out.append('<div class="qa"><p class="q">%s</p><p>%s</p></div>' % (L.inline_html(nd[1]), L.inline_html(nd[2])))
            elif k == "fig":
                _, sid, cap, marks, crop, no, alt = nd
                shot = self.shots.get(sid)
                out.append(L.figure_html(self.shots, sid, cap, marks, crop, no,
                                         alt or "Tangkapan layar: " + shot["deskripsi"]))
        return "\n".join(out)


# ------------------------------------------------------------------------------------------------------ CSS
CSS = """
:root{--brand:#0f766e;--brand-d:#064e4b;--ink:#0f172a;--muted:#475569;--line:#cbd5e1;--soft:#ecf7f6;--red:#b4231f;
--amber:#fbbf24;--amber-d:#b45309;--amber-soft:#fffbeb;--ok:#14602f;--warn:#7c4a03;--bad:#9b1c1c}
*{box-sizing:border-box}
@page{size:A4;margin:20mm 16mm 20mm 16mm;
 @top-left{content:"__TITEL__";font:8pt Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:#52616d}
 @top-right{content:"DRAF: belum disahkan";font:bold 8pt Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:#9b1c1c}
 @bottom-left{content:"__INSTANSI__";font:8pt Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:#52616d}
 @bottom-right{content:"Halaman " counter(page) " dari " counter(pages);font:8pt Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:#52616d}}
@page :first{margin:0;@top-left{content:none}@top-right{content:none}@bottom-left{content:none}@bottom-right{content:none}}
html{font-family:Lato,Roboto,'DejaVu Sans',Arial,sans-serif;color:var(--ink);font-size:10.5pt;line-height:1.55}
body{margin:0;background:#fff}
@media screen{body{background:#e9eef1}main,.cover,.front{max-width:210mm;margin:0 auto;background:#fff}
 main,.front{padding:12mm 16mm}.cover{margin-bottom:8mm}}
.cover{height:297mm;padding:0;position:relative;page-break-after:always;display:flex;flex-direction:column;overflow:hidden}
.cover .band{background:var(--brand);color:#fff;padding:18mm 18mm 14mm}
.cover .band img{width:30mm;height:auto;display:block;background:#fff;padding:2mm;border-radius:2mm}
.cover .org1{margin:7mm 0 0;font-size:12pt;letter-spacing:.08em;text-transform:uppercase;font-weight:500}
.cover .org2{margin:1mm 0 0;font-size:15pt;letter-spacing:.04em;text-transform:uppercase;font-weight:700}
.cover .mid{padding:26mm 18mm 0;flex:1}
.cover .kicker{color:var(--brand);font-weight:700;letter-spacing:.1em;text-transform:uppercase;font-size:10pt}
.cover .title{font-size:30pt;line-height:1.15;margin:4mm 0 3mm;color:var(--brand-d);font-weight:800}
.cover .sub{font-size:13pt;color:var(--muted);max-width:140mm;margin:0}
.cover .badges{display:flex;flex-wrap:wrap;gap:3mm;margin-top:14mm}
.badge{display:inline-block;border:1.2pt solid var(--brand);color:var(--brand-d);border-radius:2mm;padding:2mm 4mm;font-weight:700;font-size:10.5pt}
.badge.draft{border-color:var(--bad);color:var(--bad);background:#fdf0f0}
.cover dl{display:grid;grid-template-columns:42mm 1fr;gap:2mm 4mm;margin:12mm 0 0;font-size:10.5pt}
.cover dt{color:var(--muted)}.cover dd{margin:0;font-weight:600}
.cover .foot{padding:0 18mm 14mm;color:var(--muted);font-size:9pt}
.front h1{page-break-before:avoid}
h1{font-size:19pt;color:var(--brand-d);border-bottom:2.2pt solid var(--brand);padding-bottom:2mm;margin:0 0 5mm;page-break-before:always;break-after:avoid}
main>h1:first-child{page-break-before:always}
h2{font-size:13pt;color:var(--brand);margin:7mm 0 2.5mm;break-after:avoid}
p{margin:0 0 3mm;orphans:3;widows:3}
ul,ol{margin:0 0 3.5mm;padding-left:6mm}li{margin:0 0 1.4mm}
code{font-family:'DejaVu Sans Mono',Menlo,monospace;font-size:.88em;background:#eef2f4;padding:.2mm 1.2mm;border-radius:1mm;word-break:break-all}
strong{font-weight:700}
td code,dd code{word-break:normal;overflow-wrap:anywhere}
table{width:100%;border-collapse:collapse;margin:0 0 4.5mm;font-size:9.4pt;break-inside:auto}
th,td{border:.6pt solid var(--line);padding:1.8mm 2.2mm;text-align:left;vertical-align:top}
th{background:var(--brand);color:#fff;font-weight:700}
tr{break-inside:avoid}tbody tr:nth-child(even) td{background:#f6f9fa}
table.matrix{font-size:8pt}table.matrix th,table.matrix td{padding:1.3mm 1.4mm;text-align:center}
table.matrix td:first-child,table.matrix th:first-child{text-align:left;width:30mm}
table.compact{font-size:8pt}table.compact td,table.compact th{padding:1mm 1.6mm}
dl.meta{display:grid;grid-template-columns:24mm 1fr;gap:1.5mm 3mm;margin:0 0 4mm;padding:3mm 4mm;background:var(--soft);border-left:1.6mm solid var(--brand);break-inside:avoid}
dl.meta dt{font-weight:700;color:var(--brand-d)}dl.meta dd{margin:0}
ol.steps{list-style:none;padding-left:0;margin:0 0 4mm}
ol.steps>li{counter-increment:step;position:relative;padding-left:10mm;margin:0 0 3mm;min-height:7mm;break-inside:avoid}
ol.steps>li::before{content:counter(step)}
ol.steps>li::before{position:absolute;left:0;top:0;width:7mm;height:7mm;border-radius:50%;background:var(--red);color:#fff;font-weight:700;
 font-size:10pt;display:flex;align-items:center;justify-content:center}
.box{margin:0 0 4mm;padding:2.6mm 4mm;border:.8pt solid var(--line);border-left-width:2mm;border-radius:1.5mm;break-inside:avoid;background:#fff}
.box .bt{font-weight:700;margin:0 0 1.2mm}.box p:last-child,.box ul{margin-bottom:0}
.box.hasil{border-color:var(--ok);background:#f1f9f3}.box.hasil .bt{color:var(--ok)}
.box.perhatikan{border-color:var(--warn);background:#fff8e8}.box.perhatikan .bt{color:var(--warn)}
.box.gagal{border-color:var(--bad);background:#fdf3f3}.box.gagal .bt{color:var(--bad)}
.box.sebelum,.box.info,.box.tips{border-color:var(--brand);background:var(--soft)}.box.sebelum .bt,.box.tips .bt{color:var(--brand-d)}
.box.penting{border-color:var(--bad);background:#fdf3f3}.box.penting .bt{color:var(--bad)}
figure.fig{margin:0 0 5mm;break-inside:avoid;text-align:center}
.shot{position:relative;width:100%;max-width:152mm;margin:0 auto;border:.8pt solid #9fb0b8;line-height:0;background:#fff}
.shot img{width:100%;height:100%;display:block}
.hl{position:absolute;border:.55mm solid var(--red);border-radius:.8mm;background:rgba(180,35,31,.07);box-shadow:0 0 0 .3mm #fff}
.mk{position:absolute;transform:translate(-50%,-50%);width:5.4mm;height:5.4mm;border-radius:50%;background:var(--red);color:#fff;border:.4mm solid #fff;
 font:700 8.5pt/5.4mm Lato,Roboto,'DejaVu Sans',Arial,sans-serif;text-align:center;line-height:4.6mm;counter-increment:none}
.mk{content:none}
figcaption{font-size:8.8pt;color:var(--muted);text-align:left;margin-top:1.8mm;line-height:1.45}
ul.legend{list-style:none;display:flex;flex-wrap:wrap;gap:0 4mm;padding:0;margin:1mm 0 0}
ul.legend li{margin:0}
.mkl{display:inline-block;min-width:4.4mm;height:4.4mm;border-radius:50%;background:var(--red);color:#fff;text-align:center;font-weight:700;font-size:7.6pt;line-height:4.4mm}
.qa{break-inside:avoid;margin:0 0 3.5mm}.qa .q{font-weight:700;color:var(--brand-d);margin-bottom:.8mm}
.toc{margin:0 0 6mm}.toc a{color:inherit;text-decoration:none}
.toc .t1{display:flex;gap:2mm;font-weight:700;margin-top:2mm;color:var(--brand-d)}
.toc .t2{display:flex;gap:2mm;padding-left:8mm;font-size:9.3pt}
.toc .tt{flex:0 1 auto}.toc .lead{flex:1 1 auto;border-bottom:.6pt dotted #8a99a2;margin-bottom:1.2mm;min-width:6mm}
.toc .pg{flex:0 0 auto;font-variant-numeric:tabular-nums}
.front h2.t{margin-top:0}
.print-note{font-size:9pt;color:var(--muted)}

/* ---- desain v2: palet teal gelap + amber (selaras video), penanda amber, ikon kotak ---- */
*{-webkit-print-color-adjust:exact;print-color-adjust:exact}
.cover{background:#fff}
.cover .band{background:linear-gradient(135deg,#043b39 0%,#0f766e 100%);padding:20mm 18mm 20mm;position:relative;overflow:hidden}
.cover .band::before{content:"";position:absolute;right:-22mm;top:-22mm;width:90mm;height:90mm;border-radius:50%;background:rgba(251,191,36,.14)}
.cover .band::after{content:"";position:absolute;left:0;right:0;bottom:0;height:3.2mm;background:var(--amber)}
.cover .band>*{position:relative}
.cover .kicker{color:var(--amber-d);font-size:10.5pt;letter-spacing:.14em}
.cover .title{font-size:34pt;letter-spacing:-.01em;color:var(--brand-d)}
.cover .sub{font-size:13pt}
.cover .hl3{margin:11mm 0 0;padding:0;list-style:none;display:grid;grid-template-columns:1fr 1fr;gap:3mm 6mm;max-width:150mm}
.cover .hl3 li{display:flex;gap:2.5mm;align-items:flex-start;font-size:10.5pt;color:var(--ink);margin:0}
.cover .hl3 svg{flex:0 0 6mm;width:6mm;height:6mm;color:var(--brand);margin-top:.4mm}
.cover .badge{border-color:var(--brand);color:var(--brand-d)}
.cover .badge.draft{border-color:var(--bad);color:var(--bad);background:#fdf0f0}
h1{display:flex;align-items:center;gap:4mm;font-size:21pt;border-bottom:0;padding-bottom:3.5mm;margin-bottom:6mm;position:relative}
h1::after{content:"";position:absolute;left:0;right:0;bottom:0;height:.9mm;background:linear-gradient(90deg,var(--amber) 0 24mm,var(--line) 24mm 100%)}
.hn{display:inline-flex;align-items:center;justify-content:center;min-width:13mm;height:13mm;padding:0 2mm;border-radius:3mm;background:var(--brand-d);color:var(--amber);font-size:17pt;font-weight:800}
.front h1{display:block}.front h1::after{display:none}
h2{color:var(--brand-d);border-left:1.6mm solid var(--amber);padding-left:3mm;margin-top:8mm}
ol.steps>li::before{background:var(--amber);color:var(--ink);border:.45mm solid var(--brand-d);font-size:10pt}
.hl{border:.6mm solid var(--amber-d);background:rgba(251,191,36,.14);box-shadow:0 0 0 .35mm #fff}
.mk{background:var(--amber);color:var(--ink);border:.45mm solid var(--brand-d)}
.mkl{background:var(--amber);color:var(--ink);border:.35mm solid var(--brand-d)}
dl.meta{background:var(--soft);border-left-color:var(--amber);border-radius:0 2mm 2mm 0}
.box{border-radius:2mm;border-left-width:2mm}
.box .bt{display:flex;align-items:center;gap:2mm}
.box .bt svg{flex:0 0 5mm;width:5mm;height:5mm}
.box.perhatikan{border-color:var(--amber-d);background:var(--amber-soft)}
.box.perhatikan .bt{color:var(--warn)}
.box.sebelum,.box.info,.box.tips{border-color:var(--brand);background:var(--soft)}
.shot{border:.8pt solid #94a3b8;border-radius:1.5mm;box-shadow:0 .6mm 2mm rgba(15,23,42,.18);overflow:hidden}
figcaption{color:var(--muted)}
th{background:var(--brand-d)}
.toc .t1{color:var(--brand-d)}
.toc .t1 .tt{font-weight:800}
.toc .t2{color:var(--ink)}
@media print{.no-print{display:none}}
"""


def build():
    profil = L.load_profile()
    ver = L.app_version(profil)
    org = profil["organisasi"]
    dok = L.doc_view(profil, "panduan")
    sop_dok = L.doc_view(profil, "sop")
    prod = profil["produk"]
    shots = L.Shots()
    roles, n_perms = L.parse_roles()
    cfg = L.parse_config()
    auth = L.parse_auth_limits()
    units = L.parse_units()
    st_label, is_draft = L.status_label(profil)

    app_name = prod["nama"].split(" (")[0]
    base_url = prod["url_produksi"]
    if not base_url.endswith("/"):
        base_url += "/"
    judul = "Panduan Pengguna %s" % app_name

    arsip = sorted(os.path.basename(p) for p in glob.glob(os.path.join(L.DOCS, BASENAME + "-v*.pdf"))
                   if not p.endswith("-v%s.pdf" % ver))
    riwayat = [["1.0.0", L.tgl_id(dok["tanggal_pembuatan"]),
                "Penyusunan ulang menyeluruh: bahasa awam, langkah bernomor dengan penanda pada gambar, peran dan hak akses sesuai "
                "perilaku aplikasi, pemecahan masalah, dan glosarium. Diterbitkan ulang untuk aplikasi versi 1.5.6: Inspektur Akses kini "
                "pemeriksaan sungguhan, menu Pengguna, Peran, Unit, dan Log Audit dibatasi cakupan unit, staf dasar hanya mengelola akun "
                "sendiri, peran sensitif menunggu persetujuan pihak kedua, kunci API dibuat dari Pengaturan (kunci tampil sekali), dasbor "
                "dan Kesehatan menampilkan data nyata, serta status Log Audit hanya VALID setelah verifikasi. Berstatus draf."]]
    if dok["versi"] != "1.0.0":
        riwayat.append([dok["versi"], L.KOSONG,
                        "Diterbitkan untuk aplikasi versi %s. Tangkapan layar diambil ulang dan ditambah (Kunci API: buat, rahasia tampil sekali, daftar dengan kolom Pemilik, "
                        "cabut dengan alasan; antrean Permintaan Peran terisi; simulator tujuan; Kesehatan Sistem lengkap). Bab Peran, Kebijakan, dan Pengaturan ditulis ulang "
                        "sesuai layar itu, pernyataan bahwa kunci belum dapat dicabut dihapus, dan tampilan dirancang ulang (sampul, nomor bab, ikon kotak, potongan gambar "
                        "berfokus dengan penanda sesuai nomor langkah). Dasar hukum diperiksa ke peraturan.bpk.go.id dan sebagian diganti. Berstatus draf. "
                        "Tanggal revisi diisi pejabat saat pengesahan." % ver])

    ctx = {
        "roles": roles, "n_perms": n_perms, "shots": shots, "base_url": base_url, "app_name": app_name, "app_ver": ver,
        "cfg": cfg, "auth": auth, "units": units, "kontak": org["kontak"], "alamat": org["alamat"], "situs": org["situs"],
        "pengembang": "%s (%s)" % (profil["pengembang"]["atribusi"], profil["pengembang"]["url"]),
        "riwayat": riwayat, "arsip": arsip,
    }

    d = Doc(shots)
    build_content(d, ctx)

    logo = L.png_b64(os.path.join(L.ROOT, org["logo"]))
    sop_name = "sop-pengelolaan-tautan-v%s.pdf" % ver
    cover = """
<section class="cover" aria-label="Sampul">
 <div class="band"><img src="data:image/png;base64,%(logo)s" alt="Logo organisasi" width="113" height="113">
  <p class="org1">%(induk)s</p><p class="org2">%(nama)s</p></div>
 <div class="mid">
  <div class="kicker">%(jenis)s</div>
  <p class="title">%(judul)s</p>
  <p class="sub">Layanan tautan pendek resmi: cara membuat, menyetujui, membagikan, dan memantau tautan, langkah demi langkah.</p>
  <div class="badges"><span class="badge">Versi aplikasi %(ver)s</span><span class="badge">Versi dokumen %(dver)s</span>
   <span class="badge %(dcls)s">%(status)s</span></div>
  <ul class="hl3">%(hl3)s</ul>
  <dl><dt>Aplikasi</dt><dd>%(app)s, %(produk)s</dd><dt>Tanggal dokumen</dt><dd>%(tgl)s</dd>
   <dt>Pemilik dokumen</dt><dd>%(unit)s, %(nama)s</dd><dt>Alamat layanan</dt><dd>%(url)s</dd></dl>
 </div>
 <div class="foot">Dokumen berstatus draf: belum ditetapkan oleh pejabat berwenang dan belum memiliki nomor resmi.
  Dikembangkan oleh %(dev)s.</div>
</section>""" % {
        "logo": logo, "induk": html.escape(org["nama_induk"]), "nama": html.escape(org["nama"]), "jenis": "Panduan Pengguna",
        "judul": html.escape(JUDUL_PRODUK), "ver": ver, "dver": html.escape(dok["versi"]), "status": html.escape(st_label),
        "dcls": "draft" if is_draft else "", "app": html.escape(app_name), "produk": html.escape(JUDUL_PRODUK),
        "tgl": L.tgl_id(dok["tanggal_pembuatan"]), "unit": html.escape(org["unit_kerja"]), "url": html.escape(base_url),
        "dev": html.escape(profil["pengembang"]["atribusi"]),
        "hl3": "".join('<li>%s<span>%s</span></li>' % (ikon(k), html.escape(t)) for k, t in [
            ("hasil", "Membuat, menyetujui, dan membagikan tautan"), ("sebelum", "Peran, hak akses, dan permintaan peran sensitif"),
            ("info", "Kunci API: buat, rahasia tampil sekali, cabut"), ("perhatikan", "Kesehatan sistem, log audit, dan pemecahan masalah")]),
    }
    sheet_rows = [
        ["Judul", "%s (%s)" % (judul, JUDUL_PRODUK)],
        ["Aplikasi dan versi", "%s, versi %s" % (app_name, ver)],
        ["Versi dokumen", dok["versi"]],
        ["Status", st_label],
        ["Tanggal pembuatan", L.tgl_id(dok["tanggal_pembuatan"])],
        ["Rencana tinjau ulang", L.tgl_id(dok["tanggal_revisi"])],
        ["Pemilik dokumen", "%s, %s" % (org["unit_kerja"], org["nama"])],
        ["Dokumen pendamping", "Standar Operasional Prosedur (SOP) Pengelolaan Layanan Tautan Pendek Resmi, berkas `%s`%s" % (sop_name, (
            ", disahkan %s" % L.tgl_id(sop_dok.get("tanggal_penetapan"))) if sop_dok.get("status") == "disahkan" else "")],
        ["Pengesahan", "Belum disahkan. Penetap: %s. Pemeriksa: %s. Nomor dan tanggal berlaku ditetapkan pejabat berwenang, bukan oleh pembuat dokumen." % tuple(p["jabatan"] for p in sorted(profil["pejabat"], key=lambda p: p["peran"] != "penetap")[:2])],
    ]
    sheet_html = '<table><tbody>%s</tbody></table>' % "".join(
        '<tr><th scope="row" style="width:42mm">%s</th><td>%s</td></tr>' % (a, L.inline_html(b)) for a, b in sheet_rows)

    def toc_html(pages):
        rows = []
        for lvl, no, title, hid in d.toc:
            pg = pages.get(hid, "00")
            label = ("%s %s" % (no, title)).strip()
            rows.append('<a href="#%s" class="t%d"><span class="tt">%s</span><span class="lead"></span><span class="pg">%s</span></a>'
                        % (hid, lvl, html.escape(label), pg))
        return '<nav class="toc" aria-label="Daftar isi">%s</nav>' % "".join(rows)

    body = d.to_html()

    css = CSS.replace("__TITEL__", "%s v%s" % (judul, ver)).replace("__INSTANSI__", org["nama"]).replace("}}", "} }")

    def page(pages):
        return ('<!DOCTYPE html>\n<html lang="id"><head><meta charset="utf-8">'
                '<meta name="viewport" content="width=device-width, initial-scale=1">'
                '<meta name="description" content="%s versi %s, %s">'
                '<title>%s %s v%s</title><style>%s</style></head><body>%s'
                '<div class="front">'
                '<h1 style="border:0;padding:0;margin-bottom:4mm">Lembar status dokumen</h1>%s'
                '<h1 style="page-break-before:avoid;margin-top:8mm">Daftar isi</h1>%s</div>'
                '<main>%s</main></body></html>' % (
                    html.escape(judul), ver, html.escape(org["nama"]), html.escape(judul), html.escape(JUDUL_PRODUK), ver, css, cover,
                    sheet_html, toc_html(pages), body))

    # ------------------------------------------------------------------------------------ dua lintasan: nomor halaman
    out_pdf = os.path.join(L.DOCS, "%s-v%s.pdf" % (BASENAME, ver))
    out_html = os.path.join(L.DOCS, "%s-v%s.html" % (BASENAME, ver))
    L.html_to_pdf(page({}), out_pdf)
    npg = L.pdf_pages(out_pdf)
    texts = {i: re.sub(r"\s+", " ", L.pdf_page_text(out_pdf, i)) for i in range(1, npg + 1)}
    lines = {i: set(re.sub(r"\s+", " ", ln).strip() for ln in L.pdf_page_text(out_pdf, i).splitlines()) for i in range(1, npg + 1)}
    first_h1 = d.toc[0]
    pat = re.compile(r"^\s*%s\s*$" % re.escape("%s %s" % (first_h1[1], first_h1[2])).replace(r"\ ", r"\s+"), re.M)
    toc_end = 2
    for i in range(2, npg + 1):
        if pat.search(L.pdf_page_text(out_pdf, i)):
            toc_end = i - 1
            break
    pages = {}
    cur = toc_end + 1
    for lvl, no, title, hid in d.toc:
        needle = re.sub(r"\s+", " ", ("%s %s" % (no, title)).strip() if lvl == 1 else title)
        found = None
        for i in range(cur, npg + 1):
            # judul harus berdiri sendiri sebagai satu baris (bukan sekadar muncul di tengah kalimat)
            if needle in lines[i]:
                found = i
                break
        if found is None:
            for i in range(cur, npg + 1):
                if needle in texts[i]:
                    found = i
                    break
        if found is None:
            found = cur
        pages[hid] = "%d" % found
        cur = found if lvl == 1 else max(cur, found)
    final_html = page(pages)
    L.html_to_pdf(final_html, out_pdf)
    if L.pdf_pages(out_pdf) != npg:
        L.die("jumlah halaman berubah antara dua lintasan (%d lalu %d); daftar isi tidak akurat" % (npg, L.pdf_pages(out_pdf)))
    L.write(out_html, final_html)

    # ------------------------------------------------------------------------------------ Markdown kanonik
    head = ("# %s\n\n> **Status: %s.** Versi aplikasi %s. Versi dokumen %s. Tanggal %s.\n"
            "> %s, %s. Penetap: %s. Pemeriksa: %s. Sumber kanonik; PDF dan HTML dibangun oleh `scripts/generate-manual.py`.\n"
            % (judul, st_label, ver, dok["versi"], L.tgl_id(dok["tanggal_pembuatan"]), org["nama_induk"], org["nama"],
               next(p["jabatan"] for p in profil["pejabat"] if p["peran"] == "penetap"),
               next(p["jabatan"] for p in profil["pejabat"] if p["peran"] == "pemeriksa")))
    toc_md = "\n## Daftar isi\n\n" + "\n".join(
        ("- **%s %s**" % (no, t)) if lvl == 1 else ("  - %s" % t) for lvl, no, t, _ in d.toc) + "\n"
    L.write(os.path.join(L.DOCS, BASENAME + ".md"), d.to_md(head, toc_md))

    print("Panduan: %s (%d halaman), %s, %s.md; %d gambar, %d layar dipakai dari %d" % (
        out_pdf, npg, out_html, BASENAME, d.fig_no, len(set(shots.used)), shots.count()))


if __name__ == "__main__":
    build()
