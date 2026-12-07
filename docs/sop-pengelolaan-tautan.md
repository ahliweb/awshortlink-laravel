# Standar Operasional Prosedur (SOP) Pengelolaan Layanan Tautan Pendek Resmi (AW Shortlink)

> **Status: DRAF (belum disahkan).** Versi aplikasi 1.5.8. Versi dokumen 1.1.0. Sumber kanonik; PDF dan HTML dibangun oleh `scripts/generate-sop.py`.

## Identitas SOP (13 unsur kerangka SOP)

| Unsur | Isi |
| --- | --- |
| 1. Logo dan nama organisasi | Organisasi pemilik deployment (contoh: AhliWeb); AhliWeb (unit kerja Divisi Teknologi) |
| 2. Nomor SOP | [ ...... ] Pola nomor: SOP/AHLIWEB/TEK/{urut}/{bulan romawi}/{tahun}. Nomor diberikan oleh pejabat atau petugas tata naskah setelah SOP disahkan. |
| 3. Tanggal pembuatan | 7 Desember 2026 |
| 4. Tanggal revisi | 7 Desember 2027 (jadwal tinjau ulang, siklus 12 bulan) |
| 5. Tanggal efektif | [ ...... ] |
| 6. Disahkan oleh | [Jabatan pimpinan penetap] ; Nama: [Nama pimpinan penetap]; [Nomor identitas pegawai]; Tanda tangan dan stempel: [ ...... ] (lihat Lembar Pengesahan) |
| 7. Nama SOP | Standar Operasional Prosedur (SOP) Pengelolaan Layanan Tautan Pendek Resmi (AW Shortlink); Versi aplikasi yang diatur: 1.5.8. Versi dokumen: 1.1.0. Status: DRAF (belum disahkan) . |
| 8. Dasar hukum | Lihat daftar pada halaman berikutnya (4 butir). |
| 9. Keterkaitan | Panduan Pengguna AW Shortlink v1.5.8 (berkas panduan-sistem-lengkap-v1.5.8.pdf ); Runbook Operasi dan Model Ancaman dan Privasi aplikasi; ADR-0010 (pengecualian pemisahan tugas bagi admin); ADR-0006 (kontrol ganda pemberian peran sensitif); prosedur P-01 sampai P-05 dalam dokumen ini saling terkait. SOP lain organisasi: [ ...... ] (belum ditetapkan). |
| 10. Peringatan | Bila SOP tidak dilaksanakan, tautan resmi dapat disalahgunakan (pengalihan ke situs berbahaya atau penipuan), data pribadi dapat terbuka, kepercayaan publik menurun, dan temuan audit muncul. Pelanggaran ditindaklanjuti sesuai ketentuan internal organisasi yang berlaku. |
| 11. Kualifikasi pelaksana | Pegawai atau tenaga yang ditugaskan di unit organisasi; memiliki akun kerja pribadi; mampu memakai komputer dan peramban; telah membaca Panduan Pengguna; penyetuju adalah pejabat yang ditunjuk dan bukan pengaju usulan; akun penyetuju risiko tinggi memakai MFA. |
| 12. Peralatan dan perlengkapan | Komputer atau laptop, peramban mutakhir, sambungan internet, surel kerja, ponsel dengan aplikasi autentikator (bila MFA), alamat portal https://s.ahliweb.com/buka/, printer (untuk cetak kode QR). |
| 13. Pencatatan dan pendataan | Log audit berantai SHA-256 (setiap perubahan); tabel persetujuan; tabel laporan penyalahgunaan; permintaan peran beserta keputusannya; statistik klik harian disimpan 13 bulan; catatan per kunjungan (bila telemetri dinyalakan) dihapus setelah 90 hari; permohonan akun diarsipkan admin; catatan pemantauan berkala. |

## Dasar hukum

1. Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (LNRI Tahun 2022 No. 196, TLNRI No. 6820).
2. Undang-Undang Nomor 1 Tahun 2024 tentang Perubahan Kedua atas UU No. 11 Tahun 2008 tentang Informasi dan Transaksi Elektronik (LNRI Tahun 2024 No. 1, TLNRI No. 6905).
3. Peraturan Pemerintah Nomor 71 Tahun 2019 tentang Penyelenggaraan Sistem dan Transaksi Elektronik (LNRI Tahun 2019 No. 185, TLNRI No. 6400).
4. [Peraturan atau kebijakan internal organisasi yang berlaku (isi oleh pemilik deployment)].

_4 dari 4 butir belum diverifikasi ke sumber resmi._

## P-01. Pembuatan dan Persetujuan Tautan Pendek (persetujuan ganda)

**Tujuan.** Memastikan setiap tautan pendek resmi dibuat oleh petugas yang berwenang dan, bila tujuannya berisiko sedang atau tinggi, diperiksa dan diterbitkan oleh peninjau independen sebelum dapat dibuka masyarakat.

**Pencatatan dan pendataan.** Log audit berantai (links.draft_created, links.published_direct, links.approved_and_published); tabel persetujuan (link_approvals); Daftar Tautan.

**Pelaksana:** Pengaju (Petugas Unit); Sistem AW Shortlink; Penyetuju Independen

```mermaid
flowchart TD
    N1([1. Mulai (Pengaju (Petugas Unit))])
    N2[2. Isi formulir (Pengaju (Petugas Unit))]
    N3{3. Slug dan URL valid? (Sistem AW Shortlink)}
    N4{4. Risiko rendah? (Sistem AW Shortlink)}
    N5{5. Layak disetujui? (Penyetuju Independen)}
    N6[6. Setujui (Penyetuju Independen)]
    N7[7. Terbitkan (Sistem AW Shortlink)]
    N8([8. Selesai (Pengaju (Petugas Unit))])
    N1 --> N2
    N2 --> N3
    N3 -->|Ya| N4
    N3 -->|Tidak| N2
    N4 -->|Ya| N7
    N4 -->|Tidak| N5
    N5 -->|Layak| N6
    N5 -->|Tidak layak| N2
    N6 --> N7
    N7 --> N8
```

| No | Kegiatan | Pelaksana | Kelengkapan | Waktu | Output | Keterangan |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Petugas masuk ke aplikasi dan membuka menu Buat Tautan. | Pengaju (Petugas Unit) | Akun kerja aktif; peramban; kode MFA bila akun memakai MFA | 5 menit | Formulir Buat Tautan terbuka | Panduan bab 5 dan 7. |
| 2 | Mengisi judul, slug (otomatis atau manual), URL tujuan HTTPS, tanggal kedaluwarsa (bila ada), visibilitas, dan mencentang Terbitkan Sekarang. | Pengaju (Petugas Unit) | Judul jelas; URL tujuan lengkap; tanpa data pribadi atau NIK | 10 menit | Formulir terisi dan dikirim | Tanggal kedaluwarsa wajib untuk tujuan berisiko tinggi (lihat P-02). |
| 3 | Memeriksa slug (huruf kecil, angka, tanda hubung, 3 sampai 64 karakter, belum dipakai) dan URL tujuan (HTTPS, bukan penyingkat tautan lain). | Sistem AW Shortlink | Aturan slug dan aturan domain tujuan | Seketika | Pesan galat atau lanjut | Bila tidak valid, pengaju memperbaiki formulir. |
| 4 | Menggolongkan risiko domain tujuan: rendah (domain resmi terdaftar), sedang, tinggi, atau dilarang. | Sistem AW Shortlink | Daftar aturan domain tujuan | Seketika | Klasifikasi risiko tercatat | Domain dilarang ditolak pada langkah 3. Risiko sedang atau tinggi masuk antrean. |
| 5 | Membuka menu Persetujuan, memeriksa tujuan di tab terpisah, risiko, dan memastikan usulan bukan buatannya sendiri. Bila tidak layak, usulan tidak disetujui dan pengaju memperbaikinya lewat Edit (tidak ada tombol Tolak). | Penyetuju Independen | Akun penyetuju; MFA aktif untuk risiko tinggi | Usulan target 2 hari kerja | Keputusan penyetuju | Aplikasi tidak mengirim pemberitahuan: pengaju memberi tahu penyetuju langsung. |
| 6 | Mengisi tanggal kedaluwarsa bila tujuan berisiko tinggi dan belum bertanggal, lalu menekan Setujui dan Terbitkan. | Penyetuju Independen | Tanggal kedaluwarsa (risiko tinggi) | 5 menit | Persetujuan tercatat | Pemilik Platform dan Admin Utama boleh menyetujui usulan sendiri (ADR-0010), tercatat di audit. |
| 7 | Menerbitkan tautan berstatus Aktif dan mencatat persetujuan serta log audit berantai. | Sistem AW Shortlink | Basis data dengan pembatasan akses baris | Seketika | Tautan Aktif; catatan audit | Setiap persetujuan tercatat dengan pengaju dan penyetuju. |
| 8 | Pengaju memeriksa tautan di Daftar Tautan, mengunduh kode QR bila perlu, dan menyebarkan tautan. | Pengaju (Petugas Unit) | Daftar Tautan; kode QR | 10 menit | Tautan resmi dipakai publik | Cetak QR hanya setelah status Aktif. |

## P-02. Tautan Berisiko Tinggi Wajib Kedaluwarsa

**Tujuan.** Memastikan tautan ke domain luar yang berisiko tinggi selalu punya batas waktu, dan hanya diperpanjang oleh peninjau independen.

**Pencatatan dan pendataan.** Log audit (links.updated, links.approved_and_published) memuat tanggal kedaluwarsa sebelum dan sesudah; Daftar Tautan; catatan pemantauan bulanan.

**Pelaksana:** Pengaju (Petugas Unit); Penyetuju Independen; Sistem AW Shortlink

```mermaid
flowchart TD
    N1([1. Mulai (Pengaju (Petugas Unit))])
    N2{2. Sudah bertanggal? (Sistem AW Shortlink)}
    N3[3. Isi tanggal (Penyetuju Independen)]
    N4[4. Setujui (Penyetuju Independen)]
    N5[5. Terbitkan (Sistem AW Shortlink)]
    N6{6. Masih perlu? (Pengaju (Petugas Unit))}
    N7[7. Perpanjang (Penyetuju Independen)]
    N8([8. Selesai (Pengaju (Petugas Unit))])
    N1 --> N2
    N2 -->|Ya| N4
    N2 -->|Tidak| N3
    N3 --> N4
    N4 --> N5
    N5 --> N6
    N6 -->|Ya| N7
    N6 -->|Tidak| N8
    N7 --> N8
```

| No | Kegiatan | Pelaksana | Kelengkapan | Waktu | Output | Keterangan |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Pengaju mengajukan tautan ke domain luar (risiko tinggi) dan mengisi tanggal kedaluwarsa pada formulir bila sudah diketahui. | Pengaju (Petugas Unit) | URL tujuan; rencana masa pakai kegiatan | 10 menit | Usulan masuk antrean | Tanggal berlaku sampai pukul 23.59 WIB pada tanggal itu. |
| 2 | Memeriksa apakah usulan berisiko tinggi sudah memiliki tanggal kedaluwarsa. | Sistem AW Shortlink | Aturan wajib kedaluwarsa | Seketika | Penyetuju diminta mengisi tanggal atau lanjut | Tanpa tanggal, persetujuan ditolak sistem. |
| 3 | Penyetuju mengisi tanggal kedaluwarsa pada baris usulan (hari ini atau sesudahnya). | Penyetuju Independen | Keputusan masa pakai dari pimpinan program | 5 menit | Tanggal tercantum | Hanya bila tautan belum bertanggal. Tidak ada batas maksimum lama. |
| 4 | Penyetuju memeriksa tujuan lalu menekan Setujui dan Terbitkan. MFA penyetuju wajib aktif. | Penyetuju Independen | MFA aktif; usulan bukan buatan sendiri (kecuali admin) | 5 menit | Persetujuan tercatat | Sama dengan P-01 langkah 6. |
| 5 | Menerbitkan tautan. Setelah lewat tanggal, tautan tidak dapat dibuka dan berstatus Kedaluwarsa. | Sistem AW Shortlink | Penjadwalan tanggal | Seketika | Tautan Aktif bertanggal berakhir | Publik melihat halaman tidak ditemukan setelah tanggal berakhir. |
| 6 | Pengaju memantau tautan yang mendekati tanggal berakhir di Daftar Tautan dan menilai apakah masih diperlukan. | Pengaju (Petugas Unit) | Daftar Tautan; kalender kegiatan | Berkala | Keputusan perpanjang atau biarkan | Tanggal pada tautan aktif berisiko tinggi hanya boleh dimajukan atau diperpanjang oleh penyetuju. |
| 7 | Penyetuju yang bukan pengaju tujuan itu memperpanjang tanggal lewat Edit tautan. | Penyetuju Independen | Alasan perpanjangan | 1 hari kerja | Tanggal baru tercatat | Pengaju sendiri tidak dapat memperpanjang. |
| 8 | Tautan dibiarkan berakhir atau berjalan sampai tanggal baru. Catat hasil di catatan pemantauan. | Pengaju (Petugas Unit) | Catatan pemantauan | 5 menit | Tautan terkendali masa pakainya | Tautan berakhir tidak dihapus dan tetap tercatat. |

## P-03. Penanganan Laporan Masyarakat dan Penangguhan Darurat

**Tujuan.** Menangani laporan masyarakat tentang tautan yang berbahaya, salah, atau tidak boleh terbuka, dan menghentikan tautan berbahaya dengan cepat.

**Pencatatan dan pendataan.** Tabel laporan penyalahgunaan (nomor laporan, penyebab, status, catatan resolusi); log audit tindakan pada tautan.

**Pelaksana:** Masyarakat (Pelapor); Sistem AW Shortlink; Peninjau Laporan

```mermaid
flowchart TD
    N1([1. Mulai (Masyarakat (Pelapor))])
    N2[2. Simpan laporan (Sistem AW Shortlink)]
    N3[3. Periksa (Peninjau Laporan)]
    N4{4. Bermasalah? (Peninjau Laporan)}
    N5[5. Abaikan (Peninjau Laporan)]
    N6[6. Tindak (Peninjau Laporan)]
    N7[7. Terapkan (Sistem AW Shortlink)]
    N8([8. Selesai (Peninjau Laporan)])
    N1 --> N2
    N2 --> N3
    N3 --> N4
    N4 -->|Ya| N6
    N4 -->|Tidak| N5
    N5 --> N8
    N6 --> N7
    N7 --> N8
```

| No | Kegiatan | Pelaksana | Kelengkapan | Waktu | Output | Keterangan |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Pelapor membuka halaman Laporkan Penyalahgunaan, mencari tautan, memilih penyebab, menulis uraian, mengisi soal hitung, dan mengirim. | Masyarakat (Pelapor) | Slug tautan; uraian 5 sampai 1.000 karakter; kontak (boleh kosong) | 5 menit | Formulir laporan terkirim | Pelapor dilarang menulis data pribadi pihak lain. |
| 2 | Memeriksa isian dan soal anti-spam, menyimpan laporan, menampilkan nomor laporan, dan memunculkan spanduk laporan masuk di dasbor peninjau. | Sistem AW Shortlink | Basis data laporan | Seketika | Nomor laporan dan spanduk | Kontak pelapor hanya terlihat peninjau berwenang. |
| 3 | Peninjau membuka Laporan Masuk, membaca laporan, dan memeriksa sendiri tautan serta tujuannya. | Peninjau Laporan | Akun peninjau (izin triase laporan) | Usulan target 1 hari kerja | Temuan pemeriksaan | Untuk bahaya mendesak, lanjut ke langkah 6 tanpa menunggu. |
| 4 | Menilai apakah tautan memang berbahaya, keliru, atau memuat data yang tidak boleh terbuka. | Peninjau Laporan | Hasil pemeriksaan | Seketika | Keputusan | Ragu: pilih Mulai Investigasi lebih dulu. |
| 5 | Memilih Tolak atau Abaikan Laporan dan menulis catatan resolusi bahwa tautan terbukti aman. | Peninjau Laporan | Catatan resolusi | 5 menit | Laporan ditutup | Alasan ditulis agar dapat diperiksa kemudian. |
| 6 | Memilih tindakan: Sembunyikan, Tangguhkan, atau Arsipkan (arsip permanen), dan menulis catatan resolusi. Untuk keadaan darurat dapat memakai Tangguhkan Darurat di menu Persetujuan. | Peninjau Laporan | Catatan resolusi; izin menangguhkan | 10 menit | Tindakan dipilih | Arsip tidak dapat dibatalkan; utamakan Tangguhkan. |
| 7 | Menerapkan status baru pada tautan dan mencatatnya di log audit. Pengunjung melihat halaman tidak ditemukan. | Sistem AW Shortlink | Log audit berantai | Seketika | Tautan berhenti; catatan audit | Tautan ditangguhkan dapat dipulihkan oleh pemegang izin pemulihan. |
| 8 | Peninjau memberi tahu pemilik tautan, dan memulihkan tautan hanya setelah dinyatakan aman. | Peninjau Laporan | Kontak pemilik tautan | 1 hari kerja | Laporan selesai terdokumentasi | Pemulihan lewat tab Tautan Ditangguhkan. |

## P-04. Pengelolaan Akun dan Peran Petugas

**Tujuan.** Memastikan akun hanya dimiliki petugas yang berhak, dengan peran secukupnya (peran sensitif disetujui pihak kedua), dalam cakupan unit admin, dan segera dinonaktifkan saat tidak lagi bertugas.

**Pencatatan dan pendataan.** Permohonan tertulis (surat atau nota internal) diarsipkan oleh admin; log audit (pembuatan, perubahan, penangguhan akun, permintaan dan keputusan peran); daftar Pengguna; daftar Permintaan Peran di menu Peran dan Izin.

**Pelaksana:** Atasan dan Petugas; Admin Pengelola Akun; Sistem AW Shortlink

```mermaid
flowchart TD
    N1([1. Mulai (Atasan dan Petugas)])
    N2{2. Disetujui? (Admin Pengelola Akun)}
    N3[3. Daftarkan (Admin Pengelola Akun)]
    N4{4. Peran sensitif? (Sistem AW Shortlink)}
    N5[5. Putuskan (Admin Pengelola Akun)]
    N6[6. Serahkan (Admin Pengelola Akun)]
    N7[7. Tinjau akun (Admin Pengelola Akun)]
    N8([8. Selesai (Admin Pengelola Akun)])
    N1 --> N2
    N2 -->|Ya| N3
    N2 -->|Tidak| N8
    N3 --> N4
    N4 -->|Tidak| N6
    N4 -->|Ya| N5
    N5 --> N6
    N6 --> N7
    N7 --> N8
```

| No | Kegiatan | Pelaksana | Kelengkapan | Waktu | Output | Keterangan |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Atasan mengajukan permohonan tertulis akun, perubahan peran, atau penonaktifan: nama, surel kerja, unit, dan peran. | Atasan dan Petugas | Surat atau nota internal | 1 hari kerja | Permohonan tertulis | Berlaku juga untuk petugas yang pindah atau purna. |
| 2 | Admin memeriksa kebutuhan tugas dan kewenangan pemohon, serta apakah akun yang dimohon berada di cakupan unit admin. Peran diberikan serendah yang memadai. | Admin Pengelola Akun | Daftar peran; batas wewenang admin | 1 hari kerja | Keputusan | Admin Unit hanya mengelola akun di unitnya dan hanya memberi peran dalam batas wewenangnya. |
| 3 | Membuka menu Pengguna, menekan Tambah Petugas Baru, mengisi nama, surel kerja, unit, peran, kata sandi sementara, dan status MFA, lalu menyimpan. Sistem membuat akun, mencatat audit, dan menampilkan surel, kata sandi awal, serta kunci MFA bila diaktifkan. | Admin Pengelola Akun | Akun admin; data permohonan | 10 menit | Akun petugas dibuat; kredensial tampil | Kata sandi sementara minimal 8 karakter (dibuatkan bila kosong). Kredensial hanya perlu dicatat saat itu. |
| 4 | Memeriksa peran yang diminta. Peran biasa langsung aktif. Admin Utama, Penyetuju Tautan, dan Auditor Internal / Keamanan hanya dicatat sebagai permintaan tertunda; akun baru belum punya peran aktif. | Sistem AW Shortlink | Aturan peran sensitif | Seketika | Peran aktif atau permintaan tertunda | Berlaku bagi semua akun pemohon, termasuk admin utama dan pemilik. |
| 5 | Akun lain yang berwenang (pihak kedua) membuka Peran dan Izin, mencocokkan permintaan dengan permohonan tertulis, lalu menekan Setujui, atau Tolak dengan alasan. | Admin Pengelola Akun | Akun pihak kedua (izin menyetujui permintaan peran); permohonan tertulis | Usulan target 1 hari kerja | Peran aktif atau permintaan ditolak | Pemohon dan pengguna target tidak boleh memutuskan. Keputusan tercatat di audit. |
| 6 | Menyerahkan kata sandi awal dan kunci MFA langsung kepada petugas, bukan lewat grup percakapan. Petugas masuk, memeriksa menu yang tersedia, dan membaca Panduan Pengguna. | Admin Pengelola Akun | Saluran pribadi atau tatap muka; Panduan Pengguna | 1 hari kerja | Petugas siap bekerja | Petugas meminta pengaturan ulang bila kredensial terlanjur tersebar. |
| 7 | Secara berkala (disarankan tiap semester) admin memeriksa daftar Pengguna dalam cakupannya dan mencocokkan dengan daftar pegawai. | Admin Pengelola Akun | Daftar pegawai unit | Berkala | Hasil peninjauan akun | Akun yang tidak lagi diperlukan ditangguhkan. |
| 8 | Akun yang tidak diperlukan ditangguhkan lewat tombol Tangguhkan; permohonan yang ditolak dijawab tertulis. | Admin Pengelola Akun | Menu Pengguna | 10 menit | Daftar akun mutakhir | Akun Pemilik Platform dilindungi dan tidak dapat dimatikan MFA-nya. |

## P-05. Pemantauan dan Audit

**Tujuan.** Memastikan catatan perubahan tetap utuh, tautan terkendali, dan temuan ditindaklanjuti.

**Pencatatan dan pendataan.** Catatan pemantauan berkala (tanggal, temuan, tindak lanjut); log audit berantai; laporan masuk.

**Pelaksana:** Auditor / Pemantau; Admin Utama; Sistem AW Shortlink

```mermaid
flowchart TD
    N1([1. Mulai (Sistem AW Shortlink)])
    N2[2. Buka log (Auditor / Pemantau)]
    N3{3. Status VALID? (Auditor / Pemantau)}
    N4[4. Eskalasi (Admin Utama)]
    N5[5. Pantau (Auditor / Pemantau)]
    N6[6. Tindak lanjut (Admin Utama)]
    N7[7. Catat (Auditor / Pemantau)]
    N8([8. Selesai (Admin Utama)])
    N1 --> N2
    N2 --> N3
    N3 -->|Ya| N5
    N3 -->|Tidak| N4
    N4 --> N8
    N5 --> N6
    N6 --> N7
    N7 --> N8
```

| No | Kegiatan | Pelaksana | Kelengkapan | Waktu | Output | Keterangan |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | Sistem mencatat setiap perubahan penting ke log audit berantai (setiap catatan disegel dengan catatan sebelumnya), termasuk setiap pemeriksaan Inspektur Akses. | Sistem AW Shortlink | Basis data log audit | Otomatis | Catatan audit berantai | Tidak ada tindakan manual. |
| 2 | Pemantau membuka menu Log Audit. Sistem menghitung ulang rantai saat halaman dibuka lalu menampilkan Status Integritas. | Auditor / Pemantau | Akun dengan izin melihat audit | 5 menit | Status integritas terbaca | Disarankan tiap bulan. |
| 3 | Membaca status: VALID (rantai cocok), RANTAI RUSAK (disebut nomor peristiwa pertama yang tidak cocok), atau TIDAK DAPAT DIVERIFIKASI. Menekan Verifikasi Ulang Rantai bila perlu. | Auditor / Pemantau | Akun dengan izin melihat audit | 5 menit | Hasil verifikasi | Selain VALID berarti catatan diduga berubah atau status tidak diketahui; jangan dianggap aman. |
| 4 | Admin Utama menghentikan perubahan data, mencatat waktu dan tampilan layar, dan melapor ke pengelola teknis. | Admin Utama | Tangkapan layar; catatan waktu | Seketika | Insiden dilaporkan | Jangan memperbaiki sendiri. |
| 5 | Memeriksa Dasbor (kartu Integritas Log Audit), Analitik Klik, Laporan Masuk, tautan ditangguhkan, tautan mendekati kedaluwarsa, permintaan peran yang menunggu, dan tab Kesehatan di Pengaturan. | Auditor / Pemantau | Menu Dasbor, Analitik Klik, Laporan Masuk, Persetujuan, Peran dan Izin, Pengaturan | 30 menit | Temuan pemantauan | Angka kurang dari 10 disamarkan; klik bukan jumlah orang. |
| 6 | Admin menindaklanjuti temuan: menangguhkan tautan, memperpanjang atau mengakhiri tautan, atau menangguhkan akun. | Admin Utama | Izin sesuai tindakan | Usulan target 3 hari kerja | Tindakan terlaksana | Tindakan mengikuti P-02, P-03, dan P-04. Keluhan hak akses ditelusuri dengan Inspektur Akses. |
| 7 | Pemantau menulis catatan pemantauan: tanggal, temuan, tindak lanjut, penanggung jawab. | Auditor / Pemantau | Format catatan pemantauan | 15 menit | Catatan pemantauan diarsipkan | Catatan disimpan sesuai ketentuan kearsipan organisasi. |
| 8 | Admin Utama meninjau catatan dan melaporkan hal penting kepada pimpinan. | Admin Utama | Catatan pemantauan | Berkala | Pimpinan terinformasi | Hasil dipakai sebagai bahan tinjau ulang SOP. |

## Lembar pengesahan

| Peran | Jabatan | Nama | Identitas | Tanda tangan dan stempel |
| --- | --- | --- | --- | --- |
| Penetap | [Jabatan pimpinan penetap] | [Nama pimpinan penetap] | [Nomor identitas pegawai] | [ ...... ] |
| Pemeriksa | [Jabatan pemeriksa] | [Nama pemeriksa] | [Nomor identitas pegawai] | [ ...... ] |

Ditetapkan di [Kota penetapan], tanggal [ ...... ]. Nomor SOP: [ ...... ]. Tanggal efektif: [ ...... ].
