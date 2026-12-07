#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
Generator Lembar Isian Pengesahan Dokumen Formal (Panduan dan SOP), untuk diisi pejabat.

    python3 scripts/generate-lembar-pengesahan.py
    bash scripts/generate-dokumen-formal.sh        # sekaligus dengan panduan dan SOP

Masukan  : docs/dokumen-formal.profil.json, VERSION.
Keluaran : docs/lembar-isian-pengesahan-dokumen-formal-vX.Y.Z.md / .html / .pdf  (A4 potret)

Lembar ini mencatat apa yang sudah ditetapkan pemilik (dibaca dari profil) dan apa yang masih menunggu: nomor urut SOP,
tanda tangan dan stempel, alamat, kontak, dan butir lain dibiarkan kosong untuk diisi manusia. Nama dan identitas pejabat
hanya dicetak ulang dari profil untuk dikonfirmasi. Templat ini berlaku bagi organisasi pemilik deployment mana pun.
"""

import html
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import dokumen_formal_lib as L  # noqa: E402

BASENAME = "lembar-isian-pengesahan-dokumen-formal"

CSS = """
@page{size:A4 portrait;margin:14mm 14mm 16mm}
*{box-sizing:border-box}
body{font:10.5pt/1.4 "Noto Sans","DejaVu Sans",Arial,sans-serif;color:#111;margin:0}
h1{font-size:15pt;margin:0 0 2mm}h2{font-size:11.5pt;margin:6mm 0 2mm;border-left:1.6mm solid #fbbf24;padding-left:2.5mm;color:#064e4b}
.badge{display:inline-block;border:1px solid #b00;color:#b00;padding:0 3mm;font-weight:700;font-size:9pt;margin-left:3mm}
table{border-collapse:collapse;width:100%;margin:1mm 0 3mm}th,td{border:1px solid #555;padding:2mm;vertical-align:top;text-align:left}
th{background:#e4f3f1;color:#064e4b}.isi{height:9mm}.note{font-size:9pt;color:#333}.ttd{height:24mm}
ol li{margin-bottom:1mm}.sign td{width:50%}section{break-inside:avoid}
"""


def esc(t):
    return html.escape(str(t))


def build():
    profil = L.load_profile()
    ver = L.app_version(profil)
    org = profil["organisasi"]
    dok = L.doc_view(profil, "panduan")
    sop = L.doc_view(profil, "sop")
    sop_resmi = sop.get("status") == "disahkan"
    pj = {p["peran"]: p for p in profil["pejabat"]}
    pola = dok["pola_nomor"].replace("{kode_instansi}", org["kode_instansi"]).replace("{kode_unit}", org["kode_unit"])
    st_label, _ = L.status_label(profil, "panduan")
    st_sop, _ = L.status_label(profil, "sop")
    K = L.KOSONG

    # Sudah ditetapkan pemilik (dibaca dari profil, tidak ditulis di sini).
    tetap = []
    if sop_resmi:
        tetap = [
            ("SOP: status", "Disahkan (keputusan pemilik dokumen)."),
            ("SOP: tanggal pengesahan (penetapan)", L.tgl_id(sop.get("tanggal_penetapan"))),
            ("SOP: tanggal efektif", L.tgl_id(sop.get("tanggal_efektif"))),
            ("SOP: tempat penetapan", dok["tempat_penetapan"]),
        ]
    if not L.is_blank(org.get("alamat")):
        tetap.append(("Alamat organisasi", org["alamat"]))
    if sop_resmi:
        tetap.append(("SOP: nomor, tanda tangan, dan stempel", "Dikosongkan (titik-titik) dan diisi manual pada lembar cetak."))
    tetap.append(("Panduan Pengguna: status", "%s." % st_label))

    # Masih menunggu: (butir, keterangan, nilai saat ini di profil)
    isian = [
        ("Nomor urut SOP", "Tiga digit dari buku agenda tata naskah. Pola nomor: %s. Nomor lengkap dihitung setelah nomor urut terisi; SOP tetap berlaku tanpa nomor sampai itu." % pola,
         sop.get("urut") if sop.get("urut") is not None else K),
        ("Tanda tangan dan stempel penetap (SOP)", "Diisi manual pada lembar pengesahan SOP cetak (bagian D).", K),
        ("Tanda tangan pemeriksa (SOP)", "Diisi manual pada lembar pengesahan SOP cetak (bagian D).", K),
        ("SOP lain organisasi yang terkait", "Daftar SOP organisasi yang berhubungan dengan SOP ini (butir 9 SOP). Tercetak titik-titik sampai diisi.", K),
    ] + ([("Alamat organisasi", "Alamat resmi satu baris untuk kop.", org["alamat"])] if L.is_blank(org.get("alamat")) else []) + [
        ("Kontak organisasi", "Telepon dan surel resmi.", org["kontak"]),
        ("Tanggal revisi SOP", "Tanggal revisi atau jadwal tinjau ulang (siklus %d bulan). Nilai di profil hanya jadwal sementara; pejabat menetapkan nilai akhirnya." % dok["siklus_tinjau_bulan"], dok["tanggal_revisi"]),
        ("Panduan Pengguna: nomor, tanggal efektif, tanggal penetapan", "Panduan masih draf. Isi bila pejabat juga ingin mengesahkannya; tanpa isian ini Panduan tetap draf.", K),
    ]

    def nilai(v):
        return "" if (L.is_blank(v) or str(v).startswith("[")) else str(v)

    sudah = [(i, x) for i, x in enumerate(profil["dasar_hukum"], 1) if x.get("diverifikasi_pada")]
    total = len(profil["dasar_hukum"])
    tgl_v = L.tgl_id(max(x["diverifikasi_pada"] for _, x in sudah)) if sudah else K
    dasar = [(i, x["uraian"], x.get("sumber_url", "")) for i, x in enumerate(profil["dasar_hukum"], 1)]

    def pejabat_rows():
        rows = []
        for peran, label in (("penetap", "Penetap"), ("pemeriksa", "Pemeriksa")):
            p = pj[peran]
            rows.append((label, p["jabatan"], p["nama"], p["identitas"], p["pangkat"]))
        return rows

    # ----------------------------------------------------------------------------------------- HTML
    h = ['<h1>Lembar Isian Pengesahan <span class="badge">SOP: %s</span><span class="badge">Panduan: %s</span></h1>' % (esc(st_sop.upper()), esc(st_label.upper()))]
    h.append('<p>%s<br>%s<br>Dokumen: Panduan Pengguna dan SOP AW Shortlink, versi aplikasi %s, <strong>versi dokumen %s</strong>.</p>'
             % (esc(org["nama_induk"]), esc(org["nama"]), esc(ver), esc(dok["versi"])))
    h.append('<p class="note">Diisi oleh pejabat atau petugas tata naskah. %s '
             'Pembuat dokumen, termasuk alat bantu otomatis, tidak menandatangani dan tidak memberi nomor; tanggal di bagian A.1 adalah keputusan pemilik dokumen yang dicatat dari profil.</p>'
             % ("SOP sudah disahkan; butir yang belum ada datanya tercetak titik-titik di SOP dan dilengkapi lewat bagian A.2. Panduan Pengguna tetap berstatus DRAF." if sop_resmi
                else "Dokumen tetap berstatus DRAF sampai lembar ini diisi, ditandatangani, dan dikirim."))
    if tetap:
        h.append('<section><h2>A.1 Sudah ditetapkan</h2><table><tbody>%s</tbody></table></section>'
                 % "".join('<tr><th style="width:38%%">%s</th><td>%s</td></tr>' % (esc(a), esc(b)) for a, b in tetap))
    h.append('<section><h2>A.2 Masih menunggu diisi</h2><table><thead><tr><th style="width:6%">No</th><th style="width:20%">Butir</th><th>Keterangan</th><th style="width:30%">Isian pejabat</th></tr></thead><tbody>')
    for n, (b, k, v) in enumerate(isian, 1):
        cur = nilai(v)
        ket = esc(k) + ((' <span class="note">(nilai di profil: %s)</span>' % esc(cur)) if cur and b not in ("Tempat penetapan",) else "")
        h.append('<tr><td>%d</td><td>%s</td><td>%s</td><td class="isi"></td></tr>' % (n, esc(b), ket))
    h.append("</tbody></table></section>")
    h.append('<section><h2>B. Konfirmasi nama dan identitas pejabat</h2><p class="note">Nilai di bawah dicetak dari profil. Beri tanda pada kolom yang benar; bila salah, tulis nilai yang benar.</p>'
             '<table><thead><tr><th>Peran</th><th>Jabatan</th><th>Nama</th><th>Identitas dan pangkat</th><th style="width:18%">Benar / koreksi</th></tr></thead><tbody>')
    for label, jab, nm, nip, pk in pejabat_rows():
        h.append('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s<br>%s</td><td class="isi"></td></tr>' % (esc(label), esc(jab), esc(nm), esc(nip), esc(pk)))
    h.append("</tbody></table></section>")
    h.append('<section><h2>C. Dasar hukum: konfirmasi pemilik</h2>'
             '<p class="note">Daftar bawaan memuat peraturan nasional yang berlaku umum; %d dari %d butir sudah ditandai diverifikasi di profil (tanggal terakhir %s). '
             'Pemilik menyesuaikan daftar dengan peraturan yang berlaku bagi organisasinya dan memverifikasinya ke sumber resmi (misalnya peraturan.bpk.go.id). Beri tanda pada pilihan atau tulis koreksinya.</p>'
             '<table><thead><tr><th style="width:5%%">No</th><th>Dasar hukum</th><th style="width:30%%">Konfirmasi pemilik</th></tr></thead><tbody>' % (len(sudah), total, esc(tgl_v)))
    for no, uraian, url in dasar:
        h.append('<tr><td>%d</td><td>%s<br><span class="note">Sumber: %s</span></td><td class="isi">&#9744; Sesuai &nbsp; &#9744; Ubah:</td></tr>' % (no, esc(uraian), esc(url or K)))
    h.append("</tbody></table></section>")
    tgl_set = L.tgl_id(sop.get("tanggal_penetapan")) if sop_resmi else "........................"
    h.append('<section><h2>D. Pengesahan SOP</h2><table class="sign"><tbody><tr>'
             '<td>Ditetapkan di ' + esc(dok["tempat_penetapan"]) + ', tanggal ' + esc(tgl_set) + '<br><strong>%s</strong><div class="ttd"></div>Tanda tangan dan stempel<br><strong>%s</strong><br>%s</td>'
             '<td>Diperiksa oleh<br><strong>%s</strong><div class="ttd"></div>Tanda tangan<br><strong>%s</strong><br>%s</td></tr></tbody></table></section>'
             % (esc(pj["penetap"]["jabatan"]), esc(pj["penetap"]["nama"]), esc(pj["penetap"]["identitas"]),
                esc(pj["pemeriksa"]["jabatan"]), esc(pj["pemeriksa"]["nama"]), esc(pj["pemeriksa"]["identitas"])))
    h.append('<section><h2>E. Langkah setelah lembar diisi</h2><ol>'
             '<li>Pemilik (pejabat atau petugas tata naskah) mengirim nilai isian A.2, konfirmasi B, dan keputusan C kepada pengelola teknis. Lembar bertanda tangan dipindai dan disimpan oleh organisasi.</li>'
             '<li>Agent mencatat nilai itu ke profil dokumen (<code>docs/dokumen-formal.profil.json</code>) apa adanya, tanpa menebak.</li>'
             '<li>Agent membangun ulang dokumen (<code>bash scripts/generate-dokumen-formal.sh</code>). Status per dokumen diatur di blok <code>dokumen.sop</code> profil; Panduan baru disahkan bila pejabat menetapkannya.</li>'
             '<li>Agent menjalankan pemeriksa (<code>dokumen-formal-cek.mjs</code>); hasil harus nol galat.</li>'
             '<li>Agent membuka PR berisi dokumen baru; pengesahan resmi tetap pada tanda tangan dan stempel pejabat.</li></ol></section>')
    doc = ('<!DOCTYPE html>\n<html lang="id"><head><meta charset="utf-8"><title>Lembar Isian Pengesahan v%s</title><style>%s</style></head><body>%s</body></html>'
           % (esc(ver), CSS, "".join(h)))

    out_pdf = os.path.join(L.DOCS, "%s-v%s.pdf" % (BASENAME, ver))
    out_html = os.path.join(L.DOCS, "%s-v%s.html" % (BASENAME, ver))
    L.html_to_pdf(doc, out_pdf)
    L.write(out_html, doc)

    # ----------------------------------------------------------------------------------------- Markdown
    md = ["# Lembar Isian Pengesahan Dokumen Formal", "",
          "> **Status: SOP %s; Panduan Pengguna %s.** %s, %s. Versi aplikasi %s, versi dokumen %s." % (st_sop, st_label, org["nama_induk"], org["nama"], ver, dok["versi"]),
          "> Diisi pejabat atau petugas tata naskah. Pembuat dokumen (termasuk alat bantu otomatis) tidak menandatangani, menetapkan nomor, atau mengisi tanggal. Versi cetak: `%s-v%s.pdf`." % (BASENAME, ver), "",
          "## A.1 Sudah ditetapkan", ""] + ["- **%s**: %s" % (a, b) for a, b in tetap] + [
          "", "## A.2 Masih menunggu diisi", "", "| No | Butir | Keterangan | Isian pejabat |", "| --- | --- | --- | --- |"]
    for n, (b, k, v) in enumerate(isian, 1):
        cur = nilai(v)
        md.append("| %d | %s | %s | |" % (n, b, k + ((" (nilai di profil: %s)" % cur) if cur and b != "Tempat penetapan" else "")))
    md += ["", "## B. Konfirmasi nama dan identitas pejabat", "", "| Peran | Jabatan | Nama | Identitas dan pangkat | Benar / koreksi |", "| --- | --- | --- | --- | --- |"]
    for label, jab, nm, nip, pk in pejabat_rows():
        md.append("| %s | %s | %s | %s; %s | |" % (label, jab, nm, nip, pk))
    md += ["", "## C. Dasar hukum: konfirmasi pemilik", "",
           "Daftar bawaan memuat peraturan nasional yang berlaku umum; %d dari %d butir sudah ditandai diverifikasi di profil (tanggal terakhir %s). Pemilik menyesuaikan daftar dengan peraturan yang berlaku bagi organisasinya dan memverifikasinya ke sumber resmi." % (len(sudah), total, tgl_v), "",
           "| No | Dasar hukum | Konfirmasi pemilik |", "| --- | --- | --- |"]
    for no, uraian, url in dasar:
        md.append("| %d | %s Sumber: %s | [ ] Sesuai [ ] Ubah: |" % (no, uraian, url or K))
    md += ["", "## D. Pengesahan SOP", "",
           "| Ditetapkan di %s, tanggal %s | Diperiksa oleh |" % (dok["tempat_penetapan"], tgl_set), "| --- | --- |",
           "| %s<br><br><br>Tanda tangan dan stempel<br>**%s**<br>%s | %s<br><br><br>Tanda tangan<br>**%s**<br>%s |" % (
               pj["penetap"]["jabatan"], pj["penetap"]["nama"], pj["penetap"]["identitas"],
               pj["pemeriksa"]["jabatan"], pj["pemeriksa"]["nama"], pj["pemeriksa"]["identitas"]),
           "", "## E. Langkah setelah lembar diisi", "",
           "1. Pemilik mengirim nilai isian A.2, konfirmasi B, dan keputusan C kepada pengelola teknis; lembar bertanda tangan dipindai dan disimpan organisasi.",
           "2. Agent mencatat nilai itu ke `docs/dokumen-formal.profil.json` apa adanya.",
           "3. Agent membangun ulang dokumen: `bash scripts/generate-dokumen-formal.sh` (status per dokumen di blok `dokumen.sop` profil).",
           "4. Agent menjalankan pemeriksa `dokumen-formal-cek.mjs`; hasil harus nol galat.",
           "5. Agent membuka PR berisi dokumen baru; pengesahan resmi tetap pada tanda tangan dan stempel pejabat.", ""]
    L.write(os.path.join(L.DOCS, "%s-v%s.md" % (BASENAME, ver)), "\n".join(md))
    print("Lembar isian: %s (%d halaman), %s, .md" % (out_pdf, L.pdf_pages(out_pdf), out_html))


if __name__ == "__main__":
    build()
