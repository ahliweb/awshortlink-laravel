# Panduan Pengguna AW Shortlink

> **Status: DRAF (belum disahkan).** Versi aplikasi 1.5.8. Versi dokumen 1.1.0. Tanggal 7 Desember 2026.
> Organisasi pemilik deployment (contoh: AhliWeb), AhliWeb. Penetap: [Jabatan pimpinan penetap]. Pemeriksa: [Jabatan pemeriksa]. Sumber kanonik; PDF dan HTML dibangun oleh `scripts/generate-manual.py`.


## Daftar isi

- **1. Cara memakai panduan ini**
  - Siapa yang perlu membaca bab apa
  - Cara membaca gambar dan kotak
- **2. Mengenal aplikasi**
  - Apa itu tautan pendek
  - Manfaat
  - Alur singkat sebuah tautan
  - Dua sisi aplikasi
- **3. Peran dan hak akses**
  - Hal yang perlu diketahui
- **4. Persiapan sebelum mulai**
  - Perangkat dan peramban
  - Alamat resmi
  - Akun Anda
  - Kode autentikator (MFA)
  - Keamanan kata sandi
- **5. Masuk ke aplikasi**
- **6. Mengenal dasbor**
  - Daftar menu samping
- **7. Membuat tautan pendek**
  - Apa yang terjadi setelah Simpan: tingkat risiko tujuan
- **8. Mengirim tautan untuk persetujuan**
- **9. Menyetujui tautan**
- **10. Daftar tautan dan mengedit**
- **11. Kode QR**
- **12. Yang dilihat masyarakat**
- **13. Statistik klik**
- **14. Menangguhkan tautan darurat dan memulihkan**
- **15. Laporan masyarakat dan penanganannya**
  - A. Masyarakat melaporkan tautan bermasalah
  - B. Admin menangani laporan (triase)
- **16. Pengguna dan unit (admin)**
  - Melihat susunan unit
- **17. Peran, kebijakan, dan inspektur akses**
  - Peran dan Izin
  - Kebijakan Akses
  - Inspektur Akses
- **18. Pengaturan (admin)**
  - Aturan domain, CSV
  - Kunci API
  - Kesehatan sistem
- **19. Log audit**
- **20. Keluar dari aplikasi**
- **21. Tanya jawab**
- **22. Pemecahan masalah**
- **23. Glosarium**
- **24. Bantuan dan kontak**
- **25. Riwayat versi dokumen**
- **26. Lampiran: daftar layar contoh**


## 1. Cara memakai panduan ini

Panduan ini menjelaskan cara memakai **AW Shortlink**, layanan tautan pendek resmi organisasi Anda, langkah demi langkah. Anda tidak perlu mahir komputer. Ikuti nomor langkah satu per satu, dari atas ke bawah.


### Siapa yang perlu membaca bab apa

| Anda adalah | Baca bab |
| --- | --- |
| Petugas unit yang membuat tautan | Bab 2 sampai 8, 10, 11, 12, 13, 14, 20 |
| Penyetuju (yang memeriksa dan menerbitkan tautan) | Bab 2 sampai 6, 9, 10, 14, 15, 20 |
| Admin (pengelola akun, unit, dan pengaturan) | Semua bab, terutama bab 16 sampai 19 |
| Masyarakat yang menemukan tautan bermasalah | Bab 12 dan 15 |


### Cara membaca gambar dan kotak

Setiap langkah bernomor. Jika langkah itu punya gambar, nomornya juga muncul pada gambar di dalam **lingkaran kuning bertepi hijau tua** dan bagian layar yang dimaksud diberi **bingkai oranye**. Gambar dipotong pada area yang dibahas; cari lingkaran bernomor sama dengan langkah yang sedang Anda kerjakan. Warna hanyalah pembantu: angka pada lingkaran dan daftar arti di bawah gambar tetap tertulis.

| Kotak | Artinya |
| --- | --- |
| **Tujuan** dan **Siapa** | Untuk apa tugas ini dan siapa yang boleh melakukannya. |
| **Sebelum mulai** | Hal yang perlu disiapkan dulu. |
| **Hasil yang terlihat** | Tampilan yang menandakan langkah Anda berhasil. |
| **Perhatikan** | Kesalahan yang sering terjadi. Baca sebelum menekan tombol simpan. |
| **Jika gagal** | Pesan kesalahan yang mungkin muncul dan cara mengatasinya. |

Nama, surel, dan alamat tautan pada gambar adalah **data contoh**, bukan data sebenarnya. Tampilan di layar Anda bisa sedikit berbeda, misalnya jumlah menu, karena menyesuaikan peran Anda. Istilah yang belum dikenal dijelaskan saat pertama muncul dan dikumpulkan di **Glosarium** pada akhir panduan.

> **Jangan khawatir salah klik**
> Sebagian besar tindakan meminta konfirmasi atau bisa diperbaiki lewat tombol **Edit**. Pengecualian yang tidak bisa dibatalkan ditandai tegas di panduan ini, misalnya **Hapus** (arsip permanen).


## 2. Mengenal aplikasi


### Apa itu tautan pendek

Alamat situs sering panjang dan sulit diketik, misalnya `https://ahliweb.com/materi/2026/katalog-layanan-terbaru-contoh.pdf`. **Tautan pendek** adalah alamat singkat yang, bila dibuka, otomatis membawa pengunjung ke alamat panjang itu. Contoh pada panduan ini:

`https://s.ahliweb.com/buka/webinar-pelanggan`

Bagian terakhir, `webinar-pelanggan`, disebut **slug**. Slug adalah nama pendek yang Anda pilih sendiri, atau yang dibuatkan sistem. Alamat panjang tujuan disebut **URL tujuan**.


### Manfaat

- **Mudah diingat dan dicetak.** Cocok untuk poster, spanduk, undangan, dan surat.
- **Tujuan bisa diperbaiki tanpa mencetak ulang.** Alamat pendek tetap sama walaupun alamat panjangnya berubah.
- **Resmi dan aman.** Masyarakat melihat bahwa tautan berasal dari organisasi Anda. Setiap tujuan diperiksa aturan domain, dan perubahan penting dicatat.
- **Ada kode QR.** Setiap tautan bisa dibuatkan kode QR untuk dipindai dengan kamera ponsel.
- **Ada statistik.** Pengelola bisa melihat berapa kali tautan dibuka, tanpa mencatat identitas pengunjung.


### Alur singkat sebuah tautan

1. Petugas **membuat tautan** (judul, slug, alamat tujuan).
2. Jika tujuannya situs resmi yang sudah terdaftar aman, tautan **langsung terbit**. Jika tidak, tautan masuk **antrean persetujuan** dan harus diperiksa oleh **Penyetuju** lain.
3. Setelah terbit, tautan bisa dibuka masyarakat, tampil di beranda publik (bila diatur publik), dan bisa dibuatkan **kode QR**.
4. Petugas memantau **statistik**, mengubah tujuan bila perlu, atau **menangguhkan** tautan bila ada masalah.
5. Masyarakat dapat **melaporkan** tautan yang mencurigakan. Admin menindaklanjuti laporan itu.


### Dua sisi aplikasi

| Sisi | Alamat | Untuk siapa |
| --- | --- | --- |
| **Publik** (tanpa masuk) | `https://s.ahliweb.com/buka/` | Masyarakat: mencari tautan, membuka tautan, melaporkan masalah. |
| **Panel admin** (harus masuk) | `https://s.ahliweb.com/buka/admin` | Petugas, Penyetuju, dan Admin Utama. |

Panduan ini memakai 50 tangkapan layar dari aplikasi versi 1.5.8 dengan data contoh. Aplikasi mengenal 8 peran, 62 izin, dan 8 unit organisasi bawaan (unit akar dan beberapa unit contoh yang dapat diganti).


## 3. Peran dan hak akses

**Peran** menentukan apa yang boleh Anda lakukan. Admin yang memberikan peran saat membuat akun Anda. Tabel di bawah dihitung dari aturan izin pada aplikasi versi 1.5.8.

| Peran | Buat tautan | Ubah tautan | Setujui, tangguhkan | Lihat statistik | Log audit | Kelola pengguna | Tangani laporan | Pengaturan | Tautan yang terlihat |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| **Pemilik Platform** | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Semua tautan |
| **Admin Utama** | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Semua tautan |
| **Admin Unit** | Ya | Ya | - | Ya | Ya | Ya | - | - | Hanya buatan sendiri |
| **Editor Program / Unit** | Ya | Ya | - | Ya | - | - | - | - | Hanya buatan sendiri |
| **Penyetuju Tautan** | - | Ya | Ya | Ya | Ya | - | Ya | - | Semua tautan |
| **Analis Kampanye & Statistik** | - | - | - | Ya | - | - | - | - | Hanya buatan sendiri |
| **Auditor Internal / Keamanan** | - | - | - | Ya | Ya | - | Ya | Ya | Hanya buatan sendiri |
| **Pengguna Staf Terautentikasi** | - | - | - | - | - | - | - | - | Hanya buatan sendiri |

Arti: **Ya** berarti peran itu memegang izin tersebut, **-** berarti tidak. Kolom terakhir menunjukkan tautan mana yang muncul di Daftar Tautan, statistik, dan kode QR Anda. Kolom **Kelola pengguna** hanya menandai izin mengundang akun baru. Menu Pengguna, Unit, Peran, dan Log Audit selalu dibatasi pada cakupan unit pemegang peran (lihat butir di bawah).


### Hal yang perlu diketahui

- **Pemisahan tugas (persetujuan ganda).** Tautan ke domain yang berisiko sedang atau tinggi harus disetujui orang lain. Anda tidak boleh menyetujui usulan Anda sendiri.
- **Pengecualian admin.** **Pemilik Platform** dan **Admin Utama** boleh menyetujui usulan mereka sendiri (keputusan pemilik, ADR-0010). Persetujuan itu tetap tercatat di log audit. Peran lain, termasuk Penyetuju, tetap tidak boleh.
- **Semua menu tampak, tetapi dicek saat dibuka.** Menu samping dapat menampilkan lebih banyak item daripada yang boleh Anda buka. Bila tidak berhak, muncul halaman **Akses Dibatasi**.
- **Admin Unit.** Dapat membuka menu Pengguna, Unit Organisasi, Peran & Izin, Log Audit, dan Inspektur Akses, tetapi **hanya untuk unitnya sendiri dan unit di bawahnya**: daftar Pengguna, Unit Organisasi, jumlah pengguna di Peran & Izin, serta Log Audit hanya memuat data dalam cakupan itu. Akun tingkat organisasi dan unit lain tidak bisa diubah. Pengaturan dan Kebijakan Akses ditolak. Batasan “hanya tautan buatan sendiri” berlaku untuk **tautan**, statistik, dan kode QR.
- **Staf dasar (peran Pengguna Staf Terautentikasi).** Peran ini hanya berlaku atas **akun sendiri**. Staf yang hanya memegang peran ini tidak melihat dan tidak bisa mengubah akun rekan satu unit, walaupun izin membaca pengguna tercantum pada tabel.
- **Peran sensitif butuh persetujuan pihak kedua.** Memberikan peran Admin Utama, Penyetuju Tautan, atau Auditor Internal / Keamanan tidak berlaku seketika, siapa pun yang memintanya. Permintaan menunggu keputusan akun lain yang berwenang di layar Peran & Izin (bab 16 dan 17).
- **Penyetuju** melihat dan dapat mengubah semua tautan, tetapi tidak bisa membuat tautan baru.


## 4. Persiapan sebelum mulai


### Perangkat dan peramban

- Komputer atau laptop dengan layar yang cukup lebar. Panel admin dirancang untuk layar komputer; halaman publik nyaman dibuka di ponsel.
- **Peramban** (aplikasi untuk membuka situs) versi terbaru, misalnya Google Chrome, Microsoft Edge, Mozilla Firefox, atau Safari.
- Sambungan internet yang stabil.


### Alamat resmi

| Untuk | Alamat |
| --- | --- |
| Halaman publik | `https://s.ahliweb.com/buka/` |
| Masuk sebagai petugas | `https://s.ahliweb.com/buka/admin/login` |
| Melaporkan tautan bermasalah | `https://s.ahliweb.com/buka/laporan` |

> **Pastikan alamatnya benar**
> Ketik alamat sendiri atau pakai penanda halaman (bookmark). **Jangan** masuk lewat tautan yang dikirim lewat pesan dari orang tak dikenal. Alamat yang benar diawali `https://` dan memakai domain `s.ahliweb.com`.


### Akun Anda

- Akun dibuat oleh **admin**. Anda menerima **surel kerja** (nama pengguna) dan **kata sandi awal**.
- Kata sandi paling sedikit 8 karakter. Gunakan kata sandi yang sulit ditebak dan **jangan dibagikan**, termasuk kepada atasan atau rekan.
- Satu akun untuk satu orang. Bila Anda pindah tugas atau purna, minta admin menangguhkan akun Anda.


### Kode autentikator (MFA)

**MFA** (verifikasi dua langkah) menambah satu pengaman: selain kata sandi, Anda mengetik **kode 6 angka** yang berubah tiap 30 detik. Kode itu dibuat oleh **aplikasi autentikator** di ponsel Anda, jadi orang yang hanya tahu kata sandi Anda tetap tidak bisa masuk.

- Akun baru **tidak memakai MFA secara bawaan**, kecuali admin mengaktifkannya. Akun Pemilik Platform wajib MFA.
- Menyetujui tautan **berisiko tinggi** mensyaratkan MFA aktif pada akun penyetuju.
- Bila akun Anda memakai MFA, admin menunjukkan **kunci rahasia MFA** (deretan huruf dan angka) sekali, saat MFA diaktifkan. Masukkan kunci itu ke aplikasi autentikator.

**Cara memasang aplikasi autentikator (secara umum):**

1. Di ponsel, buka toko aplikasi (Play Store atau App Store) dan pasang satu aplikasi autentikator. Contoh yang umum dipakai: Google Authenticator, Microsoft Authenticator, Aegis, atau 2FAS. Penyebutan ini hanya contoh, bukan anjuran merek tertentu.
2. Buka aplikasi itu, pilih **Tambah akun** (tanda plus), lalu pilih **Masukkan kunci setelan** atau **Enter a setup key**.
3. Isi nama akun bebas (misalnya “Tautan Kantor”), tempel atau ketik **kunci rahasia** dari admin, dan pilih jenis **berbasis waktu**.
4. Aplikasi menampilkan kode 6 angka yang berganti tiap 30 detik. Kode inilah yang diketik saat masuk.

> **Perhatikan**
> - Simpan kunci rahasia di tempat aman. **Jangan** memotret atau mengirimnya lewat grup percakapan.
> - Bila ponsel hilang atau diganti, minta admin menonaktifkan lalu mengaktifkan ulang MFA Anda.
> - Jam ponsel harus tepat. Kode yang jamnya meleset akan ditolak. Aktifkan pengaturan jam otomatis.


### Keamanan kata sandi

- Jangan menulis kata sandi di kertas yang ditempel di meja atau layar.
- Jangan memilih “ingat kata sandi” di komputer yang dipakai bersama.
- Selesai bekerja, tekan **Keluar Sesi** (lihat bab 20), terutama di komputer bersama.
- Bila curiga kata sandi diketahui orang lain, segera hubungi admin untuk mengatur ulang.


## 5. Masuk ke aplikasi

**Tujuan:** Masuk ke panel admin dengan aman agar bisa membuat dan mengelola tautan.  
**Siapa:** Semua petugas yang memiliki akun.  

> **Sebelum mulai**
> - Surel kerja dan kata sandi dari admin.
> - Ponsel dengan aplikasi autentikator, **bila** akun Anda memakai MFA.


### Langkah-langkah

1. Buka peramban lalu ketik alamat `https://s.ahliweb.com/buka/admin/login`, kemudian tekan **Enter**. Anda juga bisa memilih **Panel Admin Staf** di menu atas halaman publik.
2. Ketik surel kerja Anda pada kolom **Alamat Email Kerja**.
3. Ketik kata sandi pada kolom **Kata Sandi**. Titik-titik yang muncul sudah benar; huruf besar dan kecil dibedakan.
4. Bila akun Anda memakai MFA, buka aplikasi autentikator lalu ketik 6 angka pada kolom **Kode MFA Authenticator**. Bila tidak, biarkan kosong.
5. Jawab **soal hitung** anti-spam (misalnya 13 dikurangi 6) pada kotak kecil di sebelahnya. Bila soal sulit dibaca, tekan **Ganti Soal**.
6. Tekan **Masuk Secara Aman**.

![Formulir masuk setelah email dan kata sandi diisi (kata sandi tampil titik-titik) dan soal hitung dijawab; kolom kode MFA diisi dari aplikasi Authenticator saat masuk sungguhan (dikosongkan di tangkapan ini)](screenshots/UI-001-login-terisi.png)

*Gambar 1. Formulir masuk yang sudah diisi. Kolom kode MFA sengaja dikosongkan pada gambar contoh. Penanda: 2 = Kolom email kerja; 3 = Kolom kata sandi; 4 = Kolom kode MFA; 5 = Jawaban soal anti-spam; 6 = Tombol Masuk Secara Aman.*

> **Hasil yang terlihat**
> Anda masuk dan melihat **Dasbor**. Sesi Anda berlaku paling lama 8 jam dan berakhir sendiri bila Anda tidak melakukan apa pun selama 30 menit.

> **Perhatikan**
> - Kode MFA berubah tiap 30 detik. Ketik kode yang sedang tampil, jangan kode lama.
> - Setiap salah isi dihitung. Setelah **5 kali gagal berturut-turut**, akun atau alamat internet Anda dikunci **15 menit**.
> - Jangan masuk dari komputer yang tidak Anda percaya.

> **Jika gagal**
> - **“Email, kata sandi, atau kode MFA tidak valid.”** Periksa surel (tanpa spasi), kata sandi, dan kode MFA. Pesan ini sengaja tidak menyebut bagian mana yang salah. Pesan menyebut sisa kesempatan Anda.
> - **“Terlalu banyak percobaan masuk yang gagal… dikunci sementara.”** Tunggu sampai waktu kunci habis (15 menit), lalu coba lagi dengan benar. Jangan mengulang terus; itu memperpanjang masalah.
> - **Soal hitung salah.** Hitung ulang atau tekan **Ganti Soal**. Jawaban salah juga dihitung sebagai percobaan gagal.
> - **Lupa kata sandi, atau ponsel dengan kode MFA hilang.** Hubungi admin. Admin dapat mengatur ulang kata sandi dan MFA lewat menu Pengguna (bab 16).

![Pesan galat seragam 'Email, kata sandi, atau kode MFA tidak valid' beserta sisa kesempatan sebelum akun/IP dikunci sementara 15 menit](screenshots/UI-001-login-gagal.png)

*Gambar 2. Pesan galat saat masuk gagal. Penanda 1 menunjukkan pesan dan sisa kesempatan. Penanda: 1 = Pesan galat dan sisa kesempatan.*


## 6. Mengenal dasbor

**Dasbor** adalah halaman pertama setelah masuk. Dari sini Anda melihat ringkasan dan membuka menu lain.

**Tujuan:** Mengenali bagian-bagian layar agar tidak bingung mencari menu.  
**Siapa:** Semua petugas.  

> **Sebelum mulai**
> Sudah masuk ke aplikasi (bab 5).


### Langkah-langkah

1. Lihat **menu samping** di kiri. Di sinilah semua halaman dibuka. Menu **Daftar Tautan** menampilkan tautan Anda.
2. Menu **Buat Tautan** membuka formulir tautan baru.
3. Tombol **Buat Tautan** di kanan atas melakukan hal yang sama dan selalu terlihat.
4. Bagian **kartu ringkasan** menunjukkan empat angka penting: **Tautan Publik Aktif** (disertai berapa yang berdomain resmi), **Antrean Persetujuan**, **Integritas Log Audit**, dan **Status Sesi Staf**. Di bawahnya ada grafik kunjungan 14 hari, sebaran perangkat, dan daftar tautan terpopuler.
5. Tombol **Keluar Sesi** di bagian bawah menu mengakhiri sesi Anda.

![Dasbor setelah masuk sebagai petugas unit: menu samping sesuai hak akses, tombol Buat Tautan, ringkasan tautan, dan tren kunjungan tautan milik sendiri](screenshots/UI-002-dasbor-petugas.png)

*Gambar 3. Dasbor milik petugas unit. Bagian grafik dan tautan terpopuler menampilkan data tautan milik petugas sendiri. Penanda: 1 = Menu Daftar Tautan; 2 = Menu Buat Tautan (samping); 3 = Tombol Buat Tautan (atas); 4 = Kartu ringkasan; 5 = Tombol Keluar Sesi.*

> **Hasil yang terlihat**
> Dasbor menampilkan antrean persetujuan dan kunjungan **milik Anda** (untuk petugas unit) atau seluruh aplikasi (untuk admin dan penyetuju). Spanduk merah muncul bila ada laporan masyarakat yang belum ditangani: admin melihat semua laporan, petugas unit hanya laporan atas tautan buatannya.

> **Perhatikan**
> - Angka dan grafik dihitung ulang **setiap halaman dibuka**. Jika baru saja membuat tautan, muat ulang halaman (tombol F5) untuk melihat angka terbaru.
> - Dasbor tidak menampilkan angka contoh. Bila belum ada data, tertulis keadaan kosong, misalnya “Belum ada kunjungan tercatat pada 14 hari terakhir” atau “Belum ada data perangkat”. Kunjungan yang jenis perangkatnya tidak terbaca diberi label **Tidak diketahui**.
> - Kartu **Tautan Publik Aktif** menulis “Domain resmi: X dari Y tautan”, dihitung dari tautan aktif yang bisa Anda lihat. Tanpa tautan aktif, kartu menulis bahwa belum ada yang dinilai, tanpa persentase.
> - Kartu **Integritas Log Audit** hanya menulis **TERVERIFIKASI** bila rantai catatan terbaru benar-benar dihitung ulang saat itu dan cocok. Akun tanpa izin memverifikasi rantai audit melihat **BELUM DIVERIFIKASI** beserta alasannya. Hasil lain: **RANTAI RUSAK**, **BELUM ADA ENTRI**, atau **TIDAK TERSEDIA**.

> **Jika gagal**
> Muncul halaman **Akses Dibatasi** saat membuka menu tertentu: peran Anda tidak memiliki izin untuk halaman itu (lihat bab 3). Itu bukan kerusakan.

![Dasbor ikhtisar untuk pemilik platform: menu lengkap, spanduk laporan masuk, kartu tautan aktif, antrean, integritas log audit, serta tren dan distribusi perangkat](screenshots/UI-002-dashboard.png)

*Gambar 4. Dasbor milik admin (Pemilik Platform): spanduk laporan masuk, kartu ringkasan (kartu Integritas Log Audit bertuliskan TERVERIFIKASI), dan grafik tren. Pada dasbor petugas unit di atas, kartu yang sama bertuliskan BELUM DIVERIFIKASI. Penanda: 1 = Spanduk laporan masuk; 2 = Kartu ringkasan; 3 = Grafik tren kunjungan.*


### Daftar menu samping

| Menu | Fungsi | Peran yang dapat membukanya |
| --- | --- | --- |
| **Dasbor** | Ringkasan dan grafik. | semua peran |
| **Daftar Tautan** | Mencari, mengubah, menyembunyikan, dan mengarsipkan tautan. | semua peran |
| **Buat Tautan** | Membuat tautan pendek baru. | Pemilik Platform, Admin Utama, Admin Unit, Editor Program / Unit |
| **Persetujuan** | Antrean persetujuan, tautan aktif, tautan ditangguhkan. | semua peran |
| **Laporan Masuk** | Laporan masyarakat tentang tautan bermasalah. | semua peran |
| **Analitik Klik** | Statistik jumlah klik. | Pemilik Platform, Admin Utama, Admin Unit, Editor Program / Unit, Penyetuju Tautan, Analis Kampanye & Statistik, Auditor Internal / Keamanan |
| **Log Audit** | Catatan perubahan yang tidak bisa disunting, dengan status integritas rantai. | Pemilik Platform, Admin Utama, Admin Unit, Penyetuju Tautan, Auditor Internal / Keamanan |
| **Pengguna** | Mengelola akun petugas. | Pemilik Platform, Admin Utama, Admin Unit, Auditor Internal / Keamanan, Pengguna Staf Terautentikasi |
| **Unit Organisasi** | Susunan unit kerja organisasi. | semua peran |
| **Peran & Izin** | Daftar peran dan izinnya, serta permintaan peran sensitif yang menunggu persetujuan. | Pemilik Platform, Admin Utama, Admin Unit, Auditor Internal / Keamanan, Pengguna Staf Terautentikasi |
| **Kebijakan Akses** | Aturan akses otomatis yang berlaku dan simulator tujuan tautan. | Pemilik Platform, Admin Utama, Auditor Internal / Keamanan |
| **Inspektur Akses** | Memeriksa mengapa seseorang diizinkan atau ditolak pada suatu izin (lihat bab 17). | Pemilik Platform, Admin Utama, Admin Unit, Auditor Internal / Keamanan, Pengguna Staf Terautentikasi |
| **Pengaturan** | Aturan domain, kunci API, CSV, kesehatan sistem. | Pemilik Platform, Admin Utama, Auditor Internal / Keamanan |


## 7. Membuat tautan pendek

**Tujuan:** Membuat tautan pendek baru untuk poster, surat, atau media sosial.  
**Siapa:** Peran yang boleh membuat tautan: Pemilik Platform, Admin Utama, Admin Unit, Editor Program / Unit.  

> **Sebelum mulai**
> - Judul yang jelas, misalnya “Pendaftaran Webinar Layanan Pelanggan”.
> - Alamat tujuan lengkap yang diawali `https://`. Salin dari peramban agar tidak salah ketik.
> - Pastikan tujuan **tidak memuat data pribadi** (nama, NIK, atau data sensitif lain) di dalam alamatnya.


### Langkah-langkah

1. Pada menu samping, pilih **Buat Tautan**.

![Dasbor setelah masuk sebagai petugas unit: menu samping sesuai hak akses, tombol Buat Tautan, ringkasan tautan, dan tren kunjungan tautan milik sendiri](screenshots/UI-002-dasbor-petugas.png)

*Gambar 5. Dua cara membuka formulir: menu samping atau tombol di kanan atas. Penanda: 1 = Menu Buat Tautan (samping).*

2. Isi **Judul Tautan**. Tulis kalimat singkat yang menjelaskan isi tujuan. Kolom ini wajib.
3. Pilih cara membuat slug pada **Metode Pembuatan Slug**: **Otomatis** (sistem membuatkan nama acak, misalnya `dk-a1b2c3`) atau **Manual** (Anda memilih nama sendiri).

![Formulir Buat Draf Tautan Pendek dalam keadaan kosong: judul, metode slug (otomatis atau manual), URL tujuan HTTPS, dan tanggal kedaluwarsa opsional](screenshots/UI-004-create-link-kosong.png)

*Gambar 6. Formulir Buat Tautan yang masih kosong. Penanda: 2 = Judul tautan; 3 = Metode slug.*

4. Jika memilih Manual, ketik slug yang diinginkan lalu tunggu tulisan hijau **“tersedia”**. Gunakan huruf kecil a-z, angka 0-9, dan tanda hubung; panjang 3 sampai 64 karakter.
5. Isi **URL Tujuan Akhir** dengan alamat lengkap yang diawali `https://`.
6. Bila perlu, isi **Tanggal Kedaluwarsa** dengan memilih tanggal. Tautan berhenti bekerja pukul 23.59 WIB pada tanggal itu. Kosongkan bila tautan tidak perlu berakhir.

![Formulir Buat Tautan terisi dengan data contoh: judul, slug manual yang diperiksa ketersediaannya, URL tujuan HTTPS, dan tanggal kedaluwarsa (berlaku sampai 23](screenshots/UI-004-create-link.png)

*Gambar 7. Formulir yang sudah diisi dengan data contoh. Penanda: 4 = Slug manual dan pemeriksaan ketersediaan; 5 = URL tujuan; 6 = Tanggal kedaluwarsa.*

7. Pilih **Visibilitas**: **Publik** agar tautan tampil di beranda dan pencarian, atau **Tersembunyi** agar hanya bisa dibuka oleh orang yang tahu alamatnya.
8. Centang **Terbitkan dan Aktifkan Sekarang** bila tautan siap dipakai. Bila dikosongkan, tautan hanya disimpan sebagai **Draf**.
9. Tekan **Simpan & Terbitkan Tautan**.

![Bagian bawah formulir Buat Tautan: pilihan visibilitas di direktori publik, kotak Terbitkan dan Aktifkan Sekarang, serta tombol Simpan dan Terbitkan Tautan](screenshots/UI-004-create-link-kirim.png)

*Gambar 8. Bagian bawah formulir: visibilitas, kotak terbitkan, dan tombol simpan. Penanda: 7 = Pilihan visibilitas; 8 = Kotak terbitkan sekarang; 9 = Tombol Simpan dan Terbitkan.*

> **Hasil yang terlihat**
> Anda kembali ke **Daftar Tautan** dengan pesan konfirmasi. Ada dua kemungkinan pesan, tergantung tujuan Anda (lihat tabel risiko di bawah): tautan **langsung terbit**, atau tautan **menunggu persetujuan** di antrean.

> **Perhatikan**
> - Tulis slug dengan hati-hati. Bila slug diganti setelah alamat dicetak atau dibagikan, **alamat lama berhenti bekerja**.
> - Slug tidak boleh memakai nama yang dicadangkan sistem (admin, api, login, logout, livewire, qr, preview, build).
> - Jangan memasukkan data pribadi pelanggan atau pegawai pada judul, slug, maupun alamat tujuan.
> - Penyingkat tautan lain (misalnya bit.ly) tidak boleh dijadikan tujuan.

> **Jika gagal**
> - **“Slug … sudah digunakan atau terdaftar.”** Pilih slug lain.
> - **“Format slug tidak valid.”** Pakai hanya huruf kecil, angka, dan tanda hubung, tanpa spasi.
> - **“URL tujuan harus berupa HTTPS resmi dan mengarah ke domain terdaftar.”** Periksa awalan `https://`, ejaan alamat, dan apakah domainnya diizinkan (lihat tabel).
> - **“Judul tautan resmi wajib diisi.”** Isi kolom judul.
> - **“Tanggal kedaluwarsa tidak valid.”** Pilih tanggal hari ini atau sesudahnya, atau kosongkan.
> - **“Akses ditolak: akun Anda tidak memiliki izin…”** Peran Anda tidak boleh membuat tautan. Hubungi admin.

![Halaman daftar tautan setelah menyimpan: pesan konfirmasi bahwa tautan berisiko sedang diajukan ke antrean persetujuan peninjau independen](screenshots/UI-004-create-link-berhasil.png)

*Gambar 9. Pesan konfirmasi di Daftar Tautan setelah menyimpan. Penanda 1 menunjuk pesan tersebut. Penanda: 1 = Pesan konfirmasi.*


### Apa yang terjadi setelah Simpan: tingkat risiko tujuan

Sistem memeriksa alamat tujuan dan menggolongkannya menurut **risiko**. Golongan menentukan apakah tautan boleh langsung terbit.

| Tujuan | Risiko | Yang terjadi |
| --- | --- | --- |
| Domain resmi bawaan: `ahliweb.com`, `*.ahliweb.com`, `drive.google.com`, `docs.google.com`, `forms.gle`. | Rendah | Langsung **terbit** jika kotak “Terbitkan dan Aktifkan Sekarang” dicentang. |
| Domain instansi pemerintah lain (`*.go.id`) dan perguruan tinggi (`*.ac.id`). | Sedang | Masuk **antrean persetujuan**. Penyetuju independen harus menyetujui. |
| Domain sah lain yang memakai HTTPS. | Tinggi | Masuk antrean persetujuan, **wajib punya tanggal kedaluwarsa**, dan penyetuju harus memakai MFA. |
| Penyingkat tautan lain (`bit.ly`, `tinyurl.com`, `s.id`), alamat tanpa HTTPS, atau alamat yang memuat nama pengguna dan kata sandi. | Dilarang | **Ditolak** saat disimpan. |

Daftar domain di atas adalah isian bawaan. Admin dapat mengubahnya di **Pengaturan**, tab **Aturan Domain Tujuan** (bab 18); daftar yang berlaku ada di sana.

Tautan yang disimpan sebagai **Draf** (kotak terbitkan tidak dicentang) tetap tercantum di tab **Antrean Menunggu** pada menu Persetujuan sehingga bisa diterbitkan oleh penyetuju yang berwenang.


## 8. Mengirim tautan untuk persetujuan

Bila tujuan tautan berisiko **sedang** atau **tinggi**, tautan tidak langsung terbit. Itulah **persetujuan ganda**: satu orang mengusulkan dan **orang lain** menyetujui, supaya tidak ada yang bisa menerbitkan tautan ke situs berbahaya seorang diri.

**Tujuan:** Memastikan tautan Anda masuk antrean persetujuan dan memantau statusnya.  
**Siapa:** Pengaju, yaitu petugas yang membuat tautan (Pemilik Platform, Admin Utama, Admin Unit, Editor Program / Unit).  

> **Sebelum mulai**
> Sudah menyimpan tautan dan melihat pesan bahwa tautan berada di **antrean persetujuan** (bab 7).


### Langkah-langkah

1. Lihat pesan di **Daftar Tautan**. Pesan ini menyebut domain tujuan dan menyatakan tautan menunggu peninjauan independen.
2. Bila tujuan berisiko tinggi, pastikan **tanggal kedaluwarsa** sudah diisi. Bila belum, penyetuju akan mengisinya (bab 9).
3. Beri tahu **Penyetuju** (lisan atau pesan internal) bahwa ada usulan baru. Aplikasi tidak mengirim pemberitahuan ke surel.
4. Pantau di menu **Persetujuan**. Sebagai pengaju Anda hanya melihat usulan **milik sendiri**, tanpa tombol setujui.

![Halaman daftar tautan setelah menyimpan: pesan konfirmasi bahwa tautan berisiko sedang diajukan ke antrean persetujuan peninjau independen](screenshots/UI-004-create-link-berhasil.png)

*Gambar 10. Pesan di Daftar Tautan: tautan menunggu persetujuan. Penanda: 1 = Pesan konfirmasi.*

![Antrean persetujuan bagi petugas unit: hanya item milik sendiri yang tampil, tanpa tombol setujui (tidak boleh menyetujui usulan sendiri)](screenshots/UI-006-approvals-petugas.png)

*Gambar 11. Menu Persetujuan bagi petugas unit: hanya usulan milik sendiri, tanpa tombol setujui. Penanda: 4 = Tab antrean dan status.*

> **Hasil yang terlihat**
> Usulan tampil di tab **Antrean Menunggu**. Setelah penyetuju menyetujui, tautan berstatus **Aktif** dan bisa dibuka masyarakat.

> **Perhatikan**
> - Tautan yang menunggu persetujuan **belum bisa dibuka** masyarakat. Jangan mencetak kode QR sebelum statusnya Aktif.
> - Anda tidak dapat menyetujui usulan Anda sendiri (kecuali Anda Pemilik Platform atau Admin Utama; lihat bab 9).
> - Mengubah tujuan tautan yang sudah aktif ke alamat berisiko sedang atau tinggi juga menjadi usulan baru. Tautan tetap memakai tujuan lama sampai disetujui.

> **Jika gagal**
> **Usulan lama tidak kunjung diproses.** Hubungi penyetuju atau Admin Utama. Bila usulan salah, perbaiki tujuannya lewat **Edit** di Daftar Tautan (bab 10).


## 9. Menyetujui tautan

**Tujuan:** Memeriksa usulan tautan dan menerbitkannya bila aman.  
**Siapa:** Pemegang izin menyetujui: Pemilik Platform, Admin Utama, Penyetuju Tautan.  

> **Sebelum mulai**
> - Akun Anda **bukan** pengaju usulan itu (kecuali Pemilik Platform atau Admin Utama).
> - Untuk usulan **berisiko tinggi**, MFA pada akun Anda harus aktif.


### Langkah-langkah

1. Pada menu samping pilih **Persetujuan**. Tab **Antrean Menunggu** terbuka lebih dulu.
2. Baca tiap baris: slug dan judul, alamat tujuan, serta **klasifikasi risiko** (sedang atau tinggi).
3. Buka alamat tujuan di tab peramban lain dan pastikan isinya sesuai judul, aman, dan tidak memuat data pribadi.
4. Untuk usulan **berisiko tinggi tanpa tanggal kedaluwarsa**, isi kolom tanggal kedaluwarsa pada baris itu. Tautan berlaku sampai pukul 23.59 WIB pada tanggal tersebut.
5. Bila sudah yakin, tekan **Setujui & Terbitkan**.

![Antrean persetujuan lengkap bagi peninjau independen: tab Antrean Menunggu, Tautan Aktif, dan Ditangguhkan; setiap item berisiko sedang atau tinggi punya klasifikasi risiko dan tombol Setujui dan Terbitkan](screenshots/UI-006-approvals.png)

*Gambar 12. Antrean persetujuan lengkap dengan tiga tab dan klasifikasi risiko. Penanda: 1 = Tab Antrean Menunggu; 2 = Kolom klasifikasi risiko; 5 = Tombol Setujui dan Terbitkan.*

![Item berisiko tinggi tanpa tanggal kedaluwarsa: peninjau independen wajib mengisi tanggal kedaluwarsa (berlaku sampai 23](screenshots/UI-006-approvals-tinggi.png)

*Gambar 13. Usulan berisiko tinggi: tanggal kedaluwarsa wajib diisi sebelum menyetujui. Penanda: 4 = Kolom tanggal kedaluwarsa; 5 = Tombol Setujui dan Terbitkan.*

> **Hasil yang terlihat**
> Muncul pesan hijau **“Tautan berhasil disetujui dan diterbitkan untuk akses publik.”** Baris itu hilang dari antrean dan tautan berstatus **Aktif**.

> **Perhatikan**
> - Menyetujui berarti Anda ikut bertanggung jawab atas tujuan tautan. Jangan menyetujui bila ragu.
> - **Tidak ada tombol Tolak** pada layar ini. Bila usulan tidak layak, **jangan menekan Setujui**. Beri tahu pengaju agar memperbaiki tujuan lewat **Edit**, atau minta admin menindaklanjuti.
> - Tanggal kedaluwarsa hanya bisa diisi penyetuju bila tautan **belum** punya tanggal.
> - **Pengecualian admin.** Pemilik Platform dan Admin Utama boleh menyetujui usulan sendiri (lihat gambar di bawah). Gunakan hanya bila memang tidak ada peninjau lain. Persetujuan tercatat di log audit dengan pengaju dan penyetuju yang sama, dan tautan berisiko tinggi tetap wajib punya tanggal kedaluwarsa.

> **Jika gagal**
> - **“Pemisahan Tugas (SoD): Anda tidak dapat menyetujui tautan berisiko sedang/tinggi yang Anda ajukan sendiri.”** Minta penyetuju lain.
> - **“Tanggal Kedaluwarsa Diperlukan…”** Isi tanggal pada baris tautan, lalu tekan **Setujui & Terbitkan** lagi.
> - **“Tanggal Kedaluwarsa Tidak Valid…”** Pilih tanggal hari ini atau sesudahnya.
> - **“Verifikasi Ganda (MFA) Diperlukan…”** Minta admin mengaktifkan MFA untuk akun Anda (bab 16), lalu coba lagi.
> - **“Akses Ditolak: Akun Anda tidak memiliki izin…”** Peran Anda tidak memegang izin menyetujui.
> - **“Gagal memproses persetujuan…”** Tautan mungkin sudah disetujui orang lain. Muat ulang halaman.

![Admin Utama (dibebaskan dari pemisahan tugas sejak v1](screenshots/UI-006-approvals-admin-sendiri.png)

*Gambar 14. Admin Utama melihat tombol **Setujui & Terbitkan** pada usulannya sendiri (pengecualian admin). Penanda: 1 = Item usulan sendiri; 2 = Tombol Setujui dan Terbitkan.*

![Antrean setelah satu tautan berisiko tinggi disetujui dan diterbitkan: pesan konfirmasi hijau dan item hilang dari antrean menunggu](screenshots/UI-006-approvals-disetujui.png)

*Gambar 15. Pesan hijau setelah tautan disetujui dan diterbitkan. Penanda: 1 = Pesan konfirmasi.*


## 10. Daftar tautan dan mengedit

**Tujuan:** Mencari tautan, melihat statusnya, dan mengubah judul, tujuan, visibilitas, atau tanggal kedaluwarsa.  
**Siapa:** Semua petugas melihat daftar. Mengubah tautan: Pemilik Platform, Admin Utama, Admin Unit, Editor Program / Unit, Penyetuju Tautan. Petugas unit hanya melihat tautan **buatan sendiri**; Pemilik Platform, Admin Utama, dan Penyetuju melihat **semua**.  

> **Sebelum mulai**
> Tautan yang akan diubah sudah ada dan tidak berstatus **Diarsipkan** (tautan arsip permanen, tidak bisa diubah).


### Langkah-langkah

1. Pilih **Daftar Tautan** di menu samping.
2. Ketik kata kunci (slug, judul, atau bagian alamat tujuan) pada **kolom pencarian**, lalu tekan **Cari & Filter**.
3. Gunakan **Filter Status** dan **Filter Visibilitas** untuk mempersempit daftar. Tekan **Reset** untuk membersihkan.
4. Baca **tabel**. Tiap baris memuat slug, judul, tujuan, status, visibilitas, dan tombol aksi.

![Daftar tautan sebagai petugas unit: hanya tautan yang dibuat sendiri tampil; ada pencarian, filter status dan visibilitas, serta tombol Tambah Tautan Baru](screenshots/UI-003-links-petugas.png)

*Gambar 16. Daftar Tautan milik petugas unit. Penanda: 2 = Kolom pencarian; 3 = Filter; 4 = Tabel daftar tautan.*

5. Tekan **Edit** pada baris tautan. Formulir terbuka di bawah baris itu.
6. Ubah **Slug**, **Judul**, atau **URL tujuan** bila perlu.
7. Ubah **Status** hanya bila diperlukan: tetap seperti sekarang, **Ditangguhkan**, atau **Diarsipkan**. Mengaktifkan tautan dilakukan penyetuju lewat menu Persetujuan.
8. Ubah **Tanggal Kedaluwarsa** bila perlu (aturannya di kotak Perhatikan).
9. Tekan tombol simpan pada formulir itu.

![Formulir edit sebaris pada Daftar Tautan: slug, judul, URL tujuan, status, visibilitas, dan tanggal kedaluwarsa (untuk tautan aktif berisiko tinggi tanggal hanya boleh dimajukan)](screenshots/UI-003-edit-link.png)

*Gambar 17. Formulir edit yang terbuka di bawah baris tautan. Penanda: 6 = Slug; 7 = Status; 8 = Tanggal kedaluwarsa.*

> **Hasil yang terlihat**
> Muncul pesan bahwa perubahan berhasil disimpan dan tercatat di log audit. Bila tujuan baru perlu peninjauan, pesan menyebut bahwa tujuan baru **menunggu persetujuan** dan tautan tetap memakai tujuan lama.

> **Perhatikan**
> - **Arti status:** **Draf** (belum terbit), **Menunggu Persetujuan**, **Aktif** (bisa dibuka), **Ditangguhkan** (dihentikan sementara), **Kedaluwarsa** (lewat tanggal berakhir, tidak bisa dibuka), **Diarsipkan** (permanen).
> - **Hapus** pada baris tautan sebenarnya **mengarsipkan** tautan. Arsip bersifat **permanen**: tidak bisa diubah atau dipulihkan, dan alamatnya tidak pernah bisa dipakai lagi.
> - **Sembunyikan** menarik tautan dari beranda dan pencarian publik, tetapi tautan tetap bisa dibuka oleh yang tahu alamatnya. **Tampilkan** mengembalikannya.
> - Tautan **aktif berisiko tinggi**: tanggal kedaluwarsa hanya boleh **dimajukan** (dipercepat), tidak boleh dikosongkan. Memperpanjang hanya bisa oleh penyetuju yang bukan pengaju tujuan itu.
> - Mengganti slug membuat alamat lama tidak berlaku. Jangan lakukan setelah alamat dicetak.
> - Tujuan baru berisiko rendah pada tautan aktif langsung berlaku. Tujuan baru berisiko sedang atau tinggi menjadi usulan baru.

> **Jika gagal**
> - **“Tautan tidak ditemukan atau bukan milik akun Anda.”** Tautan itu dibuat orang lain atau tidak ada. Petugas unit hanya boleh mengubah tautan buatan sendiri.
> - **“Tautan yang diarsipkan bersifat permanen dan tidak dapat diubah.”** Buat tautan baru bila perlu.
> - **“Tanggal kedaluwarsa tidak valid.”** Pilih hari ini atau sesudahnya.
> - **“Perpanjangan kedaluwarsa tautan risiko tinggi… harus dilakukan peninjau independen.”** Hubungi penyetuju.
> - **“Tanggal kedaluwarsa… tidak dapat dihapus.”** Untuk tautan aktif berisiko tinggi tanggal tidak boleh dikosongkan.
> - **“Akses ditolak: akun Anda tidak memiliki izin…”** Peran Anda tidak boleh melakukan aksi itu (misalnya Editor tidak boleh mengarsipkan).

![Daftar semua tautan (pemilik melihat tautan semua pembuat) dengan slug, judul, URL tujuan, status, visibilitas, dan tombol Analitik, Buka, Edit, Hapus](screenshots/UI-003-links.png)

*Gambar 18. Daftar Tautan milik admin (Pemilik Platform): memperlihatkan tautan semua pembuat. Penanda: 1 = Kolom pencarian; 2 = Tabel daftar tautan.*


## 11. Kode QR

**Kode QR** adalah kotak berpola yang bisa dipindai dengan kamera ponsel untuk membuka tautan. Kode QR di aplikasi ini membawa **tautan pendek**, bukan alamat panjang, dan berlogo lambang daerah. Karena itu Anda bisa mengubah tujuan tanpa mencetak ulang QR.

**Tujuan:** Mengunduh kode QR sebuah tautan untuk dicetak atau dipasang di media.  
**Siapa:** Pemegang izin kode QR: Pemilik Platform, Admin Utama, Admin Unit, Penyetuju Tautan, Analis Kampanye & Statistik.  

> **Sebelum mulai**
> Tautan sudah berstatus **Aktif**.


### Langkah-langkah

1. Buka **Daftar Tautan** dan cari tautannya.
2. Tekan **Lihat QR** di bawah slug tautan itu. Halaman **Pratinjau & Unduh Kode QR** terbuka.
3. Periksa **rincian tautan**: judul, alamat publik, dan tujuan akhir. Pastikan benar.
4. Tekan **Unduh Gambar PNG** untuk dokumen Word atau presentasi dan media sosial.
5. Atau tekan **Unduh Vektor SVG** untuk cetak besar seperti spanduk dan baliho, karena tetap tajam saat diperbesar.

![Pratinjau kode QR resmi bertanda logo merek untuk tautan /buka/promo-layanan, rincian tautan, serta tombol Unduh Gambar PNG dan Unduh Vektor SVG](screenshots/UI-007-qr-code.png)

*Gambar 19. Halaman pratinjau dan unduh kode QR. Penanda: 3 = Rincian tautan; 4 = Tombol Unduh Gambar PNG; 5 = Tombol Unduh Vektor SVG.*

> **Hasil yang terlihat**
> Berkas gambar QR tersimpan di folder unduhan peramban Anda.

> **Perhatikan**
> - **Uji dulu.** Pindai QR dengan dua ponsel berbeda dan pastikan membuka tujuan yang benar sebelum mencetak banyak.
> - Saran praktis (bukan aturan sistem): cetak minimal sekitar 2,5 cm persegi, kontras gelap di atas terang, dan beri ruang kosong di sekeliling kode.
> - Jangan memotong atau menutup bagian QR, juga jangan menambahkan hiasan di atasnya.
> - Cetak hanya setelah tautan **Aktif**. QR tautan yang belum terbit atau sudah ditangguhkan tidak membawa pemindai ke tujuan.

> **Jika gagal**
> - **Halaman tidak ditemukan saat membuka QR.** Tautan itu bukan milik Anda (petugas unit hanya bisa membuka QR tautan buatan sendiri) atau sudah tidak ada.
> - **QR dipindai tetapi muncul halaman “tidak ditemukan”.** Tautan belum aktif, kedaluwarsa, atau ditangguhkan.


## 12. Yang dilihat masyarakat

Bab ini menunjukkan sisi publik. Anda mungkin perlu menjelaskannya kepada warga, atau memeriksa tampilan tautan yang baru terbit.

**Tujuan:** Mencari dan membuka tautan resmi sebagai pengunjung, serta memahami halaman yang muncul.  
**Siapa:** Siapa saja, tanpa perlu masuk.  

> **Sebelum mulai**
> Alamat portal `https://s.ahliweb.com/buka/` atau tautan pendek dari poster atau QR.


### Langkah-langkah

1. Buka `https://s.ahliweb.com/buka/`. **Beranda publik** memuat daftar tautan resmi yang berstatus Aktif dan bervisibilitas Publik.
2. Ketik kata kunci pada **kotak pencarian**, misalnya “promo”.
3. Tekan **Cari Tautan**. Hanya tautan yang cocok yang tampil.
4. Tekan **Buka Tautan** pada tautan yang Anda inginkan.
5. Bila ada tautan yang mencurigakan, tekan **Laporkan** (bab 15).

![Hasil pencarian di beranda publik untuk kata kunci 'promo': hanya tautan yang cocok yang tampil, lengkap dengan tujuan resmi yang aman](screenshots/UI-008-public-search.png)

*Gambar 20. Hasil pencarian kata kunci di beranda publik. Penanda: 2 = Kotak pencarian; 3 = Tombol Cari Tautan; 4 = Hasil pencarian.*

![Beranda publik portal tautan: kotak pencarian tautan resmi, daftar tautan publik terverifikasi dengan tombol Buka Tautan dan Laporkan, serta menu Laporkan Penyalahgunaan](screenshots/UI-008-public-home.png)

*Gambar 21. Beranda publik. Penanda 5 menunjuk tombol Laporkan di menu atas. Penanda: 5 = Tombol Laporkan.*

> **Hasil yang terlihat**
> Peramban membuka **halaman perantara** sekitar satu detik, lalu otomatis menuju tujuan resmi. Bila tidak berpindah, tekan **Lanjutkan ke Tujuan**.

> **Perhatikan**
> - Halaman perantara menyebut bahwa ini **Tautan Resmi Terverifikasi** milik organisasi pemilik layanan dan menampilkan alamat tujuan. Masyarakat dapat memastikan tujuan sebelum melanjutkan.
> - Bila telemetri statistik diaktifkan pengelola, halaman perantara membaca ukuran layar perangkat; lihat bab 13.

> **Jika gagal**
> **Halaman “tidak ditemukan”.** Alamat salah ketik, atau tautannya sudah kedaluwarsa, ditangguhkan, atau diarsipkan. Halaman ini sengaja tidak menyebut sebabnya dan tidak membocorkan tujuan. Cari lewat kotak pencarian di halaman itu, atau kembali ke beranda.

![Halaman perantara yang dilihat masyarakat saat membuka tautan pendek resmi: menyebut tautan resmi organisasi dan tujuan, lalu mengalihkan otomatis sekitar satu detik](screenshots/UI-009-halaman-pengalihan.png)

*Gambar 22. Halaman perantara saat membuka tautan pendek resmi. Penanda 1 menunjuk tombol lanjut. Penanda: 1 = Tombol Lanjutkan ke Tujuan.*

![Halaman status tautan tidak ditemukan (404) yang aman: tidak membocorkan tujuan pribadi dan mengarahkan pengguna kembali ke beranda atau menu Laporkan](screenshots/UI-009-status-page.png)

*Gambar 23. Halaman “tidak ditemukan” yang aman. Penanda 1 menunjuk judul status. Penanda: 1 = Judul status 404.*

![Beranda publik di layar ponsel (390x844, skala piksel 2): menu, kotak pencarian, dan daftar tautan tersusun satu kolom](screenshots/UI-008-public-mobile.png)

*Gambar 24. Beranda publik di layar ponsel. Penanda: 1 = Kotak pencarian.*


## 13. Statistik klik

**Tujuan:** Melihat berapa kali tautan dibuka dan dari perangkat apa, untuk menilai jangkauan kampanye.  
**Siapa:** Pemegang izin statistik: Pemilik Platform, Admin Utama, Admin Unit, Editor Program / Unit, Penyetuju Tautan, Analis Kampanye & Statistik, Auditor Internal / Keamanan. Petugas unit hanya melihat statistik tautan **buatan sendiri**.  

> **Sebelum mulai**
> Tautan sudah aktif dan pernah dibuka.


### Langkah-langkah

1. Pilih **Analitik Klik** di menu samping.
2. Baca **kartu ringkasan**: total klik, pengunjung terverifikasi, klik bot yang disaring, dan keterangan batas privasi.
3. Gunakan **kolom pencarian** untuk mencari tautan tertentu.
4. Lihat **tabel statistik harian** per tautan.
5. Tekan **Analitik Detail** pada satu tautan untuk melihat rinciannya.

![Analitik klik agregat: total klik, pengunjung terverifikasi, bot yang disaring, kepatuhan privasi k=10, dan statistik harian per tautan dengan tombol Analitik Detail](screenshots/UI-010-analytics.png)

*Gambar 25. Halaman Analitik Klik. Penanda: 2 = Kartu ringkasan; 3 = Kolom pencarian; 4 = Tabel statistik harian; 5 = Tombol Analitik Detail.*

6. Pada halaman detail, baca sebaran **sistem operasi**, **peramban**, **tipe perangkat**, dan **kota**.
7. Tekan **Ekspor CSV** bila ingin mengolah angka di Excel.
8. Tekan **Kode QR** untuk membuka kode QR tautan itu.

![Analitik detail satu tautan: total akses, pengunjung manusia, bot, pengunjung unik, serta sebaran sistem operasi, peramban, tipe perangkat, dan kota; tersedia ekspor CSV](screenshots/UI-010-detail-analytics.png)

*Gambar 26. Analitik detail satu tautan. Penanda: 6 = Kartu ringkasan; 7 = Tombol Ekspor CSV; 8 = Tombol Kode QR.*

> **Hasil yang terlihat**
> Angka klik harian dan sebaran perangkat tampil. Tautan baru butuh waktu sebelum angkanya terlihat.

> **Perhatikan**
> - **Klik bukan orang.** Satu orang bisa mengeklik berkali-kali, dan klik tidak berarti seseorang sudah dilayani. Jangan menyebut klik sebagai “jumlah orang”.
> - **Privasi.** Statistik tidak mencatat nama atau identitas pengunjung. Angka harian yang kurang dari **10** ditampilkan sebagai **“<10”** supaya kelompok kecil tidak bisa dikenali.
> - **Telemetri bersifat pilihan (opt-in).** Catatan per kunjungan (perangkat, kota) hanya terkumpul bila pengelola server menyalakannya; bawaannya **mati**. Bila menyala, alamat IP **disamarkan** (IPv4 dipotong sampai blok /24, IPv6 sampai /48), sumber rujukan dipangkas, dan catatan dihapus setelah **90 hari**. Statistik harian disimpan 13 bulan.
> - Bila peramban pengunjung menolak izin lokasi atau ukuran layar, angkanya tidak dicatat. Itu wajar.

> **Jika gagal**
> - **Halaman tidak ditemukan pada analitik detail.** Tautan bukan milik Anda atau tidak ada.
> - **Angka masih nol.** Tautan belum pernah dibuka, belum aktif, atau telemetri per-kunjungan sedang mati.


## 14. Menangguhkan tautan darurat dan memulihkan

**Menangguhkan** berarti menghentikan tautan **seketika** tanpa menghapusnya. Lakukan bila tautan berbahaya, salah sasaran, atau memuat data yang tidak boleh terbuka. Tautan ditangguhkan bisa dipulihkan setelah dinyatakan aman.

**Tujuan:** Menghentikan tautan bermasalah dengan cepat, lalu mengaktifkannya kembali bila sudah aman.  
**Siapa:** Pemegang izin menangguhkan: Pemilik Platform, Admin Utama, Penyetuju Tautan. Memulihkan: Pemilik Platform, Admin Utama, Penyetuju Tautan.  

> **Sebelum mulai**
> Anda sudah memastikan masalahnya (lihat bab 15 untuk laporan masyarakat).


### Langkah-langkah

1. Pilih **Persetujuan** di menu samping, lalu buka tab **Tautan Aktif**.
2. Cari tautan yang bermasalah di tabel.
3. Tekan **Tangguhkan Darurat** pada barisnya. Konfirmasi bila diminta.

![Tab Tautan Aktif pada Persetujuan: setiap tautan aktif punya tombol Tangguhkan Darurat untuk menghentikan tautan berbahaya seketika](screenshots/UI-006-approvals-aktif.png)

*Gambar 27. Tab Tautan Aktif dengan tombol Tangguhkan Darurat. Penanda: 1 = Tab Tautan Aktif; 2 = Tabel tautan aktif; 3 = Tombol Tangguhkan Darurat.*

4. Untuk memulihkan, buka tab **Tautan Ditangguhkan**.
5. Tekan tombol **Pulihkan Tautan** pada baris tautan yang sudah dinyatakan aman.

![Tab Tautan Ditangguhkan: tautan yang dihentikan darurat tampil beserta tombol untuk mengaktifkan kembali setelah dinyatakan aman](screenshots/UI-006-approvals-ditangguhkan.png)

*Gambar 28. Tab Tautan Ditangguhkan. Penanda: 4 = Tab Tautan Ditangguhkan.*

> **Hasil yang terlihat**
> Muncul pesan bahwa tautan **ditangguhkan darurat**. Pengunjung yang membuka tautan itu melihat halaman “tidak ditemukan”. Setelah dipulihkan, tautan kembali aktif.

> **Perhatikan**
> - Menangguhkan **tidak menghapus** tautan. Menghapus (arsip) bersifat permanen dan tidak sama dengan menangguhkan.
> - Beri tahu pemilik tautan dan catat alasan penangguhan (misalnya di catatan resolusi laporan, bab 15).
> - Kode QR dan tautan yang sudah tersebar berhenti bekerja selama ditangguhkan.

> **Jika gagal**
> - **“Gagal menangguhkan tautan.”** Tautan mungkin sudah diarsipkan atau sudah ditangguhkan orang lain. Muat ulang halaman.
> - **“Gagal memulihkan tautan.”** Hanya tautan berstatus **Ditangguhkan** yang bisa dipulihkan.
> - **Tombol tidak ada.** Peran Anda tidak memegang izin itu.


## 15. Laporan masyarakat dan penanganannya


### A. Masyarakat melaporkan tautan bermasalah

**Tujuan:** Memberi tahu pengelola layanan tentang tautan yang berbahaya, salah, atau tidak boleh terbuka.  
**Siapa:** Siapa saja, tanpa perlu masuk.  

> **Sebelum mulai**
> - Alamat tautan yang dilaporkan (slug).
> - Uraian singkat masalahnya.


### Langkah-langkah

1. Buka `https://s.ahliweb.com/buka/laporan`, atau tekan **Laporkan** di beranda atau di samping tautan yang bersangkutan.
2. **Langkah 1:** cari tautan yang bermasalah pada kolom pencarian, lalu tekan **Cari Tautan**.

![Halaman Laporkan Penyalahgunaan Tautan Pendek: Langkah 1 mencari tautan bermasalah, Langkah 2 mengisi formulir laporan](screenshots/UI-018-abuse-report.png)

*Gambar 29. Halaman Laporkan Penyalahgunaan, Langkah 1. Penanda: 2 = Kolom pencarian tautan.*

3. **Langkah 2:** periksa kolom **slug yang dilaporkan**.
4. Pilih **penyebab laporan**: tidak untuk publik atau rahasia, phishing atau penipuan, salah sasaran atau informasi salah, atau penyebab lain.
5. Tulis **uraian masalah** (5 sampai 1.000 karakter) dengan jelas.
6. Isi kontak Anda bila bersedia dihubungi (**boleh dikosongkan**).
7. Jawab **soal hitung** anti-spam.
8. Tekan **Kirim Laporan**.

![Langkah 2 formulir Laporkan Penyalahgunaan: slug yang dilaporkan, pilihan penyebab, uraian masalah, kontak pelapor (opsional), soal hitung anti-spam, dan tombol Kirim Laporan](screenshots/UI-018-abuse-report-form.png)

*Gambar 30. Formulir laporan. Penanda: 3 = Slug yang dilaporkan; 4 = Pilihan penyebab laporan; 5 = Uraian masalah; 7 = Soal hitung anti-spam; 8 = Tombol Kirim Laporan.*

> **Hasil yang terlihat**
> Layar menampilkan konfirmasi dengan **nomor laporan**. Administrator akan menindaklanjuti.

> **Perhatikan**
> - **Jangan menulis data pribadi** (nama, NIK, nomor identitas lain) pada uraian laporan.
> - Kontak pelapor bersifat pilihan. Bila diisi, hanya peninjau berwenang yang dapat melihatnya.

> **Jika gagal**
> - **Pesan bahwa deskripsi terlalu singkat atau slug tidak ditemukan.** Periksa slug dan tulis uraian minimal 5 karakter.
> - **Soal hitung salah.** Hitung ulang.

![Konfirmasi setelah laporan terkirim: nomor laporan dan pesan bahwa tim administrator akan menindaklanjuti](screenshots/UI-018-abuse-report-terkirim.png)

*Gambar 31. Konfirmasi laporan terkirim. Penanda 1 menunjuk kotak konfirmasi dan nomor laporan. Penanda: 1 = Kotak konfirmasi laporan terkirim.*


### B. Admin menangani laporan (triase)

**Tujuan:** Memeriksa laporan masyarakat dan mengambil tindakan pada tautan yang dilaporkan.  
**Siapa:** Pemegang izin triase laporan: Pemilik Platform, Admin Utama, Penyetuju Tautan, Auditor Internal / Keamanan. Petugas lain hanya melihat laporan atas tautan buatan sendiri, **tanpa** kontak pelapor, dan tidak dapat menindaklanjuti.  

> **Sebelum mulai**
> Spanduk merah “laporan masuk” di dasbor, atau buka menu **Laporan Masuk**.


### Langkah-langkah

1. Pilih **Laporan Masuk** di menu samping.
2. Lihat **hitungan laporan** per status di bagian atas.
3. Gunakan **filter** bila perlu, lalu baca **tabel laporan**: tautan, penyebab, dan uraian.
4. Periksa sendiri tautan yang dilaporkan, termasuk tujuannya.
5. Tekan **Triase Laporan**. Pilih aksi: **Mulai Investigasi**, **Sembunyikan** dari publik, **Tangguhkan**, **Arsipkan**, atau **Tolak/Abaikan** bila tautan terbukti aman.
6. Tulis **catatan resolusi** (alasan tindakan), lalu tekan **Eksekusi Triase**.

![Laporan masuk dari masyarakat: hitungan per status, filter, dan tabel laporan beserta penyebab (phishing, salah sasaran, tautan rusak), kontak pelapor, dan tombol Triase Laporan](screenshots/UI-018-admin-reports.png)

*Gambar 32. Halaman Laporan Masuk untuk admin. Penanda: 2 = Hitungan laporan per status; 3 = Tabel laporan; 5 = Tombol Triase Laporan.*

> **Hasil yang terlihat**
> Status laporan berubah dan tindakan pada tautan (bila ada) berlaku seketika. Tindakan tercatat di log audit.

> **Perhatikan**
> - **Arsipkan permanen.** Pilih arsip hanya bila tautan memang tidak akan dipakai lagi. Untuk menghentikan sementara, pilih **Tangguhkan**.
> - Pilih **Mulai Investigasi** bila masih memeriksa; laporan baru dianggap selesai setelah ada tindakan atau penolakan.
> - Catatan resolusi harus jelas bagi pemeriksa di kemudian hari. Jangan menulis data pribadi.
> - Untuk tautan berbahaya yang mendesak, boleh langsung memakai **Tangguhkan Darurat** (bab 14).

> **Jika gagal**
> - **Tombol Triase tidak ada.** Peran Anda tidak memegang izin triase.
> - **Laporan tidak terlihat.** Petugas unit hanya melihat laporan atas tautan buatannya sendiri.


## 16. Pengguna dan unit (admin)

**Tujuan:** Mendaftarkan petugas baru, mengubah data atau peran akun, mengatur MFA, dan menangguhkan akun.  
**Siapa:** Pemegang izin mengundang pengguna: Pemilik Platform, Admin Utama, Admin Unit.  

> **Sebelum mulai**
> - Permohonan tertulis dari atasan petugas (nama, surel kerja, unit, peran).
> - Pastikan permohonan sesuai kebutuhan tugas (prinsip hak akses secukupnya).


### Langkah-langkah

1. Pilih **Pengguna** di menu samping.
2. Tekan **Tambah Petugas Baru**. Formulir pendaftaran terbuka.
3. Isi **Nama petugas** dan **Email kerja**.
4. Pilih **Unit organisasi** dan **Peran** petugas. Beri peran serendah yang memadai. Daftar peran hanya memuat peran yang boleh Anda berikan; Admin Unit hanya dapat memberi peran dalam batas wewenangnya.
5. Isi **kata sandi sementara** (minimal 8 karakter). Bila dikosongkan, sistem membuatkan.
6. Pilih **status MFA** (bawaan: nonaktif). Bila diaktifkan, layar berikutnya menampilkan **kunci rahasia MFA** untuk petugas.
7. Tekan tombol simpan.

![Formulir Daftarkan Akun Petugas Baru: nama, email kerja, unit organisasi, peran, kata sandi sementara, dan status MFA (diisi data contoh; kata sandi tidak ditampilkan)](screenshots/UI-012-user-add.png)

*Gambar 33. Formulir Daftarkan Akun Petugas Baru. Penanda: 3 = Nama petugas; 3 = Email kerja; 4 = Unit organisasi; 4 = Peran; 7 = Tombol simpan.*

> **Hasil yang terlihat**
> Layar menampilkan **surel dan kata sandi awal** (serta kunci MFA bila MFA diaktifkan). Catat saat itu juga dan serahkan **langsung** kepada petugas. Bila Anda memilih peran sensitif (lihat kotak Perhatikan), akun dibuat tetapi tampil kotak kuning **“Akun dibuat: peran … menunggu persetujuan pihak kedua”** dan akun belum memiliki peran aktif.

> **Perhatikan**
> - Serahkan kata sandi awal secara langsung atau lewat pesan pribadi. **Jangan** lewat grup percakapan.
> - **Edit dan Sandi** mengubah data akun atau mengatur ulang kata sandi. **Nonaktifkan MFA** atau **Aktifkan MFA** dipakai bila ponsel petugas hilang atau diganti.
> - **Tangguhkan** akun bila petugas pindah tugas atau purna. Akun Pemilik Platform dilindungi (MFA wajib, tidak bisa dimatikan).
> - **Cakupan unit.** Daftar Pengguna hanya memuat akun dalam cakupan Anda. Admin Unit hanya melihat dan mengubah akun di unitnya dan unit di bawahnya. Akun tingkat organisasi ditandai **“Akun tingkat organisasi: di luar kewenangan Admin Unit”**, dan akun Pemilik Platform ditandai **“Akun Pemilik Dilindungi”**: keduanya tidak bisa diubah dari akun Admin Unit.
> - **Staf dasar** (peran Pengguna Staf Terautentikasi) hanya melihat **akunnya sendiri** di daftar ini dan tidak dapat mengubah akun rekan.
> - **Peran sensitif tidak langsung aktif.** Memilih Admin Utama, Penyetuju Tautan, atau Auditor Internal / Keamanan hanya mencatat **permintaan**. Peran baru berlaku setelah akun lain yang berwenang menyetujuinya di menu **Peran & Izin** (bab 17). Pemohon tidak dapat menyetujui permintaannya sendiri, dan peran akun yang sudah ada tidak berubah selama permintaan menunggu. Tindakan ini berlaku juga bagi Admin Utama dan Pemilik Platform.

> **Jika gagal**
> - **Data formulir tidak lengkap atau tidak valid.** Nama minimal 2 karakter, surel valid, kata sandi minimal 8 karakter.
> - **Surel sudah terdaftar.** Gunakan surel lain atau cari akun yang sudah ada.
> - **“Akses Ditolak: akun Anda tidak berwenang atas tindakan ini atau pengguna tersebut berada di luar cakupan unit Anda.”** Peran Anda tidak memegang izin itu, atau akun yang dituju di luar unit Anda. Tidak ada perubahan yang tersimpan.

![Manajemen pengguna: pencarian, filter peran dan status, tombol Tambah Petugas Baru, dan per akun tombol Edit dan Sandi, Nonaktifkan MFA, serta Tangguhkan](screenshots/UI-012-user-management.png)

*Gambar 34. Daftar pengguna dengan tombol aksi per akun. Penanda: 1 = Tombol Tambah Petugas Baru; 2 = Tombol Edit dan Sandi.*


### Melihat susunan unit

Menu **Unit Organisasi** menampilkan susunan organisasi Anda; data bawaan memuat 8 unit. Admin Utama dan Pemilik Platform melihat seluruh susunan; Admin Unit hanya melihat unitnya dan unit di bawahnya. Formulir menambah unit (isi **nama**, **kode**, dan **unit induk**, lalu simpan) hanya tampil bagi pemegang izin membuat unit, yaitu tingkat organisasi.

![Hierarki unit organisasi: akar organisasi, kantor pusat, divisi, dan cabang beserta pencarian dan formulir tambah unit](screenshots/UI-013-unit-hierarchy.png)

*Gambar 35. Hierarki unit organisasi. Penanda: 1 = Kolom pencarian; 2 = Tabel hierarki unit.*

> **Perhatikan**
> Memindahkan atau menambah unit mengubah cakupan hak akses petugas. Lakukan hanya atas keputusan pimpinan dan catat dasarnya.


## 17. Peran, kebijakan, dan inspektur akses

Bab ini membahas tiga menu kelompok **IAM & Keamanan**. Daftar peran dan daftar kebijakan hanya dibaca; mengubah peran atau kebijakan tidak dilakukan dari layar ini pada versi 1.5.8. Yang dapat Anda kerjakan di sini: memutuskan permintaan peran sensitif, menguji alamat tujuan di simulator, dan memeriksa hak akses seseorang.


### Peran dan Izin

Menampilkan 8 peran bawaan dengan jumlah izin dan **pengguna aktif**, serta katalog 62 izin. Jumlah pengguna aktif dihitung dalam cakupan Anda: Admin Unit hanya menghitung penugasan di unitnya. Di atas daftar peran, pemegang izin memutuskan permintaan peran tampil bagian **Permintaan Peran Menunggu Persetujuan**.

**Tujuan:** Menyetujui atau menolak permintaan pemberian peran sensitif yang diajukan akun lain (persetujuan pihak kedua).  
**Siapa:** Pemegang izin menyetujui permintaan peran: Pemilik Platform, Admin Utama. Pemohon dan pengguna yang menjadi target permintaan **tidak boleh** memutuskannya.  

> **Sebelum mulai**
> - Ada permintaan yang menunggu. Pemohon melihat kotak kuning “menunggu persetujuan pihak kedua” di menu Pengguna (bab 16).
> - Permohonan tertulis atasan petugas sudah Anda terima dan sesuai dengan permintaan di layar (lihat SOP P-04).


### Langkah-langkah

1. Pilih **Peran & Izin** di menu samping.
2. Cari bagian **Permintaan Peran Menunggu Persetujuan** di atas daftar peran. Angka dalam tanda kurung adalah jumlah permintaan yang menunggu. Bagian ini hanya tampil bagi pemegang izin menyetujui permintaan peran.
3. Baca tiap baris: **pemohon**, **pengguna target**, **peran** yang diminta, **cakupan**, **unit**, **waktu**, dan **alasan**. Cocokkan dengan permohonan tertulis.
4. Untuk menyetujui, tekan **Setujui** pada baris itu. Peran langsung aktif bagi pengguna target.
5. Untuk menolak, isi kolom **Alasan** (wajib, paling sedikit 3 karakter) lalu tekan **Tolak**. Tidak ada peran yang diberikan.

![Peran dan Hak Akses: antrean Permintaan Peran Menunggu Persetujuan yang terisi](screenshots/UI-014-rbac-roles-antrean.png)

*Gambar 36. Antrean Permintaan Peran Menunggu Persetujuan sebagaimana dilihat penyetuju independen: satu permintaan peran Admin Utama untuk akun contoh, dengan kolom alasan serta tombol Setujui dan Tolak. Penanda: 2 = Judul antrean permintaan peran; 3 = Tabel permintaan peran; 4 = Tombol Setujui; 5 = Kolom alasan keputusan; 5 = Tombol Tolak.*

> **Hasil yang terlihat**
> Muncul pesan **“Permintaan disetujui: peran kini aktif untuk pengguna target dan dicatat dalam audit trail.”** atau **“Permintaan ditolak: tidak ada peran yang diberikan.”** Baris itu hilang dari daftar, dan keputusan tercatat di log audit.

> **Perhatikan**
> - **Dua orang berbeda.** Pada baris yang Anda ajukan sendiri tertulis “Anda pemohon: tidak dapat memutuskan”, dan pada baris yang menjadikan Anda target tertulis “Anda pengguna target: tidak dapat memutuskan”. Pengecualian pemisahan tugas bagi admin untuk persetujuan tautan (bab 3) **tidak berlaku** di sini.
> - Permintaan hanya menjadi peran aktif setelah disetujui. Selama menunggu, akun target tetap memakai peran lamanya; akun yang baru dibuat belum memiliki peran aktif.
> - Layar menampilkan paling banyak 50 permintaan tertua. Selesaikan dulu yang tampil, lalu muat ulang halaman.

> **Jika gagal**
> - **“Ditolak: pemohon tidak dapat memutuskan permintaannya sendiri.”** Minta pihak kedua yang berwenang.
> - **“Ditolak: pengguna target tidak dapat menyetujui pemberian peran untuk dirinya sendiri.”** Minta pihak kedua yang berwenang.
> - **“Permintaan ini sudah diputuskan sebelumnya.”** Seseorang sudah memutuskannya. Muat ulang halaman.
> - **“Permintaan tidak ditemukan atau berada di luar cakupan Anda.”** Muat ulang halaman; bila tetap tidak ada, hubungi pengelola teknis.
> - **“Alasan penolakan wajib diisi (minimal 3 karakter).”** Isi kolom Alasan, lalu tekan **Tolak** lagi.
> - **“Akses ditolak: akun Anda tidak berwenang memutuskan permintaan peran.”** Peran Anda tidak memegang izin itu.

![Peran RBAC: delapan peran bawaan beserta jumlah izin dan pengguna aktif, katalog 62 izin, dan mekanisme dual-control](screenshots/UI-014-rbac-roles.png)

*Gambar 37. Layar Peran & Izin yang sama dilihat oleh **pemohon**: pada baris permintaannya tertulis “Anda pemohon: tidak dapat memutuskan”, tanpa tombol keputusan. Penanda 1 menunjuk kartu ringkasan, penanda 2 tabel peran di bawah antrean. Penanda: 1 = Kartu ringkasan; 2 = Tabel peran.*


### Kebijakan Akses

Menampilkan aturan akses otomatis yang berlaku, antara lain **pemisahan tugas** pembuat dan penyetuju, serta kewajiban **MFA** untuk hak istimewa. Hanya peran tertentu yang dapat membukanya; Admin Unit tidak dapat.

![Kebijakan ABAC deklaratif yang berlaku, antara lain pemisahan tugas pembuat dan penyetuju (POL-LINK-SOD) dan wajib MFA untuk hak istimewa](screenshots/UI-015-abac-policies.png)

*Gambar 38. Daftar kebijakan akses. Penanda: 1 = Kartu ringkasan; 2 = Tabel kebijakan.*

**Tujuan:** Menguji bagaimana sebuah alamat tujuan akan dinilai sistem sebelum dipakai pada tautan.  
**Siapa:** Pemegang izin menjalankan simulasi: Pemilik Platform, Admin Utama, Auditor Internal / Keamanan.  

> **Sebelum mulai**
> Alamat tujuan lengkap yang ingin diuji, diawali `https://`.


### Langkah-langkah

1. Pilih **Kebijakan Akses** di menu samping, lalu gulir ke bagian **Simulator Evaluasi Tujuan Tautan** di bawah tabel kebijakan.
2. Ketik alamat pada kolom **URL tujuan yang diuji**.
3. Tekan **Uji Simulasi**.
4. Baca hasilnya: **Keputusan** (diizinkan, diizinkan dengan persetujuan, atau ditolak), **URL kanonik**, hasil pemeriksaan skema, aturan domain yang cocok, dan tingkat risiko.

![Kebijakan Akses, Simulator Evaluasi Tujuan Tautan: masukkan URL tujuan, tekan Uji Simulasi, lalu baca hasil kanonikalisasi, skema, aturan domain, dan tingkat risiko](screenshots/UI-015-abac-simulator.png)

*Gambar 39. Simulator Evaluasi Tujuan Tautan setelah alamat contoh diuji: keputusan “diizinkan dengan persetujuan” karena domain .go.id berisiko sedang. Penanda: 1 = Judul simulator; 2 = Kolom URL tujuan yang diuji; 3 = Tombol Uji Simulasi; 4 = Hasil simulasi.*

> **Hasil yang terlihat**
> Layar menampilkan keputusan beserta alasannya. Penilaian memakai aturan domain yang sama dengan pembuatan tautan (bab 7), sehingga hasilnya menggambarkan apa yang akan terjadi saat tautan disimpan.

> **Perhatikan**
> - Simulator **hanya menilai**. Alamat tidak pernah dibuka atau diakses dan tidak ada tautan yang dibuat.
> - Bagian simulator berada di bawah tabel kebijakan, sehingga perlu menggulir halaman ke bawah.

> **Jika gagal**
> - **“Simulasi tidak tersedia.”** Akun Anda tidak memegang izin menjalankan simulasi.
> - **“URL wajib diisi.”** Ketik alamat tujuan lengkap lalu tekan **Uji Simulasi** lagi.


### Inspektur Akses

**Tujuan:** Memeriksa mengapa seorang pengguna diizinkan atau ditolak pada suatu izin, misalnya saat ada keluhan “tombol tidak muncul”.  
**Siapa:** Pemegang izin memeriksa akses: Pemilik Platform, Admin Utama, Admin Unit, Auditor Internal / Keamanan, Pengguna Staf Terautentikasi. **Cakupan:** akun tingkat organisasi memeriksa semua pengguna aktif; Admin Unit memeriksa dirinya dan pengguna di unitnya; staf dasar hanya akunnya sendiri.  

> **Sebelum mulai**
> Nama pengguna yang diperiksa dan izin yang dipertanyakan (misalnya `links.create_draft`).


### Langkah-langkah

1. Pilih **Inspektur Akses** di menu samping. Baca catatan **Cakupan pemeriksaan Anda** di atas formulir.
2. Pilih **Pengguna subjek**.
3. Pilih **Izin yang diperiksa** dari daftar. Setiap izin disertai deskripsinya.
4. Bila perlu, pilih **Unit sumber daya** (boleh dikosongkan).
5. Tekan **Periksa Hak Akses**.
6. Baca blok **Keputusan Akses Efektif**.

![Inspektur akses efektif: pilih pengguna subjek dan hak akses, tekan Periksa Hak Akses, lalu baca keputusan IZINKAN atau TOLAK beserta alasan, peran, cakupan unit, jejak ABAC, dan ringkasan RLS](screenshots/UI-016-access-inspector.png)

*Gambar 40. Inspektur Akses setelah pemeriksaan: formulir di atas, hasil di bawahnya. Penanda: 2 = Pengguna subjek; 3 = Pilihan hak akses; 5 = Tombol Periksa Hak Akses; 6 = Hasil keputusan akses.*

> **Hasil yang terlihat**
> Blok keputusan bertuliskan **IZINKAN** atau **TOLAK** (tulisan, bukan hanya warna), disertai kode dan penjelasan alasan, status akun, status MFA, peran yang cocok, cakupan unit, jejak evaluasi kebijakan, ringkasan pengamanan basis data, dan daftar bidang yang sengaja disembunyikan.

> **Perhatikan**
> - Hasilnya **pemeriksaan sungguhan**: dihitung saat itu juga oleh mesin otorisasi yang sama dengan sistem, berdasarkan peran, unit, dan status akun pengguna pada saat ini.
> - Pemeriksaan bersifat hanya-baca, tetapi **setiap pemeriksaan tercatat di log audit** (aksi `access.inspect`) atas nama Anda. Periksalah hanya bila ada keperluan tugas.
> - Kata sandi, rahasia MFA, token sesi, dan kunci API tidak pernah ditampilkan.

> **Jika gagal**
> - **“Pemeriksaan ditolak. Pengguna atau unit yang dipilih berada di luar cakupan akun Anda.”** Pilih pengguna dan unit dari daftar yang tersedia.
> - **“Pemeriksaan ditolak. Akun Anda tidak memiliki izin untuk menjalankan pemeriksaan akses.”** Peran Anda tidak memegang izin itu.
> - **“Izin tidak valid.”** Pilih salah satu izin dari daftar.
> - **“Pemeriksaan gagal diproses.”** Coba lagi; bila berulang, hubungi administrator.


## 18. Pengaturan (admin)

Menu **Pengaturan** memiliki empat tab: **Aturan Domain Tujuan**, **Impor & Ekspor CSV**, **Kunci API REST v1**, dan **Kesehatan Sistem & RLS**. Menu ini hanya dapat dibuka pemegang izin melihat kesehatan sistem (Pemilik Platform, Admin Utama, Auditor Internal / Keamanan).


### Aturan domain, CSV

**Tujuan:** Mengatur domain yang diizinkan sebagai tujuan tautan serta mengimpor atau mengekspor data tautan.  
**Siapa:** Membuka halaman: Pemilik Platform, Admin Utama, Auditor Internal / Keamanan. Menambah aturan domain: Pemilik Platform, Admin Utama.  

> **Sebelum mulai**
> Keputusan dari pimpinan tentang domain yang akan diizinkan atau diblokir.


### Langkah-langkah

1. Pilih **Pengaturan** di menu samping, lalu pilih tab **Aturan Domain Tujuan**.
2. Cari domain pada **kolom pencarian** untuk melihat apakah sudah ada.
3. Baca **tabel aturan**: pola domain, tingkat risiko, dan alasannya.
4. Untuk menambah, isi **pola domain**, **jenis aturan**, dan **alasan** pada formulir di bawah tabel, lalu simpan.

![Pengaturan, tab Aturan Domain Tujuan: daftar domain yang diizinkan beserta tingkat risiko dan kebijakan pemisahan tugas, serta formulir menambah aturan](screenshots/UI-017-settings-ops.png)

*Gambar 41. Pengaturan, tab Aturan Domain Tujuan. Penanda: 1 = Tab Aturan Domain; 2 = Kolom pencarian; 3 = Tabel aturan domain.*

> **Hasil yang terlihat**
> Aturan baru langsung dipakai saat tautan berikutnya dibuat atau diubah.

> **Perhatikan**
> - **Jenis aturan menentukan keamanan.** Domain berisiko **rendah** langsung terbit tanpa persetujuan independen. Hanya daftarkan domain yang benar-benar dikelola instansi pemerintah.
> - **Impor dan Ekspor CSV**: ekspor mengunduh seluruh daftar tautan resmi; impor mengikuti struktur kolom yang tertera.

> **Jika gagal**
> - **Halaman Akses Dibatasi.** Peran Anda tidak boleh membuka Pengaturan (lihat gambar di bawah).
> - **Aturan gagal disimpan.** Periksa pola domain (huruf kecil, tanpa `https://`).

![Halaman Akses Dibatasi ketika petugas unit membuka Pengaturan yang bukan haknya; sistem menolak di sisi server (kode 403), bukan sekadar menyembunyikan menu](screenshots/UI-017-akses-dibatasi.png)

*Gambar 42. Halaman Akses Dibatasi untuk petugas unit yang membuka Pengaturan. Penanda 1 menunjuk pesan. Penanda: 1 = Pesan akses ditolak.*

![Pengaturan, tab Impor dan Ekspor CSV: ekspor seluruh tautan resmi ke berkas CSV dan struktur kolom impor yang didukung](screenshots/UI-017-settings-csv.png)

*Gambar 43. Tab Impor dan Ekspor CSV. Penanda: 1 = Tab Impor dan Ekspor CSV; 2 = Tombol Unduh Berkas CSV.*


### Kunci API

**Kunci API** dipakai untuk menghubungkan aplikasi lain (misalnya sistem informasi internal organisasi) ke layanan ini. Kunci yang dibuat dari Pengaturan berlaku di tingkat platform dan hanya bisa **membaca** (cakupan bawaan: daftar tautan internal dan statistik), dengan batas laju 60 permintaan per menit.

**Tujuan:** Membuat kunci API baru untuk sebuah aplikasi yang akan terhubung.  
**Siapa:** Hanya akun tingkat organisasi yang berhak membuat kunci tingkat platform: Pemilik Platform, Admin Utama. Pembukaan layar saja belum cukup (Auditor Internal / Keamanan dapat membuka Pengaturan tetapi tidak dapat membuat kunci).  

> **Sebelum mulai**
> - Nama aplikasi yang akan terhubung (2 sampai 100 karakter) dan keputusan pimpinan tentang masa berlakunya.
> - Tempat penyimpanan yang aman untuk kunci (kata sandi terkelola atau brankas organisasi), karena kunci hanya tampil satu kali.


### Langkah-langkah

1. Pilih **Pengaturan** di menu samping, lalu pilih tab **Kunci API REST v1**.
2. Di bagian **Buat Kunci API Baru**, isi **Nama Sistem / Aplikasi Terintegrasi**.
3. Isi **Masa berlaku (hari)**: bilangan bulat 1 sampai 365. Bawaannya 90 hari.
4. Tekan **Generate Kunci API**.

![Pengaturan, tab Kunci API REST: formulir Buat Kunci API Baru dengan nama sistem terintegrasi, masa berlaku (hari), dan tombol Generate Kunci API](screenshots/UI-017-api-buat-formulir.png)

*Gambar 44. Formulir Buat Kunci API Baru yang sudah diisi. Penanda: 2 = Nama sistem atau aplikasi; 3 = Masa berlaku (hari); 4 = Tombol Generate Kunci API.*

5. Pada halaman **Kunci API berhasil dibuat**, **salin kunci sekarang** dan simpan di tempat yang aman.
6. Tekan **Kembali ke daftar Kunci API**. Kunci baru tampil di tabel dengan **prefix**, batas laju, dan tanggal kedaluwarsa.

![Halaman Kunci API berhasil dibuat: rahasia kunci (token acak sintetis) hanya tampil sekali, dengan peringatan menyalin sekarang dan tombol kembali ke daftar](screenshots/UI-017-api-kunci-baru.png)

*Gambar 45. Halaman Kunci API berhasil dibuat. Kunci pada gambar adalah contoh acak yang tidak berlaku. Penanda: 5 = Rahasia kunci; 5 = Peringatan tampil sekali; 6 = Tombol kembali ke daftar Kunci API.*

> **Hasil yang terlihat**
> Muncul halaman berisi nama, masa berlaku, dan **kunci lengkap**. Kunci ini **hanya tampil satu kali**: sistem menyimpan sidik jarinya saja (hash), tidak menyimpan kunci itu. Memuat ulang halaman atau kembali ke daftar tidak akan menampilkannya lagi.

> **Perhatikan**
> - **Salin sebelum meninggalkan halaman.** Kunci yang hilang tidak dapat dilihat ulang; buat kunci baru bila perlu.
> - Kunci tidak pernah dikirim lewat alamat (URL), sehingga tidak masuk riwayat peramban. Jangan memotret layar atau mengirim kunci lewat grup percakapan.
> - Pilih masa berlaku sependek yang masuk akal dan catat siapa pemilik tiap kunci.

> **Jika gagal**
> - **“Kunci API tidak dibuat: akun Anda tidak berhak membuat kunci API tingkat platform dengan cakupan tersebut.”** Peran Anda tidak memegang izin itu. Hubungi Admin Utama.
> - **“Kunci API tidak dibuat: masa berlaku harus bilangan bulat 1 sampai 365 hari.”** Perbaiki kolom masa berlaku.
> - **“Kunci API tidak dibuat: nama sistem harus 2 sampai 100 karakter.”** Perbaiki nama.
> - **“Kunci API gagal dibuat.”** Coba lagi atau hubungi administrator.

**Tujuan:** Membaca daftar kunci API dan mencabut kunci yang bocor, tidak dipakai lagi, atau milik aplikasi yang sudah berhenti.  
**Siapa:** Pemilik kunci dapat mencabut kuncinya sendiri (Pemilik Platform, Admin Utama, Admin Unit, Analis Kampanye & Statistik, Pengguna Staf Terautentikasi). Pemegang izin mengelola kunci tingkat organisasi dapat mencabut kunci siapa pun (Pemilik Platform, Admin Utama). Akun lain hanya melihat kunci miliknya.  

> **Sebelum mulai**
> - Tahu kunci mana yang akan dicabut: lihat **nama aplikasi** dan **prefix** (awal kunci) pada baris tabel.
> - Alasan pencabutan, misalnya “kunci bocor” atau “aplikasi tidak dipakai lagi”.


### Langkah-langkah

1. Pilih **Pengaturan** di menu samping, lalu pilih tab **Kunci API REST v1**.
2. Baca kolom **Pemilik** untuk tahu siapa yang memegang tiap kunci. Akun tingkat organisasi melihat semua kunci; akun lain hanya kunci miliknya.
3. Pada baris kunci yang akan dicabut, bacalah **prefix** kunci, lalu lihat kolom **Pencabutan** pada baris itu.

![Pengaturan, tab Kunci API REST v1: daftar kunci dengan kolom Nama, Pemilik, Prefix Kunci, Batas Laju, Kedaluwarsa, dan Pencabutan (kolom alasan dan tombol Cabut per kunci)](screenshots/UI-017-settings-api.png)

*Gambar 46. Daftar Kunci API dengan kolom Pemilik dan kolom Pencabutan di sisi kanan setiap baris. Penanda: 1 = Tab Kunci API; 2 = Kolom Pemilik; 3 = Prefix kunci; 3 = Kolom Pencabutan.*

4. Isi kolom **Alasan mencabut kunci** pada baris itu (5 sampai 300 karakter). Alasan inilah konfirmasinya: tidak ada jendela konfirmasi lain.
5. Tekan **Cabut**.

![Mencabut kunci API: alasan wajib diisi pada baris kunci (minimal 5 karakter, tanpa jendela konfirmasi lain), lalu tombol Cabut ditekan](screenshots/UI-017-api-cabut.png)

*Gambar 47. Baris kunci yang akan dicabut dengan alasan terisi dan tombol Cabut. Penanda: 4 = Kolom alasan pencabutan; 5 = Tombol Cabut.*

> **Hasil yang terlihat**
> Muncul banner **“Kunci API berhasil dicabut. Kunci itu tidak dapat dipakai lagi.”**, jumlah **Kunci Terdaftar** berkurang satu, dan kunci itu hilang dari daftar. Pencabutan tercatat di log audit (`api_keys.revoked`).

> **Perhatikan**
> - Pencabutan **berlaku seketika dan tidak dapat dibatalkan**. Aplikasi yang memakai kunci itu langsung ditolak; buat kunci baru bila masih diperlukan.
> - Jika kunci bocor, cabut dulu, baru selidiki. Catat waktu dan beri tahu pengelola teknis.

> **Jika gagal**
> - **“Kunci API tidak dicabut: alasan pencabutan wajib diisi, 5 sampai 300 karakter.”** Perbaiki kolom alasan.
> - **“Kunci API tidak dicabut: akun Anda tidak berhak mencabut kunci tersebut.”** Anda bukan pemilik kunci dan tidak memegang izin mengelola kunci tingkat organisasi.
> - **“Kunci API tidak dicabut: kunci tidak ditemukan atau bukan milik Anda.”** Muat ulang halaman; mungkin kunci sudah dicabut orang lain.

![Setelah kunci dicabut: banner konfirmasi 'Kunci API berhasil dicabut' dan kunci itu hilang dari daftar kunci aktif](screenshots/UI-017-api-dicabut.png)

*Gambar 48. Setelah pencabutan: banner konfirmasi di bagian atas dan daftar yang tinggal dua kunci. Penanda: 1 = Banner konfirmasi pencabutan; 2 = Tabel kunci API.*


### Kesehatan sistem

Tab **Kesehatan Sistem & RLS** membaca keadaan pengaman basis data **langsung dari database setiap kali halaman dibuka**. Tulisan baik tidak pernah dianggap: sebuah kartu hanya bertuliskan **SEHAT** atau **TERISOLASI** bila semua pemeriksaan yang terkait benar-benar lulus.

![Pengaturan, tab Kesehatan Sistem dan RLS (bagian atas): status postur sistem dan tabel pemeriksaan postur keamanan PostgreSQL RLS](screenshots/UI-017-settings-health.png)

*Gambar 49. Tab Kesehatan Sistem & RLS, bagian atas: empat kartu dan tabel hasil pemeriksaan postur. Penanda 2 menunjuk kartu Status Postur Sistem, penanda 3 tabel pemeriksaan. Penanda: 1 = Tab Kesehatan Sistem; 2 = Status postur sistem; 3 = Tabel pemeriksaan postur.*

![Pengaturan, tab Kesehatan Sistem (bagian bawah): rincian isolasi peran database (peran aplikasi bukan pemilik tabel dan tanpa BYPASSRLS)](screenshots/UI-017-settings-health-rincian.png)

*Gambar 50. Bagian bawah tab yang sama: Rincian Isolasi Peran Database menjelaskan fungsi tiap peran database. Penanda 1 menunjuk judul rincian; daftar peran berada tepat di bawahnya. Penanda: 1 = Rincian isolasi peran database.*

| Kartu | Arti |
| --- | --- |
| **Status Postur Sistem** | **SEHAT** bila semua pemeriksaan pada tabel di bawah kartu lulus. Bila ada yang gagal, tertulis **PERLU PERHATIAN** dan pemeriksaan yang gagal disebut namanya. |
| **Proteksi RLS Tabel** | Jumlah tabel yang terlindungi penuh dibanding semua tabel (misalnya 29 / 29). Tabel yang belum terlindungi disebut namanya. |
| **Separasi Peran DB** | **TERISOLASI** bila peran basis data aplikasi dan peran publik tidak memiliki hak berlebih. Bila tidak, tertulis **TIDAK AMAN**. |
| **Mesin PostgreSQL** | Versi server yang terbaca langsung dari basis data. |

> **Perhatikan**
> - Bila laporan tidak dapat dibaca, setiap kartu bertuliskan **TIDAK TERSEDIA**. Itu bukan berarti sistem sehat.
> - Jika kartu bertuliskan **PERLU PERHATIAN**, **TIDAK AMAN**, atau **TIDAK TERSEDIA**, catat waktu dan tangkapan layar, lalu laporkan ke pengelola teknis. Jangan memperbaiki sendiri.


## 19. Log audit

**Log audit** adalah catatan setiap perubahan penting: siapa, kapan, dan apa. Catatan tidak bisa disunting. Setiap catatan **disegel dengan catatan sebelumnya** (rantai hash). Bila ada yang mencoba mengubah catatan lama, rantai menjadi tidak sah dan terdeteksi.

**Tujuan:** Memeriksa riwayat perubahan dan memastikan catatan tidak diubah.  
**Siapa:** Membuka log dan melihat status integritasnya: Pemilik Platform, Admin Utama, Admin Unit, Penyetuju Tautan, Auditor Internal / Keamanan. Admin Unit hanya melihat peristiwa di unitnya. Kartu integritas di dasbor (bab 6) hanya untuk pemegang izin memverifikasi rantai: Pemilik Platform, Auditor Internal / Keamanan.  

> **Sebelum mulai**
> Tahu apa yang dicari (misalnya nama tautan atau tanggal).


### Langkah-langkah

1. Pilih **Log Audit** di menu samping.
2. Baca **Status Integritas**. Rantai dihitung ulang **setiap halaman dibuka**; tulisan **VALID** hanya muncul bila perhitungan itu selesai dan seluruh catatan cocok.
3. Tekan **Verifikasi Ulang Rantai** untuk memuat dan menghitung ulang saat itu juga.
4. Cari peristiwa lewat **kolom pencarian**, lalu baca **tabel peristiwa**. Tiap baris punya lencana **Terverifikasi** atau **Tidak terverifikasi**.

![Log audit rantai hash SHA-256: status integritas VALID, tombol Verifikasi Ulang Rantai, pencarian, dan daftar peristiwa beserta hash](screenshots/UI-011-audit-trail.png)

*Gambar 51. Halaman Log Audit dengan status VALID setelah rantai dihitung ulang. Penanda: 2 = Status integritas; 3 = Tombol Verifikasi Ulang Rantai; 4 = Kolom pencarian; 4 = Tabel peristiwa audit.*

> **Hasil yang terlihat**
> Status integritas tampil bersama jumlah peristiwa yang diperiksa dan daftar peristiwa beserta cap hash.

> **Perhatikan**
> - Log audit hanya **dibaca**. Jangan berusaha mengubahnya.
> - Gunakan log untuk menelusuri kejadian, bukan untuk menilai orang tanpa konteks.
> - Status bukan angka tetap. **VALID** berarti rantai baru saja dihitung ulang dan cocok. Bila verifikasi tidak dapat dijalankan, layar menulis **TIDAK DAPAT DIVERIFIKASI** (status tidak diketahui), bukan VALID.
> - Hasil rantai selalu dihitung atas **seluruh** catatan, walaupun daftar yang tampil dibatasi pada unit Anda.

> **Jika gagal**
> - **Status “RANTAI RUSAK”.** Layar menyebut nomor peristiwa pertama yang tidak cocok; peristiwa sejak nomor itu berlencana **Tidak terverifikasi** dan tidak dapat dipercaya. Hentikan perubahan data, catat waktu dan tampilan layar, dan segera laporkan ke Admin Utama dan pengelola teknis. Jangan memperbaiki sendiri.
> - **Status “TIDAK DAPAT DIVERIFIKASI”.** Muat ulang halaman. Bila tetap sama, laporkan ke Auditor Internal / Keamanan atau pengelola teknis.


## 20. Keluar dari aplikasi

**Tujuan:** Mengakhiri sesi agar orang lain tidak bisa memakai akun Anda.  
**Siapa:** Semua petugas.  

> **Sebelum mulai**
> Perubahan Anda sudah tersimpan.


### Langkah-langkah

1. Lihat bagian bawah **menu samping**.
2. Tekan **Keluar Sesi**.

![Dasbor setelah masuk sebagai petugas unit: menu samping sesuai hak akses, tombol Buat Tautan, ringkasan tautan, dan tren kunjungan tautan milik sendiri](screenshots/UI-002-dasbor-petugas.png)

*Gambar 52. Tombol Keluar Sesi di bagian bawah menu samping. Penanda: 2 = Tombol Keluar Sesi.*

> **Hasil yang terlihat**
> Sesi berakhir dan Anda kembali ke halaman masuk.

> **Perhatikan**
> - Sesi juga berakhir sendiri bila Anda diam selama 30 menit atau setelah 8 jam sejak masuk. Perubahan yang belum disimpan akan hilang.
> - Tutup tab peramban setelah keluar bila memakai komputer bersama.

> **Jika gagal**
> **Kembali ke halaman masuk tiba-tiba.** Sesi habis. Masuk lagi (bab 5).


## 21. Tanya jawab

**Siapa yang boleh membuat tautan?**  
Petugas yang perannya memegang izin membuat tautan (lihat tabel di bab 3). Masyarakat tidak bisa membuat tautan.

**Berapa lama tautan berlaku?**  
Tanpa tanggal kedaluwarsa, tautan berlaku terus. Tidak ada batas maksimum lama kedaluwarsa. Untuk tujuan berisiko tinggi, tanggal kedaluwarsa **wajib**.

**Bisakah tujuan diubah tanpa mengganti QR?**  
Bisa. Ubah **URL tujuan** lewat **Edit**. Bila tujuan baru berisiko sedang atau tinggi, ia menunggu persetujuan dan tautan tetap memakai tujuan lama sementara.

**Saya menekan Hapus, apakah bisa dikembalikan?**  
Tidak. **Hapus** mengarsipkan tautan secara **permanen**. Untuk menghentikan sementara, gunakan **Tangguhkan Darurat**.

**Mengapa tautan saya tidak muncul di beranda publik?**  
Penyebab umum: statusnya belum **Aktif** (masih Draf atau menunggu persetujuan), visibilitasnya **Tersembunyi**, sudah kedaluwarsa, atau ditangguhkan.

**Mengapa saya tidak bisa menyetujui tautan saya sendiri?**  
Itu aturan **pemisahan tugas**. Orang lain harus memeriksa. Pengecualian hanya untuk Pemilik Platform dan Admin Utama, dan tercatat di log audit.

**Tombol Setujui tidak ada, mengapa?**  
Peran Anda tidak memegang izin menyetujui, atau usulan itu buatan Anda sendiri.

**Apakah statistik mencatat siapa yang mengeklik?**  
Tidak ada nama atau identitas. Angka kecil disamarkan (kurang dari 10). Catatan per kunjungan hanya ada bila telemetri dinyalakan pengelola, dan alamat IP disamarkan.

**Apa itu telemetri dan apakah aktif?**  
Pencatatan tambahan per kunjungan (jenis perangkat, kota). Sifatnya **opt-in** dan **mati** secara bawaan. Tanyakan status ke Admin Utama.

**Berapa lama saya bisa tetap masuk?**  
Paling lama 8 jam, dan berakhir bila diam 30 menit.

**Bagaimana melaporkan tautan mencurigakan?**  
Buka `https://s.ahliweb.com/buka/laporan` atau tekan **Laporkan** di beranda publik, lalu ikuti bab 15.

**Bolehkah memakai bit.ly atau penyingkat lain sebagai tujuan?**  
Tidak. Penyingkat tautan lain dilarang dan akan ditolak.

**Saya lupa kata sandi atau kode MFA hilang.**  
Hubungi admin unit Anda atau Admin Utama untuk mengatur ulang (bab 16).

**Bisakah dipakai lewat ponsel?**  
Halaman publik nyaman di ponsel. Panel admin disarankan dari komputer atau laptop.

**Apakah ada pemberitahuan ke surel bila ada usulan baru?**  
Tidak. Beri tahu penyetuju secara langsung atau lewat pesan internal.

**Mengapa daftar Pengguna atau Log Audit saya hanya menampilkan sebagian data?**  
Menu itu dibatasi pada cakupan unit Anda. Admin Unit hanya melihat akun, unit, dan peristiwa audit di unitnya dan unit di bawahnya. Staf dasar hanya melihat akunnya sendiri.

**Saya memberi peran Penyetuju, tetapi petugas itu belum bisa menyetujui. Mengapa?**  
Peran sensitif (Admin Utama, Penyetuju Tautan, Auditor Internal / Keamanan) hanya berlaku setelah akun lain yang berwenang menyetujuinya di menu Peran & Izin. Sampai itu, layar Pengguna menampilkan kotak kuning “menunggu persetujuan pihak kedua” dan peran lama petugas tidak berubah (bab 17).

**Kunci API sudah saya buat, tetapi saya lupa menyalinnya. Bisakah dilihat lagi?**  
Tidak. Kunci hanya tampil satu kali saat dibuat dan sistem hanya menyimpan sidik jarinya. Buat kunci baru dan simpan dengan aman (bab 18).

**Kunci API bocor atau tidak dipakai lagi. Bagaimana mematikannya?**  
Cabut dari Pengaturan, tab Kunci API REST v1: isi alasan pada baris kunci lalu tekan Cabut. Kunci langsung tidak berlaku dan pencabutan tercatat di log audit (bab 18).

**Mengapa dasbor bertuliskan BELUM DIVERIFIKASI pada Integritas Log Audit?**  
Akun Anda tidak memegang izin memverifikasi rantai audit, sehingga sistem tidak mengklaim apa pun. Pemegang izin itu melihat TERVERIFIKASI, RANTAI RUSAK, atau status lain sesuai hasil perhitungan saat halaman dibuka.


## 22. Pemecahan masalah

Cari gejala yang Anda alami pada kolom pertama, lalu ikuti penyebab dan solusinya.

| Gejala | Kemungkinan penyebab | Yang dilakukan |
| --- | --- | --- |
| “Email, kata sandi, atau kode MFA tidak valid” | Salah ketik; kode MFA lama; jam ponsel meleset | Ketik ulang dengan teliti, pakai kode terbaru, aktifkan jam otomatis di ponsel. |
| “Terlalu banyak percobaan masuk yang gagal” | 5 kali gagal berturut-turut | Tunggu 15 menit, lalu coba lagi. Hubungi admin bila tetap gagal. |
| Kembali ke halaman masuk sendiri | Sesi habis (diam 30 menit atau lewat 8 jam) | Masuk lagi. |
| Halaman **Akses Dibatasi** | Peran tidak memegang izin untuk halaman itu | Bukan kerusakan. Minta admin bila memang perlu akses. |
| “Slug … sudah digunakan” | Nama sudah dipakai tautan lain atau dicadangkan | Pilih slug lain. |
| “URL tujuan harus berupa HTTPS resmi…” | Tanpa `https://`, domain dilarang, atau salah ketik | Salin alamat dari peramban dan periksa daftar domain (bab 7). |
| Tautan menunggu persetujuan lama | Belum ada penyetuju yang memeriksa | Beri tahu penyetuju langsung. |
| “Pemisahan Tugas (SoD)…” | Mencoba menyetujui usulan sendiri | Minta penyetuju lain. |
| “Tanggal Kedaluwarsa Diperlukan” | Tujuan berisiko tinggi tanpa tanggal | Isi tanggal pada baris tautan, lalu setujui. |
| “Verifikasi Ganda (MFA) Diperlukan” | MFA belum aktif pada akun penyetuju | Minta admin mengaktifkan MFA. |
| Tautan tidak muncul di beranda publik | Belum Aktif, Tersembunyi, kedaluwarsa, atau ditangguhkan | Periksa status dan visibilitas di Daftar Tautan. |
| QR dipindai, hasilnya “tidak ditemukan” | Tautan belum aktif, kedaluwarsa, atau ditangguhkan | Periksa status tautan. |
| “Tautan tidak ditemukan atau bukan milik akun Anda” | Tautan dibuat orang lain, atau sudah tidak ada | Hubungi pembuat tautan atau admin. |
| Status Log Audit RANTAI RUSAK | Catatan diduga berubah | Hentikan perubahan, laporkan ke Admin Utama dan pengelola teknis. |
| Status Log Audit TIDAK DAPAT DIVERIFIKASI | Verifikasi rantai gagal dijalankan; status tidak diketahui | Muat ulang halaman. Bila tetap, laporkan ke Auditor Internal / Keamanan atau pengelola teknis. |
| Kotak kuning “menunggu persetujuan pihak kedua” | Peran sensitif yang Anda minta belum disetujui | Minta akun lain yang berwenang memutuskannya di menu Peran & Izin (bab 17). |
| “Akses Ditolak … di luar cakupan unit Anda” | Akun yang dituju berada di luar unit Anda atau berperan tingkat organisasi | Hubungi Admin Utama untuk akun tersebut. |
| Kunci API tidak tampil lagi | Kunci hanya tampil satu kali saat dibuat | Buat kunci baru (bab 18). |
| Kartu kesehatan bertuliskan PERLU PERHATIAN, TIDAK AMAN, atau TIDAK TERSEDIA | Ada pemeriksaan pengaman basis data yang gagal atau tidak dapat dibaca | Catat waktu dan tangkapan layar, lalu laporkan ke pengelola teknis. |
| Angka statistik nol | Tautan belum dibuka, atau telemetri mati | Tunggu, atau tanyakan status telemetri. |


## 23. Glosarium

| Istilah | Arti |
| --- | --- |
| **ABAC / Kebijakan Akses** | Aturan otomatis tambahan di luar peran, misalnya larangan menyetujui usulan sendiri. |
| **Aktif** | Status tautan yang sudah terbit dan bisa dibuka masyarakat. |
| **Aplikasi autentikator** | Aplikasi di ponsel yang membuat kode 6 angka untuk MFA, misalnya Google Authenticator. |
| **Arsip / Diarsipkan** | Status akhir tautan. Permanen: tidak bisa diubah atau dipulihkan. |
| **Beranda publik** | Halaman depan portal untuk masyarakat, memuat pencarian dan daftar tautan publik. |
| **Cakupan unit** | Batas unit organisasi yang boleh Anda lihat dan ubah, yaitu unit Anda dan unit di bawahnya. |
| **Dasbor** | Halaman ringkasan pertama setelah masuk. |
| **Domain** | Nama situs, misalnya `ahliweb.com`. |
| **Draf** | Status tautan yang tersimpan tetapi belum terbit. |
| **HTTPS** | Awalan alamat yang menandakan sambungan terenkripsi. Tujuan tautan wajib HTTPS. |
| **Inspektur Akses** | Halaman untuk memeriksa mengapa seseorang diizinkan atau ditolak pada suatu izin. Hasilnya dihitung langsung dan setiap pemeriksaan tercatat di log audit. |
| **Kedaluwarsa** | Tanggal berakhirnya tautan. Setelah lewat, tautan tidak bisa dibuka. Berlaku sampai pukul 23.59 WIB. |
| **Kode QR** | Kotak berpola yang dipindai kamera ponsel untuk membuka tautan. |
| **Kunci API** | Kata kunci untuk menghubungkan aplikasi lain ke layanan ini. Hanya tampil satu kali saat dibuat. |
| **Kunci rahasia MFA** | Deretan huruf dan angka yang dimasukkan ke aplikasi autentikator untuk menghidupkan MFA. |
| **Log audit** | Catatan perubahan yang tidak bisa disunting, disegel berantai. |
| **MFA** | Verifikasi dua langkah: kata sandi ditambah kode 6 angka dari ponsel. |
| **Pemisahan tugas (SoD) / persetujuan ganda** | Aturan bahwa pengaju dan penyetuju harus orang berbeda. |
| **Penyetuju / peninjau independen** | Petugas yang memeriksa dan menerbitkan usulan tautan. |
| **Permintaan peran / pihak kedua** | Pemberian peran sensitif yang baru berlaku setelah akun lain yang berwenang menyetujuinya di menu Peran & Izin. |
| **Peran sensitif** | Peran dengan wewenang besar: Admin Utama, Penyetuju Tautan, dan Auditor Internal / Keamanan. |
| **Peran** | Kumpulan izin yang diberikan kepada akun, misalnya Editor atau Admin Unit. |
| **Persetujuan** | Menu dan proses pemeriksaan usulan tautan sebelum terbit. |
| **Peramban** | Aplikasi untuk membuka situs, misalnya Chrome atau Edge. |
| **Risiko (rendah, sedang, tinggi, dilarang)** | Golongan tujuan tautan yang menentukan perlunya persetujuan. |
| **Sesi** | Masa Anda tetap masuk sejak login sampai keluar atau habis waktu. |
| **Slug** | Nama pendek di akhir alamat tautan, misalnya `webinar-pelanggan`. |
| **Spanduk** | Kotak pemberitahuan berwarna di bagian atas halaman. |
| **Statistik klik / analitik** | Hitungan berapa kali tautan dibuka, tanpa identitas pengunjung. |
| **Tangguhkan** | Menghentikan tautan sementara tanpa menghapus. Bisa dipulihkan. |
| **Tautan pendek** | Alamat singkat yang mengalihkan pengunjung ke alamat panjang. |
| **Telemetri** | Pencatatan tambahan per kunjungan. Bersifat pilihan (opt-in) dan mati secara bawaan. |
| **Tersembunyi (visibilitas)** | Tautan aktif yang tidak tampil di beranda dan pencarian publik. |
| **Triase** | Memilah dan menindaklanjuti laporan masyarakat. |
| **Unit organisasi** | Satuan kerja: kantor pusat, divisi, atau unit lain. |
| **URL tujuan** | Alamat panjang yang dituju oleh tautan pendek. |
| **Visibilitas** | Pilihan Publik atau Tersembunyi untuk tampil di beranda. |


## 24. Bantuan dan kontak

| Tingkat | Siapa | Untuk apa |
| --- | --- | --- |
| 1 | Admin Unit Anda | Pertanyaan harian, akun, kata sandi. |
| 2 | Admin Utama, Sekretariat (unit TIK) | Masalah peran, persetujuan, dan laporan. |
| 3 | Pengelola teknis aplikasi | Kerusakan sistem. Dihubungi lewat Admin Utama. |

| Keterangan | Isian |
| --- | --- |
| Kontak resmi (telepon atau surel) | [Telepon / surel resmi] |
| Alamat organisasi | [Alamat resmi organisasi] |
| Situs organisasi | https://ahliweb.com |
| Pengembang aplikasi | ahliweb.com (https://ahliweb.com) |

Isian dalam tanda kurung siku `[...]` belum ditetapkan oleh organisasi dan perlu dilengkapi sebelum dokumen disahkan.


## 25. Riwayat versi dokumen

| Versi dokumen | Tanggal | Keterangan |
| --- | --- | --- |
| 1.0.0 | 7 Desember 2026 | Penyusunan ulang menyeluruh: bahasa awam, langkah bernomor dengan penanda pada gambar, peran dan hak akses sesuai perilaku aplikasi, pemecahan masalah, dan glosarium. Diterbitkan ulang untuk aplikasi versi 1.5.6: Inspektur Akses kini pemeriksaan sungguhan, menu Pengguna, Peran, Unit, dan Log Audit dibatasi cakupan unit, staf dasar hanya mengelola akun sendiri, peran sensitif menunggu persetujuan pihak kedua, kunci API dibuat dari Pengaturan (kunci tampil sekali), dasbor dan Kesehatan menampilkan data nyata, serta status Log Audit hanya VALID setelah verifikasi. Berstatus draf. |
| 1.1.0 | [ ...... ] | Diterbitkan untuk aplikasi versi 1.5.8. Tangkapan layar diambil ulang dan ditambah (Kunci API: buat, rahasia tampil sekali, daftar dengan kolom Pemilik, cabut dengan alasan; antrean Permintaan Peran terisi; simulator tujuan; Kesehatan Sistem lengkap). Bab Peran, Kebijakan, dan Pengaturan ditulis ulang sesuai layar itu, pernyataan bahwa kunci belum dapat dicabut dihapus, dan tampilan dirancang ulang (sampul, nomor bab, ikon kotak, potongan gambar berfokus dengan penanda sesuai nomor langkah). Dasar hukum diperiksa ke peraturan.bpk.go.id dan sebagian diganti. Berstatus draf. Tanggal revisi diisi pejabat saat pengesahan. |


## 26. Lampiran: daftar layar contoh

Tabel ini dihitung dari berkas manifest tangkapan layar (50 layar). Alamat yang tertulis `{id}` atau `{slug}` adalah penanda yang diganti nilai sebenarnya.

| Kode layar | Alamat | Peran pada contoh |
| --- | --- | --- |
| `UI-001-login-gagal` | `/buka/admin/login` | Publik (tanpa masuk) |
| `UI-001-login-terisi` | `/buka/admin/login` | Publik (tanpa masuk) |
| `UI-001-login` | `/buka/admin/login` | Publik (tanpa masuk) |
| `UI-002-dasbor-petugas` | `/buka/admin` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-002-dashboard` | `/buka/admin` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-003-edit-link` | `/buka/admin/links` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-003-links-petugas` | `/buka/admin/links` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-003-links` | `/buka/admin/links` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-004-create-link-berhasil` | `/buka/admin/links?msg=...` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-004-create-link-kirim` | `/buka/admin/links/create` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-004-create-link-kosong` | `/buka/admin/links/create` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-004-create-link` | `/buka/admin/links/create` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-006-approvals-admin-sendiri` | `/buka/admin/approvals` | Admin Utama (contoh), peran Admin Utama |
| `UI-006-approvals-aktif` | `/buka/admin/approvals?tab=active` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-006-approvals-disetujui` | `/buka/admin/approvals?msg=approved` | Penyetuju Keamanan Independen (akun demo), peran Penyetuju Tautan |
| `UI-006-approvals-ditangguhkan` | `/buka/admin/approvals?tab=suspended` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-006-approvals-petugas` | `/buka/admin/approvals` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-006-approvals-tinggi` | `/buka/admin/approvals` | Penyetuju Keamanan Independen (akun demo), peran Penyetuju Tautan |
| `UI-006-approvals` | `/buka/admin/approvals` | Penyetuju Keamanan Independen (akun demo), peran Penyetuju Tautan |
| `UI-007-qr-code` | `/buka/admin/links/{id}/qr` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-008-public-home` | `/buka/` | Publik (tanpa masuk) |
| `UI-008-public-mobile` | `/buka/` | Publik (tanpa masuk) |
| `UI-008-public-search` | `/buka/?q=...` | Publik (tanpa masuk) |
| `UI-009-halaman-pengalihan` | `/buka/{slug}` | Publik (tanpa masuk) |
| `UI-009-status-page` | `/buka/{slug}` | Publik (tanpa masuk) |
| `UI-010-analytics` | `/buka/admin/analytics` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-010-detail-analytics` | `/buka/admin/links/{id}/analytics` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-011-audit-trail` | `/buka/admin/audit` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-012-user-add` | `/buka/admin/users` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-012-user-management` | `/buka/admin/users` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-013-unit-hierarchy` | `/buka/admin/units` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-014-rbac-roles-antrean` | `/buka/admin/roles` | Penyetuju Keamanan Independen (akun demo), peran Penyetuju Tautan |
| `UI-014-rbac-roles` | `/buka/admin/roles` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-015-abac-policies` | `/buka/admin/policies` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-015-abac-simulator` | `/buka/admin/policies#sim-heading` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-016-access-inspector` | `/buka/admin/access-inspector` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-akses-dibatasi` | `/buka/admin/settings` | Petugas Pemasaran (contoh), peran Admin Unit |
| `UI-017-api-buat-formulir` | `/buka/admin/settings?tab=api` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-api-cabut` | `/buka/admin/settings?tab=api` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-api-dicabut` | `/buka/admin/settings?tab=api&msg=revoked` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-api-kunci-baru` | `/buka/admin/settings/api-keys/create` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-settings-api` | `/buka/admin/settings?tab=api` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-settings-csv` | `/buka/admin/settings?tab=csv` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-settings-health-rincian` | `/buka/admin/settings?tab=health` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-settings-health` | `/buka/admin/settings?tab=health` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-017-settings-ops` | `/buka/admin/settings?tab=domains` | Pemilik Platform (akun demo), peran Pemilik Platform |
| `UI-018-abuse-report-form` | `/buka/laporan` | Publik (tanpa masuk) |
| `UI-018-abuse-report-terkirim` | `/buka/laporan?msg=reported` | Publik (tanpa masuk) |
| `UI-018-abuse-report` | `/buka/laporan` | Publik (tanpa masuk) |
| `UI-018-admin-reports` | `/buka/admin/reports` | Pemilik Platform (akun demo), peran Pemilik Platform |
