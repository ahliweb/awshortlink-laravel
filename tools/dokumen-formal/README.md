# Tangkap layar untuk panduan, SOP, dan video

Alat ini membuat ulang, secara berulang, semua tangkapan layar yang dipakai panduan PDF, SOP PDF, dan video panduan
AW Shortlink. Layar diambil dari aplikasi yang sedang berjalan (bukan digambar ulang), dengan data **sintetis** saja.
Ia memenuhi gerbang D3 standar dokumen formal: build nyata, tanpa data pribadi, NIK, data medis, kata sandi, atau token.

Tiap rilis aplikasi yang mengubah layar, menu, alur, hak akses, atau aturan data memicu pengambilan ulang (gerbang D9).

## Isi

| Berkas | Fungsi |
| --- | --- |
| `jalankan-lokal.sh` | Satu perintah dari nol sampai PNG dan `manifest.json`: database uji, data sintetis, server aplikasi, tangkap, bersih-bersih. |
| `tangkap-layar.mjs` | Skrip Playwright (Bun): login lewat formulir sungguhan, mengambil setiap layar, menulis `docs/screenshots/manifest.json`. |
| `migrasi.php` | Memigrasikan skema dan mengosongkan data pada database `*_capture`. Menolak database lain. |
| `siapkan-data.php` | Mengisi data sintetis lewat jalur aplikasi (Kernel) dan SQL untuk statistik/log kunjungan. Menolak database lain. |
| `router.php` | Router `php -S` yang meneruskan semua permintaan ke `public/index.php` (setara aturan rewrite `/buka/*`). |

## Prasyarat

- Docker dengan citra `awshortlink-php:local` (PHP CLI) dan kontainer `postgres-test` dari `compose.test.yml`
  (`docker compose -f compose.test.yml up -d --wait`).
- `bun`, `curl`, `openssl`, dan Chrome sistem (`/usr/bin/google-chrome`, atau set `CHROME_BIN`). Tidak ada unduhan
  peramban saat tangkap; `playwright-core` dipasang sekali (`bun install --frozen-lockfile`, dilakukan otomatis bila
  `node_modules` belum ada).
- Di worktree, `vendor/` kosong; skrip memasang `vendor/` checkout utama secara read-only (atau set `VENDOR_DIR`).

## Menjalankan

```bash
bash tools/dokumen-formal/jalankan-lokal.sh
```

Variabel opsional: `PORT` (default 18080), `DB_DATABASE` (default `awshortlink_test_capture`; **wajib berakhiran
`_capture`**), `VENDOR_DIR`, `PG_CONTAINER`, `OUT_DIR`, `CHROME_BIN`.

Yang terjadi, berurutan:

1. Membuat database `awshortlink_test_capture` bila belum ada, lalu menerapkan `database/sql/rls/0001_roles.sql`.
   Tidak pernah menyentuh `awshortlink_test` (milik `scripts/ci.sh`) atau database lain.
2. `migrasi.php` dan `siapkan-data.php`: skema, katalog izin, pengguna dan tautan sintetis, statistik kunjungan, laporan.
3. Server `php -S 127.0.0.1:$PORT` dalam kontainer bernama unik; telemetri kunjungan layar dinyalakan
   (`ANALYTICS_RAW_EVENTS_ENABLED`, `ANALYTICS_CLIENT_SCREEN_ENABLED`) agar halaman perantara dan analitik detail muncul.
4. `tangkap-layar.mjs`: peran yang dipakai (petugas, penyetuju independen, admin, pemilik) masuk lewat formulir.
   Kode MFA dihitung di skrip dari rahasia TOTP akun demo non-produksi (dibaca dari `app/Database/Migrator.php`,
   sumber yang sama dengan tes) dan tidak pernah dicetak atau ditulis. Kata sandi pengguna sintetis acak per jalan.
5. Kontainer server dihentikan (`docker stop` pada kontainer milik run ini; tidak ada sinyal ke proses lain).

Ke aplikasi lain (mis. staging) bisa dipakai `BASE_URL=... bun tools/dokumen-formal/tangkap-layar.mjs` dengan
variabel `CAPTURE_*` yang disebut di kepala `tangkap-layar.mjs`, **hanya** bila akun dan datanya sintetis dan
berasal dari mesin non-produksi.

## Keluaran

`docs/screenshots/UI-NNN-nama.png` berukuran tepat 1920x1080 (skala piksel 1), kecuali `UI-008-public-mobile.png`
(390x844 CSS, skala piksel 2, jadi 780x1688). Penamaan mengikuti nomor layar pada
`app/Filament/PanelRegistry.php`; sufiks menandai keadaan layar (mis. `-terisi`, `-gagal`, `-aktif`).

`docs/screenshots/manifest.json`:

```jsonc
{
  "versi_aplikasi": "1.5.3",              // dari berkas VERSION
  "viewport_default": { "lebar": 1920, "tinggi": 1080, "skala_piksel": 1 },
  "tangkapan": [
    {
      "id": "UI-004-create-link",
      "berkas": "UI-004-create-link.png",
      "rute": "/buka/admin/links/create",
      "viewport": { "lebar": 1920, "tinggi": 1080, "skala_piksel": 1 },
      "peran": "Petugas Pemasaran (contoh), peran Admin Unit",
      "deskripsi": "Apa yang tampak di layar, bahasa Indonesia ringkas",
      "kotak": [ { "label": "Judul tautan", "x": 698, "y": 367, "w": 803, "h": 44 } ],
      "gulir_y": 397,                      // hanya ada bila halaman digulir sebelum difoto
      "catatan": "..."                     // hanya ada bila ada hal yang perlu diketahui pemakai gambar
    }
  ]
}
```

`kotak` berisi 2 sampai 6 elemen kunci, dihitung dari DOM (`locator.boundingBox()`), dalam piksel pada bingkai gambar,
dipakai untuk kotak sorotan video dan keterangan panduan. Elemen yang tidak tampak di bingkai dilewati dan dicatat
di keluaran skrip.

## Aturan keamanan data

- Pengguna fiktif ("Petugas Pemasaran (contoh)", surel `example.org`), tautan bernuansa promosi layanan, alamat IP
  rentang dokumentasi `203.0.113.0/24`, tujuan tautan memakai `example.go.id` dan `example.com`. Nama organisasi
  (contoh: AhliWeb dan unit publiknya) boleh tampil.
- Dua akun demo bawaan non-produksi (pemilik platform dan penyetuju keamanan, peran jabatan, bukan orang) dipakai
  untuk masuk; surelnya tidak tampil pada tangkapan kecuali pada daftar pengguna, di luar bingkai pertama.
- Kolom kode MFA dikosongkan pada tangkapan formulir masuk; kata sandi tampil sebagai titik. Token kunci API tidak
  dibuat dan tidak tampil. Tinjau setiap PNG secara visual sebelum dipakai.
- Skrip menolak jalan bila `APP_ENV=production` atau database tidak berakhiran `_capture`. Semua permintaan ke host
  luar diblokir di peramban; logo dilayani dari berkas lokal.

## Menambah layar

1. Pastikan layarnya ada di `app/Http/Kernel.php` atau `app/Filament/PanelRegistry.php` (jangan menggambar layar yang
   belum diimplementasikan).
2. Tambahkan data sintetis yang diperlukan di `siapkan-data.php`.
3. Tambahkan satu panggilan `ambil(...)` di `tangkap-layar.mjs` pada fase peran yang tepat, dengan deskripsi dan 2 sampai
   6 elemen kunci. Urutan fase penting: alur yang mengubah data (kirim formulir, setujui, tangguhkan) ditaruh sesudah
   tangkapan yang mengandalkan keadaan awal.
4. Jalankan ulang dan periksa gambarnya.

## Catatan perilaku aplikasi yang tercermin pada gambar

- Halaman perantara `UI-009-halaman-pengalihan` hanya muncul bila telemetri kunjungan dinyalakan di konfigurasi;
  skrip pengalihnya dicabut hanya saat difoto.
- Halaman tautan tidak ditemukan, ditangguhkan, dan kedaluwarsa tampil sama (404) pada publik, sehingga hanya
  satu tangkapan status yang dibuat (`UI-009-status-page`).
- Sidebar admin tidak menempel saat halaman digulir pada aplikasi; untuk tangkapan bergulir sidebar digeser agar
  tetap penuh di bingkai (`gulir_y` pada manifest menandainya).

## Membangun panduan PDF dan SOP PDF

Setelah tangkapan layar dan `manifest.json` tersedia, satu perintah dari akar repo membangun kedua dokumen:

```bash
bash scripts/generate-dokumen-formal.sh      # atau: python3 scripts/generate-manual.py ; python3 scripts/generate-sop.py
```

Masukan: `docs/dokumen-formal.profil.json`, `VERSION` (harus sama dengan `produk.versi` di profil, jika tidak build berhenti),
`docs/screenshots/*` dan `manifest.json`. Penanda bernomor pada gambar panduan dihitung dari kotak di `manifest.json`
(label kotak dicocokkan; bila label berubah saat tangkap ulang, build berhenti dan menyebut label yang ada).
Keluaran di `docs/`: `panduan-sistem-lengkap.md` dan `sop-pengelolaan-tautan.md` (sumber kanonik tanpa versi), serta
`panduan-sistem-lengkap-vX.Y.Z.{html,pdf}` dan `sop-pengelolaan-tautan-vX.Y.Z.{html,pdf}`. Alias tanpa versi tidak dilacak git;
operator membuat salinan tanpa versi di server bila tautan lama harus tetap bekerja. Variabel: `PROFIL_DOKUMEN`, `CHROME_BIN`.

Gerbang setelah build:

```bash
bun scripts/dokumen-formal-cek.mjs --profil docs/dokumen-formal.profil.json --versi-aplikasi "$(cat VERSION)" \
  --berkas docs/panduan-sistem-lengkap-v$(cat VERSION).pdf docs/panduan-sistem-lengkap-v$(cat VERSION).html docs/panduan-sistem-lengkap.md \
           docs/sop-pengelolaan-tautan-v$(cat VERSION).pdf docs/sop-pengelolaan-tautan-v$(cat VERSION).html docs/sop-pengelolaan-tautan.md \
  --pemutar tools/dokumen-formal/video/pemutar.template.html
pdfinfo docs/sop-pengelolaan-tautan-v$(cat VERSION).pdf ; pdffonts docs/sop-pengelolaan-tautan-v$(cat VERSION).pdf

## Video panduan (awvd)

Video panduan untuk masyarakat dan petugas dibangun dari tangkapan layar di atas dengan renderer **awvd** (repo
publik `ahliweb/awvd`, lisensi MIT) yang dipasang sebagai dependensi git terkunci SHA commit di `package.json`
(`github:ahliweb/awvd#81738ae47ec028bb57a0234e476904c0968b3e49`). Komposisi proyek ada di `video/`; awvd hanya mesinnya.
Menaikkan awvd: baca `CHANGELOG.md` awvd, ulangi `bun add "github:ahliweb/awvd#<sha-baru>"`, lalu bangun ulang.

### Satu perintah

```bash
cd tools/dokumen-formal
bun install --frozen-lockfile        # sekali (juga memasang awvd)
bun run video                        # alur penuh sampai MP4 (versi dibaca dari berkas VERSION)
```

Opsi (setelah `--`): `--cek` hanya memvalidasi skrip terhadap manifest tangkapan layar, `--tanpa-render` berhenti
sebelum MP4 (narasi, caption, props, pemutar), `--still N` (boleh berulang) menulis PNG frame ke `out/still/`,
`--sintesis-ulang` memanggil Edge TTS lagi, `--versi X.Y.Z` menimpa versi, `--paralel N`, `--draf` (tangkap JPEG,
hanya pratinjau), `--tulis-docs` (juga menulis `docs/*.vtt` dan `docs/video-operasional.html`; tanpa flag ini draf hanya menyentuh `out/`), `--caption sorot-kata|pop-on|paint-on|roll-up`, `--kurangi-gerak`, `--blur-gerak N`, `--tanpa-sfx`, `--cache-segmen`, `--kecepatan=-8%` (menimpa kecepatan TTS; bawaan -8% agar semua cue lolos 14 cps profil lansia). Render penuh sekitar 13 sampai 15 menit (410 segmen, 4 pekerja) dan menghasilkan MP4 sekitar 210 MB. Prasyarat: Bun, `ffmpeg`, Chrome/Chromium (system `google-chrome` atau cache Playwright),
python3 dengan paket `edge-tts`, font sistem **Noto Sans** dan DejaVu Sans Mono (komposisi memakai font sistem; di mesin
lain tampilan dapat sedikit berbeda), dan akses internet ke layanan suara **hanya** untuk kalimat yang belum ada di cache.

### Yang dikerjakan `bun run video`

| Tahap | Keterangan |
| --- | --- |
| Validasi | `video/skrip.json` (bab, adegan, kalimat narasi, aksi visual) diperiksa terhadap `docs/screenshots/manifest.json`: setiap `layar` dan label kotak sorot harus ada; angka tanpa `bacaan` ditolak. Kotak sorot, kamera, dan kursor dihitung dari manifest saat render (tidak ada koordinat tulisan tangan), jadi **ambil ulang tangkapan layar lalu bangun ulang** setiap rilis yang mengubah layar (gerbang D9). |
| Narasi | Microsoft Edge TTS, suara `id-ID-GadisNeural`, kecepatan dari `docs/dokumen-formal.profil.json` (`video.kecepatan`). Satu WAV per kalimat dibekukan di `.cache/video/narasi/` (diabaikan git). `video/narasi-manifest.json` (dilacak) mencatat suara, kecepatan, hash teks, dan sha256 serta durasi tiap WAV. Teks, suara, dan kecepatan yang sama dipakai dari cache tanpa memanggil layanan. Cache hilang (klon baru) atau `--sintesis-ulang`: kalimat disintesis lagi dan audio dapat sedikit berbeda dari manifest (diperingatkan). Konten publik, sehingga TTS daring diizinkan. |
| Caption | `awvd narasi`: VTT/SRT, waktu kata, dan rencana audio; lint cps profil audiens `umum` (17 cps), maksimal 42 karakter dan 2 baris per cue, jeda antarkalimat 0,4 s dan caption bertahan sampai 1,2 s sesudah ucapan. Gagal lint = build berhenti. Ukuran teks komposisi memakai yang lebih ketat dari `umum` (laptop) dan `lansia` (tv): judul 88, subjudul 60, isi 50, keterangan 40 px pada 1080. Dengan narasi -8% (bawaan, keputusan pemilik 2026-12-06) seluruh 187 cue memenuhi profil `lansia` (≤ 14 cps); `periksa.mjs --cps 14` lolos. |
| Audio | `awvd audio` menyusun `campuran.wav`; render memakai `--kenyaringan web` (-16 LUFS, puncak -1,5 dBTP). Tanpa musik latar (belum ada berkas musik berlisensi jelas di repo). |
| Render | 1920x1080, 30 fps, H.264 (BT.709, faststart), caption dibakar ke video; MP4 tanpa stream subtitle lunak (VTT terpisah, profil `video.subtitle: terpisah`). |
| Keluaran | `out/video-panduan-operasional-vX.Y.Z.mp4`, `.mp4.sha256`, dan salinan `.vtt` (semua `out/`, diabaikan git). **MP4 tidak masuk git.** Yang dilacak: `docs/video-panduan-operasional-vX.Y.Z.vtt` dan `docs/video-operasional.html` (dibangkitkan dari `video/pemutar.template.html`). |

Render final v1.5.6 (2026-12-06): 26.141 frame, 14:31, 1920x1080, 263 MB, 436 segmen dengan 3 pekerja dalam 1.205 detik (sekitar 20 menit, tanpa blur gerak); kenyaringan -16,0 LUFS, puncak -1,5 dBTP. `--blur-gerak 3` kira-kira menggandakan waktu render.

Pemutar `docs/video-operasional.html` memuat video versi berjalan lewat URL relatif di `/buka/docs/`, navigasi bab,
transkrip lengkap, dan teks terjemahan yang dipasang dari data tertanam (tidak bergantung pada rute berkas `.vtt`).
Rute `/buka/docs/*` hanya menyajikan halaman HTML ini secara publik; berkas MP4 dan VTT di sebelahnya baru dapat
dimuat setelah rute mengizinkannya (lihat catatan rilis).

### Label dan kredit

Suara narasi berlabel **sintetis (Microsoft Edge TTS)** di narasi, kredit akhir, pemutar, dan `video/narasi-manifest.json`.
Logo organisasi: lihat `video/aset.json` (catatan lisensi); persetujuan hukum pemakaian logo organisasi Anda belum dicatat dan
harus diisi pemilik (`bun --cwd tools/dokumen-formal node_modules/awvd/scripts/aset.mjs periksa video/aset.json` gagal
pada butir itu sampai diisi). Narasi tidak menyebut angka dari tangkapan layar dan menjelaskan perilaku versi berjalan.

### Pemeriksaan sesudah build

Bagian dari `bun run video`: setelah render, `bangun.mjs` me-remux MP4 (`-map 0 -map -0:s -c copy`) untuk membuang stream subtitle
lunak `mov_text` (caption sudah dibakar ke video dan VTT disajikan terpisah; stream itu membuat Safari dan VLC menampilkan caption dobel).
Menandainya `default=0` tidak bisa: muxer MP4 ffmpeg selalu mengaktifkan trek pertama tiap jenis, jadi trek subtitle tunggal tetap terbaca
`default=1` (dibuktikan 2026-12-07, ffmpeg 6.1). Lalu menjalankan
`bun scripts/dokumen-formal-cek.mjs --profil docs/dokumen-formal.profil.json --mp4 out/<video>.mp4`. Pemutar juga diperiksa:
`--pemutar tools/dokumen-formal/video/pemutar.template.html` gagal bila text track dipasang `"showing"`.

```bash
bun node_modules/awvd/scripts/periksa.mjs out/video-panduan-operasional-vX.Y.Z.mp4 \
  --subtitle ../../docs/video-panduan-operasional-vX.Y.Z.vtt --cps 14
bun run video -- --still 900 --still 3000   # lihat PNG di out/still/ sebelum rilis
```

### Desain (revisi awvd 2.60)

Komposisi `video/index.html` memakai sistem desain satu sumber (token warna `C`, font Inter dengan cadangan Noto Sans,
margin 96 px, panggung tangkapan layar y 96 sampai 756, dok langkah dan caption di bawah). Perencanaan murni
(kotak sorot, kamera, kursor, peralihan, jadwal efek suara) ada di `video/rencana.js` dan dipakai bersama oleh komposisi
dan `bangun.mjs`; semuanya diturunkan dari `docs/screenshots/manifest.json`, jadi mengganti tangkapan dan manifest cukup
dengan membangun ulang. Fitur awvd yang dipakai: `scripts/transisi.js` (`pudarMelalui` antar adegan, `tumpuk` dari dan ke
kartu bab, teks kinetik kata demi kata), `scripts/kamera.js` (`Kamera.jalur`, `periksaLaju`), caption burn-in
`rencanaCaption` (bawaan `sorot-kata`, profil `umum` dan `lansia`), `bun run sfx` dan `bun run audio` (efek halus di bawah
narasi), `--blur-gerak` (opsional). `--kurangi-gerak` mematikan zoom, geser, riak, dan teks bergerak.

Perintah pemeriksaan (jalankan `bun run video -- --tanpa-render` dulu agar `.cache/video/props.json` ada):

```bash
bun run lint-komposisi
bun run cek -- --audiens umum --konteks laptop        # tambah --sapu untuk keterbacaan dan jeda mati
bun run lembar -- --rata 24 --out out/lembar.png --kolom 6 --lebar-sel 320
```

### Struktur video lengkap (v1.5.7)

`video/skrip.json` memuat `grup` (A Untuk Petugas dan Warga, B Untuk Administrator, C Penutup), 22 bab bernomor, dan adegan
`pembuka`, `peta` (isi video), `bagian` (kartu kelompok), `kartu` (kartu bab), `layar`, `daftar`, `diagram-tautan`, `penutup`.
Kalimat layar boleh memuat `inset: true` untuk sisipan zoom (potongan tangkapan diperbesar di sudut panggung yang bebas dari
sorotan; dihitung `rencana.js` dari kotak manifest). Durasi sekitar 30 menit; render penuh sekitar 38 menit (3 pekerja,
`--paralel 3`), MP4 sekitar 530 MB. Efek suara kini satu WAV (batas `sfx` awvd 3600 detik).
