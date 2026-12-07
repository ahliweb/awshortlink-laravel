# -*- coding: utf-8 -*-
"""
Isi Panduan Pengguna AW Shortlink (bahasa awam). Dipakai oleh scripts/generate-manual.py.

Semua angka dan nama peran dihitung dari kode dan data repo (lihat dokumen_formal_lib.py); identitas dari profil.
Fungsi build_content(d, ctx) mengisi objek Doc (lihat generate-manual.py) dengan bab-bab panduan.
"""

import re

from dokumen_formal_lib import read_text


def S(text, ref=None):
    return {"text": text, "ref": ref}


def parse_domain_rules():
    src = read_text("app/Database/Migrator.php")
    rules = re.findall(r"\['([^']+)',\s*'(allowlist_low|medium_review|denylist_forbidden)',\s*'([^']*)'\]", src)
    out = {"allowlist_low": [], "medium_review": [], "denylist_forbidden": []}
    for host, typ, _ in rules:
        out[typ].append(host)
    return out


def build_content(d, c):
    roles = c["roles"]
    shots = c["shots"]
    base = c["base_url"]  # misal https://s.ahliweb.com/buka/
    login_url = base + "admin/login"
    lapor_url = base + "laporan"
    contoh_slug = "webinar-pelanggan"
    contoh_url = base + contoh_slug
    app = c["app_name"]
    ver = c["app_ver"]
    cfg = c["cfg"]
    auth = c["auth"]
    units = c["units"]
    n_roles = len(roles)

    def rl(*perms):
        """Daftar label peran yang memegang SEMUA izin yang diminta (dihitung dari config/permissions.php)."""
        ls = [r["label"] for r in roles.values() if all(p in r["permissions"] for p in perms)]
        if len(ls) == n_roles:
            return "semua peran"
        return ", ".join(ls)

    # ===================================================================================== Bab 1
    d.h1("Cara memakai panduan ini")
    d.p("Panduan ini menjelaskan cara memakai **%s**, layanan tautan pendek resmi organisasi Anda, "
        "langkah demi langkah. Anda tidak perlu mahir komputer. Ikuti nomor langkah satu per satu, "
        "dari atas ke bawah." % app)
    d.h2("Siapa yang perlu membaca bab apa")
    d.table(["Anda adalah", "Baca bab"], [
        ["Petugas unit yang membuat tautan", "Bab 2 sampai 8, 10, 11, 12, 13, 14, 20"],
        ["Penyetuju (yang memeriksa dan menerbitkan tautan)", "Bab 2 sampai 6, 9, 10, 14, 15, 20"],
        ["Admin (pengelola akun, unit, dan pengaturan)", "Semua bab, terutama bab 16 sampai 19"],
        ["Masyarakat yang menemukan tautan bermasalah", "Bab 12 dan 15"],
    ])
    d.h2("Cara membaca gambar dan kotak")
    d.p("Setiap langkah bernomor. Jika langkah itu punya gambar, nomornya juga muncul pada gambar di dalam "
        "**lingkaran kuning bertepi hijau tua** dan bagian layar yang dimaksud diberi **bingkai oranye**. Gambar dipotong pada "
        "area yang dibahas; cari lingkaran bernomor sama dengan langkah yang sedang Anda kerjakan. Warna hanyalah pembantu: "
        "angka pada lingkaran dan daftar arti di bawah gambar tetap tertulis.")
    d.table(["Kotak", "Artinya"], [
        ["**Tujuan** dan **Siapa**", "Untuk apa tugas ini dan siapa yang boleh melakukannya."],
        ["**Sebelum mulai**", "Hal yang perlu disiapkan dulu."],
        ["**Hasil yang terlihat**", "Tampilan yang menandakan langkah Anda berhasil."],
        ["**Perhatikan**", "Kesalahan yang sering terjadi. Baca sebelum menekan tombol simpan."],
        ["**Jika gagal**", "Pesan kesalahan yang mungkin muncul dan cara mengatasinya."],
    ])
    d.p("Nama, surel, dan alamat tautan pada gambar adalah **data contoh**, bukan data sebenarnya. Tampilan di layar "
        "Anda bisa sedikit berbeda, misalnya jumlah menu, karena menyesuaikan peran Anda. Istilah yang belum "
        "dikenal dijelaskan saat pertama muncul dan dikumpulkan di **Glosarium** pada akhir panduan.")
    d.box("tips", "Jangan khawatir salah klik",
          ["Sebagian besar tindakan meminta konfirmasi atau bisa diperbaiki lewat tombol **Edit**. Pengecualian yang "
           "tidak bisa dibatalkan ditandai tegas di panduan ini, misalnya **Hapus** (arsip permanen)."])

    # ===================================================================================== Bab 2
    d.h1("Mengenal aplikasi")
    d.h2("Apa itu tautan pendek")
    d.p("Alamat situs sering panjang dan sulit diketik, misalnya `https://ahliweb.com/materi/2026/katalog-layanan-"
        "terbaru-contoh.pdf`. **Tautan pendek** adalah alamat singkat yang, bila dibuka, otomatis membawa pengunjung "
        "ke alamat panjang itu. Contoh pada panduan ini:")
    d.p("`%s`" % contoh_url)
    d.p("Bagian terakhir, `%s`, disebut **slug**. Slug adalah nama pendek yang Anda pilih sendiri, atau yang dibuatkan "
        "sistem. Alamat panjang tujuan disebut **URL tujuan**." % contoh_slug)
    d.h2("Manfaat")
    d.ul([
        "**Mudah diingat dan dicetak.** Cocok untuk poster, spanduk, undangan, dan surat.",
        "**Tujuan bisa diperbaiki tanpa mencetak ulang.** Alamat pendek tetap sama walaupun alamat panjangnya berubah.",
        "**Resmi dan aman.** Masyarakat melihat bahwa tautan berasal dari organisasi Anda. Setiap tujuan diperiksa "
        "aturan domain, dan perubahan penting dicatat.",
        "**Ada kode QR.** Setiap tautan bisa dibuatkan kode QR untuk dipindai dengan kamera ponsel.",
        "**Ada statistik.** Pengelola bisa melihat berapa kali tautan dibuka, tanpa mencatat identitas pengunjung.",
    ])
    d.h2("Alur singkat sebuah tautan")
    d.ol([
        "Petugas **membuat tautan** (judul, slug, alamat tujuan).",
        "Jika tujuannya situs resmi yang sudah terdaftar aman, tautan **langsung terbit**. Jika tidak, tautan masuk "
        "**antrean persetujuan** dan harus diperiksa oleh **Penyetuju** lain.",
        "Setelah terbit, tautan bisa dibuka masyarakat, tampil di beranda publik (bila diatur publik), dan bisa dibuatkan **kode QR**.",
        "Petugas memantau **statistik**, mengubah tujuan bila perlu, atau **menangguhkan** tautan bila ada masalah.",
        "Masyarakat dapat **melaporkan** tautan yang mencurigakan. Admin menindaklanjuti laporan itu.",
    ])
    d.h2("Dua sisi aplikasi")
    d.table(["Sisi", "Alamat", "Untuk siapa"], [
        ["**Publik** (tanpa masuk)", "`%s`" % base, "Masyarakat: mencari tautan, membuka tautan, melaporkan masalah."],
        ["**Panel admin** (harus masuk)", "`%sadmin`" % base, "Petugas, Penyetuju, dan Admin Utama."],
    ])
    d.p("Panduan ini memakai %d tangkapan layar dari aplikasi versi %s dengan data contoh. Aplikasi mengenal %d peran, "
        "%d izin, dan %d unit organisasi bawaan (unit akar dan beberapa unit contoh yang dapat diganti)." % (shots.count(), ver, n_roles, c["n_perms"], units["total"]))

    # ===================================================================================== Bab 3
    d.h1("Peran dan hak akses")
    d.p("**Peran** menentukan apa yang boleh Anda lakukan. Admin yang memberikan peran saat membuat akun Anda. Tabel di "
        "bawah dihitung dari aturan izin pada aplikasi versi %s." % ver)

    def mark(*perms):
        return lambda r: "Ya" if all(p in r["permissions"] for p in perms) else "-"

    cols = [
        ("Buat tautan", mark("links.create_draft")),
        ("Ubah tautan", mark("links.update_draft")),
        ("Setujui, tangguhkan", mark("links.approve", "links.suspend")),
        ("Lihat statistik", mark("analytics.view")),
        ("Log audit", mark("audit.view")),
        ("Kelola pengguna", mark("users.invite")),
        ("Tangani laporan", mark("abuse_reports.triage")),
        ("Pengaturan", mark("ops.health.view")),
    ]
    full_scope = {"platform_owner", "org_admin", "approver"}
    rows = []
    for key, r in roles.items():
        rows.append(["**%s**" % r["label"]] + [fn(r) for _, fn in cols] + ["Semua tautan" if key in full_scope else "Hanya buatan sendiri"])
    d.table(["Peran"] + [n for n, _ in cols] + ["Tautan yang terlihat"], rows, cls="matrix")
    d.p("Arti: **Ya** berarti peran itu memegang izin tersebut, **-** berarti tidak. Kolom terakhir menunjukkan tautan "
        "mana yang muncul di Daftar Tautan, statistik, dan kode QR Anda. Kolom **Kelola pengguna** hanya menandai izin "
        "mengundang akun baru. Menu Pengguna, Unit, Peran, dan Log Audit selalu dibatasi pada cakupan unit pemegang "
        "peran (lihat butir di bawah).")
    d.h2("Hal yang perlu diketahui")
    d.ul([
        "**Pemisahan tugas (persetujuan ganda).** Tautan ke domain yang berisiko sedang atau tinggi harus disetujui "
        "orang lain. Anda tidak boleh menyetujui usulan Anda sendiri.",
        "**Pengecualian admin.** **Pemilik Platform** dan **Admin Utama** boleh menyetujui usulan mereka sendiri "
        "(keputusan pemilik, ADR-0010). Persetujuan itu tetap tercatat di log audit. Peran lain, termasuk Penyetuju, tetap "
        "tidak boleh.",
        "**Semua menu tampak, tetapi dicek saat dibuka.** Menu samping dapat menampilkan lebih banyak item daripada "
        "yang boleh Anda buka. Bila tidak berhak, muncul halaman **Akses Dibatasi**.",
        "**Admin Unit.** Dapat membuka menu Pengguna, Unit Organisasi, Peran & Izin, Log Audit, dan "
        "Inspektur Akses, tetapi **hanya untuk unitnya sendiri dan unit di bawahnya**: daftar Pengguna, Unit Organisasi, "
        "jumlah pengguna di Peran & Izin, serta Log Audit hanya memuat data dalam cakupan itu. Akun tingkat organisasi dan "
        "unit lain tidak bisa diubah. Pengaturan dan Kebijakan Akses ditolak. Batasan “hanya tautan buatan sendiri” "
        "berlaku untuk **tautan**, statistik, dan kode QR.",
        "**Staf dasar (peran Pengguna Staf Terautentikasi).** Peran ini hanya berlaku atas **akun sendiri**. Staf yang hanya "
        "memegang peran ini tidak melihat dan tidak bisa mengubah akun rekan satu unit, walaupun izin membaca "
        "pengguna tercantum pada tabel.",
        "**Peran sensitif butuh persetujuan pihak kedua.** Memberikan peran Admin Utama, Penyetuju Tautan, atau "
        "Auditor Internal / Keamanan tidak berlaku seketika, siapa pun yang "
        "memintanya. Permintaan menunggu keputusan akun lain yang berwenang di layar Peran & Izin (bab 16 dan 17).",
        "**Penyetuju** melihat dan dapat mengubah semua tautan, tetapi tidak bisa membuat tautan baru.",
    ])

    # ===================================================================================== Bab 4
    d.h1("Persiapan sebelum mulai")
    d.h2("Perangkat dan peramban")
    d.ul([
        "Komputer atau laptop dengan layar yang cukup lebar. Panel admin dirancang untuk layar komputer; halaman publik "
        "nyaman dibuka di ponsel.",
        "**Peramban** (aplikasi untuk membuka situs) versi terbaru, misalnya Google Chrome, Microsoft Edge, Mozilla Firefox, atau Safari.",
        "Sambungan internet yang stabil.",
    ])
    d.h2("Alamat resmi")
    d.table(["Untuk", "Alamat"], [
        ["Halaman publik", "`%s`" % base],
        ["Masuk sebagai petugas", "`%s`" % login_url],
        ["Melaporkan tautan bermasalah", "`%s`" % lapor_url],
    ])
    d.box("penting", "Pastikan alamatnya benar", [
        "Ketik alamat sendiri atau pakai penanda halaman (bookmark). **Jangan** masuk lewat tautan yang dikirim lewat pesan "
        "dari orang tak dikenal. Alamat yang benar diawali `https://` dan memakai domain `%s`." % base.split("/")[2]])
    d.h2("Akun Anda")
    d.ul([
        "Akun dibuat oleh **admin**. Anda menerima **surel kerja** (nama pengguna) dan **kata sandi awal**.",
        "Kata sandi paling sedikit 8 karakter. Gunakan kata sandi yang sulit ditebak dan **jangan dibagikan**, termasuk kepada atasan atau rekan.",
        "Satu akun untuk satu orang. Bila Anda pindah tugas atau purna, minta admin menangguhkan akun Anda.",
    ])
    d.h2("Kode autentikator (MFA)")
    d.p("**MFA** (verifikasi dua langkah) menambah satu pengaman: selain kata sandi, Anda mengetik **kode 6 angka** yang "
        "berubah tiap 30 detik. Kode itu dibuat oleh **aplikasi autentikator** di ponsel Anda, jadi orang yang hanya "
        "tahu kata sandi Anda tetap tidak bisa masuk.")
    d.ul([
        "Akun baru **tidak memakai MFA secara bawaan**, kecuali admin mengaktifkannya. Akun Pemilik Platform wajib MFA.",
        "Menyetujui tautan **berisiko tinggi** mensyaratkan MFA aktif pada akun penyetuju.",
        "Bila akun Anda memakai MFA, admin menunjukkan **kunci rahasia MFA** (deretan huruf dan angka) sekali, saat MFA "
        "diaktifkan. Masukkan kunci itu ke aplikasi autentikator.",
    ])
    d.p("**Cara memasang aplikasi autentikator (secara umum):**")
    d.ol([
        "Di ponsel, buka toko aplikasi (Play Store atau App Store) dan pasang satu aplikasi autentikator. Contoh yang "
        "umum dipakai: Google Authenticator, Microsoft Authenticator, Aegis, atau 2FAS. Penyebutan ini hanya contoh, bukan anjuran merek tertentu.",
        "Buka aplikasi itu, pilih **Tambah akun** (tanda plus), lalu pilih **Masukkan kunci setelan** atau **Enter a setup key**.",
        "Isi nama akun bebas (misalnya “Tautan Kantor”), tempel atau ketik **kunci rahasia** dari admin, dan pilih jenis **berbasis waktu**.",
        "Aplikasi menampilkan kode 6 angka yang berganti tiap 30 detik. Kode inilah yang diketik saat masuk.",
    ])
    d.box("perhatikan", "Perhatikan", [
        "Simpan kunci rahasia di tempat aman. **Jangan** memotret atau mengirimnya lewat grup percakapan.",
        "Bila ponsel hilang atau diganti, minta admin menonaktifkan lalu mengaktifkan ulang MFA Anda.",
        "Jam ponsel harus tepat. Kode yang jamnya meleset akan ditolak. Aktifkan pengaturan jam otomatis.",
    ])
    d.h2("Keamanan kata sandi")
    d.ul([
        "Jangan menulis kata sandi di kertas yang ditempel di meja atau layar.",
        "Jangan memilih “ingat kata sandi” di komputer yang dipakai bersama.",
        "Selesai bekerja, tekan **Keluar Sesi** (lihat bab 20), terutama di komputer bersama.",
        "Bila curiga kata sandi diketahui orang lain, segera hubungi admin untuk mengatur ulang.",
    ])

    # ===================================================================================== Bab 5 Masuk
    d.h1("Masuk ke aplikasi")
    d.task(
        tujuan="Masuk ke panel admin dengan aman agar bisa membuat dan mengelola tautan.",
        siapa="Semua petugas yang memiliki akun.",
        sebelum=["Surel kerja dan kata sandi dari admin.", "Ponsel dengan aplikasi autentikator, **bila** akun Anda memakai MFA."],
        blocks=[
            ("steps", [
                S("Buka peramban lalu ketik alamat `%s`, kemudian tekan **Enter**. Anda juga bisa memilih **Panel Admin Staf** di menu atas halaman publik." % login_url),
                S("Ketik surel kerja Anda pada kolom **Alamat Email Kerja**.", "email"),
                S("Ketik kata sandi pada kolom **Kata Sandi**. Titik-titik yang muncul sudah benar; huruf besar dan kecil dibedakan.", "sandi"),
                S("Bila akun Anda memakai MFA, buka aplikasi autentikator lalu ketik 6 angka pada kolom **Kode MFA Authenticator**. Bila tidak, biarkan kosong.", "mfa"),
                S("Jawab **soal hitung** anti-spam (misalnya 13 dikurangi 6) pada kotak kecil di sebelahnya. Bila soal sulit dibaca, tekan **Ganti Soal**.", "hitung"),
                S("Tekan **Masuk Secara Aman**.", "masuk"),
            ]),
            ("fig", "UI-001-login-terisi", "Formulir masuk yang sudah diisi. Kolom kode MFA sengaja dikosongkan pada gambar contoh.",
             [("email", "Kolom email kerja"), ("sandi", "Kolom kata sandi"), ("mfa", "Kolom kode MFA"),
              ("hitung", "Jawaban soal anti-spam"), ("masuk", "Tombol Masuk Secara Aman")], "auto"),
        ],
        hasil="Anda masuk dan melihat **Dasbor**. Sesi Anda berlaku paling lama %d jam dan berakhir sendiri bila Anda "
              "tidak melakukan apa pun selama %d menit." % (cfg["sesi_maks_menit"] // 60, cfg["sesi_diam_menit"]),
        perhatikan=[
            "Kode MFA berubah tiap 30 detik. Ketik kode yang sedang tampil, jangan kode lama.",
            "Setiap salah isi dihitung. Setelah **%d kali gagal berturut-turut**, akun atau alamat internet Anda dikunci "
            "**%d menit**." % (auth["maks_percobaan"], auth["kunci_menit"]),
            "Jangan masuk dari komputer yang tidak Anda percaya.",
        ],
        gagal=[
            "**“Email, kata sandi, atau kode MFA tidak valid.”** Periksa surel (tanpa spasi), kata sandi, dan kode MFA. Pesan ini sengaja tidak "
            "menyebut bagian mana yang salah. Pesan menyebut sisa kesempatan Anda.",
            "**“Terlalu banyak percobaan masuk yang gagal… dikunci sementara.”** Tunggu sampai waktu kunci habis (%d menit), "
            "lalu coba lagi dengan benar. Jangan mengulang terus; itu memperpanjang masalah." % auth["kunci_menit"],
            "**Soal hitung salah.** Hitung ulang atau tekan **Ganti Soal**. Jawaban salah juga dihitung sebagai percobaan gagal.",
            "**Lupa kata sandi, atau ponsel dengan kode MFA hilang.** Hubungi admin. Admin dapat mengatur ulang kata sandi dan MFA lewat menu Pengguna (bab 16).",
        ],
        extra_figs=[("UI-001-login-gagal", "Pesan galat saat masuk gagal. Penanda 1 menunjukkan pesan dan sisa kesempatan.",
                     [(1, "Pesan galat dan sisa kesempatan")], "auto")],
    )

    # ===================================================================================== Bab 6 Dasbor
    d.h1("Mengenal dasbor")
    d.p("**Dasbor** adalah halaman pertama setelah masuk. Dari sini Anda melihat ringkasan dan membuka menu lain.")
    d.task(
        tujuan="Mengenali bagian-bagian layar agar tidak bingung mencari menu.",
        siapa="Semua petugas.",
        sebelum=["Sudah masuk ke aplikasi (bab 5)."],
        blocks=[
            ("steps", [
                S("Lihat **menu samping** di kiri. Di sinilah semua halaman dibuka. Menu **Daftar Tautan** menampilkan tautan Anda.", "daftar"),
                S("Menu **Buat Tautan** membuka formulir tautan baru.", "buat"),
                S("Tombol **Buat Tautan** di kanan atas melakukan hal yang sama dan selalu terlihat.", "atas"),
                S("Bagian **kartu ringkasan** menunjukkan empat angka penting: **Tautan Publik Aktif** (disertai berapa yang berdomain resmi), **Antrean Persetujuan**, **Integritas Log Audit**, dan **Status Sesi Staf**. Di bawahnya ada grafik kunjungan 14 hari, sebaran perangkat, dan daftar tautan terpopuler.", "kartu"),
                S("Tombol **Keluar Sesi** di bagian bawah menu mengakhiri sesi Anda.", "keluar"),
            ]),
            ("fig", "UI-002-dasbor-petugas", "Dasbor milik petugas unit. Bagian grafik dan tautan terpopuler menampilkan data tautan milik petugas sendiri.",
             [("daftar", "Menu Daftar Tautan"), ("buat", "Menu Buat Tautan (samping)"), ("atas", "Tombol Buat Tautan (atas)"),
              ("kartu", "Kartu ringkasan"), ("keluar", "Tombol Keluar Sesi")], None),
        ],
        hasil="Dasbor menampilkan antrean persetujuan dan kunjungan **milik Anda** (untuk petugas unit) atau seluruh "
              "aplikasi (untuk admin dan penyetuju). Spanduk merah muncul bila ada laporan masyarakat yang belum ditangani: "
              "admin melihat semua laporan, petugas unit hanya laporan atas tautan buatannya.",
        perhatikan=[
            "Angka dan grafik dihitung ulang **setiap halaman dibuka**. Jika baru saja membuat tautan, muat ulang halaman (tombol F5) untuk melihat angka terbaru.",
            "Dasbor tidak menampilkan angka contoh. Bila belum ada data, tertulis keadaan kosong, misalnya “Belum ada kunjungan tercatat pada 14 hari terakhir” atau “Belum ada data perangkat”. Kunjungan yang jenis perangkatnya tidak terbaca diberi label **Tidak diketahui**.",
            "Kartu **Tautan Publik Aktif** menulis “Domain resmi: X dari Y tautan”, dihitung dari tautan aktif yang bisa Anda lihat. Tanpa tautan aktif, kartu menulis bahwa belum ada yang dinilai, tanpa persentase.",
            "Kartu **Integritas Log Audit** hanya menulis **TERVERIFIKASI** bila rantai catatan terbaru benar-benar dihitung ulang saat itu dan cocok. Akun tanpa izin memverifikasi rantai audit melihat **BELUM DIVERIFIKASI** beserta alasannya. Hasil lain: **RANTAI RUSAK**, **BELUM ADA ENTRI**, atau **TIDAK TERSEDIA**.",
        ],
        gagal=["Muncul halaman **Akses Dibatasi** saat membuka menu tertentu: peran Anda tidak memiliki izin untuk halaman itu (lihat bab 3). Itu bukan kerusakan."],
        extra_figs=[("UI-002-dashboard", "Dasbor milik admin (Pemilik Platform): spanduk laporan masuk, kartu ringkasan (kartu Integritas Log Audit bertuliskan TERVERIFIKASI), dan grafik tren. Pada dasbor petugas unit di atas, kartu yang sama bertuliskan BELUM DIVERIFIKASI.",
                     [(1, "Spanduk laporan masuk"), (2, "Kartu ringkasan"), (3, "Grafik tren kunjungan")], None)],
    )
    d.h2("Daftar menu samping")
    menu = [
        ("Dasbor", "Ringkasan dan grafik.", ["links.list_internal"]),
        ("Daftar Tautan", "Mencari, mengubah, menyembunyikan, dan mengarsipkan tautan.", ["links.list_internal"]),
        ("Buat Tautan", "Membuat tautan pendek baru.", ["links.create_draft"]),
        ("Persetujuan", "Antrean persetujuan, tautan aktif, tautan ditangguhkan.", ["links.list_internal"]),
        ("Laporan Masuk", "Laporan masyarakat tentang tautan bermasalah.", ["links.list_internal"]),
        ("Analitik Klik", "Statistik jumlah klik.", ["analytics.view"]),
        ("Log Audit", "Catatan perubahan yang tidak bisa disunting, dengan status integritas rantai.", ["audit.view"]),
        ("Pengguna", "Mengelola akun petugas.", ["users.read"]),
        ("Unit Organisasi", "Susunan unit kerja organisasi.", ["units.read"]),
        ("Peran & Izin", "Daftar peran dan izinnya, serta permintaan peran sensitif yang menunggu persetujuan.", ["roles.read"]),
        ("Kebijakan Akses", "Aturan akses otomatis yang berlaku dan simulator tujuan tautan.", ["policies.read"]),
        ("Inspektur Akses", "Memeriksa mengapa seseorang diizinkan atau ditolak pada suatu izin (lihat bab 17).", ["access.inspect"]),
        ("Pengaturan", "Aturan domain, kunci API, CSV, kesehatan sistem.", ["ops.health.view"]),
    ]
    d.table(["Menu", "Fungsi", "Peran yang dapat membukanya"], [[("**%s**" % n), f, rl(*p)] for n, f, p in menu])

    # ===================================================================================== Bab 7 Membuat tautan
    d.h1("Membuat tautan pendek")
    d.task(
        tujuan="Membuat tautan pendek baru untuk poster, surat, atau media sosial.",
        siapa="Peran yang boleh membuat tautan: %s." % rl("links.create_draft"),
        sebelum=[
            "Judul yang jelas, misalnya “Pendaftaran Webinar Layanan Pelanggan”.",
            "Alamat tujuan lengkap yang diawali `https://`. Salin dari peramban agar tidak salah ketik.",
            "Pastikan tujuan **tidak memuat data pribadi** (nama, NIK, atau data sensitif lain) di dalam alamatnya.",
        ],
        blocks=[
            ("steps", [
                S("Pada menu samping, pilih **Buat Tautan**.", "buat"),
            ]),
            ("fig", "UI-002-dasbor-petugas", "Dua cara membuka formulir: menu samping atau tombol di kanan atas.",
             [("buat", "Menu Buat Tautan (samping)")], None),
            ("steps", [
                S("Isi **Judul Tautan**. Tulis kalimat singkat yang menjelaskan isi tujuan. Kolom ini wajib.", "judul"),
                S("Pilih cara membuat slug pada **Metode Pembuatan Slug**: **Otomatis** (sistem membuatkan nama acak, misalnya `dk-a1b2c3`) atau **Manual** (Anda memilih nama sendiri).", "metode"),
            ]),
            ("fig", "UI-004-create-link-kosong", "Formulir Buat Tautan yang masih kosong.",
             [("judul", "Judul tautan"), ("metode", "Metode slug")], "auto"),
            ("steps", [
                S("Jika memilih Manual, ketik slug yang diinginkan lalu tunggu tulisan hijau **“tersedia”**. Gunakan huruf kecil a-z, angka 0-9, dan tanda hubung; panjang 3 sampai 64 karakter.", "slug"),
                S("Isi **URL Tujuan Akhir** dengan alamat lengkap yang diawali `https://`.", "url"),
                S("Bila perlu, isi **Tanggal Kedaluwarsa** dengan memilih tanggal. Tautan berhenti bekerja pukul 23.59 WIB pada tanggal itu. Kosongkan bila tautan tidak perlu berakhir.", "tgl"),
            ]),
            ("fig", "UI-004-create-link", "Formulir yang sudah diisi dengan data contoh.",
             [("slug", "Slug manual dan pemeriksaan ketersediaan"), ("url", "URL tujuan"), ("tgl", "Tanggal kedaluwarsa")], "auto"),
            ("steps", [
                S("Pilih **Visibilitas**: **Publik** agar tautan tampil di beranda dan pencarian, atau **Tersembunyi** agar hanya bisa dibuka oleh orang yang tahu alamatnya.", "visib"),
                S("Centang **Terbitkan dan Aktifkan Sekarang** bila tautan siap dipakai. Bila dikosongkan, tautan hanya disimpan sebagai **Draf**.", "terbit"),
                S("Tekan **Simpan & Terbitkan Tautan**.", "simpan"),
            ]),
            ("fig", "UI-004-create-link-kirim", "Bagian bawah formulir: visibilitas, kotak terbitkan, dan tombol simpan.",
             [("visib", "Pilihan visibilitas"), ("terbit", "Kotak terbitkan sekarang"), ("simpan", "Tombol Simpan dan Terbitkan")], "auto"),
        ],
        hasil="Anda kembali ke **Daftar Tautan** dengan pesan konfirmasi. Ada dua kemungkinan pesan, tergantung tujuan Anda (lihat tabel risiko di bawah): "
              "tautan **langsung terbit**, atau tautan **menunggu persetujuan** di antrean.",
        perhatikan=[
            "Tulis slug dengan hati-hati. Bila slug diganti setelah alamat dicetak atau dibagikan, **alamat lama berhenti bekerja**.",
            "Slug tidak boleh memakai nama yang dicadangkan sistem (%s)." % ", ".join(cfg["slug_dicadangkan"][:8]),
            "Jangan memasukkan data pribadi pelanggan atau pegawai pada judul, slug, maupun alamat tujuan.",
            "Penyingkat tautan lain (misalnya bit.ly) tidak boleh dijadikan tujuan.",
        ],
        gagal=[
            "**“Slug … sudah digunakan atau terdaftar.”** Pilih slug lain.",
            "**“Format slug tidak valid.”** Pakai hanya huruf kecil, angka, dan tanda hubung, tanpa spasi.",
            "**“URL tujuan harus berupa HTTPS resmi dan mengarah ke domain terdaftar.”** Periksa awalan `https://`, ejaan alamat, dan apakah domainnya diizinkan (lihat tabel).",
            "**“Judul tautan resmi wajib diisi.”** Isi kolom judul.",
            "**“Tanggal kedaluwarsa tidak valid.”** Pilih tanggal hari ini atau sesudahnya, atau kosongkan.",
            "**“Akses ditolak: akun Anda tidak memiliki izin…”** Peran Anda tidak boleh membuat tautan. Hubungi admin.",
        ],
        extra_figs=[("UI-004-create-link-berhasil", "Pesan konfirmasi di Daftar Tautan setelah menyimpan. Penanda 1 menunjuk pesan tersebut.",
                     [(1, "Pesan konfirmasi")], "auto")],
    )
    dr = parse_domain_rules()
    d.h2("Apa yang terjadi setelah Simpan: tingkat risiko tujuan")
    d.p("Sistem memeriksa alamat tujuan dan menggolongkannya menurut **risiko**. Golongan menentukan apakah tautan boleh langsung terbit.")
    d.table(["Tujuan", "Risiko", "Yang terjadi"], [
        ["Domain resmi bawaan: %s." % ", ".join("`%s`" % h for h in dr["allowlist_low"]),
         "Rendah", "Langsung **terbit** jika kotak “Terbitkan dan Aktifkan Sekarang” dicentang."],
        ["Domain instansi pemerintah lain (%s) dan perguruan tinggi (%s)." % (", ".join("`%s`" % h for h in dr["medium_review"] if h.endswith(".go.id")),
                                                                              ", ".join("`%s`" % h for h in dr["medium_review"] if h.endswith(".ac.id"))),
         "Sedang", "Masuk **antrean persetujuan**. Penyetuju independen harus menyetujui."],
        ["Domain sah lain yang memakai HTTPS.", "Tinggi",
         "Masuk antrean persetujuan, **wajib punya tanggal kedaluwarsa**, dan penyetuju harus memakai MFA."],
        ["Penyingkat tautan lain (%s), alamat tanpa HTTPS, atau alamat yang memuat nama pengguna dan kata sandi." % ", ".join("`%s`" % h for h in dr["denylist_forbidden"]),
         "Dilarang", "**Ditolak** saat disimpan."],
    ])
    d.p("Daftar domain di atas adalah isian bawaan. Admin dapat mengubahnya di **Pengaturan**, tab **Aturan Domain Tujuan** (bab 18); daftar yang berlaku ada di sana.")
    d.p("Tautan yang disimpan sebagai **Draf** (kotak terbitkan tidak dicentang) tetap tercantum di tab **Antrean Menunggu** pada menu Persetujuan sehingga bisa diterbitkan oleh penyetuju yang berwenang.")

    # ===================================================================================== Bab 8 Mengirim untuk persetujuan
    d.h1("Mengirim tautan untuk persetujuan")
    d.p("Bila tujuan tautan berisiko **sedang** atau **tinggi**, tautan tidak langsung terbit. Itulah **persetujuan ganda**: "
        "satu orang mengusulkan dan **orang lain** menyetujui, supaya tidak ada yang bisa menerbitkan tautan ke situs "
        "berbahaya seorang diri.")
    d.task(
        tujuan="Memastikan tautan Anda masuk antrean persetujuan dan memantau statusnya.",
        siapa="Pengaju, yaitu petugas yang membuat tautan (%s)." % rl("links.create_draft"),
        sebelum=["Sudah menyimpan tautan dan melihat pesan bahwa tautan berada di **antrean persetujuan** (bab 7)."],
        blocks=[
            ("steps", [
                S("Lihat pesan di **Daftar Tautan**. Pesan ini menyebut domain tujuan dan menyatakan tautan menunggu peninjauan independen.", "pesan"),
                S("Bila tujuan berisiko tinggi, pastikan **tanggal kedaluwarsa** sudah diisi. Bila belum, penyetuju akan mengisinya (bab 9).", None),
                S("Beri tahu **Penyetuju** (lisan atau pesan internal) bahwa ada usulan baru. Aplikasi tidak mengirim pemberitahuan ke surel.", None),
                S("Pantau di menu **Persetujuan**. Sebagai pengaju Anda hanya melihat usulan **milik sendiri**, tanpa tombol setujui.", "tab"),
            ]),
            ("fig", "UI-004-create-link-berhasil", "Pesan di Daftar Tautan: tautan menunggu persetujuan.",
             [("pesan", "Pesan konfirmasi")], "auto"),
            ("fig", "UI-006-approvals-petugas", "Menu Persetujuan bagi petugas unit: hanya usulan milik sendiri, tanpa tombol setujui.",
             [("tab", "Tab antrean dan status")], "auto"),
        ],
        hasil="Usulan tampil di tab **Antrean Menunggu**. Setelah penyetuju menyetujui, tautan berstatus **Aktif** dan "
              "bisa dibuka masyarakat.",
        perhatikan=[
            "Tautan yang menunggu persetujuan **belum bisa dibuka** masyarakat. Jangan mencetak kode QR sebelum statusnya Aktif.",
            "Anda tidak dapat menyetujui usulan Anda sendiri (kecuali Anda Pemilik Platform atau Admin Utama; lihat bab 9).",
            "Mengubah tujuan tautan yang sudah aktif ke alamat berisiko sedang atau tinggi juga menjadi usulan baru. Tautan tetap memakai tujuan lama sampai disetujui.",
        ],
        gagal=[
            "**Usulan lama tidak kunjung diproses.** Hubungi penyetuju atau Admin Utama. Bila usulan salah, perbaiki tujuannya lewat **Edit** di Daftar Tautan (bab 10).",
        ],
    )

    # ===================================================================================== Bab 9 Menyetujui
    d.h1("Menyetujui tautan")
    d.task(
        tujuan="Memeriksa usulan tautan dan menerbitkannya bila aman.",
        siapa="Pemegang izin menyetujui: %s." % rl("links.approve"),
        sebelum=[
            "Akun Anda **bukan** pengaju usulan itu (kecuali Pemilik Platform atau Admin Utama).",
            "Untuk usulan **berisiko tinggi**, MFA pada akun Anda harus aktif.",
        ],
        blocks=[
            ("steps", [
                S("Pada menu samping pilih **Persetujuan**. Tab **Antrean Menunggu** terbuka lebih dulu.", "tab"),
                S("Baca tiap baris: slug dan judul, alamat tujuan, serta **klasifikasi risiko** (sedang atau tinggi).", "risiko"),
                S("Buka alamat tujuan di tab peramban lain dan pastikan isinya sesuai judul, aman, dan tidak memuat data pribadi.", None),
                S("Untuk usulan **berisiko tinggi tanpa tanggal kedaluwarsa**, isi kolom tanggal kedaluwarsa pada baris itu. Tautan berlaku sampai pukul 23.59 WIB pada tanggal tersebut.", "tglwajib"),
                S("Bila sudah yakin, tekan **Setujui & Terbitkan**.", "setuju"),
            ]),
            ("fig", "UI-006-approvals", "Antrean persetujuan lengkap dengan tiga tab dan klasifikasi risiko.",
             [("tab", "Tab Antrean Menunggu"), ("risiko", "Kolom klasifikasi risiko"), ("setuju", "Tombol Setujui dan Terbitkan")], "auto"),
            ("fig", "UI-006-approvals-tinggi", "Usulan berisiko tinggi: tanggal kedaluwarsa wajib diisi sebelum menyetujui.",
             [("tglwajib", "Kolom tanggal kedaluwarsa"), (5, "Tombol Setujui dan Terbitkan")], "auto"),
        ],
        hasil="Muncul pesan hijau **“Tautan berhasil disetujui dan diterbitkan untuk akses publik.”** Baris itu hilang dari "
              "antrean dan tautan berstatus **Aktif**.",
        perhatikan=[
            "Menyetujui berarti Anda ikut bertanggung jawab atas tujuan tautan. Jangan menyetujui bila ragu.",
            "**Tidak ada tombol Tolak** pada layar ini. Bila usulan tidak layak, **jangan menekan Setujui**. Beri tahu pengaju agar memperbaiki tujuan lewat **Edit**, atau minta admin menindaklanjuti.",
            "Tanggal kedaluwarsa hanya bisa diisi penyetuju bila tautan **belum** punya tanggal.",
            "**Pengecualian admin.** Pemilik Platform dan Admin Utama boleh menyetujui usulan sendiri (lihat gambar di bawah). Gunakan hanya bila memang tidak ada peninjau lain. Persetujuan tercatat di log audit dengan pengaju dan penyetuju yang sama, dan tautan berisiko tinggi tetap wajib punya tanggal kedaluwarsa.",
        ],
        gagal=[
            "**“Pemisahan Tugas (SoD): Anda tidak dapat menyetujui tautan berisiko sedang/tinggi yang Anda ajukan sendiri.”** Minta penyetuju lain.",
            "**“Tanggal Kedaluwarsa Diperlukan…”** Isi tanggal pada baris tautan, lalu tekan **Setujui & Terbitkan** lagi.",
            "**“Tanggal Kedaluwarsa Tidak Valid…”** Pilih tanggal hari ini atau sesudahnya.",
            "**“Verifikasi Ganda (MFA) Diperlukan…”** Minta admin mengaktifkan MFA untuk akun Anda (bab 16), lalu coba lagi.",
            "**“Akses Ditolak: Akun Anda tidak memiliki izin…”** Peran Anda tidak memegang izin menyetujui.",
            "**“Gagal memproses persetujuan…”** Tautan mungkin sudah disetujui orang lain. Muat ulang halaman.",
        ],
        extra_figs=[("UI-006-approvals-admin-sendiri", "Admin Utama melihat tombol **Setujui & Terbitkan** pada usulannya sendiri (pengecualian admin).",
                     [(1, "Item usulan sendiri"), (2, "Tombol Setujui dan Terbitkan")], "auto"),
                    ("UI-006-approvals-disetujui", "Pesan hijau setelah tautan disetujui dan diterbitkan.",
                     [(1, "Pesan konfirmasi")], "auto")],
    )

    # ===================================================================================== Bab 10 Daftar & edit
    d.h1("Daftar tautan dan mengedit")
    d.task(
        tujuan="Mencari tautan, melihat statusnya, dan mengubah judul, tujuan, visibilitas, atau tanggal kedaluwarsa.",
        siapa="Semua petugas melihat daftar. Mengubah tautan: %s. Petugas unit hanya melihat tautan **buatan sendiri**; Pemilik Platform, Admin Utama, dan Penyetuju melihat **semua**." % rl("links.update_draft"),
        sebelum=["Tautan yang akan diubah sudah ada dan tidak berstatus **Diarsipkan** (tautan arsip permanen, tidak bisa diubah)."],
        blocks=[
            ("steps", [
                S("Pilih **Daftar Tautan** di menu samping.", None),
                S("Ketik kata kunci (slug, judul, atau bagian alamat tujuan) pada **kolom pencarian**, lalu tekan **Cari & Filter**.", "cari"),
                S("Gunakan **Filter Status** dan **Filter Visibilitas** untuk mempersempit daftar. Tekan **Reset** untuk membersihkan.", "filter"),
                S("Baca **tabel**. Tiap baris memuat slug, judul, tujuan, status, visibilitas, dan tombol aksi.", "tabel"),
            ]),
            ("fig", "UI-003-links-petugas", "Daftar Tautan milik petugas unit.",
             [("cari", "Kolom pencarian"), ("filter", "Filter"), ("tabel", "Tabel daftar tautan")], "auto"),
            ("steps", [
                S("Tekan **Edit** pada baris tautan. Formulir terbuka di bawah baris itu.", None),
                S("Ubah **Slug**, **Judul**, atau **URL tujuan** bila perlu.", "slug"),
                S("Ubah **Status** hanya bila diperlukan: tetap seperti sekarang, **Ditangguhkan**, atau **Diarsipkan**. Mengaktifkan tautan dilakukan penyetuju lewat menu Persetujuan.", "status"),
                S("Ubah **Tanggal Kedaluwarsa** bila perlu (aturannya di kotak Perhatikan).", "tgl"),
                S("Tekan tombol simpan pada formulir itu.", None),
            ]),
            ("fig", "UI-003-edit-link", "Formulir edit yang terbuka di bawah baris tautan.",
             [("slug", "Slug"), ("status", "Status"), ("tgl", "Tanggal kedaluwarsa")], "auto"),
        ],
        hasil="Muncul pesan bahwa perubahan berhasil disimpan dan tercatat di log audit. Bila tujuan baru perlu peninjauan, pesan "
              "menyebut bahwa tujuan baru **menunggu persetujuan** dan tautan tetap memakai tujuan lama.",
        perhatikan=[
            "**Arti status:** **Draf** (belum terbit), **Menunggu Persetujuan**, **Aktif** (bisa dibuka), **Ditangguhkan** (dihentikan sementara), **Kedaluwarsa** (lewat tanggal berakhir, tidak bisa dibuka), **Diarsipkan** (permanen).",
            "**Hapus** pada baris tautan sebenarnya **mengarsipkan** tautan. Arsip bersifat **permanen**: tidak bisa diubah atau dipulihkan, dan alamatnya tidak pernah bisa dipakai lagi.",
            "**Sembunyikan** menarik tautan dari beranda dan pencarian publik, tetapi tautan tetap bisa dibuka oleh yang tahu alamatnya. **Tampilkan** mengembalikannya.",
            "Tautan **aktif berisiko tinggi**: tanggal kedaluwarsa hanya boleh **dimajukan** (dipercepat), tidak boleh dikosongkan. Memperpanjang hanya bisa oleh penyetuju yang bukan pengaju tujuan itu.",
            "Mengganti slug membuat alamat lama tidak berlaku. Jangan lakukan setelah alamat dicetak.",
            "Tujuan baru berisiko rendah pada tautan aktif langsung berlaku. Tujuan baru berisiko sedang atau tinggi menjadi usulan baru.",
        ],
        gagal=[
            "**“Tautan tidak ditemukan atau bukan milik akun Anda.”** Tautan itu dibuat orang lain atau tidak ada. Petugas unit hanya boleh mengubah tautan buatan sendiri.",
            "**“Tautan yang diarsipkan bersifat permanen dan tidak dapat diubah.”** Buat tautan baru bila perlu.",
            "**“Tanggal kedaluwarsa tidak valid.”** Pilih hari ini atau sesudahnya.",
            "**“Perpanjangan kedaluwarsa tautan risiko tinggi… harus dilakukan peninjau independen.”** Hubungi penyetuju.",
            "**“Tanggal kedaluwarsa… tidak dapat dihapus.”** Untuk tautan aktif berisiko tinggi tanggal tidak boleh dikosongkan.",
            "**“Akses ditolak: akun Anda tidak memiliki izin…”** Peran Anda tidak boleh melakukan aksi itu (misalnya Editor tidak boleh mengarsipkan).",
        ],
        extra_figs=[("UI-003-links", "Daftar Tautan milik admin (Pemilik Platform): memperlihatkan tautan semua pembuat.",
                     [(1, "Kolom pencarian"), (2, "Tabel daftar tautan")], "auto")],
    )

    # ===================================================================================== Bab 11 QR
    d.h1("Kode QR")
    d.p("**Kode QR** adalah kotak berpola yang bisa dipindai dengan kamera ponsel untuk membuka tautan. Kode QR di aplikasi "
        "ini membawa **tautan pendek**, bukan alamat panjang, dan berlogo lambang daerah. Karena itu Anda bisa mengubah tujuan "
        "tanpa mencetak ulang QR.")
    d.task(
        tujuan="Mengunduh kode QR sebuah tautan untuk dicetak atau dipasang di media.",
        siapa="Pemegang izin kode QR: %s." % rl("qr.generate_public"),
        sebelum=["Tautan sudah berstatus **Aktif**."],
        blocks=[
            ("steps", [
                S("Buka **Daftar Tautan** dan cari tautannya.", None),
                S("Tekan **Lihat QR** di bawah slug tautan itu. Halaman **Pratinjau & Unduh Kode QR** terbuka.", None),
                S("Periksa **rincian tautan**: judul, alamat publik, dan tujuan akhir. Pastikan benar.", "rincian"),
                S("Tekan **Unduh Gambar PNG** untuk dokumen Word atau presentasi dan media sosial.", "png"),
                S("Atau tekan **Unduh Vektor SVG** untuk cetak besar seperti spanduk dan baliho, karena tetap tajam saat diperbesar.", "svg"),
            ]),
            ("fig", "UI-007-qr-code", "Halaman pratinjau dan unduh kode QR.",
             [("rincian", "Rincian tautan"), ("png", "Tombol Unduh Gambar PNG"), ("svg", "Tombol Unduh Vektor SVG")], "auto"),
        ],
        hasil="Berkas gambar QR tersimpan di folder unduhan peramban Anda.",
        perhatikan=[
            "**Uji dulu.** Pindai QR dengan dua ponsel berbeda dan pastikan membuka tujuan yang benar sebelum mencetak banyak.",
            "Saran praktis (bukan aturan sistem): cetak minimal sekitar 2,5 cm persegi, kontras gelap di atas terang, dan beri ruang kosong di sekeliling kode.",
            "Jangan memotong atau menutup bagian QR, juga jangan menambahkan hiasan di atasnya.",
            "Cetak hanya setelah tautan **Aktif**. QR tautan yang belum terbit atau sudah ditangguhkan tidak membawa pemindai ke tujuan.",
        ],
        gagal=[
            "**Halaman tidak ditemukan saat membuka QR.** Tautan itu bukan milik Anda (petugas unit hanya bisa membuka QR tautan buatan sendiri) atau sudah tidak ada.",
            "**QR dipindai tetapi muncul halaman “tidak ditemukan”.** Tautan belum aktif, kedaluwarsa, atau ditangguhkan.",
        ],
    )

    # ===================================================================================== Bab 12 Sisi publik
    d.h1("Yang dilihat masyarakat")
    d.p("Bab ini menunjukkan sisi publik. Anda mungkin perlu menjelaskannya kepada warga, atau memeriksa tampilan tautan yang baru terbit.")
    d.task(
        tujuan="Mencari dan membuka tautan resmi sebagai pengunjung, serta memahami halaman yang muncul.",
        siapa="Siapa saja, tanpa perlu masuk.",
        sebelum=["Alamat portal `%s` atau tautan pendek dari poster atau QR." % base],
        blocks=[
            ("steps", [
                S("Buka `%s`. **Beranda publik** memuat daftar tautan resmi yang berstatus Aktif dan bervisibilitas Publik." % base, None),
                S("Ketik kata kunci pada **kotak pencarian**, misalnya “promo”.", "kotak"),
                S("Tekan **Cari Tautan**. Hanya tautan yang cocok yang tampil.", "cari"),
                S("Tekan **Buka Tautan** pada tautan yang Anda inginkan.", "buka"),
                S("Bila ada tautan yang mencurigakan, tekan **Laporkan** (bab 15).", "lapor"),
            ]),
            ("fig", "UI-008-public-search", "Hasil pencarian kata kunci di beranda publik.",
             [("kotak", "Kotak pencarian"), ("cari", "Tombol Cari Tautan"), ("buka", "Hasil pencarian")], "auto"),
            ("fig", "UI-008-public-home", "Beranda publik. Penanda 5 menunjuk tombol Laporkan di menu atas.",
             [("lapor", "Tombol Laporkan")], None),
        ],
        hasil="Peramban membuka **halaman perantara** sekitar satu detik, lalu otomatis menuju tujuan resmi. Bila tidak berpindah, tekan **Lanjutkan ke Tujuan**.",
        perhatikan=[
            "Halaman perantara menyebut bahwa ini **Tautan Resmi Terverifikasi** milik organisasi pemilik layanan dan menampilkan alamat tujuan. Masyarakat dapat memastikan tujuan sebelum melanjutkan.",
            "Bila telemetri statistik diaktifkan pengelola, halaman perantara membaca ukuran layar perangkat; lihat bab 13.",
        ],
        gagal=[
            "**Halaman “tidak ditemukan”.** Alamat salah ketik, atau tautannya sudah kedaluwarsa, ditangguhkan, atau diarsipkan. Halaman ini sengaja tidak menyebut sebabnya dan tidak membocorkan tujuan. Cari lewat kotak pencarian di halaman itu, atau kembali ke beranda.",
        ],
        extra_figs=[
            ("UI-009-halaman-pengalihan", "Halaman perantara saat membuka tautan pendek resmi. Penanda 1 menunjuk tombol lanjut.",
             [(1, "Tombol Lanjutkan ke Tujuan")], "auto"),
            ("UI-009-status-page", "Halaman “tidak ditemukan” yang aman. Penanda 1 menunjuk judul status.",
             [(1, "Judul status 404")], "auto"),
            ("UI-008-public-mobile", "Beranda publik di layar ponsel.", [(1, "Kotak pencarian")], None),
        ],
    )

    # ===================================================================================== Bab 13 Analitik
    d.h1("Statistik klik")
    d.task(
        tujuan="Melihat berapa kali tautan dibuka dan dari perangkat apa, untuk menilai jangkauan kampanye.",
        siapa="Pemegang izin statistik: %s. Petugas unit hanya melihat statistik tautan **buatan sendiri**." % rl("analytics.view"),
        sebelum=["Tautan sudah aktif dan pernah dibuka."],
        blocks=[
            ("steps", [
                S("Pilih **Analitik Klik** di menu samping.", None),
                S("Baca **kartu ringkasan**: total klik, pengunjung terverifikasi, klik bot yang disaring, dan keterangan batas privasi.", "kartu"),
                S("Gunakan **kolom pencarian** untuk mencari tautan tertentu.", "cari"),
                S("Lihat **tabel statistik harian** per tautan.", "tabel"),
                S("Tekan **Analitik Detail** pada satu tautan untuk melihat rinciannya.", "detail"),
            ]),
            ("fig", "UI-010-analytics", "Halaman Analitik Klik.",
             [("kartu", "Kartu ringkasan"), ("cari", "Kolom pencarian"), ("tabel", "Tabel statistik harian"), ("detail", "Tombol Analitik Detail")], "auto"),
            ("steps", [
                S("Pada halaman detail, baca sebaran **sistem operasi**, **peramban**, **tipe perangkat**, dan **kota**.", "sebaran"),
                S("Tekan **Ekspor CSV** bila ingin mengolah angka di Excel.", "csv"),
                S("Tekan **Kode QR** untuk membuka kode QR tautan itu.", "qrbtn"),
            ]),
            ("fig", "UI-010-detail-analytics", "Analitik detail satu tautan.",
             [("sebaran", "Kartu ringkasan"), ("csv", "Tombol Ekspor CSV"), ("qrbtn", "Tombol Kode QR")], "auto"),
        ],
        hasil="Angka klik harian dan sebaran perangkat tampil. Tautan baru butuh waktu sebelum angkanya terlihat.",
        perhatikan=[
            "**Klik bukan orang.** Satu orang bisa mengeklik berkali-kali, dan klik tidak berarti seseorang sudah dilayani. Jangan menyebut klik sebagai “jumlah orang”.",
            "**Privasi.** Statistik tidak mencatat nama atau identitas pengunjung. Angka harian yang kurang dari **%d** ditampilkan sebagai **“<%d”** supaya kelompok kecil tidak bisa dikenali." % (cfg["k"], cfg["k"]),
            "**Telemetri bersifat pilihan (opt-in).** Catatan per kunjungan (perangkat, kota) hanya terkumpul bila pengelola server menyalakannya; bawaannya **mati**. Bila menyala, alamat IP **disamarkan** (IPv4 dipotong sampai blok /24, IPv6 sampai /48), sumber rujukan dipangkas, dan catatan dihapus setelah **%d hari**. Statistik harian disimpan %d bulan." % (cfg["retensi_log_hari"], cfg["retensi_harian_bulan"]),
            "Bila peramban pengunjung menolak izin lokasi atau ukuran layar, angkanya tidak dicatat. Itu wajar.",
        ],
        gagal=[
            "**Halaman tidak ditemukan pada analitik detail.** Tautan bukan milik Anda atau tidak ada.",
            "**Angka masih nol.** Tautan belum pernah dibuka, belum aktif, atau telemetri per-kunjungan sedang mati.",
        ],
    )

    # ===================================================================================== Bab 14 Tangguhkan
    d.h1("Menangguhkan tautan darurat dan memulihkan")
    d.p("**Menangguhkan** berarti menghentikan tautan **seketika** tanpa menghapusnya. Lakukan bila tautan berbahaya, salah "
        "sasaran, atau memuat data yang tidak boleh terbuka. Tautan ditangguhkan bisa dipulihkan setelah dinyatakan aman.")
    d.task(
        tujuan="Menghentikan tautan bermasalah dengan cepat, lalu mengaktifkannya kembali bila sudah aman.",
        siapa="Pemegang izin menangguhkan: %s. Memulihkan: %s." % (rl("links.suspend"), rl("links.reinstate")),
        sebelum=["Anda sudah memastikan masalahnya (lihat bab 15 untuk laporan masyarakat)."],
        blocks=[
            ("steps", [
                S("Pilih **Persetujuan** di menu samping, lalu buka tab **Tautan Aktif**.", "tab"),
                S("Cari tautan yang bermasalah di tabel.", "tabel"),
                S("Tekan **Tangguhkan Darurat** pada barisnya. Konfirmasi bila diminta.", "tangguh"),
            ]),
            ("fig", "UI-006-approvals-aktif", "Tab Tautan Aktif dengan tombol Tangguhkan Darurat.",
             [("tab", "Tab Tautan Aktif"), ("tabel", "Tabel tautan aktif"), ("tangguh", "Tombol Tangguhkan Darurat")], "auto"),
            ("steps", [
                S("Untuk memulihkan, buka tab **Tautan Ditangguhkan**.", "tabsusp"),
                S("Tekan tombol **Pulihkan Tautan** pada baris tautan yang sudah dinyatakan aman.", None),
            ]),
            ("fig", "UI-006-approvals-ditangguhkan", "Tab Tautan Ditangguhkan.",
             [("tabsusp", "Tab Tautan Ditangguhkan")], "auto"),
        ],
        hasil="Muncul pesan bahwa tautan **ditangguhkan darurat**. Pengunjung yang membuka tautan itu melihat halaman “tidak ditemukan”. Setelah dipulihkan, tautan kembali aktif.",
        perhatikan=[
            "Menangguhkan **tidak menghapus** tautan. Menghapus (arsip) bersifat permanen dan tidak sama dengan menangguhkan.",
            "Beri tahu pemilik tautan dan catat alasan penangguhan (misalnya di catatan resolusi laporan, bab 15).",
            "Kode QR dan tautan yang sudah tersebar berhenti bekerja selama ditangguhkan.",
        ],
        gagal=[
            "**“Gagal menangguhkan tautan.”** Tautan mungkin sudah diarsipkan atau sudah ditangguhkan orang lain. Muat ulang halaman.",
            "**“Gagal memulihkan tautan.”** Hanya tautan berstatus **Ditangguhkan** yang bisa dipulihkan.",
            "**Tombol tidak ada.** Peran Anda tidak memegang izin itu.",
        ],
    )

    # ===================================================================================== Bab 15 Laporan
    d.h1("Laporan masyarakat dan penanganannya")
    d.h2("A. Masyarakat melaporkan tautan bermasalah")
    d.task(
        tujuan="Memberi tahu pengelola layanan tentang tautan yang berbahaya, salah, atau tidak boleh terbuka.",
        siapa="Siapa saja, tanpa perlu masuk.",
        sebelum=["Alamat tautan yang dilaporkan (slug).", "Uraian singkat masalahnya."],
        blocks=[
            ("steps", [
                S("Buka `%s`, atau tekan **Laporkan** di beranda atau di samping tautan yang bersangkutan." % lapor_url, None),
                S("**Langkah 1:** cari tautan yang bermasalah pada kolom pencarian, lalu tekan **Cari Tautan**.", "cari"),
            ]),
            ("fig", "UI-018-abuse-report", "Halaman Laporkan Penyalahgunaan, Langkah 1.",
             [("cari", "Kolom pencarian tautan")], "auto"),
            ("steps", [
                S("**Langkah 2:** periksa kolom **slug yang dilaporkan**.", "slug"),
                S("Pilih **penyebab laporan**: tidak untuk publik atau rahasia, phishing atau penipuan, salah sasaran atau informasi salah, atau penyebab lain.", "penyebab"),
                S("Tulis **uraian masalah** (5 sampai 1.000 karakter) dengan jelas.", "uraian"),
                S("Isi kontak Anda bila bersedia dihubungi (**boleh dikosongkan**).", None),
                S("Jawab **soal hitung** anti-spam.", "hitung"),
                S("Tekan **Kirim Laporan**.", "kirim"),
            ]),
            ("fig", "UI-018-abuse-report-form", "Formulir laporan.",
             [("slug", "Slug yang dilaporkan"), ("penyebab", "Pilihan penyebab laporan"), ("uraian", "Uraian masalah"),
              ("hitung", "Soal hitung anti-spam"), ("kirim", "Tombol Kirim Laporan")], "auto"),
        ],
        hasil="Layar menampilkan konfirmasi dengan **nomor laporan**. Administrator akan menindaklanjuti.",
        perhatikan=[
            "**Jangan menulis data pribadi** (nama, NIK, nomor identitas lain) pada uraian laporan.",
            "Kontak pelapor bersifat pilihan. Bila diisi, hanya peninjau berwenang yang dapat melihatnya.",
        ],
        gagal=["**Pesan bahwa deskripsi terlalu singkat atau slug tidak ditemukan.** Periksa slug dan tulis uraian minimal 5 karakter.",
               "**Soal hitung salah.** Hitung ulang."],
        extra_figs=[("UI-018-abuse-report-terkirim", "Konfirmasi laporan terkirim. Penanda 1 menunjuk kotak konfirmasi dan nomor laporan.",
                     [(1, "Kotak konfirmasi laporan terkirim")], "auto")],
    )
    d.h2("B. Admin menangani laporan (triase)")
    d.task(
        tujuan="Memeriksa laporan masyarakat dan mengambil tindakan pada tautan yang dilaporkan.",
        siapa="Pemegang izin triase laporan: %s. Petugas lain hanya melihat laporan atas tautan buatan sendiri, **tanpa** kontak pelapor, dan tidak dapat menindaklanjuti." % rl("abuse_reports.triage"),
        sebelum=["Spanduk merah “laporan masuk” di dasbor, atau buka menu **Laporan Masuk**."],
        blocks=[
            ("steps", [
                S("Pilih **Laporan Masuk** di menu samping.", None),
                S("Lihat **hitungan laporan** per status di bagian atas.", "hitung"),
                S("Gunakan **filter** bila perlu, lalu baca **tabel laporan**: tautan, penyebab, dan uraian.", "tabel"),
                S("Periksa sendiri tautan yang dilaporkan, termasuk tujuannya.", None),
                S("Tekan **Triase Laporan**. Pilih aksi: **Mulai Investigasi**, **Sembunyikan** dari publik, **Tangguhkan**, **Arsipkan**, atau **Tolak/Abaikan** bila tautan terbukti aman.", "triase"),
                S("Tulis **catatan resolusi** (alasan tindakan), lalu tekan **Eksekusi Triase**.", None),
            ]),
            ("fig", "UI-018-admin-reports", "Halaman Laporan Masuk untuk admin.",
             [("hitung", "Hitungan laporan per status"), ("tabel", "Tabel laporan"), ("triase", "Tombol Triase Laporan")], "auto"),
        ],
        hasil="Status laporan berubah dan tindakan pada tautan (bila ada) berlaku seketika. Tindakan tercatat di log audit.",
        perhatikan=[
            "**Arsipkan permanen.** Pilih arsip hanya bila tautan memang tidak akan dipakai lagi. Untuk menghentikan sementara, pilih **Tangguhkan**.",
            "Pilih **Mulai Investigasi** bila masih memeriksa; laporan baru dianggap selesai setelah ada tindakan atau penolakan.",
            "Catatan resolusi harus jelas bagi pemeriksa di kemudian hari. Jangan menulis data pribadi.",
            "Untuk tautan berbahaya yang mendesak, boleh langsung memakai **Tangguhkan Darurat** (bab 14).",
        ],
        gagal=["**Tombol Triase tidak ada.** Peran Anda tidak memegang izin triase.", "**Laporan tidak terlihat.** Petugas unit hanya melihat laporan atas tautan buatannya sendiri."],
    )

    # ===================================================================================== Bab 16 Pengguna & unit
    d.h1("Pengguna dan unit (admin)")
    d.task(
        tujuan="Mendaftarkan petugas baru, mengubah data atau peran akun, mengatur MFA, dan menangguhkan akun.",
        siapa="Pemegang izin mengundang pengguna: %s." % rl("users.invite"),
        sebelum=["Permohonan tertulis dari atasan petugas (nama, surel kerja, unit, peran).", "Pastikan permohonan sesuai kebutuhan tugas (prinsip hak akses secukupnya)."],
        blocks=[
            ("steps", [
                S("Pilih **Pengguna** di menu samping.", None),
                S("Tekan **Tambah Petugas Baru**. Formulir pendaftaran terbuka.", "tambah"),
                S("Isi **Nama petugas** dan **Email kerja**.", "nama"),
                S("Pilih **Unit organisasi** dan **Peran** petugas. Beri peran serendah yang memadai. Daftar peran hanya memuat peran yang boleh Anda berikan; Admin Unit hanya dapat memberi peran dalam batas wewenangnya.", "unit"),
                S("Isi **kata sandi sementara** (minimal 8 karakter). Bila dikosongkan, sistem membuatkan.", None),
                S("Pilih **status MFA** (bawaan: nonaktif). Bila diaktifkan, layar berikutnya menampilkan **kunci rahasia MFA** untuk petugas.", None),
                S("Tekan tombol simpan.", "simpan"),
            ]),
            ("fig", "UI-012-user-add", "Formulir Daftarkan Akun Petugas Baru.",
             [("nama", "Nama petugas"), ("nama", "Email kerja"), ("unit", "Unit organisasi"), ("unit", "Peran"), ("simpan", "Tombol simpan")], "auto"),
        ],
        hasil="Layar menampilkan **surel dan kata sandi awal** (serta kunci MFA bila MFA diaktifkan). Catat saat itu juga dan serahkan **langsung** kepada petugas. "
              "Bila Anda memilih peran sensitif (lihat kotak Perhatikan), akun dibuat tetapi tampil kotak kuning **“Akun dibuat: peran … menunggu persetujuan pihak kedua”** dan akun belum memiliki peran aktif.",
        perhatikan=[
            "Serahkan kata sandi awal secara langsung atau lewat pesan pribadi. **Jangan** lewat grup percakapan.",
            "**Edit dan Sandi** mengubah data akun atau mengatur ulang kata sandi. **Nonaktifkan MFA** atau **Aktifkan MFA** dipakai bila ponsel petugas hilang atau diganti.",
            "**Tangguhkan** akun bila petugas pindah tugas atau purna. Akun Pemilik Platform dilindungi (MFA wajib, tidak bisa dimatikan).",
            "**Cakupan unit.** Daftar Pengguna hanya memuat akun dalam cakupan Anda. Admin Unit hanya melihat dan mengubah akun di unitnya dan unit di bawahnya. Akun tingkat organisasi ditandai **“Akun tingkat organisasi: di luar kewenangan Admin Unit”**, dan akun Pemilik Platform ditandai **“Akun Pemilik Dilindungi”**: keduanya tidak bisa diubah dari akun Admin Unit.",
            "**Staf dasar** (peran Pengguna Staf Terautentikasi) hanya melihat **akunnya sendiri** di daftar ini dan tidak dapat mengubah akun rekan.",
            "**Peran sensitif tidak langsung aktif.** Memilih Admin Utama, Penyetuju Tautan, atau Auditor Internal / Keamanan hanya mencatat **permintaan**. Peran baru berlaku setelah akun lain yang berwenang menyetujuinya di menu **Peran & Izin** (bab 17). Pemohon tidak dapat menyetujui permintaannya sendiri, dan peran akun yang sudah ada tidak berubah selama permintaan menunggu. Tindakan ini berlaku juga bagi Admin Utama dan Pemilik Platform.",
        ],
        gagal=[
            "**Data formulir tidak lengkap atau tidak valid.** Nama minimal 2 karakter, surel valid, kata sandi minimal 8 karakter.",
            "**Surel sudah terdaftar.** Gunakan surel lain atau cari akun yang sudah ada.",
            "**“Akses Ditolak: akun Anda tidak berwenang atas tindakan ini atau pengguna tersebut berada di luar cakupan unit Anda.”** Peran Anda tidak memegang izin itu, atau akun yang dituju di luar unit Anda. Tidak ada perubahan yang tersimpan.",
        ],
        extra_figs=[("UI-012-user-management", "Daftar pengguna dengan tombol aksi per akun.",
                     [(1, "Tombol Tambah Petugas Baru"), (2, "Tombol Edit dan Sandi")], "auto")],
    )
    d.h2("Melihat susunan unit")
    d.p("Menu **Unit Organisasi** menampilkan susunan organisasi Anda; data bawaan memuat %d unit. "
        "Admin Utama dan Pemilik Platform melihat seluruh susunan; Admin Unit hanya melihat unitnya dan unit di bawahnya. Formulir menambah unit (isi **nama**, **kode**, dan **unit induk**, lalu simpan) hanya tampil bagi pemegang izin membuat unit, yaitu tingkat organisasi." % units["total"])
    d.fig("UI-013-unit-hierarchy", "Hierarki unit organisasi.", [(1, "Kolom pencarian"), (2, "Tabel hierarki unit")], "auto")
    d.box("perhatikan", "Perhatikan", ["Memindahkan atau menambah unit mengubah cakupan hak akses petugas. Lakukan hanya atas keputusan pimpinan dan catat dasarnya."])

    # ===================================================================================== Bab 17 Peran, kebijakan, inspektur
    d.h1("Peran, kebijakan, dan inspektur akses")
    d.p("Bab ini membahas tiga menu kelompok **IAM & Keamanan**. Daftar peran dan daftar kebijakan hanya dibaca; mengubah peran atau "
        "kebijakan tidak dilakukan dari layar ini pada versi %s. Yang dapat Anda kerjakan di sini: memutuskan permintaan peran "
        "sensitif, menguji alamat tujuan di simulator, dan memeriksa hak akses seseorang." % ver)
    d.h2("Peran dan Izin")
    d.p("Menampilkan %d peran bawaan dengan jumlah izin dan **pengguna aktif**, serta katalog %d izin. Jumlah pengguna aktif "
        "dihitung dalam cakupan Anda: Admin Unit hanya menghitung penugasan di unitnya. Di atas daftar peran, pemegang izin "
        "memutuskan permintaan peran tampil bagian **Permintaan Peran Menunggu Persetujuan**." % (n_roles, c["n_perms"]))
    d.task(
        tujuan="Menyetujui atau menolak permintaan pemberian peran sensitif yang diajukan akun lain (persetujuan pihak kedua).",
        siapa="Pemegang izin menyetujui permintaan peran: %s. Pemohon dan pengguna yang menjadi target permintaan **tidak boleh** memutuskannya." % rl("user_roles.approve_request"),
        sebelum=[
            "Ada permintaan yang menunggu. Pemohon melihat kotak kuning “menunggu persetujuan pihak kedua” di menu Pengguna (bab 16).",
            "Permohonan tertulis atasan petugas sudah Anda terima dan sesuai dengan permintaan di layar (lihat SOP P-04).",
        ],
        blocks=[
            ("steps", [
                S("Pilih **Peran & Izin** di menu samping.", None),
                S("Cari bagian **Permintaan Peran Menunggu Persetujuan** di atas daftar peran. Angka dalam tanda kurung adalah jumlah permintaan yang menunggu. Bagian ini hanya tampil bagi pemegang izin menyetujui permintaan peran.", "judul"),
                S("Baca tiap baris: **pemohon**, **pengguna target**, **peran** yang diminta, **cakupan**, **unit**, **waktu**, dan **alasan**. Cocokkan dengan permohonan tertulis.", "tabel"),
                S("Untuk menyetujui, tekan **Setujui** pada baris itu. Peran langsung aktif bagi pengguna target.", "setujui"),
                S("Untuk menolak, isi kolom **Alasan** (wajib, paling sedikit 3 karakter) lalu tekan **Tolak**. Tidak ada peran yang diberikan.", "alasan"),
            ]),
            ("fig", "UI-014-rbac-roles-antrean", "Antrean Permintaan Peran Menunggu Persetujuan sebagaimana dilihat penyetuju independen: satu permintaan peran Admin Utama untuk akun contoh, dengan kolom alasan serta tombol Setujui dan Tolak.",
             [("judul", "Judul antrean permintaan peran"), ("tabel", "Tabel permintaan peran"), ("setujui", "Tombol Setujui"), ("alasan", "Kolom alasan keputusan"), ("alasan", "Tombol Tolak")], "auto"),
        ],
        hasil="Muncul pesan **“Permintaan disetujui: peran kini aktif untuk pengguna target dan dicatat dalam audit trail.”** atau "
              "**“Permintaan ditolak: tidak ada peran yang diberikan.”** Baris itu hilang dari daftar, dan keputusan tercatat di log audit.",
        perhatikan=[
            "**Dua orang berbeda.** Pada baris yang Anda ajukan sendiri tertulis “Anda pemohon: tidak dapat memutuskan”, dan pada baris yang menjadikan Anda target tertulis “Anda pengguna target: tidak dapat memutuskan”. Pengecualian pemisahan tugas bagi admin untuk persetujuan tautan (bab 3) **tidak berlaku** di sini.",
            "Permintaan hanya menjadi peran aktif setelah disetujui. Selama menunggu, akun target tetap memakai peran lamanya; akun yang baru dibuat belum memiliki peran aktif.",
            "Layar menampilkan paling banyak 50 permintaan tertua. Selesaikan dulu yang tampil, lalu muat ulang halaman.",
        ],
        gagal=[
            "**“Ditolak: pemohon tidak dapat memutuskan permintaannya sendiri.”** Minta pihak kedua yang berwenang.",
            "**“Ditolak: pengguna target tidak dapat menyetujui pemberian peran untuk dirinya sendiri.”** Minta pihak kedua yang berwenang.",
            "**“Permintaan ini sudah diputuskan sebelumnya.”** Seseorang sudah memutuskannya. Muat ulang halaman.",
            "**“Permintaan tidak ditemukan atau berada di luar cakupan Anda.”** Muat ulang halaman; bila tetap tidak ada, hubungi pengelola teknis.",
            "**“Alasan penolakan wajib diisi (minimal 3 karakter).”** Isi kolom Alasan, lalu tekan **Tolak** lagi.",
            "**“Akses ditolak: akun Anda tidak berwenang memutuskan permintaan peran.”** Peran Anda tidak memegang izin itu.",
        ],
        extra_figs=[("UI-014-rbac-roles", "Layar Peran & Izin yang sama dilihat oleh **pemohon**: pada baris permintaannya tertulis “Anda pemohon: tidak dapat memutuskan”, tanpa tombol keputusan. Penanda 1 menunjuk kartu ringkasan, penanda 2 tabel peran di bawah antrean.",
                     [(1, "Kartu ringkasan"), (2, "Tabel peran")], "auto")],
    )
    d.h2("Kebijakan Akses")
    d.p("Menampilkan aturan akses otomatis yang berlaku, antara lain **pemisahan tugas** pembuat dan penyetuju, serta kewajiban **MFA** untuk "
        "hak istimewa. Hanya peran tertentu yang dapat membukanya; Admin Unit tidak dapat.")
    d.fig("UI-015-abac-policies", "Daftar kebijakan akses.", [(1, "Kartu ringkasan"), (2, "Tabel kebijakan")], "auto")
    d.task(
        tujuan="Menguji bagaimana sebuah alamat tujuan akan dinilai sistem sebelum dipakai pada tautan.",
        siapa="Pemegang izin menjalankan simulasi: %s." % rl("policies.simulate"),
        sebelum=["Alamat tujuan lengkap yang ingin diuji, diawali `https://`."],
        blocks=[
            ("steps", [
                S("Pilih **Kebijakan Akses** di menu samping, lalu gulir ke bagian **Simulator Evaluasi Tujuan Tautan** di bawah tabel kebijakan.", "judul"),
                S("Ketik alamat pada kolom **URL tujuan yang diuji**.", "url"),
                S("Tekan **Uji Simulasi**.", "uji"),
                S("Baca hasilnya: **Keputusan** (diizinkan, diizinkan dengan persetujuan, atau ditolak), **URL kanonik**, hasil pemeriksaan skema, aturan domain yang cocok, dan tingkat risiko.", "hasil"),
            ]),
            ("fig", "UI-015-abac-simulator", "Simulator Evaluasi Tujuan Tautan setelah alamat contoh diuji: keputusan “diizinkan dengan persetujuan” karena domain .go.id berisiko sedang.",
             [("judul", "Judul simulator"), ("url", "Kolom URL tujuan yang diuji"), ("uji", "Tombol Uji Simulasi"), ("hasil", "Hasil simulasi")], "auto"),
        ],
        hasil="Layar menampilkan keputusan beserta alasannya. Penilaian memakai aturan domain yang sama dengan pembuatan tautan (bab 7), "
              "sehingga hasilnya menggambarkan apa yang akan terjadi saat tautan disimpan.",
        perhatikan=[
            "Simulator **hanya menilai**. Alamat tidak pernah dibuka atau diakses dan tidak ada tautan yang dibuat.",
            "Bagian simulator berada di bawah tabel kebijakan, sehingga perlu menggulir halaman ke bawah.",
        ],
        gagal=[
            "**“Simulasi tidak tersedia.”** Akun Anda tidak memegang izin menjalankan simulasi.",
            "**“URL wajib diisi.”** Ketik alamat tujuan lengkap lalu tekan **Uji Simulasi** lagi.",
        ],
    )
    d.h2("Inspektur Akses")
    d.task(
        tujuan="Memeriksa mengapa seorang pengguna diizinkan atau ditolak pada suatu izin, misalnya saat ada keluhan “tombol tidak muncul”.",
        siapa="Pemegang izin memeriksa akses: %s. **Cakupan:** akun tingkat organisasi memeriksa semua pengguna aktif; Admin Unit memeriksa dirinya dan pengguna di unitnya; staf dasar hanya akunnya sendiri." % rl("access.inspect"),
        sebelum=["Nama pengguna yang diperiksa dan izin yang dipertanyakan (misalnya `links.create_draft`)."],
        blocks=[
            ("steps", [
                S("Pilih **Inspektur Akses** di menu samping. Baca catatan **Cakupan pemeriksaan Anda** di atas formulir.", None),
                S("Pilih **Pengguna subjek**.", "subjek"),
                S("Pilih **Izin yang diperiksa** dari daftar. Setiap izin disertai deskripsinya.", "izin"),
                S("Bila perlu, pilih **Unit sumber daya** (boleh dikosongkan).", None),
                S("Tekan **Periksa Hak Akses**.", "periksa"),
                S("Baca blok **Keputusan Akses Efektif**.", "hasil"),
            ]),
            ("fig", "UI-016-access-inspector", "Inspektur Akses setelah pemeriksaan: formulir di atas, hasil di bawahnya.",
             [("subjek", "Pengguna subjek"), ("izin", "Pilihan hak akses"), ("periksa", "Tombol Periksa Hak Akses"), ("hasil", "Hasil keputusan akses")], "auto"),
        ],
        hasil="Blok keputusan bertuliskan **IZINKAN** atau **TOLAK** (tulisan, bukan hanya warna), disertai kode dan penjelasan alasan, status akun, "
              "status MFA, peran yang cocok, cakupan unit, jejak evaluasi kebijakan, ringkasan pengamanan basis data, dan daftar bidang yang sengaja disembunyikan.",
        perhatikan=[
            "Hasilnya **pemeriksaan sungguhan**: dihitung saat itu juga oleh mesin otorisasi yang sama dengan sistem, berdasarkan peran, unit, dan status akun pengguna pada saat ini.",
            "Pemeriksaan bersifat hanya-baca, tetapi **setiap pemeriksaan tercatat di log audit** (aksi `access.inspect`) atas nama Anda. Periksalah hanya bila ada keperluan tugas.",
            "Kata sandi, rahasia MFA, token sesi, dan kunci API tidak pernah ditampilkan.",
        ],
        gagal=[
            "**“Pemeriksaan ditolak. Pengguna atau unit yang dipilih berada di luar cakupan akun Anda.”** Pilih pengguna dan unit dari daftar yang tersedia.",
            "**“Pemeriksaan ditolak. Akun Anda tidak memiliki izin untuk menjalankan pemeriksaan akses.”** Peran Anda tidak memegang izin itu.",
            "**“Izin tidak valid.”** Pilih salah satu izin dari daftar.",
            "**“Pemeriksaan gagal diproses.”** Coba lagi; bila berulang, hubungi administrator.",
        ],
    )

    # ===================================================================================== Bab 18 Pengaturan
    d.h1("Pengaturan (admin)")
    d.p("Menu **Pengaturan** memiliki empat tab: **Aturan Domain Tujuan**, **Impor & Ekspor CSV**, **Kunci API REST v1**, dan **Kesehatan Sistem & RLS**. "
        "Menu ini hanya dapat dibuka pemegang izin melihat kesehatan sistem (%s)." % rl("ops.health.view"))
    d.h2("Aturan domain, CSV")
    d.task(
        tujuan="Mengatur domain yang diizinkan sebagai tujuan tautan serta mengimpor atau mengekspor data tautan.",
        siapa="Membuka halaman: %s. Menambah aturan domain: %s." % (rl("ops.health.view"), rl("settings.domain_rules.manage")),
        sebelum=["Keputusan dari pimpinan tentang domain yang akan diizinkan atau diblokir."],
        blocks=[
            ("steps", [
                S("Pilih **Pengaturan** di menu samping, lalu pilih tab **Aturan Domain Tujuan**.", "tabdom"),
                S("Cari domain pada **kolom pencarian** untuk melihat apakah sudah ada.", "cari"),
                S("Baca **tabel aturan**: pola domain, tingkat risiko, dan alasannya.", "tabel"),
                S("Untuk menambah, isi **pola domain**, **jenis aturan**, dan **alasan** pada formulir di bawah tabel, lalu simpan.", None),
            ]),
            ("fig", "UI-017-settings-ops", "Pengaturan, tab Aturan Domain Tujuan.",
             [("tabdom", "Tab Aturan Domain"), ("cari", "Kolom pencarian"), ("tabel", "Tabel aturan domain")], "auto"),
        ],
        hasil="Aturan baru langsung dipakai saat tautan berikutnya dibuat atau diubah.",
        perhatikan=[
            "**Jenis aturan menentukan keamanan.** Domain berisiko **rendah** langsung terbit tanpa persetujuan independen. Hanya daftarkan domain yang benar-benar dikelola instansi pemerintah.",
            "**Impor dan Ekspor CSV**: ekspor mengunduh seluruh daftar tautan resmi; impor mengikuti struktur kolom yang tertera.",
        ],
        gagal=["**Halaman Akses Dibatasi.** Peran Anda tidak boleh membuka Pengaturan (lihat gambar di bawah).",
               "**Aturan gagal disimpan.** Periksa pola domain (huruf kecil, tanpa `https://`)."],
        extra_figs=[("UI-017-akses-dibatasi", "Halaman Akses Dibatasi untuk petugas unit yang membuka Pengaturan. Penanda 1 menunjuk pesan.",
                     [(1, "Pesan akses ditolak")], None),
                    ("UI-017-settings-csv", "Tab Impor dan Ekspor CSV.", [(1, "Tab Impor dan Ekspor CSV"), (2, "Tombol Unduh Berkas CSV")], "auto")],
    )
    d.h2("Kunci API")
    d.p("**Kunci API** dipakai untuk menghubungkan aplikasi lain (misalnya sistem informasi internal organisasi) ke layanan ini. Kunci yang dibuat dari "
        "Pengaturan berlaku di tingkat platform dan hanya bisa **membaca** (cakupan bawaan: daftar tautan internal dan statistik), dengan batas laju 60 permintaan per menit.")
    d.task(
        tujuan="Membuat kunci API baru untuk sebuah aplikasi yang akan terhubung.",
        siapa="Hanya akun tingkat organisasi yang berhak membuat kunci tingkat platform: %s. Pembukaan layar saja belum cukup (Auditor Internal / Keamanan dapat membuka Pengaturan tetapi tidak dapat membuat kunci)." % rl("api_keys.manage_scoped"),
        sebelum=[
            "Nama aplikasi yang akan terhubung (2 sampai 100 karakter) dan keputusan pimpinan tentang masa berlakunya.",
            "Tempat penyimpanan yang aman untuk kunci (kata sandi terkelola atau brankas organisasi), karena kunci hanya tampil satu kali.",
        ],
        blocks=[
            ("steps", [
                S("Pilih **Pengaturan** di menu samping, lalu pilih tab **Kunci API REST v1**.", None),
                S("Di bagian **Buat Kunci API Baru**, isi **Nama Sistem / Aplikasi Terintegrasi**.", "nama"),
                S("Isi **Masa berlaku (hari)**: bilangan bulat 1 sampai 365. Bawaannya 90 hari.", "hari"),
                S("Tekan **Generate Kunci API**.", "generate"),
            ]),
            ("fig", "UI-017-api-buat-formulir", "Formulir Buat Kunci API Baru yang sudah diisi.",
             [("nama", "Nama sistem atau aplikasi"), ("hari", "Masa berlaku (hari)"), ("generate", "Tombol Generate Kunci API")], "auto"),
            ("steps", [
                S("Pada halaman **Kunci API berhasil dibuat**, **salin kunci sekarang** dan simpan di tempat yang aman.", "rahasia"),
                S("Tekan **Kembali ke daftar Kunci API**. Kunci baru tampil di tabel dengan **prefix**, batas laju, dan tanggal kedaluwarsa.", "kembali"),
            ]),
            ("fig", "UI-017-api-kunci-baru", "Halaman Kunci API berhasil dibuat. Kunci pada gambar adalah contoh acak yang tidak berlaku.",
             [("rahasia", "Rahasia kunci"), ("rahasia", "Peringatan tampil sekali"), ("kembali", "Tombol kembali ke daftar Kunci API")], "auto"),
        ],
        hasil="Muncul halaman berisi nama, masa berlaku, dan **kunci lengkap**. Kunci ini **hanya tampil satu kali**: sistem menyimpan sidik jarinya saja (hash), tidak menyimpan kunci itu. Memuat ulang halaman atau kembali ke daftar tidak akan menampilkannya lagi.",
        perhatikan=[
            "**Salin sebelum meninggalkan halaman.** Kunci yang hilang tidak dapat dilihat ulang; buat kunci baru bila perlu.",
            "Kunci tidak pernah dikirim lewat alamat (URL), sehingga tidak masuk riwayat peramban. Jangan memotret layar atau mengirim kunci lewat grup percakapan.",
            "Pilih masa berlaku sependek yang masuk akal dan catat siapa pemilik tiap kunci.",
        ],
        gagal=[
            "**“Kunci API tidak dibuat: akun Anda tidak berhak membuat kunci API tingkat platform dengan cakupan tersebut.”** Peran Anda tidak memegang izin itu. Hubungi Admin Utama.",
            "**“Kunci API tidak dibuat: masa berlaku harus bilangan bulat 1 sampai 365 hari.”** Perbaiki kolom masa berlaku.",
            "**“Kunci API tidak dibuat: nama sistem harus 2 sampai 100 karakter.”** Perbaiki nama.",
            "**“Kunci API gagal dibuat.”** Coba lagi atau hubungi administrator.",
        ],
    )
    d.task(
        tujuan="Membaca daftar kunci API dan mencabut kunci yang bocor, tidak dipakai lagi, atau milik aplikasi yang sudah berhenti.",
        siapa="Pemilik kunci dapat mencabut kuncinya sendiri (%s). Pemegang izin mengelola kunci tingkat organisasi dapat mencabut kunci siapa pun (%s). Akun lain hanya melihat kunci miliknya." % (rl("api_keys.manage_own"), rl("api_keys.manage_scoped")),
        sebelum=[
            "Tahu kunci mana yang akan dicabut: lihat **nama aplikasi** dan **prefix** (awal kunci) pada baris tabel.",
            "Alasan pencabutan, misalnya “kunci bocor” atau “aplikasi tidak dipakai lagi”.",
        ],
        blocks=[
            ("steps", [
                S("Pilih **Pengaturan** di menu samping, lalu pilih tab **Kunci API REST v1**.", "tab"),
                S("Baca kolom **Pemilik** untuk tahu siapa yang memegang tiap kunci. Akun tingkat organisasi melihat semua kunci; akun lain hanya kunci miliknya.", "pemilik"),
                S("Pada baris kunci yang akan dicabut, bacalah **prefix** kunci, lalu lihat kolom **Pencabutan** pada baris itu.", "prefix"),
            ]),
            ("fig", "UI-017-settings-api", "Daftar Kunci API dengan kolom Pemilik dan kolom Pencabutan di sisi kanan setiap baris.",
             [("tab", "Tab Kunci API"), ("pemilik", "Kolom Pemilik"), ("prefix", "Prefix kunci"), ("prefix", "Kolom Pencabutan")], "auto"),
            ("steps", [
                S("Isi kolom **Alasan mencabut kunci** pada baris itu (5 sampai 300 karakter). Alasan inilah konfirmasinya: tidak ada jendela konfirmasi lain.", "alasan"),
                S("Tekan **Cabut**.", "cabut"),
            ]),
            ("fig", "UI-017-api-cabut", "Baris kunci yang akan dicabut dengan alasan terisi dan tombol Cabut.",
             [("alasan", "Kolom alasan pencabutan"), ("cabut", "Tombol Cabut")], "auto"),
        ],
        hasil="Muncul banner **“Kunci API berhasil dicabut. Kunci itu tidak dapat dipakai lagi.”**, jumlah **Kunci Terdaftar** berkurang satu, dan kunci itu hilang dari daftar. Pencabutan tercatat di log audit (`api_keys.revoked`).",
        perhatikan=[
            "Pencabutan **berlaku seketika dan tidak dapat dibatalkan**. Aplikasi yang memakai kunci itu langsung ditolak; buat kunci baru bila masih diperlukan.",
            "Jika kunci bocor, cabut dulu, baru selidiki. Catat waktu dan beri tahu pengelola teknis.",
        ],
        gagal=[
            "**“Kunci API tidak dicabut: alasan pencabutan wajib diisi, 5 sampai 300 karakter.”** Perbaiki kolom alasan.",
            "**“Kunci API tidak dicabut: akun Anda tidak berhak mencabut kunci tersebut.”** Anda bukan pemilik kunci dan tidak memegang izin mengelola kunci tingkat organisasi.",
            "**“Kunci API tidak dicabut: kunci tidak ditemukan atau bukan milik Anda.”** Muat ulang halaman; mungkin kunci sudah dicabut orang lain.",
        ],
        extra_figs=[("UI-017-api-dicabut", "Setelah pencabutan: banner konfirmasi di bagian atas dan daftar yang tinggal dua kunci.",
                     [(1, "Banner konfirmasi pencabutan"), (2, "Tabel kunci API")], "auto")],
    )
    d.h2("Kesehatan sistem")
    d.p("Tab **Kesehatan Sistem & RLS** membaca keadaan pengaman basis data **langsung dari database setiap kali halaman dibuka**. Tulisan baik tidak pernah "
        "dianggap: sebuah kartu hanya bertuliskan **SEHAT** atau **TERISOLASI** bila semua pemeriksaan yang terkait benar-benar lulus.")
    d.fig("UI-017-settings-health", "Tab Kesehatan Sistem & RLS, bagian atas: empat kartu dan tabel hasil pemeriksaan postur. Penanda 2 menunjuk kartu Status Postur Sistem, penanda 3 tabel pemeriksaan.",
          [(1, "Tab Kesehatan Sistem"), (2, "Status postur sistem"), (3, "Tabel pemeriksaan postur")], "auto")
    d.fig("UI-017-settings-health-rincian", "Bagian bawah tab yang sama: Rincian Isolasi Peran Database menjelaskan fungsi tiap peran database. Penanda 1 menunjuk judul rincian; daftar peran berada tepat di bawahnya.",
          [(1, "Rincian isolasi peran database")], "auto")
    d.table(["Kartu", "Arti"], [
        ["**Status Postur Sistem**", "**SEHAT** bila semua pemeriksaan pada tabel di bawah kartu lulus. Bila ada yang gagal, tertulis **PERLU PERHATIAN** dan pemeriksaan yang gagal disebut namanya."],
        ["**Proteksi RLS Tabel**", "Jumlah tabel yang terlindungi penuh dibanding semua tabel (misalnya 29 / 29). Tabel yang belum terlindungi disebut namanya."],
        ["**Separasi Peran DB**", "**TERISOLASI** bila peran basis data aplikasi dan peran publik tidak memiliki hak berlebih. Bila tidak, tertulis **TIDAK AMAN**."],
        ["**Mesin PostgreSQL**", "Versi server yang terbaca langsung dari basis data."],
    ])
    d.box("perhatikan", "Perhatikan", [
        "Bila laporan tidak dapat dibaca, setiap kartu bertuliskan **TIDAK TERSEDIA**. Itu bukan berarti sistem sehat.",
        "Jika kartu bertuliskan **PERLU PERHATIAN**, **TIDAK AMAN**, atau **TIDAK TERSEDIA**, catat waktu dan tangkapan layar, lalu laporkan ke pengelola teknis. Jangan memperbaiki sendiri.",
    ])

    # ===================================================================================== Bab 19 Log audit & keluar
    d.h1("Log audit")
    d.p("**Log audit** adalah catatan setiap perubahan penting: siapa, kapan, dan apa. Catatan tidak bisa disunting. Setiap "
        "catatan **disegel dengan catatan sebelumnya** (rantai hash). Bila ada yang mencoba mengubah catatan lama, rantai "
        "menjadi tidak sah dan terdeteksi.")
    d.task(
        tujuan="Memeriksa riwayat perubahan dan memastikan catatan tidak diubah.",
        siapa="Membuka log dan melihat status integritasnya: %s. Admin Unit hanya melihat peristiwa di unitnya. Kartu integritas di dasbor (bab 6) hanya untuk pemegang izin memverifikasi rantai: %s." % (rl("audit.view"), rl("audit.verify_chain")),
        sebelum=["Tahu apa yang dicari (misalnya nama tautan atau tanggal)."],
        blocks=[
            ("steps", [
                S("Pilih **Log Audit** di menu samping.", None),
                S("Baca **Status Integritas**. Rantai dihitung ulang **setiap halaman dibuka**; tulisan **VALID** hanya muncul bila perhitungan itu selesai dan seluruh catatan cocok.", "status"),
                S("Tekan **Verifikasi Ulang Rantai** untuk memuat dan menghitung ulang saat itu juga.", "verif"),
                S("Cari peristiwa lewat **kolom pencarian**, lalu baca **tabel peristiwa**. Tiap baris punya lencana **Terverifikasi** atau **Tidak terverifikasi**.", "cari"),
            ]),
            ("fig", "UI-011-audit-trail", "Halaman Log Audit dengan status VALID setelah rantai dihitung ulang.",
             [("status", "Status integritas"), ("verif", "Tombol Verifikasi Ulang Rantai"), ("cari", "Kolom pencarian"), (4, "Tabel peristiwa audit")], "auto"),
        ],
        hasil="Status integritas tampil bersama jumlah peristiwa yang diperiksa dan daftar peristiwa beserta cap hash.",
        perhatikan=[
            "Log audit hanya **dibaca**. Jangan berusaha mengubahnya.",
            "Gunakan log untuk menelusuri kejadian, bukan untuk menilai orang tanpa konteks.",
            "Status bukan angka tetap. **VALID** berarti rantai baru saja dihitung ulang dan cocok. Bila verifikasi tidak dapat dijalankan, layar menulis **TIDAK DAPAT DIVERIFIKASI** (status tidak diketahui), bukan VALID.",
            "Hasil rantai selalu dihitung atas **seluruh** catatan, walaupun daftar yang tampil dibatasi pada unit Anda.",
        ],
        gagal=[
            "**Status “RANTAI RUSAK”.** Layar menyebut nomor peristiwa pertama yang tidak cocok; peristiwa sejak nomor itu berlencana **Tidak terverifikasi** dan tidak dapat dipercaya. Hentikan perubahan data, catat waktu dan tampilan layar, dan segera laporkan ke Admin Utama dan pengelola teknis. Jangan memperbaiki sendiri.",
            "**Status “TIDAK DAPAT DIVERIFIKASI”.** Muat ulang halaman. Bila tetap sama, laporkan ke Auditor Internal / Keamanan atau pengelola teknis.",
        ],
    )

    d.h1("Keluar dari aplikasi")
    d.task(
        tujuan="Mengakhiri sesi agar orang lain tidak bisa memakai akun Anda.",
        siapa="Semua petugas.",
        sebelum=["Perubahan Anda sudah tersimpan."],
        blocks=[
            ("steps", [
                S("Lihat bagian bawah **menu samping**.", None),
                S("Tekan **Keluar Sesi**.", "keluar"),
            ]),
            ("fig", "UI-002-dasbor-petugas", "Tombol Keluar Sesi di bagian bawah menu samping.",
             [("keluar", "Tombol Keluar Sesi")], "auto"),
        ],
        hasil="Sesi berakhir dan Anda kembali ke halaman masuk.",
        perhatikan=["Sesi juga berakhir sendiri bila Anda diam selama %d menit atau setelah %d jam sejak masuk. Perubahan yang belum disimpan akan hilang." % (cfg["sesi_diam_menit"], cfg["sesi_maks_menit"] // 60),
                    "Tutup tab peramban setelah keluar bila memakai komputer bersama."],
        gagal=["**Kembali ke halaman masuk tiba-tiba.** Sesi habis. Masuk lagi (bab 5)."],
    )

    # ===================================================================================== FAQ
    d.h1("Tanya jawab")
    faq = [
        ("Siapa yang boleh membuat tautan?", "Petugas yang perannya memegang izin membuat tautan (lihat tabel di bab 3). Masyarakat tidak bisa membuat tautan."),
        ("Berapa lama tautan berlaku?", "Tanpa tanggal kedaluwarsa, tautan berlaku terus. Tidak ada batas maksimum lama kedaluwarsa. Untuk tujuan berisiko tinggi, tanggal kedaluwarsa **wajib**."),
        ("Bisakah tujuan diubah tanpa mengganti QR?", "Bisa. Ubah **URL tujuan** lewat **Edit**. Bila tujuan baru berisiko sedang atau tinggi, ia menunggu persetujuan dan tautan tetap memakai tujuan lama sementara."),
        ("Saya menekan Hapus, apakah bisa dikembalikan?", "Tidak. **Hapus** mengarsipkan tautan secara **permanen**. Untuk menghentikan sementara, gunakan **Tangguhkan Darurat**."),
        ("Mengapa tautan saya tidak muncul di beranda publik?", "Penyebab umum: statusnya belum **Aktif** (masih Draf atau menunggu persetujuan), visibilitasnya **Tersembunyi**, sudah kedaluwarsa, atau ditangguhkan."),
        ("Mengapa saya tidak bisa menyetujui tautan saya sendiri?", "Itu aturan **pemisahan tugas**. Orang lain harus memeriksa. Pengecualian hanya untuk Pemilik Platform dan Admin Utama, dan tercatat di log audit."),
        ("Tombol Setujui tidak ada, mengapa?", "Peran Anda tidak memegang izin menyetujui, atau usulan itu buatan Anda sendiri."),
        ("Apakah statistik mencatat siapa yang mengeklik?", "Tidak ada nama atau identitas. Angka kecil disamarkan (kurang dari %d). Catatan per kunjungan hanya ada bila telemetri dinyalakan pengelola, dan alamat IP disamarkan." % cfg["k"]),
        ("Apa itu telemetri dan apakah aktif?", "Pencatatan tambahan per kunjungan (jenis perangkat, kota). Sifatnya **opt-in** dan **mati** secara bawaan. Tanyakan status ke Admin Utama."),
        ("Berapa lama saya bisa tetap masuk?", "Paling lama %d jam, dan berakhir bila diam %d menit." % (cfg["sesi_maks_menit"] // 60, cfg["sesi_diam_menit"])),
        ("Bagaimana melaporkan tautan mencurigakan?", "Buka `%s` atau tekan **Laporkan** di beranda publik, lalu ikuti bab 15." % lapor_url),
        ("Bolehkah memakai bit.ly atau penyingkat lain sebagai tujuan?", "Tidak. Penyingkat tautan lain dilarang dan akan ditolak."),
        ("Saya lupa kata sandi atau kode MFA hilang.", "Hubungi admin unit Anda atau Admin Utama untuk mengatur ulang (bab 16)."),
        ("Bisakah dipakai lewat ponsel?", "Halaman publik nyaman di ponsel. Panel admin disarankan dari komputer atau laptop."),
        ("Apakah ada pemberitahuan ke surel bila ada usulan baru?", "Tidak. Beri tahu penyetuju secara langsung atau lewat pesan internal."),
        ("Mengapa daftar Pengguna atau Log Audit saya hanya menampilkan sebagian data?", "Menu itu dibatasi pada cakupan unit Anda. Admin Unit hanya melihat akun, unit, dan peristiwa audit di unitnya dan unit di bawahnya. Staf dasar hanya melihat akunnya sendiri."),
        ("Saya memberi peran Penyetuju, tetapi petugas itu belum bisa menyetujui. Mengapa?", "Peran sensitif (Admin Utama, Penyetuju Tautan, Auditor Internal / Keamanan) hanya berlaku setelah akun lain yang berwenang menyetujuinya di menu Peran & Izin. Sampai itu, layar Pengguna menampilkan kotak kuning “menunggu persetujuan pihak kedua” dan peran lama petugas tidak berubah (bab 17)."),
        ("Kunci API sudah saya buat, tetapi saya lupa menyalinnya. Bisakah dilihat lagi?", "Tidak. Kunci hanya tampil satu kali saat dibuat dan sistem hanya menyimpan sidik jarinya. Buat kunci baru dan simpan dengan aman (bab 18)."),
        ("Kunci API bocor atau tidak dipakai lagi. Bagaimana mematikannya?", "Cabut dari Pengaturan, tab Kunci API REST v1: isi alasan pada baris kunci lalu tekan Cabut. Kunci langsung tidak berlaku dan pencabutan tercatat di log audit (bab 18)."),
        ("Mengapa dasbor bertuliskan BELUM DIVERIFIKASI pada Integritas Log Audit?", "Akun Anda tidak memegang izin memverifikasi rantai audit, sehingga sistem tidak mengklaim apa pun. Pemegang izin itu melihat TERVERIFIKASI, RANTAI RUSAK, atau status lain sesuai hasil perhitungan saat halaman dibuka."),
    ]
    for q, a in faq:
        d.qa(q, a)

    # ===================================================================================== Pemecahan masalah
    d.h1("Pemecahan masalah")
    d.p("Cari gejala yang Anda alami pada kolom pertama, lalu ikuti penyebab dan solusinya.")
    d.table(["Gejala", "Kemungkinan penyebab", "Yang dilakukan"], [
        ["“Email, kata sandi, atau kode MFA tidak valid”", "Salah ketik; kode MFA lama; jam ponsel meleset", "Ketik ulang dengan teliti, pakai kode terbaru, aktifkan jam otomatis di ponsel."],
        ["“Terlalu banyak percobaan masuk yang gagal”", "%d kali gagal berturut-turut" % auth["maks_percobaan"], "Tunggu %d menit, lalu coba lagi. Hubungi admin bila tetap gagal." % auth["kunci_menit"]],
        ["Kembali ke halaman masuk sendiri", "Sesi habis (diam %d menit atau lewat %d jam)" % (cfg["sesi_diam_menit"], cfg["sesi_maks_menit"] // 60), "Masuk lagi."],
        ["Halaman **Akses Dibatasi**", "Peran tidak memegang izin untuk halaman itu", "Bukan kerusakan. Minta admin bila memang perlu akses."],
        ["“Slug … sudah digunakan”", "Nama sudah dipakai tautan lain atau dicadangkan", "Pilih slug lain."],
        ["“URL tujuan harus berupa HTTPS resmi…”", "Tanpa `https://`, domain dilarang, atau salah ketik", "Salin alamat dari peramban dan periksa daftar domain (bab 7)."],
        ["Tautan menunggu persetujuan lama", "Belum ada penyetuju yang memeriksa", "Beri tahu penyetuju langsung."],
        ["“Pemisahan Tugas (SoD)…”", "Mencoba menyetujui usulan sendiri", "Minta penyetuju lain."],
        ["“Tanggal Kedaluwarsa Diperlukan”", "Tujuan berisiko tinggi tanpa tanggal", "Isi tanggal pada baris tautan, lalu setujui."],
        ["“Verifikasi Ganda (MFA) Diperlukan”", "MFA belum aktif pada akun penyetuju", "Minta admin mengaktifkan MFA."],
        ["Tautan tidak muncul di beranda publik", "Belum Aktif, Tersembunyi, kedaluwarsa, atau ditangguhkan", "Periksa status dan visibilitas di Daftar Tautan."],
        ["QR dipindai, hasilnya “tidak ditemukan”", "Tautan belum aktif, kedaluwarsa, atau ditangguhkan", "Periksa status tautan."],
        ["“Tautan tidak ditemukan atau bukan milik akun Anda”", "Tautan dibuat orang lain, atau sudah tidak ada", "Hubungi pembuat tautan atau admin."],
        ["Status Log Audit RANTAI RUSAK", "Catatan diduga berubah", "Hentikan perubahan, laporkan ke Admin Utama dan pengelola teknis."],
        ["Status Log Audit TIDAK DAPAT DIVERIFIKASI", "Verifikasi rantai gagal dijalankan; status tidak diketahui", "Muat ulang halaman. Bila tetap, laporkan ke Auditor Internal / Keamanan atau pengelola teknis."],
        ["Kotak kuning “menunggu persetujuan pihak kedua”", "Peran sensitif yang Anda minta belum disetujui", "Minta akun lain yang berwenang memutuskannya di menu Peran & Izin (bab 17)."],
        ["“Akses Ditolak … di luar cakupan unit Anda”", "Akun yang dituju berada di luar unit Anda atau berperan tingkat organisasi", "Hubungi Admin Utama untuk akun tersebut."],
        ["Kunci API tidak tampil lagi", "Kunci hanya tampil satu kali saat dibuat", "Buat kunci baru (bab 18)."],
        ["Kartu kesehatan bertuliskan PERLU PERHATIAN, TIDAK AMAN, atau TIDAK TERSEDIA", "Ada pemeriksaan pengaman basis data yang gagal atau tidak dapat dibaca", "Catat waktu dan tangkapan layar, lalu laporkan ke pengelola teknis."],
        ["Angka statistik nol", "Tautan belum dibuka, atau telemetri mati", "Tunggu, atau tanyakan status telemetri."],
    ])

    # ===================================================================================== Glosarium
    d.h1("Glosarium")
    glos = [
        ("ABAC / Kebijakan Akses", "Aturan otomatis tambahan di luar peran, misalnya larangan menyetujui usulan sendiri."),
        ("Aktif", "Status tautan yang sudah terbit dan bisa dibuka masyarakat."),
        ("Aplikasi autentikator", "Aplikasi di ponsel yang membuat kode 6 angka untuk MFA, misalnya Google Authenticator."),
        ("Arsip / Diarsipkan", "Status akhir tautan. Permanen: tidak bisa diubah atau dipulihkan."),
        ("Beranda publik", "Halaman depan portal untuk masyarakat, memuat pencarian dan daftar tautan publik."),
        ("Cakupan unit", "Batas unit organisasi yang boleh Anda lihat dan ubah, yaitu unit Anda dan unit di bawahnya."),
        ("Dasbor", "Halaman ringkasan pertama setelah masuk."),
        ("Domain", "Nama situs, misalnya `ahliweb.com`."),
        ("Draf", "Status tautan yang tersimpan tetapi belum terbit."),
        ("HTTPS", "Awalan alamat yang menandakan sambungan terenkripsi. Tujuan tautan wajib HTTPS."),
        ("Inspektur Akses", "Halaman untuk memeriksa mengapa seseorang diizinkan atau ditolak pada suatu izin. Hasilnya dihitung langsung dan setiap pemeriksaan tercatat di log audit."),
        ("Kedaluwarsa", "Tanggal berakhirnya tautan. Setelah lewat, tautan tidak bisa dibuka. Berlaku sampai pukul 23.59 WIB."),
        ("Kode QR", "Kotak berpola yang dipindai kamera ponsel untuk membuka tautan."),
        ("Kunci API", "Kata kunci untuk menghubungkan aplikasi lain ke layanan ini. Hanya tampil satu kali saat dibuat."),
        ("Kunci rahasia MFA", "Deretan huruf dan angka yang dimasukkan ke aplikasi autentikator untuk menghidupkan MFA."),
        ("Log audit", "Catatan perubahan yang tidak bisa disunting, disegel berantai."),
        ("MFA", "Verifikasi dua langkah: kata sandi ditambah kode 6 angka dari ponsel."),
        ("Pemisahan tugas (SoD) / persetujuan ganda", "Aturan bahwa pengaju dan penyetuju harus orang berbeda."),
        ("Penyetuju / peninjau independen", "Petugas yang memeriksa dan menerbitkan usulan tautan."),
        ("Permintaan peran / pihak kedua", "Pemberian peran sensitif yang baru berlaku setelah akun lain yang berwenang menyetujuinya di menu Peran & Izin."),
        ("Peran sensitif", "Peran dengan wewenang besar: Admin Utama, Penyetuju Tautan, dan Auditor Internal / Keamanan."),
        ("Peran", "Kumpulan izin yang diberikan kepada akun, misalnya Editor atau Admin Unit."),
        ("Persetujuan", "Menu dan proses pemeriksaan usulan tautan sebelum terbit."),
        ("Peramban", "Aplikasi untuk membuka situs, misalnya Chrome atau Edge."),
                ("Risiko (rendah, sedang, tinggi, dilarang)", "Golongan tujuan tautan yang menentukan perlunya persetujuan."),
        ("Sesi", "Masa Anda tetap masuk sejak login sampai keluar atau habis waktu."),
        ("Slug", "Nama pendek di akhir alamat tautan, misalnya `webinar-pelanggan`."),
        ("Spanduk", "Kotak pemberitahuan berwarna di bagian atas halaman."),
        ("Statistik klik / analitik", "Hitungan berapa kali tautan dibuka, tanpa identitas pengunjung."),
        ("Tangguhkan", "Menghentikan tautan sementara tanpa menghapus. Bisa dipulihkan."),
        ("Tautan pendek", "Alamat singkat yang mengalihkan pengunjung ke alamat panjang."),
        ("Telemetri", "Pencatatan tambahan per kunjungan. Bersifat pilihan (opt-in) dan mati secara bawaan."),
        ("Tersembunyi (visibilitas)", "Tautan aktif yang tidak tampil di beranda dan pencarian publik."),
        ("Triase", "Memilah dan menindaklanjuti laporan masyarakat."),
        ("Unit organisasi", "Satuan kerja: kantor pusat, divisi, atau unit lain."),
        ("URL tujuan", "Alamat panjang yang dituju oleh tautan pendek."),
        ("Visibilitas", "Pilihan Publik atau Tersembunyi untuk tampil di beranda."),
    ]
    d.table(["Istilah", "Arti"], [["**%s**" % a, b] for a, b in glos])

    # ===================================================================================== Bantuan
    d.h1("Bantuan dan kontak")
    d.table(["Tingkat", "Siapa", "Untuk apa"], [
        ["1", "Admin Unit Anda", "Pertanyaan harian, akun, kata sandi."],
        ["2", "Admin Utama, Sekretariat (unit TIK)", "Masalah peran, persetujuan, dan laporan."],
        ["3", "Pengelola teknis aplikasi", "Kerusakan sistem. Dihubungi lewat Admin Utama."],
    ])
    d.table(["Keterangan", "Isian"], [
        ["Kontak resmi (telepon atau surel)", c["kontak"]],
        ["Alamat organisasi", c["alamat"]],
        ["Situs organisasi", c["situs"]],
        ["Pengembang aplikasi", c["pengembang"]],
    ])
    d.p("Isian dalam tanda kurung siku `[...]` belum ditetapkan oleh organisasi dan perlu dilengkapi sebelum dokumen disahkan.")

    # ===================================================================================== Riwayat
    d.h1("Riwayat versi dokumen")
    d.table(["Versi dokumen", "Tanggal", "Keterangan"], c["riwayat"])
    if c["arsip"]:
        d.p("Edisi panduan sebelumnya tetap disimpan sebagai arsip sejarah: %s." % ", ".join("`%s`" % a for a in c["arsip"]))

    # ===================================================================================== Lampiran
    d.h1("Lampiran: daftar layar contoh")
    d.p("Tabel ini dihitung dari berkas manifest tangkapan layar (%d layar). Alamat yang tertulis `{id}` atau `{slug}` adalah penanda yang diganti nilai sebenarnya." % shots.count())
    rows = []
    for t in shots.manifest["tangkapan"]:
        rows.append(["`%s`" % t["id"], "`%s`" % t["rute"], t["peran"]])
    d.table(["Kode layar", "Alamat", "Peran pada contoh"], rows, cls="compact")
