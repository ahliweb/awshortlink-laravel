# Changelog — AW Shortlink Laravel

## [Belum dirilis] — Dokumen kualitas keluaran AI

Klasifikasi: dokumen saja. Tanpa patch database dan tanpa perubahan kode.

### Added
- `docs/ai-quality-adoption.md`: catatan usulan tentang pemeriksaan kualitas keluaran AI dan batas lisensi sumber konsep eksternal (hanya konsep; tidak ada yang diimpor).
- `docs/input-validation-and-sanitization.md`: standar validasi dan sanitasi masukan (salinan standar lintas-portofolio internal, DL-190) beserta butir aturan di `AGENTS.md`; hanya dokumen, tanpa perubahan kode. Celah hasil audit baca-saja dilacak di issue terpisah.

## [1.5.9] — URL bawaan di akar domain (base path dari `APP_URL`); klien PostgreSQL 18 di CI — 2026-12-08

Klasifikasi: perangkat lunak (routing, paket rilis, skrip deploy), uji, dan dokumen. **Tanpa patch database.** Upgrade dari v1.5.8: kode saja. Instalasi yang tetap berada di subdirektori mempertahankan `APP_URL` dengan path-nya (mis. `https://example.org/buka`) dan memberi `BASE_URL` yang sama saat membangun paket, sehingga `RewriteBase` tetap benar. Pindah ke akar domain berarti mengubah `APP_URL`, document root server, dan membangun ulang paket dengan `BASE_URL` akar. Keputusan: [ADR-0012](docs/adr/0012-base-path-from-app-url-root-default.md), `DEC-036`.

### Changed
- **URL bawaan deployment sekarang berada di root domain: `https://s.ahliweb.com/`** (sebelumnya `https://s.ahliweb.com/buka/`). Path dasar aplikasi diambil dari path `APP_URL`: `https://s.ahliweb.com` berarti root (bawaan baru), sedangkan `https://example.org/buka` berarti instalasi di subdirektori `/buka`, yang tetap didukung. Seluruh rute aplikasi (`/`, `/<slug>`, `/admin`, `/admin/login`, `/api/v1/...`, `/livewire/...`, `/assets/...`, `/docs/...`, `/laporan`) dihitung relatif terhadap path dasar itu.
- **Pada instalasi root, nama rute tingkat atas (mis. `admin`, `api`, `login`, `livewire`, `assets`, `docs`, `laporan`) dicadangkan sebagai slug tautan** dan tidak dapat dipakai untuk membuat tautan pendek.
- **CI:** image PHP di CI kini memasang PostgreSQL client 18 dari PGDG, sehingga suite 27 berjalan di GitHub Actions.
- **Variabel lingkungan yang tidak pernah dibaca kode dihapus dari `.env.example` dan `configure-env.sh`:** `SESSION_PATH`, `FILAMENT_PATH`, `LIVEWIRE_UPDATE_PATH`, `LIVEWIRE_ASSET_URL`. `scripts/deploy-ssh.sh` kini mewajibkan `BASE_URL` dan meneruskannya sebagai `APP_URL`.
- Kontrak OpenAPI: server `https://s.ahliweb.com/api/v1`; mock server melayani `/api/v1/*`.
- Lisensi MIT: pemegang hak cipta AhliWeb.

### Added
- Suite `tests/34_base_path_smoke.php` (`TST-BASEPATH-001`): permintaan representatif di bawah base path akar dan `/buka`, penolakan slug yang sama dengan segmen rute tingkat atas, tanpa sisa `/buka` pada HTML mode akar.

### Rilis publik ahliweb.com (bagian dari commit publik v1.5.8)
- **Repositori publik `ahliweb/awshortlink-laravel` memuat isi produksi v1.5.8 dengan identitas ahliweb.com.** Seluruh dokumen (README, AGENTS, CONTRIBUTING, ADR, desain, runbook, SOP, Panduan Pengguna, skrip generator dokumen formal) ditulis untuk "organisasi pemilik deployment"; AhliWeb (`s.ahliweb.com`) hanyalah identitas dan contoh bawaan. Nama organisasi, logo, dan kode unit akar dibaca dari variabel lingkungan (`BRAND_ORG_NAME`, `BRAND_ORG_SHORT`, `BRAND_ROOT_UNIT_CODE`, `BRAND_LOGO_PATH`, `BRAND_LOGO_URL`).
- **Peran admin utama organisasi pertama menjadi `org_admin` (label "Admin Utama").** Konstanta unit akar menjadi `UNIT_ROOT`; kode unit akar mengikuti `BRAND_ROOT_UNIT_CODE` (bawaan `AHLIWEB`); data contoh memakai unit bisnis generik (`scripts/seed-example-units.php`).
- **SOP dan Panduan Pengguna adalah templat berstatus DRAF.** Nomor dokumen, tanggal efektif, pejabat, tanda tangan, stempel, alamat, dan dasar hukum khusus instansi diisi manual oleh pemilik deployment; dasar hukum bawaan dibatasi pada peraturan nasional yang berlaku umum (UU PDP, UU ITE). AI tidak pernah menandatangani, memberi nomor resmi, atau mengisi tanggal efektif.
- **Dokumen yang hanya mencatat sejarah satu deployment dihapus** (pedoman eksekusi internal, catatan Gerbang 15 produksi, keputusan pengesahan SOP). Catatan Gerbang 9 dan 15 di `docs/workflow-gates.md` kini berupa templat yang diisi pemilik deployment.

## [1.5.8] — Patch RLS hosting satu pengguna (#99) diperbaiki untuk database yang sudah berjalan; video panduan lengkap — 2026-12-07

Klasifikasi: database (satu patch diperbaiki), uji, dan dokumen. Kode aplikasi sama dengan v1.5.7 kecuali nomor versi. **Jangan upgrade database yang sudah berjalan ke v1.5.7**: patch ketiganya gagal (lihat Fixed). Upgrade dari v1.5.4 langsung ke v1.5.8 membawa tiga patch yang sama, dalam urutan yang sama, dengan patch ketiga versi rilis ini:
1. `database/sql/patches/20261206_iam_unit_scope.sql`;
2. `database/sql/patches/20261207_api_key_rate_limit.sql`;
3. `database/sql/patches/20261206_rls_single_user_maintenance.sql`, **paling akhir**.

Langkahnya ada di "Upgrade v1.5.4 to v1.5.8" di `docs/deployment-no-ssh.md`. Setelah Gate 15 ditandatangani dan ketiga patch terverifikasi: `PATCHES_APPLIED=1 bash scripts/upgrade-ssh.sh v1.5.8 GO`. Tag ini bukan bukti deploy. Panduan, SOP, lembar isian, dan video terbitan v1.5.7 berlaku untuk v1.5.8 (tidak ada layar yang berubah); semuanya tetap DRAF, dan pengesahan, nomor SOP, tanggal efektif, serta tanda tangan menunggu pejabat.

### Fixed
- **Patch `20261206_rls_single_user_maintenance.sql` (#99, ADR-0011) gagal di database v1.5.x yang sudah berjalan.** Patch mengubah tujuh fungsi SECURITY DEFINER menjadi pembungkus yang memanggil `<nama>_impl()`, tetapi hanya membuat empat dari tujuh fungsi `_impl`. Tiga fungsi yang tidak dibuat adalah `ctx_actor_is_owner_account_impl`, `ctx_actor_has_full_link_scope_impl`, dan `user_is_sod_exempt_impl`. Pada penerapan ke produksi 2026-12-07 patch berhenti dengan `ERROR: function shortlink.ctx_actor_is_owner_account_impl() does not exist`. Transaksi tunggal membatalkannya, jadi tidak ada yang berubah. Patch kini membuat ketiganya sebelum pembungkusnya, dengan definisi yang sama dengan `database/sql/rls/0010_schema_and_tables.sql`.
- **Kenapa lolos uji.** Suite 27 (`TST-RLS-SU-001`) membangun database OLD dari skema terbaru yang sudah memuat fungsi `_impl`. Sekarang OLD dikembalikan ke bentuk v1.5.x yang sebenarnya, yaitu logika langsung di fungsi SECURITY DEFINER tanpa fungsi `_impl` mana pun, dan suite memastikan tidak ada `_impl` sebelum patch dijalankan. Hasil dengan patch lama: 7 dari 99 asersi gagal. Dengan patch baru: lulus 99 asersi.
- **Uji ulang terpisah pada skema tag v1.5.4.** Langkahnya: transformasi satu pengguna v1.5.4 (`TO PUBLIC`), lalu patch 1 dan 2. Patch lama gagal dengan galat yang sama seperti di produksi. Patch baru menulis ulang 29 kebijakan dan bisa dijalankan ulang (jalan kedua: 0). Setelah itu tidak ada fungsi definer tanpa pola, dan sesi tanpa konteks melihat 0 baris `users`.

### Changed

### Added
- Lembar isian pengesahan untuk pejabat: `docs/lembar-isian-pengesahan-dokumen-formal-v1.5.7.{md,html,pdf}`, dibangun `scripts/generate-lembar-pengesahan.py` (dipanggil `scripts/generate-dokumen-formal.sh`). Berisi isian nomor urut SOP, tanggal efektif, tempat dan tanggal penetapan, tanggal revisi, alamat dan kontak, konfirmasi nama dan NIP pejabat, konfirmasi bagian hukum, serta ruang tanda tangan dan stempel. Tidak mengisi nilai apa pun.
- Tangkapan layar v1.5.7: antrean permintaan peran, simulator tujuan, Kunci API (formulir, rahasia tampil sekali, cabut, banner), Kesehatan Sistem bagian bawah; `tools/dokumen-formal/siapkan-data.php` menyiapkan satu permintaan peran tertunda dan satu kunci API milik admin (data sintetis).

## [1.5.7] — Kunci API: daftar per aktor, pencabutan dari layar, batas laju lintas proses; panduan, SOP, dan video v1.5.6 — 2026-12-07

Klasifikasi: perangkat lunak dan database (tab Kunci API, service kredensial, dua kolom penghitung), dokumen (panduan dan SOP diterbitkan ulang berstatus DRAF, video panduan didesain ulang). v1.5.5 dan v1.5.6 bukan target deploy terpisah, jadi upgrade dari v1.5.4 langsung ke v1.5.7 dan **membawa tiga patch database wajib**, diterapkan berurutan sebelum kode:
1. `database/sql/patches/20261206_iam_unit_scope.sql` (dari v1.5.5);
2. `database/sql/patches/20261207_api_key_rate_limit.sql` (rilis ini);
3. `database/sql/patches/20261206_rls_single_user_maintenance.sql` (dari v1.5.6), **paling akhir**. Ini urutan wajib, bukan urutan nama berkas.

Langkahnya ada di "Upgrade v1.5.4 to v1.5.7" di `docs/deployment-no-ssh.md`. Setelah Gate 15 ditandatangani dan ketiga patch terverifikasi: `PATCHES_APPLIED=1 bash scripts/upgrade-ssh.sh v1.5.7 GO`. Tag ini bukan bukti deploy.

Issue: #109. PR: #116, #117, #118, #119.

### Fixed
- **Kunci API (#109, THR-031, `TST-APIKEY-002`).** (1) Tab Pengaturan > Kunci API membaca daftar dalam konteks RLS aktor, bukan konteks sistem: akun global melihat semua kunci (dengan kolom Pemilik), akun lain pemegang `ops.health.view` hanya kunci miliknya. (2) Pencabutan kunci dari UI: tombol "Cabut" per kunci dengan alasan wajib (tanpa `confirm()`/`alert()`), `POST /buka/admin/settings/api-keys/revoke`, teraudit (`api_keys.revoked`), PRG dan banner Indonesia; hanya pemilik (`api_keys.manage_own`) atau pemegang `api_keys.manage_scoped`. `revokeApiCredential()` sebelumnya berjalan di konteks RLS global untuk siapa pun dan kini berjalan di konteks aktor. (3) Batas laju kunci API dihitung di database (jendela tetap satu menit di baris kredensial, satu UPDATE atomik) sehingga berlaku lintas koneksi dan proses PHP-FPM, bukan array statis per proses. (4) Aktor non-global yang membuat atau mencabut kunci tanpa unit sebelumnya gagal menulis audit (RLS `rls_019_audit_*`); audit kini dicatat pada unit aktor.

### Database
- Patch baru `database/sql/patches/20261207_api_key_rate_limit.sql` (idempoten, tanpa tabel, kebijakan, atau fungsi baru): kolom `rate_window_start` dan `rate_window_hits` pada `shortlink.api_credentials`, dicerminkan di `database/sql/rls/0010_schema_and_tables.sql`. Terapkan sebelum patch #99 (`20261206_rls_single_user_maintenance.sql`) agar #99 tetap yang terakhir; lihat `docs/deployment-no-ssh.md`, "Patch #109".

### Tests
- Suite baru `tests/33_api_key_list_revoke_ratelimit_smoke.php` (`TST-APIKEY-002`, 67 asersi, termasuk dua proses PHP anak sungguhan); ditambahkan ke `scripts/smoke.sh`.

### Changed

### Documentation
- `tools/dokumen-formal/README.md`: bagian Video panduan diperbarui (pin awvd, opsi bangun baru, `--tulis-docs`, perintah pemeriksaan).

### Known limitations
- Panduan dan SOP v1.5.6 berstatus **DRAF**: nomor SOP, tanggal efektif, tempat dan tanggal penetapan, tanda tangan dan stempel, alamat dan kontak instansi, serta tanggal verifikasi dasar hukum belum diisi pemilik. Panduan v1.5.6 belum memuat kolom Pemilik dan tombol Cabut di tab Kunci API (fitur v1.5.7).
- Operasi kontrak API-042/043 (`/access/change-requests`) belum diimplementasikan; persetujuan peran hanya lewat layar Peran.
- Belum ada endpoint HTTP yang menerima kunci API (#109 butir 4); `authenticateApiToken` baru teruji di tingkat service.
- `.env` produksi tetap wajib memuat `APP_ENV=production`.

## [1.5.6] — Rilis keamanan: RLS hosting satu pengguna, peran diri-sendiri dan kontrol ganda di IAM, header uji gagal-tertutup, kunci API dari Pengaturan — 2026-12-06

Klasifikasi: perangkat lunak dan database (kebijakan RLS, fungsi SQL, cakupan IAM, layar Pengguna/Peran/Pengaturan, autentikasi uji, skrip instalasi/operator/verifikasi). Keputusan pemilik 2026-12-06: deploy v1.5.5 ditunda dan digabung ke rilis ini, jadi **v1.5.5 tidak pernah berjalan di produksi**. Upgrade produksi dari v1.5.4 langsung ke v1.5.6 dan **membawa dua patch database wajib**, diterapkan berurutan sebelum kode:
1. `database/sql/patches/20261206_iam_unit_scope.sql` (dari v1.5.5);
2. `database/sql/patches/20261206_rls_single_user_maintenance.sql` (rilis ini), **paling akhir**.

Langkahnya ada di "Upgrade v1.5.4 to v1.5.6" di `docs/deployment-no-ssh.md`. Setelah Gate 15 ditandatangani dan kedua patch terverifikasi: `PATCHES_APPLIED=1 bash scripts/upgrade-ssh.sh v1.5.6 GO`. Tag ini bukan bukti deploy.

Celah yang ditutup:
- RLS tidak menyaring baris di hosting satu pengguna (topologi produksi);
- staf dengan peran dasar mengelola rekan satu unit;
- peran sensitif aktif tanpa persetujuan pihak kedua;
- header identitas uji diterima bila `APP_ENV` hilang;
- `destinations/evaluate` tanpa login.

Issue: #94, #95, #96, #97, #98, #99, #106. PR: #107, #108, #110, #111, #112, #113, #114.

### Security
- **RLS di hosting satu pengguna menjadi permisif untuk semua (#99, `DEC-030`, `ADR-0011`, `THR-027`, `TST-RLS-SU-001`).** Pada instalasi `scripts/deploy-ssh.sh` (tanpa role `awshortlink_*`) 29 kebijakan `rls_owner_migrator_<tabel>` (aslinya `USING (true)` hanya untuk role pemilik NOLOGIN) ikut diubah menjadi `TO PUBLIC USING (true)`; karena kebijakan permisif digabung OR, RLS tidak lagi menyaring baris untuk role runtime (pengguna, sesi beserta token, log audit, tautan lintas unit) dan baris audit bisa diubah. Pemeriksaan postur tidak mendeteksinya. Keputusan pemilik 2026-12-06 ("syarat mode pemeliharaan"): predikat kebijakan itu kini `(SELECT shortlink.ctx_maintenance())` (benar hanya bila setelan `app.rls_maintenance` = `on`); fungsi transformasi satu pengguna di `scripts/deploy-ssh.sh` menerapkannya pada instalasi baru, patch `database/sql/patches/20261206_rls_single_user_maintenance.sql` pada instalasi berjalan. Ketujuh fungsi `SECURITY DEFINER` menjadi pembungkus simpan-dan-pulihkan (`<nama>_impl()` memuat logika lama): setelan hanya menyala selama fungsi berjalan. Klausa `SET` pada definisi fungsi tidak mungkin karena PostgreSQL menolaknya bagi non-superuser. Skrip operator (`Migrator::seedCatalog`, `seed-example-units.php`, `delete-test-links.php`) menyalakannya eksplisit; skrip operator pemberian akses (tidak disertakan di repo publik) kini memverifikasi rantai audit dalam konteks sistem (sebelumnya mengaku VALID atas 0 baris). Postur (`PostgreSql::introspectSecurityPosture`/`postureChecks`, tab Kesehatan) kini TIDAK SEHAT bila ada kebijakan permisif `true` untuk PUBLIC atau role runtime (kecuali INSERT append-only `link_access_logs`) atau bila `app.rls_maintenance` menyala di sesi runtime. Topologi role terpisah tidak berubah. **Membawa patch database**: terapkan setelah semua patch lain; langkah, kueri verifikasi, dan rollback di `docs/deployment-no-ssh.md`, "Patch #99 for single-user hosting". Uji `tests/27_single_user_hosting_rls_smoke.php` terbukti gagal pada kode `main`; `tests/01` kini juga menjaga pola pembungkus semua fungsi definer.
- **`POST /buka/api/v1/destinations/evaluate` wajib login dan izin (issue #106, THR-030).** Sebelumnya rute ini menjalankan `DestinationRiskClassifier::evaluate()` dalam `RlsContext::systemGlobal()` tanpa memeriksa identitas, dan respons memuat teks `reason` aturan domain, sehingga siapa pun tanpa sesi dapat menanyakan aturan domain. Kini tanpa sesi admin dijawab `401 UNAUTHENTICATED_ADMIN_ACCESS`, dan akun tanpa `destinations.propose` (PERM-012, sama dengan API-004) dijawab `403` tanpa verdict. Pemegang izin tetap mendapat verdict `200`/`422`; pembacaan aturan domain (bersifat global) tetap di konteks sistem setelah otorisasi, dan URL tidak pernah di-fetch. Deskripsi `x-non-api-routes` di `docs/api/openapi.yaml` diperbarui. Uji: `tests/32_destinations_evaluate_authz_smoke.php` (`TST-DEST-AUTHZ-001`, 26 asersi; terbukti gagal pada kode `main`). Tanpa perubahan skema atau matriks izin.

### Added
- Uji: `tests/28_actor_header_fail_closed_smoke.php` (`TST-SEC-ACTOR-001`); terbukti gagal pada kode `main`. Tanpa perubahan skema.

### Fixed
- **Peran `authenticated_user` hanya berlaku atas akun sendiri di menu IAM (#95, keputusan pemilik 2026-12-06 opsi (a), `DEC-032`, `TST-IAM-SELF-001`).** Peran dasar ini memegang `users.read`, `users.update`, `users.revoke_sessions`, `roles.read`, `permissions.read` dan `access.inspect` (matriks: S = diri sendiri), tetapi cakupan IAM dihitung dari semua penugasan, sehingga staf dengan peran itu saja di unit A dapat mengedit, mereset sandi, mengubah MFA, mencabut sesi, mengaktifkan kembali akun yang ditangguhkan, dan melihat semua rekan satu unit. Kini penugasan peran diri-sendiri tidak pernah menyumbang unit atau jangkauan global ke cakupan IAM, ke unit konteks RLS aktor, atau ke daftar Pengguna, Peran, Unit Organisasi dan Log Audit; baris rekan juga tak terjangkau di lapisan database. Daftar peran diri-sendiri kini satu (`App\Domain\AccessControl\SelfOnlyRoles`) dan dipakai `IamScope` dan Inspektur Akses (perilaku Inspektur tidak berubah). Gabungan peran tetap benar (`authenticated_user` + `unit_admin` di unit A tetap memegang unit A; `org_admin` tetap global); aksi atas akun sendiri tetap berjalan dan tidak bisa menaikkan peran sendiri. Izin di `config/permissions.php` dan database tidak berubah; tanpa patch database. Uji: `tests/30_iam_self_only_role_smoke.php` (`TST-IAM-SELF-001`, 119 asersi; terbukti gagal pada `main`).
- **Pemberian peran sensitif lewat layar Pengguna kini wajib kontrol ganda (#96, ADR-0006, `TST-IAM-DUAL-001`).** `users/edit` dan `users/create` memberi `org_admin`, `approver`, `auditor` (peran `sensitive`/`protected`) atau cakupan global langsung bila pelakunya akun global; kontrol ganda hanya berlaku di jalur service `assignRoleOrRequest`. Kini aturan yang sama (`RbacAbacService::requiresDualControl()` dan `grantRoleOrRequestInTransaction()`) dipakai layar untuk semua aktor, termasuk `org_admin` dan pemilik: hasilnya permintaan `access_change_request` tertunda (audit `user_roles.request_created`) yang baru aktif setelah akun lain pemegang `user_roles.approve_request` menyetujui; pemohon tidak dapat menyetujui permintaannya sendiri (pengecualian SoD ADR-0010 hanya untuk persetujuan tautan dan tidak diperluas) dan tidak dapat meminta peran sensitif untuk dirinya. Permintaan tertunda tidak mencabut peran akun saat ini; pengiriman ulang atau peran yang sudah dipegang tidak membuat permintaan ganda; peran biasa tetap langsung. Layar melapor jujur ("menunggu persetujuan pihak kedua", bukan "berhasil"). Akun baru dengan peran sensitif dibuat tanpa peran itu sampai disetujui. **Antrean persetujuan di layar Peran (`/buka/admin/roles`)**: pemegang `user_roles.approve_request` (pemilik platform, `org_admin`) melihat permintaan peran tertunda (pemohon, target, peran, cakupan, unit, waktu, alasan) dan menyetujui atau menolak lewat `POST /buka/admin/roles/requests/decide` (`RbacAbacService::decideAccessChangeRequest`; alasan wajib saat menolak; pemohon dan pengguna target tidak dapat memutuskan; keputusan ganda ditolak; teraudit). Keputusan dinilai dalam cakupan IAM aktor sehingga `org_admin` bermandat global apa pun `scope_type`-nya. Akun baru dengan peran sensitif dibuat tanpa peran aktif (tanpa `authenticated_user` otomatis). Operasi API-042/043 (`/access/change-requests`) tetap hanya kontrak. Uji: `tests/31_iam_sensitive_role_dual_control_smoke.php` (`TST-IAM-DUAL-001`, 102 asersi; terbukti gagal pada `main`). Tanpa perubahan skema dan tanpa patch database.
- **Header identitas uji `X-Actor-Id` gagal-tertutup (#97, keputusan pemilik 2026-12-06, `DEC-031`, `THR-028`).** Sebelumnya `Kernel::resolveAdminActor()` menerimanya untuk `APP_ENV` apa pun selain `production`; bila `.env` tidak memuat baris `APP_ENV=production`, siapa pun dapat bertindak sebagai pengguna mana pun tanpa login. Kini header hanya diterima bila `APP_ENV` bernilai tepat `testing`; kosong, tidak ada, `production`, `staging`, `local`, `Testing`, dan nilai lain mengabaikannya. Cookie sesi sah tidak terpengaruh. Aturan yang sama kini berlaku bagi akun demo berkredensial terkenal di `Migrator`: hanya di-seed bila `APP_ENV=testing`; selain itu akun terlindungi di-seed `invited` tanpa kata sandi/MFA.
- **Kunci API tingkat platform kini bisa dibuat dari Pengaturan > Kunci API (issue #94).** `POST /buka/admin/settings/api-keys/create` memanggil `createApiCredential()` dengan argumen `validDays` yang tidak ada di signature-nya dan membaca kunci hasil `token` yang tidak ada (service mengembalikan `plaintext_token`), sehingga setiap pembuatan gagal dan layar menampilkan galat. Formulir kini punya kolom "Masa berlaku (hari)" (bilangan bulat 1 sampai 365, bawaan 90) yang diterjemahkan ke `expiresAt`; di luar rentang ditolak tanpa baris baru. Cakupan kunci bawaan diganti dari `links:read`/`links:write` (bukan kunci izin, selalu ditolak pemeriksaan cakupan) menjadi `links.list_internal` dan `analytics.view`.
- **Rahasia kunci API tidak lagi lewat URL.** Sebelumnya (bila pembuatan berhasil) token dialihkan lewat query `?token=...` sehingga masuk riwayat peramban dan log akses, dan URL `?msg=key_created&token=...` buatan siapa pun menampilkan teks sembarang sebagai kunci. Kini rahasia tampil sekali di badan respons `200` (`Cache-Control: no-store`), hanya hash SHA-256 yang tersimpan, dan banner `key_created` dihapus.
- Handler kunci API kini tertutup bagi akun tanpa `ops.health.view` (izin layar Pengaturan, seperti handler aturan domain), selain pemeriksaan `api_keys.manage_scoped` dan kepemilikan tiap cakupan oleh service; layar Pengaturan menampilkan alasan penolakan (`err_key_forbidden`, `err_key_days`, `err_key_name`, `err_key`).
- Uji: `tests/29_api_key_create_ui_smoke.php` (`TST-APIKEY-UI-001`, 46 asersi; terbukti gagal pada kode `main`). Tanpa perubahan skema atau matriks izin.

### Changed
- Harness uji menyetel `APP_ENV=testing` (`scripts/smoke.sh`, `scripts/post-deploy-verify.sh`, `tools/dokumen-formal/jalankan-lokal.sh`); suite 07 dan 16 memulihkan `APP_ENV=testing`. Contoh perintah uji di `CONTRIBUTING.md` dan `docs/pedoman-eksekusi-agent.md` memuat `-e APP_ENV=testing`.
- `scripts/upgrade-ssh.sh` (langkah f) dan `scripts/post-deploy-verify.sh` memverifikasi tanpa mutasi bahwa header `X-Actor-Id` berisi UUID acak tanpa cookie diabaikan (`/buka/admin` dialihkan ke login, `verify-chain` 401); perbedaan dilaporkan sebagai peringatan (exit non-nol).

### Documentation
- Konsistensi dokumen (issue #98): komentar ID API di `app/Http/Kernel.php` diselaraskan dengan `x-api-id` di `docs/api/openapi.yaml` (ops/health API-058, buat tautan API-002, ubah tautan API-006, QR API-017, verifikasi rantai audit API-024; inspektur akses merujuk entri `x-non-api-routes`, bukan API-050). Tanpa perubahan perilaku.
- `docs/ui-ux.md` mendapat tabel pemetaan ID layar (ID dokumen ↔ ID `PanelRegistry` ↔ rute ↔ nama layar); `docs/traceability.md` menegaskan bahwa `UI-xxx` di sana adalah ID dokumen. ID `PanelRegistry` tidak diubah.

### Known limitations
- Panduan PDF, SOP, dan video v1.5.4 belum diterbitkan ulang. Kalimat tentang Inspektur, menu Pengguna, pemberian peran, dan kunci API menjadi usang. Revisi video dengan awvd terbaru dikerjakan terpisah (permintaan pemilik 2026-12-06) dan dirender final setelah tangkapan layar v1.5.6.
- Operasi kontrak API-042/043 (`/access/change-requests`) belum diimplementasikan; persetujuan peran hanya lewat layar Peran.
- Kunci API: daftar masih dibaca lewat konteks sistem, belum ada pencabutan di layar, dan rate-limit masih per proses (#109).
- `.env` produksi tetap wajib memuat `APP_ENV=production`, walau header uji kini ditolak tanpa baris itu.

## [1.5.5] — Rilis keamanan: izin dan cakupan unit menu IAM, Inspektur Akses nyata, dasbor dan Log Audit jujur — 2026-12-06

Klasifikasi: perangkat lunak dan database (otorisasi menu IAM, kebijakan RLS, fungsi SQL, layar admin). **Membawa patch database wajib**: terapkan `database/sql/patches/20261206_iam_unit_scope.sql` sebelum kode, sesuai "Upgrade v1.5.x to v1.5.5" di `docs/deployment-no-ssh.md`. Setelah Gate 15 ditandatangani, upgrade dari v1.5.4 dilakukan dengan `PATCHES_APPLIED=1 bash scripts/upgrade-ssh.sh v1.5.5 GO`, hanya setelah patch diterapkan dan diverifikasi. Rilis ini menutup celah keamanan yang ada sampai v1.5.4:
- aksi tulis menu IAM (Pengguna, Unit, aturan domain) tanpa cek izin;
- API verifikasi rantai audit tanpa login;
- API Inspektur Akses tanpa batas cakupan subjek.

Issue: #84, #85, #87, #93. PR: #100, #101, #103, #104.

### Changed
- Image uji PostgreSQL 18.6 → 18.7 (`compose.test.yml`, pesan `scripts/ci.sh`, versi mesin pada SBOM di `scripts/build-artifact.sh`, `CONTRIBUTING.md`); major sama, tanpa perubahan paket Composer. Keputusan pemilik 2026-12-06. Catatan migrasi: dalam satu major (18.x) cukup ganti image/biner; tanpa dump/restore. Bila ada indeks btree/GIN pada kolom `bpchar` (`char(n)`), jalankan `REINDEX` sesuai catatan rilis PostgreSQL 18.7; pencarian di repo ini tidak menemukan kolom `char(n)`. Bila memakai backup inkremental, buat backup penuh baru sesudah upgrade. Produksi mengikuti Gate 15; tidak ada deploy di PR ini.

### Added
- **Inspektur Akses (`/buka/admin/access-inspector`) memeriksa sungguhan (issue #84, keputusan pemilik 2026-12-06).** Sebelumnya statis ("Platform Owner", selalu "PERMITTED"). Kini formulir sisi-server: pengguna subjek (dibatasi cakupan pemeriksa), izin (seluruh katalog) dan unit sumber daya opsional; hasil nyata dari `EffectiveAccessInspector` (izinkan/tolak, `reason_code`, status akun, MFA, peran, unit, jejak ABAC, postur RLS, bidang diredaksi). Setiap inspeksi menambah baris audit (`access.inspect`).
- **Simulator di Kebijakan Akses (`/buka/admin/policies`) mengevaluasi sungguhan.** Tombol "Uji Simulasi" tidak lagi memanggil `alert()`; URL dikanonikalkan dan dinilai `DestinationRiskClassifier` terhadap aturan domain di database (tanpa permintaan jaringan ke URL). Butuh izin `policies.simulate`.
- Uji: `tests/25_access_inspector_real_smoke.php` (`TST-INSP-001`, 224 asersi; terbukti gagal pada kode `main`). Tanpa perubahan skema.

### Fixed
- **Video panduan tidak bisa digeser/diputar di Safari lewat Cloudflare.** Respons PHP di host produksi tidak membawa `Content-Length` (chunked), sehingga Cloudflare menyimpan video dan menjawab permintaan Range dengan `200` penuh, padahal server asal memberi `206` (diverifikasi 2026-12-06). Video dan takarir kini diletakkan sebagai berkas statis di `buka/assets/video/`, yang dilayani langsung oleh Apache dengan `Content-Length` dan Range bawaan, juga dari cache Cloudflare (diuji `206` pada berkas statis). Pemutar `video-operasional.html` merujuk `../assets/video/`. Runbook "Publishing the guide documents and video" diperbarui. Tanpa perubahan kode aplikasi.
- **Verifikasi rantai audit lewat API bisa dipanggil tanpa login (#93).** `POST /buka/api/v1/audit/verify-chain` tidak memeriksa autentikasi maupun izin, padahal kontraknya mensyaratkan `audit.verify_chain`: siapa pun dapat memicu verifikasi seluruh rantai (biaya O(n) per permintaan) dan melihat status integritas serta jumlah baris log audit. Kini tanpa sesi `401`, tanpa `audit.verify_chain` `403` (hanya pemilik platform dan `auditor` global yang memegangnya, PERM-024), tanpa isi laporan pada penolakan. Layar Log Audit (`/buka/admin/audit`) juga tidak lagi mengklaim integritas tanpa bukti: kotak status, teks, dan lencana per baris mengikuti hasil verifikasi saat halaman dibuka ("✓ VALID", "⚠ RANTAI RUSAK" dengan nomor event pertama yang tidak cocok dan baris sesudahnya "Tidak terverifikasi", atau "TIDAK DAPAT DIVERIFIKASI" bila verifikasi gagal dijalankan). Sebelumnya kotak hijau, kalimat "berhasil diverifikasi", dan lencana "Terverifikasi" tampil tetap, dan nilai awal "VALID" tetap tampil bila verifikasi melempar galat. Uji: `tests/26_audit_verify_chain_authz_smoke.php` (`TST-AUD-001`, 26 asersi; terbukti gagal pada `main`). Tanpa perubahan skema.
- **Menu IAM bekerja dalam cakupan unit aktor; matriks izin `unit_admin` dipertahankan (#85, #87 butir 3, `DEC-029`, `TST-IAM-UNIT-001`).** Semua aksi Pengguna (tambah, ubah, peran, unit, tangguhkan, MFA, reset kredensial, cabut sesi), `units/create` dan `settings/rules/create` dulu hanya mensyaratkan sesi masuk dan menulis lewat konteks RLS global dengan atribut unit induk; akun mana pun bisa mengubah pengguna unit lain. Kini: izin tiap aksi dicek (`IamScope`), target harus berada di cakupan unit aktor (Admin Unit tidak bisa menyentuh unit lain, akun pemilik, atau akun dengan penugasan global), peran hanya dalam plafon `grantable`, tulis dalam konteks RLS aktor, dan atribut audit adalah unit target. Daftar Pengguna, Unit Organisasi, jumlah pengguna di Peran & Izin, dan Log Audit hanya memuat data dalam cakupan (verdict rantai hash tetap dihitung atas seluruh rantai); formulir tambah unit hanya untuk pemegang `units.create`. Pulihkan tautan dinilai di unit aktor, bukan unit induk. `units/create` kini benar-benar membuat unit (argumen `reason` dulu hilang sehingga selalu gagal). **Butuh patch DB sebelum deploy:** `database/sql/patches/20261206_iam_unit_scope.sql` (fungsi `revoke_user_sessions(uuid)` dan kebijakan `rls_003` termasuk penugasan); langkah di `docs/deployment-no-ssh.md`. Mandat IAM `org_admin` tetap global apa pun `scope_type` penugasannya (matriks AD = G; undangan lewat UI menyimpan `unit` di unit induk), lewat `IamScope::GLOBAL_MANDATE_ROLES`. `config/permissions.php` tidak berubah.
- **Celah cakupan Inspektur Akses (`POST /buka/api/v1/access-inspector/evaluate`).** Pemeriksa non-global hanya dibatasi bila `resource_attributes.unit_id` dikirim; tanpa itu ia dapat memeriksa pengguna mana pun dan melihat peran, unit, dan status MFA-nya (THR-026). Kini cakupan rekan dihitung hanya dari penugasan peran yang memegang `access.inspect` dan bukan peran self-only (`authenticated_user` = diri sendiri saja, PERM-052 US = S, apa pun scope penugasannya; penugasan `org_admin` dengan scope apa pun = jangkauan global, PERM-052 AD = G, preseden ADR-0010); pemeriksa non-global hanya boleh memeriksa dirinya sendiri atau subjek dengan keanggotaan/penugasan unit aktif di cakupan rekan itu (penugasan peran lain tidak memperluas), dan `unit_id` wajib dalam cakupan; pelanggaran menghasilkan 403 `ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE` tanpa data subjek (tercatat di `access_decision_audit`), dan unit subjek di hasil difilter ke cakupan pemeriksa. Endpoint kini terdokumentasi di `docs/api/openapi.yaml` (`x-non-api-routes`).
- **Dasbor dan tab Kesehatan menampilkan angka dan status karangan (#87, butir 1 dan 2).** (1) Grafik dasbor memakai angka contoh (Mobile 12, Desktop 8, Tablet 2; Android 10, Windows 7, iOS 3) bila data kosong; kini tampil keadaan kosong berupa teks ("Belum ada kunjungan tercatat ...", "Belum ada data perangkat ...", "Belum ada data sistem operasi."), grafik tren bernarasi teks alternatif, dan kunjungan tanpa jenis perangkat diberi label "Tidak diketahui" (bukan "Desktop"). (2) Kartu "Tautan Publik Aktif" tidak lagi bertuliskan tetap "100% Domain Resmi": kini "Domain resmi: X dari Y tautan (Z%)", dihitung dengan `DestinationRiskClassifier` atas tautan aktif dalam cakupan RLS akun (definisi di `docs/ui-ux.md`), atau keadaan kosong tanpa persentase bila tidak ada tautan. Kartu "Integritas Log Audit" tidak lagi bertuliskan tetap "VALID": pemegang `audit.verify_chain` (akun pemilik, `auditor`) melihat verifikasi ulang hash 200 entri terbaru ("TERVERIFIKASI" atau "RANTAI RUSAK" beserta id entri; verifikasi seluruh rantai tetap di layar Log Audit), peran lain melihat "BELUM DIVERIFIKASI" beserta alasannya. Penghitung entri audit tidak lagi bernilai awal 10. Lencana tetap "● Telemetri Terverifikasi" di kepala grafik diganti keterangan cakupan data ("Cakupan: tautan yang dapat Anda lihat"). (3) Tab Kesehatan membaca `PostgreSql::introspectSecurityPosture()` pada setiap muat: status "SEHAT" hanya bila tujuh pemeriksaan postur lulus (jika tidak, "PERLU PERHATIAN" dan pemeriksaan yang gagal disebut), jumlah tabel ber-RLS dan FORCE terhadap seluruh tabel, status isolasi peran runtime, dan versi PostgreSQL nyata, bukan "SEHAT", "28 / 28" dan "v18.4" tetap; bila postur tidak terbaca, semua kartu "TIDAK TERSEDIA" (sebelumnya dianggap sehat). Helper baru `PostgreSql::postureChecks()`. Uji: `tests/23_dashboard_health_real_data_smoke.php` (`TST-DASH-001`, 56 asersi; terbukti gagal pada kode `main`); `tests/22_dashboard_unit_expiry_smoke.php` tidak lagi menegaskan teks tetap "100% Parameter Aman". Tanpa perubahan skema dan tanpa patch database.

### Documentation
- **Cache Cloudflare URL video lama tidak di-purge (keputusan pemilik 2026-12-06).** `/buka/docs/video-panduan-operasional-v1.5.4.mp4` masih tersaji dari cache Cloudflare setelah video dipindah ke `buka/assets/video/`, tetapi SHA256-nya sama dengan aset rilis v1.5.4, jadi tidak ada konten basi. Runbook "Publishing the guide documents and video" (langkah 4) kini menyebut kapan purge perlu (hanya bila isi cache tidak lagi sah) dan bahwa proyek ini tidak memegang kredensial API Cloudflare untuk zona `ahliweb.com`.
- **Panduan, SOP dan video lama dihapus atas permintaan pemilik (2026-12-06).** Dari git: `docs/panduan-sistem-lengkap-v1.1.0.pdf`, `-v1.1.1.pdf`, `-v1.2.0.pdf` dan `docs/sop-pengelolaan-tautan-v1.1.0.pdf` (tetap ada di riwayat git). Panduan v1.5.4 dibangun ulang tanpa kalimat "arsip sejarah" yang merujuk berkas itu. Di server `buka/storage/docs/` ikut dihapus: PDF v1.1.0, Markdown panduan dan SOP lama, gambar pratinjau SOP, screenshot v1.1, dan dua video lama. Salinannya ada di backup deploy `~/buka-backup-v1.5.3-20261206042638.tar.gz`.

### Known limitations
- **Panduan, SOP, dan video belum diterbitkan ulang untuk v1.5.5** (keputusan pemilik 2026-12-06: rilis keamanan, dokumen menyusul). Akibatnya dokumen v1.5.4 di `/buka/docs/` tertinggal dari aplikasi di beberapa bagian:
  - Inspektur Akses masih disebut "ilustrasi";
  - tangkapan layar dasbor, Kesehatan, Log Audit, dan Pengguna masih tampilan lama;
  - menu Admin Unit kini dibatasi ke unitnya.
- **#99 (keamanan) belum ditangani.** Pada hosting satu pengguna, impor skema mengubah kebijakan pemilik RLS menjadi `TO PUBLIC USING (true)`, sehingga lapis RLS tidak menyaring baris. Rilis ini menegakkan izin dan cakupan di aplikasi, tetapi lapis kedua (RLS) di mode itu tetap bergantung pada perbaikan #99.

## [1.5.4] — Panduan, SOP dan video panduan baru; perbaikan dasbor, unit pembuat, kedaluwarsa — 2026-12-05

Klasifikasi: perangkat lunak (perbaikan aplikasi, rute dokumen) dan dokumen (panduan PDF, SOP PDF, video panduan). **Tanpa perubahan skema dan tanpa patch database**: upgrade dari v1.5.3 cukup `bash scripts/upgrade-ssh.sh v1.5.4 GO` setelah Gate 15. Dokumen dan video diunggah operator ke `buka/storage/docs/` sesuai "Publishing the guide documents and video" di `docs/deployment-no-ssh.md`. Setiap rilis yang mengubah layar atau alur wajib menerbitkan ulang dokumen terdampak (gerbang D9).

### Fixed
- **Dasbor admin (`/buka/admin`) membaca tabel FORCE RLS tanpa konteks aktor**, sehingga kartu "Antrean Persetujuan" menampilkan 0 padahal ada usulan, tren klik 14 hari 0, dan "5 Tautan Resmi Terpopuler" kosong. Bagian berikut kini berjalan dalam transaksi RLS terikat aktor: kartu antrean, tren klik, grafik perangkat/OS, daftar terpopuler, kartu dan tabel tautan aktif, serta penghitung log audit. Akun pemilik, `org_admin` dan `approver` melihat seluruh tautan; akun lain hanya tautan buatannya (RLS-030). Kartu antrean memakai definisi yang sama dengan tab "Menunggu" di layar persetujuan.
- **Kartu "Kesehatan" di Pengaturan menampilkan `100%% Parameter Aman`.** Kini tampil `100% Parameter Aman`. `scripts/lint-format-strings.php` juga menolak `%%%%` pada format `printf`.
- **Akun yang perannya berada di unit selain unit induk gagal membuat tautan** (`ABAC_DENY_OUTSIDE_UNIT_SCOPE`). Tautan kini dibuat di unit milik pembuat, yaitu unit penugasan peran yang memberi `links.create_draft` (`LinkCreationUnit`). Akun global (pemilik, `org_admin`, `approver`) tetap di unit induk. Bila punya beberapa unit, formulir menampilkan pilihan "Unit Pemilik Tautan" (bawaan: id unit terkecil); unit di luar penugasan ditolak. Akun unit lain tetap tidak melihat tautan itu.
- **Tautan yang tanggal kedaluwarsanya sudah lewat masih tampil "Aktif" di layar admin.** Kini berlabel "Kedaluwarsa" di daftar, layar QR, analitik dan tab Tautan Aktif persetujuan, serta tersedia filter status "Kedaluwarsa". Perubahan ini hanya pada tampilan; status tersimpan tidak berubah.
- Uji: `tests/22_dashboard_unit_expiry_smoke.php` (`TST-FIX-154-001`, 96 asersi; terbukti gagal pada kode v1.5.3). Tanpa perubahan skema dan tanpa patch database.
- **Video panduan operasional kini dapat diputar di produksi.** Rute `/buka/docs/*` sebelumnya tidak mengizinkan dan tidak menyajikan `.mp4` (`/buka/docs/video-panduan-operasional.mp4` mengembalikan 404, diverifikasi 2026-12-05). Daftar-izin publik (`THR-023`) kini memuat tepat `video-panduan-operasional-vX.Y.Z.mp4`: hanya nama berversi, tanpa alias tanpa versi, tanpa mp4 lain, juga tidak untuk admin. Berkas disajikan sebagai `video/mp4` dengan `nosniff`, `Accept-Ranges: bytes` dan HTTP Range satu rentang (`206`; `416` dengan `Content-Range: bytes */ukuran`; multi-range dan header rusak diabaikan). Berkas dialirkan per potongan 256 KiB, tidak dimuat utuh ke memori. HEAD tanpa body. `Cache-Control: public, max-age=31536000, immutable` hanya untuk mp4 berversi; dokumen lain tetap `no-store`.
- Berkas MP4 tidak lagi disimpan di git: operator mengunggahnya ke `buka/storage/docs/` dari aset rilis GitHub.

### Documentation
- `docs/deployment-no-ssh.md` dan runbook: subbagian "Publishing the guide documents and video" (unggah berkas panduan dan video, lalu verifikasi `curl -I`: 200, 206 dan 404). `THR-023`, keterlacakan dan `TST-DOCS-001` (264 asersi; terbukti gagal pada kode sebelumnya).
- **Alat tangkap layar yang bisa diulang** (`tools/dokumen-formal/`, Bun + `playwright-core`, Chrome sistem). Alat ini menjalankan aplikasi lokal di database uji `*_capture`, mengisi data **sintetis** (pengguna fiktif, domain `example.*`, IP 203.0.113.0/24), lalu memotret seluruh layar admin dan publik ke `docs/screenshots/`: 1920x1080, dan halaman ponsel 390x844 @2x. Alat juga menulis `docs/screenshots/manifest.json` berisi rute, peran, deskripsi dan kotak koordinat elemen kunci untuk sorotan di panduan dan video. Skrip data menolak jalan di produksi atau di database selain `*_capture`. Permintaan jaringan keluar diblokir. Kata sandi dan TOTP tidak pernah dicetak.
- Screenshot diambil ulang: 43 layar, 24 di antaranya baru. `UI-005-detail-rollback.png` dihapus karena rutenya tidak ada.
- Profil dokumen formal `docs/dokumen-formal.profil.json` (pemerintah, PermenPAN-RB 35/2012). Status **draft**: nomor dan tanggal efektif kosong, ditetapkan pejabat. Pejabat sesuai data yang dikonfirmasi pemilik. Dasar hukum belum diverifikasi ulang. Pemeriksa `scripts/dokumen-formal-cek.mjs` lolos dengan peringatan draf.
- **Panduan Pengguna (PDF/HTML, 71 halaman) ditulis ulang untuk orang awam**, dengan identitas organisasi pemilik deployment. Isinya: sampul, daftar isi bernomor halaman, peran dan hak akses sesuai perilaku nyata, persiapan akun dan MFA, 20 bab tugas langkah demi langkah dengan penanda bernomor pada gambar (diambil dari manifest tangkapan layar), "Perhatikan" dan "Jika gagal", tanya jawab, pemecahan masalah, dan glosarium 35 istilah. Inspektur Akses dijelaskan sebagai ilustrasi, bukan pemeriksaan langsung (#84). Hak menu Admin Unit dijelaskan apa adanya (#85).
- **SOP (PDF/HTML, 8 halaman, A4 lanskap) menurut PermenPAN-RB 35/2012**: 13 unsur identitas (kini termasuk Keterkaitan dan Pencatatan dan Pendataan), lima prosedur dengan diagram alir lajur dan mutu baku (pembuatan dan persetujuan tautan, tautan berisiko tinggi wajib kedaluwarsa, laporan masyarakat dan penangguhan darurat, akun dan peran, pemantauan dan audit), serta lembar pengesahan dari profil. Berstatus **DRAF**: nomor SOP, tanggal efektif, tanda tangan dan stempel dibiarkan kosong untuk pejabat berwenang. Nilai "Waktu" pada mutu baku adalah usulan yang perlu divalidasi pemilik.
- Generator panduan dan SOP membaca profil, `VERSION` dan manifest; satu perintah: `bash scripts/generate-dokumen-formal.sh`. Keluaran berversi (`...-v1.5.4.pdf/.html`), Markdown kanonik tanpa versi. Alias PDF/HTML tanpa versi tidak lagi dilacak git, dan `docs/sop-preview-page-*.png` dihapus.
- **Video panduan dibuat ulang dengan renderer awvd** (dependensi git terkunci SHA `cb2555b`, `tools/dokumen-formal/video/`, `bun run video`). Durasinya 13 menit 39 detik dalam 14 bab, 1920x1080 30 fps, -16 LUFS, narasi Microsoft Edge TTS (suara sintetis berlabel, WAV dibekukan di cache lokal dan hash dicatat di `narasi-manifest.json`), takarir VTT 187 cue. Kotak sorot dan gerak kamera dihitung dari manifest tangkapan layar. Lolos `periksa` awvd (peringatan: durasi di atas 6 menit). MP4 tidak di-commit; dilampirkan ke rilis GitHub. `scripts/build-operational-video.py` dan MP4 lama dihapus dari git (tetap ada di riwayat).
- `docs/video-operasional.html` dibangkitkan dari templat: navigasi bab, transkrip lengkap, takarir, dan kontrol papan ketik. Takarir `video-panduan-operasional-vX.Y.Z.vtt` kini disajikan publik sebagai `text/vtt` (`THR-023`). Suite 16 dibuat mandiri dari berkas yang di-commit (283 asersi).
- Screenshot diambil ulang untuk v1.5.4 setelah perbaikan; dasbor kini menampilkan angka antrean dan kunjungan milik aktor.

## [1.5.3] — Penjaga webroot /buka/ daftar-izin dan laporan sisa unggahan — 2026-12-05

Klasifikasi: perangkat lunak (skrip build/deploy dan `.htaccess` paket, tanpa perubahan perilaku aplikasi atau skema) dan dokumen. **Tanpa patch database**: upgrade dari v1.5.2 cukup `bash scripts/upgrade-ssh.sh v1.5.3 GO` setelah Gate 15. Setelah ekstrak, skrip akan melaporkan `CHANGELOG.md`, `README.md` dan `decision-log.md` di `buka/` sebagai sisa unggahan lama (sudah `403`; pindahkan keluar webroot setelah diperiksa).

### Security
- **Penjaga webroot `/buka/` menjadi daftar-izin.** `.htaccess` akar yang ditulis `scripts/build-release-zip.sh` kini hanya menjalankan `index.php`: berkas `.php` lain mana pun ditolak `403` (aturan mod_rewrite ditambah cadangan `FilesMatch` yang tetap berlaku tanpa mod_rewrite). Juga ditolak: `VERSION`, `.env*`, `.git`, berkas berakhiran `json`, `lock`, `txt`, `ini`, `log`, cadangan dan arsip (`bak`, `old`, `orig`, `swp`, `dist`, `zip`, `gz`, `tgz`, `tar`, `dump`), serta direktori `vendor`, `scripts` dan `public` (selain yang sudah ditolak sebelumnya). Diuji di Apache 2.4 + PHP dengan dan tanpa mod_rewrite (`THR-025`).
- Ditemukan di produksi 2026-12-05: `VERSION` lama (`1.4.0`) terbaca publik dan empat skrip pemeliharaan unggahan tangan di `buka/scripts/` (tanpa penjaga khusus-CLI, konteks RLS global) berada di direktori yang tidak dijaga, sehingga bisa dijalankan lewat URL. Hari itu juga dipindahkan keluar webroot ke `~/buka-stale-<waktu>/` (bisa dikembalikan); log akses sejak 2026-11-29 tidak menunjukkan permintaan ke skrip itu.

### Changed
- Paket rilis menyertakan `public/assets` di `/buka/assets/` (favicon dan logo QR), sehingga produksi tidak lagi bergantung pada salinan unggahan tangan.
- `scripts/upgrade-ssh.sh` setelah ekstrak melaporkan entri tingkat atas di `buka/` yang tidak ada di paket ("sisa unggahan lama") beserta perintah untuk memindahkannya keluar webroot (tidak pernah menghapus), dan verifikasi HTTP kini juga mewajibkan `/buka/VERSION` dan berkas `.php` uji bernilai `403`.
- Uji: `tests/21_webroot_guard_smoke.php` (`TST-OPS-WEBROOT-001`, 57 asersi; terbukti gagal pada skrip v1.5.2).

### Documentation
- `docs/deployment-no-ssh.md` dan runbook: penjaga webroot, laporan sisa unggahan, larangan menaruh skrip pemeliharaan di `buka/`; `THR-025` di model ancaman.

## [1.5.2] — Paket upgrade tanpa SQL impor, penjaga build, runbook backup HestiaCP — 2026-12-05

Klasifikasi: perangkat lunak (skrip build/deploy, tanpa perubahan perilaku aplikasi atau skema) dan dokumen. **Tanpa patch database**: upgrade dari v1.5.1 cukup `bash scripts/upgrade-ssh.sh v1.5.2 GO` setelah Gate 15 (penjaga patch tidak menemukan berkas patch baru, jadi `PATCHES_APPLIED` tidak diperlukan). Skrip dari tag v1.5.2 sudah tidak membutuhkan kontainer `postgres-test`.

### Fixed
- **Upgrade produksi tidak lagi bergantung pada database uji lokal.** `scripts/upgrade-ssh.sh` membangun paket upgrade dengan `WITH_IMPORT_SQL=0`: zip tanpa `database_import.sql` (upgrade memang tidak pernah mengimpor SQL, dan dump skema/seed tidak lagi diunggah ke produksi), dan skrip menolak zip yang memuat berkas itu. Sebelumnya build berhenti dengan `invalid container name or ID: value is empty` bila kontainer `postgres-test` mati (terjadi pada percobaan pertama deploy v1.5.1, 2026-12-05; server tidak tersentuh).
- `scripts/generate-shared-hosting-sql.sh` (instalasi pertama lewat `scripts/deploy-ssh.sh`, default `WITH_IMPORT_SQL=1`) berhenti dini dengan pesan yang bisa ditindaklanjuti bila kontainer mati, skema atau role `awshortlink_backup` belum dimuat, `pg_dump` gagal, atau dump tidak memuat `shortlink.links`; berkas sementara dibersihkan. `build-release-zip.sh` menghapus berkas impor lama saat `WITH_IMPORT_SQL=0` agar `scripts/deploy-ssh.sh` membangun ulang alih-alih memasangkan zip dengan SQL basi.
- Uji: `tests/20_release_build_scripts_smoke.php` (`TST-OPS-BUILD-001`, 31 asersi; terbukti gagal pada skrip lama).

### Documentation
- Runbook dan `docs/deployment-no-ssh.md`: backup database lengkap di hosting pengguna tunggal wajib lewat **HestiaCP Backups** atau backup penyedia; `pg_dump` sebagai pengguna aplikasi gagal atau (dengan `--enable-row-security`) menghasilkan backup tidak lengkap yang tampak berhasil karena `FORCE ROW LEVEL SECURITY`. Bagian baru "Database backup before a patch or upgrade"; langkah backup v1.4.0/v1.5.0 merujuk ke sana.
- Prasyarat `scripts/upgrade-ssh.sh`: build membutuhkan kontainer lokal `postgres-test` yang menyala dengan skema terisi (jalankan `bash scripts/ci.sh` pada tag lebih dulu); gejala bila mati: langkah [a] berhenti dengan `invalid container name or ID: value is empty` tanpa menyentuh server. Ditemukan saat deploy produksi v1.5.1 (2026-12-05).
- Patch DB di hosting pengguna tunggal: `psql` dijalankan di server terhadap `localhost`, nilai koneksi dibaca dari `.env` aplikasi di server sehingga kata sandi tidak pernah keluar dari server.

## [1.5.1] — Patch database v1.5.0 untuk hosting pengguna tunggal — 2026-12-05

### Fixed
- **Patch `database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql` kini berjalan di hosting pengguna tunggal** (produksi dipasang `scripts/deploy-ssh.sh`: tanpa role `awshortlink_*`, policy `TO PUBLIC`). Versi di tag `v1.5.0` memakai `SET ROLE awshortlink_owner` dan `TO awshortlink_app` tanpa syarat, sehingga di produksi berhenti dengan `role "awshortlink_owner" does not exist` dan tidak menerapkan apa pun (gagal aman, tetapi menghalangi upgrade). Kini mendeteksi topologi seperti patch v1.4.0: `SET LOCAL ROLE awshortlink_owner` hanya bila pengguna yang menjalankan boleh, grant dan policy ke `awshortlink_app` bila role itu ada, selain itu `TO PUBLIC`. Definisi policy identik dengan instalasi baru.
- Diuji di kedua topologi pada database skema v1.4.1: role khusus (dijalankan sebagai `awshortlink_migrator`; fungsi dimiliki `awshortlink_owner`, policy `TO awshortlink_app`) dan pengguna tunggal (kontainer PostgreSQL terpisah tanpa role `awshortlink_*`, diimpor seperti `scripts/deploy-ssh.sh`, dijalankan sebagai pengguna non-superuser; policy `TO PUBLIC`, predikat menjawab benar di bawah `FORCE RLS`). Dijalankan ulang tanpa perubahan.
- Suite 19 menambah penjaga regresi: patch tidak boleh memuat `SET ROLE`/`GRANT`/`CREATE POLICY ... awshortlink_*` tanpa syarat.

### Upgrade
- **Pakai v1.5.1, bukan v1.5.0**, untuk upgrade produksi dari v1.4.1. Urutan tetap: patch DB (berkas di tag `v1.5.1`) → Gate 15 → `PATCHES_APPLIED=1 bash scripts/upgrade-ssh.sh v1.5.1 GO`. Di hosting pengguna tunggal jalankan patch sebagai pengguna koneksi tunggal itu.

## [1.5.0] — Akses penuh tautan untuk admin, pengecualian SoD admin, kedaluwarsa di formulir edit, upgrade aman — 2026-12-05

### Security
- **Admin melihat dan mengubah semua tautan (`DEC-025`, ADR-0010).** `org_admin` (Admin Utama), `approver` (Penyetuju Tautan) dan akun pemilik kini melihat dan dapat mengubah semua tautan (daftar, ubah, visibilitas, QR, analitik, ekspor), tetap dibatasi RBAC per aksi. Peran `unit_admin` ke bawah tetap hanya melihat tautan yang mereka buat sendiri (ADR-0009).
- **Pengecualian SoD untuk admin (`DEC-026`, ADR-0010).** Akun pemilik dan `org_admin` boleh menyetujui tujuan risiko sedang atau tinggi yang mereka ajukan sendiri. `approver` dan peran lain tetap di bawah SoD. Risiko ini diterima oleh pemilik dan dicatat sebagai `THR-024` pada threat model, dengan kontrol kompensasi (MFA, rantai hash audit, `link_approvals` dengan `approved_by = proposed_by`, kedaluwarsa wajib untuk risiko tinggi, suspend darurat).
- Penegakan di tiga lapis: ABAC `POL-LINK-SOD` dengan atribut `actor.sod_exempt`; pemeriksaan SoD di `LinkLifecycleService::approveAndPublish`; trigger basis data `trg_link_destinations_sod` yang menggantikan `CHECK approved_by <> proposed_by`. Predikat `RLS-030` kini memakai `shortlink.ctx_actor_has_full_link_scope()`.
- Peran `approver` mendapat `links.update_draft` dan `destinations.propose`; tidak mendapat `links.archive` atau `links.create_draft`.
- Pemeriksaan postur (`GET /buka/api/v1/ops/health`, `php artisan rls:verify`) menambah `sod_trigger_present` dan `link_scope_policies` (harus 6, kebijakan yang memakai predikat baru). `healthy` mensyaratkan keduanya.
- Uji: `tests/19_admin_full_scope_sod_smoke.php` (`TST-ACL-ADM-001`, 71 asersi). Suite 03, 10, 11 dan 13 disesuaikan dengan aturan baru.

### Upgrade
- **Wajib: terapkan patch basis data SEBELUM deploy kode v1.5.0.** Jalankan sebagai pemilik/migrator lewat koneksi langsung (bukan pooled), dalam satu transaksi:
  `psql -v ON_ERROR_STOP=1 -1 -v author_id=<uuid> -v approver_id=<uuid> -h HOST -U USER -d DB -f database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql`
- `author_id` dan `approver_id` harus **dua admin berbeda yang aktif** (akun pemilik atau `org_admin`); keduanya menulis dan menyetujui versi baru `POL-LINK-SOD` (kontrol dua orang). ID yang kosong, sama, atau bukan admin membatalkan patch tanpa perubahan. Menjalankan ulang tidak mengubah apa pun. Tidak ada data tautan yang diubah.
- Kode yang di-deploy tanpa patch: postur `healthy: false` (503); admin selain akun pemilik hanya melihat tautannya sendiri di lapisan basis data; persetujuan mandiri admin tetap ditolak (fail closed).
- Prosedur lengkap dan rollback: [docs/deployment-no-ssh.md](docs/deployment-no-ssh.md), bagian "Upgrade v1.4.x to v1.5.0"; desain: ADR-0010.

### Changed (perilaku — perlu diketahui operator)
- `approver` dan `org_admin` kini melihat semua tautan, tidak hanya antrean persetujuan. `approver` dapat mengubah dan menyembunyikan tautan, tetapi tidak dapat mengarsipkan atau membuat draf.
- Akun pemilik dan `org_admin` kini dapat menyetujui usulan tujuan risiko sedang atau tinggi milik mereka sendiri. Persetujuan itu tetap tercatat di `link_approvals` dengan `approved_by = proposed_by`.

### Added
- **Tanggal kedaluwarsa di formulir Edit tautan** (`/buka/admin/links/edit`, UI-003; keputusan pemilik `DEC-027`). Isian `expires_on` (tanggal WIB, berlaku sampai 23:59:59) terisi tanggal yang sekarang. Aturan:
  - Field tidak dikirim, atau tanggal sama dengan yang sekarang: kedaluwarsa tidak berubah.
  - Tanggal tidak valid atau lampau: ditolak (`err_expiry`), tidak ada yang disimpan.
  - Draf/menunggu dan tautan aktif berisiko rendah/sedang: boleh tanggal mendatang mana pun atau dikosongkan.
  - Tautan **aktif atau ditangguhkan dengan tujuan berisiko tinggi**: tanggal hanya boleh **dimajukan**. Memperpanjang hanya oleh pemegang `links.approve` yang bukan pengaju tujuan saat ini (`err_expiry_extend` untuk yang lain). Mengosongkan kedaluwarsa ditolak untuk semua (`err_expiry_clear`).
  - Setiap penolakan tidak mengubah apa pun (judul, visibilitas, slug, tujuan). Perubahan kedaluwarsa tercatat di event audit `links.updated`.
  - Uji: `tests/18_edit_form_expiry_smoke.php` (`TST-EXP-002`).
- Tidak ada batas maksimum lama kedaluwarsa (keputusan pemilik `DEC-028`); butir *Known limitations* terkait di 1.4.1 ditutup dengan keputusan ini.

- `scripts/upgrade-ssh.sh <tag> GO`: upgrade produksi yang aman (tidak pernah import SQL, tidak menulis `.env`, tidak mengubah `APP_KEY`). Memeriksa checkout tepat di tag dan bersih, membangun zip dan mencetak SHA256 untuk catatan Gate 15, menolak jalan (exit 3) bila ada patch di `database/sql/patches/` antara versi terpasang dan tag yang belum dinyatakan diterapkan (`PATCHES_APPLIED=1`), mem-backup `buka/` termasuk `.env`, memverifikasi checksum di server, lalu mengecek `/buka/` 200, `.env` 403, versi di beranda, dan slug yang tertaut di beranda (permintaan HEAD, tanpa menambah klik). Mode `DRY_RUN=1` untuk latihan tanpa koneksi ke server.

### Changed
- `scripts/deploy-ssh.sh` dinyatakan khusus instalasi pertama. `RESET_SCHEMA=1` (menghapus seluruh skema produksi) kini wajib mengetik frasa `HAPUS-SEMUA-DATA-PRODUKSI` secara interaktif. Cek smoke memakai slug yang tertaut di beranda (atau `SMOKE_SLUGS`), bukan slug seed `cegah-dbd`/`skm` yang tidak aktif di produksi.
- `scripts/configure-env.sh` mem-backup `.env` yang ada ke `.env.bak-<waktu>` (mode 600) dan memakai ulang `APP_KEY` yang sudah ada, sesuai runbook ("APP_KEY ... preserved across updates"). Sebelumnya setiap jalan membuat kunci baru dan menimpa `.env`.

### Fixed
- Ekspor CSV analitik per tautan (`/buka/admin/links/{id}/analytics?export=csv`) tidak lagi memicu `Deprecated: fputcsv(): the $escape parameter must be provided` di PHP 8.4+. Kedua panggilan `fputcsv` di `Kernel.php` kini memberi `','`, `'"'`, `''` secara eksplisit, sama seperti `BulkCsvProcessor` (RFC 4180: tanda kutip digandakan, garis miring terbalik bukan karakter escape). Satu-satunya perbedaan keluaran: kolom yang berisi `\"` kini dikutip sesuai RFC 4180. Suite 09 menambah asersi tanpa-deprecation dan kutip-ganda.

### Known limitations
- PDF/HTML Buku Panduan dan SOP belum dibuat ulang untuk v1.5.0 (SOP dokumen bertanda tangan; penerbitan ulang keputusan pemilik dokumen). Versi Markdown di `docs/` sudah memuat aturan baru sejauh dirujuk ADR-0010.
- Alur versi kebijakan ABAC (draf → simulasi → terbit) masih hanya tersedia sebagai fungsi layanan, belum lewat UI/API admin; perubahan `POL-LINK-SOD` v1.5.0 diterapkan lewat patch dengan dua admin bernama.

## [1.4.1] — Persetujuan tautan risiko tinggi dengan tanggal kedaluwarsa — 2026-12-05

### Upgrade
- Tanpa migrasi atau patch basis data. Database yang masih lebih lama dari v1.4.0 tetap wajib menerapkan `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql` lebih dulu (lihat bagian [1.4.0]). Deploy produksi tetap mensyaratkan Gate 15 yang ditandatangani untuk rilis ini.

### Changed
- Image uji PostgreSQL 18.4 → 18.6 (`compose.test.yml`, pesan `scripts/ci.sh`, versi mesin pada SBOM, `CONTRIBUTING.md`); major sama, tanpa perubahan paket Composer.

### Fixed
- Tautan berisiko tinggi kini bisa disetujui dari UI admin. Sebelumnya formulir buat tautan dan Antrean Persetujuan tidak punya isian tanggal kedaluwarsa, sehingga `approveAndPublish` selalu menolak dengan `err_expiry_required` (lihat butir pertama *Known limitations* 1.4.0). Perubahan ini memenuhi `UI-003` dan REQ-007 yang sudah ada; tanpa migrasi basis data (kolom dan CHECK `links.expires_at` sudah ada).
  - Formulir buat tautan (`/buka/admin/links/create`): isian opsional `expires_on` (`<input type="date">`, label "Tanggal Kedaluwarsa"). Tanggal diartikan sebagai akhir hari 23:59:59 WIB (Asia/Jakarta) dan harus hari ini atau tanggal mendatang. Tanggal tidak valid atau lampau ditolak dengan `err_expiry` dan tidak ada yang disimpan. Nilai disimpan di `links.expires_at` dan ikut tercatat pada `after_state` audit pembuatan. Kosong berarti tanpa kedaluwarsa (perilaku lama). Teks bantuan menyebut bahwa isian ini wajib untuk tujuan risiko tinggi; jika dikosongkan, peninjau independen wajib mengisinya saat menyetujui.
  - Antrean Persetujuan (`/buka/admin/approvals`, tab pending): untuk item risiko tinggi tanpa kedaluwarsa, formulir setujui yang tampil bagi peninjau independen memuat isian wajib `expires_on` berlabel "Risiko tinggi: wajib ada tanggal kedaluwarsa". Item yang sudah punya kedaluwarsa menampilkannya sebagai teks. Pengusul dan pengguna non-peninjau tetap tidak mendapat formulir setujui.
  - `POST /buka/admin/approvals/approve` menerima `expires_on` opsional dan meneruskannya ke `LinkLifecycleService::approveAndPublish(..., expiresAt: ...)`. Layanan menulis `links.expires_at` dalam transaksi yang sama dengan persetujuan, setelah pemeriksaan RBAC, ABAC `POL-LINK-SOD`, dan SoD aplikasi, dan hanya jika tautan belum punya kedaluwarsa. Tanggal tidak valid atau lampau, dan tautan yang sudah punya kedaluwarsa, ditolak dengan `err_expiry_invalid` tanpa perubahan. `before_state` dan `after_state` audit `links.approved_and_published` memuat `expires_at`, dan alasan pada `link_approvals` mencatat bahwa peninjau menetapkan kedaluwarsa. Tanpa `expires_on`, tautan risiko tinggi tanpa kedaluwarsa tetap ditolak dengan `err_expiry_required`. SoD tidak berubah: pengusul tidak bisa menyetujui tautan risiko sedang atau tinggi miliknya sendiri, sekalipun menyertakan tanggal.
  - REST API `POST /buka/api/v1/links/{id}/approve` (API-011) tidak berubah dan tidak mendapat kolom baru. Lewat API, kedaluwarsa tetap ditetapkan sebelumnya melalui pembaruan metadata tautan yang sudah ada. `docs/api/openapi.yaml` tidak diubah.
  - Uji: `tests/17_link_expiry_create_approve_smoke.php` (`TST-EXP-001`), didaftarkan di `scripts/smoke.sh`.
  - Keputusan: `DEC-024` (reviewer boleh menetapkan kedaluwarsa tautan risiko tinggi saat persetujuan, hanya jika belum ada, di dalam transaksi persetujuan yang diaudit dan lewat pemeriksaan SoD).

### Known limitations
- Formulir edit tautan (`/buka/admin/links/edit`) belum punya isian tanggal kedaluwarsa.
- Belum ada batas maksimum durasi kedaluwarsa. Batas seperti itu adalah keputusan kebijakan pemilik.
- PDF/HTML Buku Panduan dan SOP belum dibuat ulang untuk perubahan ini (dokumen bertanda tangan; penerbitan ulang adalah keputusan pemilik).

## [1.4.0] — Pengerasan otorisasi tautan — 2026-11-06

### Security
- **Jalur cadangan "Setujui" dihapus** (`POST /buka/admin/approvals/approve`). Saat `approveAndPublish` menolak (SoD, wajib kedaluwarsa untuk risiko tinggi, izin), handler sebelumnya langsung menulis `status='active'` dan `approved_by=aktor`, sehingga approver bisa menerbitkan tautan berisiko sedang/tinggi yang ia ajukan sendiri tanpa `link_approvals` dan rantai audit. Kini semua persetujuan lewat layanan domain; penolakan tidak mengubah apa pun dan ditampilkan sebagai banner (`err_sod`, `err_expiry_required`, `err_forbidden`, `err_mfa_required`). Tombol "Setujui & Terbitkan" hanya tampil bagi peninjau yang bukan pengaju item berisiko sedang/tinggi.

- **Triase laporan penyalahgunaan dibatasi** (`/buka/admin/reports`). Sebelumnya setiap staf melihat semua laporan beserta judul/tujuan tautan dan kontak pelapor, dan `POST /buka/admin/reports/triage` tidak memeriksa `abuse_reports.triage`. Kini akun owner dan pemegang `abuse_reports.triage` (`approver`, `org_admin`, `auditor`) melihat dan menriase semua laporan; staf lain hanya melihat laporan atas tautan buatannya sendiri, hanya-baca, **tanpa kontak pelapor** (tidak diambil dari database dan tidak bisa dicari). Laporan tanpa tautan terkait hanya terlihat oleh kelompok peninjau. Hitungan dan banner laporan di dasbor memakai cakupan yang sama.

- **Handler mutasi tautan di panel admin kini memeriksa izin peran.** `POST /buka/admin/links/create|edit|toggle-visibility|delete|restore` sebelumnya hanya memeriksa sesi login (dan, sejak v1.3.0, pembuat/owner). Kini wajib `links.create_draft`, `links.update_draft` (+ `destinations.propose` bila tujuan berubah), `links.archive`, `links.reinstate` lewat `AuthorizationPipeline` (RBAC + ABAC). Penolakan tidak mengubah data; create yang ditolak kembali ke Daftar Tautan dengan banner.

- **Form Edit tidak bisa lagi menerbitkan sendiri.** Sebelumnya `POST /buka/admin/links/edit` menerima `status=active` (bahkan menjadi default bila status kosong) dan menjadikan tujuan baru `current` dengan `approved_by` = pengedit. Kini: status hanya bisa tetap, `suspended` (butuh `links.suspend`, dari aktif) atau `archived` (butuh `links.archive`); aktivasi hanya lewat Antrean Persetujuan/reinstate oleh peninjau. Tujuan baru berisiko rendah pada tautan aktif berlaku langsung (sesuai constraint DB untuk risiko rendah); risiko sedang/tinggi atau tautan non-aktif menjadi usulan `pending_review` yang menunggu peninjau independen, tautan tetap memakai tujuan lama.
- **Arsip bersifat permanen** (`POL-ARCHIVED-RO`, ADR-0002): baris arsip di Daftar Tautan hanya menampilkan lencana "Diarsipkan permanen" tanpa tombol Edit/Sembunyikan/Hapus/Pulihkan; "Pulihkan" hanya untuk tautan ditangguhkan dan pemegang `links.reinstate`. Status `submitted` kini berlabel "Menunggu Persetujuan" (sebelumnya "Aktif").
- **Kepemilikan tautan kini juga ditegakkan oleh PostgreSQL (RLS tingkat pembuat, `RLS-030`, [ADR-0009](docs/adr/0009-link-creator-ownership-scope.md) batasan 1 teratasi).** Sebelumnya aturan "hanya pembuat atau akun owner" (`ACL-OWN-001..006`) hanya berlaku di kode aplikasi dan predikat query, sehingga handler baru yang lupa predikat tidak dihentikan oleh database. Kini ada enam policy `RESTRICTIVE` `rls_030_*_creator_scope` pada `links`, `link_destinations`, `link_approvals`, `link_daily_stats`, `link_qr_assets` dan `abuse_reports` (tidak pada `link_audit_events` dan `link_access_logs`), dikendalikan GUC transaksi-lokal `app.link_scope` (`own` | `all`):
  - `RlsContext` memberi `own` kepada setiap aktor pengguna nyata dan `all` hanya kepada aktor sistem; nilai tidak diset (resolver publik, migrator, scheduler) berarti tidak dibatasi. Konteks bersarang memulihkan `app.link_scope` luar.
  - Akun owner lolos lewat fungsi `SECURITY DEFINER` `shortlink.ctx_actor_is_owner_account()` (semantik sama dengan `LinkOwnership::isOwnerAccount()`; owner yang dicabut, kedaluwarsa atau tersuspensi bukan owner). Laporan penyalahgunaan tanpa `link_id` hanya terlihat oleh owner dan konteks `all`.
  - Pengecualian peninjau (`ACL-OWN-006`) memakai `RlsContext::withAllLinks()` yang eksplisit dan dapat di-grep, wajib disertai komentar alasan: antrean persetujuan dan `approveAndPublish`, baca untuk suspend/reinstate, triase dan hitungan laporan, serta izin di `AuthorizationPipeline::LINK_REVIEW_PERMISSIONS`.
  - Pemeriksaan postur (`php artisan rls:verify`, `GET /buka/api/v1/ops/health`) kini memuat `link_scope_policies` dan `link_scope_enforced`; `healthy` mensyaratkan keduanya.
  - **Catatan upgrade (wajib, urutan penting): terapkan patch `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql` ke database yang sudah ada SEBELUM men-deploy kode v1.4.0**, sebagai owner/migrator: `psql -v ON_ERROR_STOP=1 -h HOST -U USER -d DB -f database/sql/patches/20261106_link_creator_rls_v1.4.0.sql` (idempotent, tidak mengubah data; instalasi baru sudah memuatnya lewat `database/sql/rls/0010_*.sql` dan `0020_*.sql`). Kode tanpa patch tetap berjalan dan tetap menegakkan aturan di lapisan aplikasi, tetapi pemeriksaan postur melaporkan `healthy: false` (`503`) sampai patch diterapkan. Rollback lapisan database: `DROP POLICY rls_030_*_creator_scope` pada enam tabel di atas.
  - Tes: `tests/15_rls_link_creator_scope_smoke.php` (`TST-RLS-OWN-001`, SQL mentah sebagai role runtime) didaftarkan di `scripts/smoke.sh`. Dokumentasi: ADR-0009 (Amendment), `postgresql-rls-design.md` (bagian `RLS-030`), `deployment-no-ssh.md`, `operations-runbook.md`, `access-control.md`, `identity-rbac-abac.md`, `threat-model-privacy.md` (`THR-022`, `THR-022a`), `traceability.md`, `data-model.md`, `testing-quality.md`, `decision-log.md` (`DEC-023`).
- **Dokumen internal tidak lagi publik lewat `/buka/docs/*`** (`THR-023`, temuan peninjauan keamanan 9). Rute itu sebelumnya menyajikan **tanpa login** setiap berkas berekstensi `pdf`, `html`, `png`, `jpg`, `jpeg`, `svg` atau `md` di bawah `docs/` dan `storage/docs/`, sehingga model ancaman, desain RLS, runbook operasi, audit hosting, `adr/*`, `api/*` dan tangkapan layar dapat diunduh siapa saja (pengintaian). Kini hanya daftar putih nama berkas persis di tingkat atas direktori docs yang publik (`Kernel::PUBLIC_DOC_PATTERNS`): `sop-pengelolaan-tautan[-vX.Y.Z].(pdf|html)`, `panduan-sistem-lengkap[-vX.Y.Z].(pdf|html)`, `video-operasional.html`, serta alias `sop-pengelolaan-tautan-resmi.pdf` dan `sop-terbaru.pdf`. Semua jalur lain (Markdown, subdirektori, gambar, nama menyerupai seperti `sop-pengelolaan-tautan.md`) wajib sesi admin terverifikasi MFA (`resolveAdminActor`; header `X-Actor-Id` diabaikan di produksi). Permintaan anonim ke jalur non-publik mendapat `404` yang identik dengan berkas yang tidak ada (bukan oracle keberadaan berkas); respons admin menambah `X-Robots-Tag: noindex` dan tetap `no-store` + `nosniff`. Konfinasi path traversal tidak berubah.
  - **Catatan operator:** tautan ke dokumen internal (mis. `/buka/docs/threat-model-privacy.md`, `/buka/docs/adr/...`, tangkapan layar) kini memerlukan login admin dan memberi `404` bagi pengunjung biasa; hanya Buku Panduan, SOP (termasuk versi bertanda `-vX.Y.Z`) dan halaman video operasional yang tetap publik. Bagikan dokumen internal lewat jalur lain bila perlu. Tidak ada migrasi atau langkah upgrade basis data.
  - Tes: `tests/16_docs_route_access_smoke.php` (`TST-DOCS-001`) didaftarkan di `scripts/smoke.sh`; suite 08 kini mengambil dokumen sah sebagai admin. Dokumentasi: `threat-model-privacy.md` (`THR-023`), `traceability.md`, `testing-quality.md`.
  - Batasan yang diketahui: halaman `video-operasional.html` merujuk berkas `.mp4` yang tidak disajikan rute ini (ekstensi `mp4` tidak ada di daftar); tidak diubah di sini.

### Fixed
- `AuthorizationPipeline::evaluate` gagal (`AUTHZ_ERROR`) untuk pengguna dengan dua peran `unit_descendants` pada unit akar yang sama (mis. `unit_admin` + `approver`): placeholder ganda untuk satu nilai. Akar unit kini di-deduplikasi.
- Layar Laporan Masuk kosong dan triase tidak menemukan laporan saat berjalan dengan role runtime `awshortlink_app`, karena query berjalan tanpa konteks RLS. Kini dalam satu transaksi berkonteks, dan event audit triase ditulis dalam transaksi yang sama (gagal audit = batal).
- Tombol **Tangguhkan Darurat** di Antrean Persetujuan selalu gagal (`err_suspend`): `$appPdo` dikirim ke parameter `bool $isEmergency` sehingga terjadi `TypeError`. Kini memakai argumen bernama dan teruji.
### Process
- Status basi diperbaiki: `README.md` dan `docs/README.md` kini menyebut rilis bertag terakhir `v1.3.0` dan status ADR yang sebenarnya; kalimat `AGENTS.md` yang masih melarang implementasi sebelum Gate 9 diganti (Gate 9 disetujui 2026-11-01).
### Known limitations
- Tautan berisiko tinggi belum bisa disetujui dari UI admin: Antrean Persetujuan tidak punya isian tanggal kedaluwarsa, sehingga `approveAndPublish` menolak dengan `err_expiry_required`.
- `approveAndPublish` belum memeriksa status tautan sebelum menerbitkan (guard status di lapisan layanan).
- Query tab "pending" di Antrean Persetujuan dapat menampilkan baris ganda untuk satu tautan.
- `video-operasional.html` memuat berkas `.mp4` yang tidak dilayani rute `/buka/docs/*` (ekstensi tidak diizinkan).
- Topologi pengguna tunggal (`scripts/deploy-ssh.sh`) menulis ulang policy owner menjadi `TO PUBLIC`; koneksi tanpa aktor di konteks tetap melihat semua tautan di lapisan database.
- PDF/HTML Buku Panduan dan SOP belum dibuat ulang untuk v1.4.0 (SOP adalah dokumen bertanda tangan; penerbitan ulang oleh pemilik dokumen).

### Upgrade
- **Terapkan `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql` ke database yang ada SEBELUM men-deploy kode v1.4.0** (lihat bagian Security dan `docs/deployment-no-ssh.md`). Deploy produksi tetap mensyaratkan Gate 15 yang ditandatangani.

## [1.3.0] — Kepemilikan Tautan per Pembuat (ADR-0009) — 2026-11-06

### Security
- **Tautan kini hanya bisa dilihat dan diubah oleh pembuatnya atau akun owner** (`ACL-OWN-001..006`, [ADR-0009](docs/adr/0009-link-creator-ownership-scope.md), `DEC-023`). Sebelumnya setiap akun admin yang login dapat melihat, mengubah, mengarsipkan, memulihkan, menyembunyikan, mengunduh QR, membaca analitik, dan mengekspor **semua** tautan, karena handler admin berjalan dengan konteks RLS `systemGlobal` tanpa filter `creator_id`. Akun owner = `users.is_protected_owner = true` **atau** penugasan peran `platform_owner` yang aktif (tidak dicabut, dalam masa berlaku) pada pengguna berstatus `active`.
  - Daftar Tautan (`/buka/admin/links`), analitik agregat (`/buka/admin/analytics`), grafik & peringkat tautan di dasbor, `GET /buka/api/v1/analytics/daily` dan ekspor CSV katalog difilter di query ke tautan milik sendiri.
  - Ubah, arsip, pulihkan, ubah visibilitas, QR (layar admin & `GET /buka/api/v1/links/{id}/qr.*`), analitik per-tautan (+ ekspor CSV), `PATCH /buka/api/v1/links/{id}`, usulan tujuan, pengajuan, arsip dan rollback lewat layanan domain: tautan milik akun lain diperlakukan sebagai **tidak ditemukan** (404 / banner galat), tanpa perubahan data dan tanpa event audit mutasi.
  - Antrean Persetujuan (`/buka/admin/approvals`): pemegang `links.approve` (`approver`, `org_admin`) dan akun owner tetap melihat seluruh antrean dan dapat menyetujui/menangguhkan/memulihkan di sana (SoD tetap berlaku), tetapi tidak dapat membuka tautan orang lain di daftar, ubah, QR, atau analitik. Pengguna lain hanya melihat item miliknya.
  - **Celah tertutup:** fallback tulis-langsung pada `POST /buka/admin/approvals/approve` (dipakai saat `approveAndPublish` menolak) sebelumnya memungkinkan akun mana pun yang login menerbitkan draf siapa pun. Kini hanya untuk akun owner dan pemegang `links.approve`.

### Added
- `App\Domain\Links\LinkOwnership` — satu sumber aturan kepemilikan (cek owner, predikat SQL ber-binding, penolakan `LINK_NOT_FOUND`).
- `tests/10_link_ownership_scope_smoke.php` (`TST-OWN-001`, 82 asersi) dijalankan oleh `scripts/smoke.sh`: pembuat vs akun lain, owner lewat flag maupun peran, peran owner yang dicabut/kedaluwarsa dan owner tersuspensi bukan owner, antrean reviewer, dan regresi fallback approve.

### Changed (perilaku — perlu diketahui operator)
- Staf non-owner tidak lagi melihat tautan buatan akun lain, termasuk tautan awal yang di-seed atas nama Pemilik Platform. Bila sebuah tautan harus dikelola bersama, kelola lewat akun owner (penugasan `platform_owner` tetap melalui dual-control ADR-0006); belum ada fitur alih kepemilikan.
- Tidak ada migrasi skema: `links.creator_id` sudah ada dan terisi sejak tautan dibuat.

### Known limitations
- Aturan ditegakkan di lapisan aplikasi dan predikat query. Policy RLS `RLS-014` pada `shortlink.links` tetap berbasis unit; policy RLS tingkat pembuat belum diterapkan (lihat ADR-0009 §Known limitations). **Diatasi di v1.4.0 oleh `RLS-030`, lihat bagian [1.4.0].**
- PDF/HTML Buku Panduan dan SOP belum dibuat ulang; versi Markdown sudah memuat aturan baru.

### Documentation
- ADR-0009, `DEC-023`, `access-control.md`, `identity-rbac-abac.md`, `postgresql-rls-design.md`, `threat-model-privacy.md` (`THR-022`), `traceability.md` (`REQ-026`), `testing-quality.md` (`TST-OWN-001`), `ui-ux.md`, serta Markdown `sop-pengelolaan-tautan.md` dan `panduan-sistem-lengkap.md`.

## [1.2.0] — Client Telemetry (opt-in), Edge Geo & Ops Hardening — 2026-11-04

### Security
- **`GET /buka/api/v1/ops/health` kini wajib autentikasi dan permission `ops.health.view`** (sesuai kontrak OpenAPI API-058). Sebelumnya terbuka untuk publik dan membocorkan versi PostgreSQL serta nama role database. Tanpa sesi → `401`; tanpa permission → `401/403`. Pemantauan ketersediaan publik tetap dapat memakai `GET /buka/`.

### Fixed
- **Dashboard admin (`/buka/admin`) fatal `ValueError: Unknown format specifier ";"`** begitu ada ≥4 tautan aktif. `%` pada `border-radius:50%` di dalam format `sprintf()` badge peringkat ≥4 tidak di-escape (`%%`); cabang itu tidak pernah jalan saat tautan ≤3. Ditambah `scripts/lint-format-strings.php` (dijalankan di `scripts/ci.sh`) yang menggagalkan build bila ada format string `printf` dengan `%` tidak valid, dan regresi di `tests/06` dengan ≥5 tautan aktif.
- **Health `503` palsu pada shared hosting (satu role database).** Pengecekan postur sebelumnya memeriksa nama role yang di-hardcode (`awshortlink_app`/`awshortlink_resolver`) sehingga selalu `healthy:false` bila runtime memakai role lain. Kini yang dinilai adalah role runtime sebenarnya (`current_user`) dan profil resolver terkonfigurasi: `healthy` = role tidak superuser/CREATEROLE/CREATEDB/BYPASSRLS, semua tabel `ENABLE`+`FORCE` RLS, dan policy lengkap.
- **Lokasi dan peta selalu "Unknown"/kosong di produksi.** Di belakang nginx `real_ip` (Cloudflare → nginx → Apache → PHP) `REMOTE_ADDR` sudah IP pengunjung, sehingga header geo Cloudflare tidak pernah dipercaya sejak v1.1.1. Ditambah `TRUST_EDGE_GEO_HEADERS` (aktifkan hanya bila origin hanya menerima trafik dari CDN). Nilai geo kini divalidasi (kode negara ISO, `XX`/`T1` ditolak, rentang koordinat, karakter kontrol dibuang). Tautan peta kini punya fallback pencarian kota/negara (tanpa mengarang koordinat) dan tidak lagi memakai kota bawaan untuk data kosong.

### Added
- **Kolom "Resolusi Layar" dan lokasi perangkat pada analitik detail (`UI-010-DETAIL`, opt-in).** Tautan yang dibuka manusia lewat browser menampilkan halaman perantara singkat yang membaca ukuran layar (`ANALYTICS_CLIENT_SCREEN_ENABLED`) dan, hanya bila pengunjung mengizinkan, lokasi perangkat (`ANALYTICS_CLIENT_LOCATION_ENABLED`). Koordinat **dibulatkan 2 desimal (~1 km)** dan **diprioritaskan di atas lokasi dari IP/Cloudflare** (`location_source`: `device` > `edge` > `none`). Bot, crawler pratinjau, prefetch, dan klien `curl` tetap mendapat 302 instan; tanpa JavaScript pengunjung langsung dialihkan. Beacon `POST /buka/api/v1/telemetry/beacon` dilindungi token HMAC per-baris log (15 menit), set-once, dan hanya lewat fungsi `shortlink.set_access_log_client_data()`. Kolom juga ada di ekspor CSV dan pencarian log.
- `scripts/smoke.sh` menjalankan `tests/09_client_telemetry_smoke.php` (72 asersi).

### Upgrade steps (v1.1.1 → v1.2.0, urutan wajib)
1. **Terapkan patch DB lebih dulu:** `database/sql/patches/20261104_client_telemetry_v1.2.0.sql` (idempotent; menambah kolom `screen_resolution`, `location_source` dan fungsi beacon). Kode baru menyisipkan kolom `location_source`; tanpa patch pencatatan log akses gagal (tercatat di error log).
2. Deploy kode, lalu atur `.env` sesuai kebutuhan (`TRUST_EDGE_GEO_HEADERS`, `ANALYTICS_CLIENT_*`). Untuk kota/koordinat dari jaringan aktifkan Managed Transform "Add visitor location headers" di Cloudflare.
3. Tinjau `docs/threat-model-privacy.md` (bagian *Client-side visit telemetry*) dan DPIA sebelum mengaktifkan lokasi perangkat.

### Documentation
- **Buku Panduan PDF dan Video Panduan diperbarui ke v1.1.1:** nomor versi, tabel riwayat rilis, nama menu sidebar baru, dan catatan bahwa telemetri per-pengunjung kini opt-in. Seluruh 21 tangkapan layar (`docs/screenshots/`) diambil ulang dari instans lokal dengan data uji sintetis (tidak lagi memuat e-mail/data produksi) sehingga sidebar menampilkan label baru. Ditambahkan `docs/panduan-sistem-lengkap-v1.1.1.pdf` dan `docs/video-panduan-operasional-v1.1.1.mp4`; berkas `-v1.1.0` dipertahankan sebagai arsip edisi sebelumnya.

### Changed (release tooling & docs)
- `scripts/ci.sh`, `rehearse-backup-restore.sh` dan `scripts/generate-shared-hosting-sql.sh` kini mencari container PostgreSQL uji lewat `docker compose ps -q postgres-test` (sebelumnya nama container di-hardcode dan gagal setelah direktori proyek berganti nama). Versi SBOM kini dibaca dari `VERSION` (sebelumnya `1.0.0-rc.1`). Fallback `PanelRegistry::APP_VERSION` disamakan ke 1.2.0.
- `AGENTS.md`: pernyataan "hanya spesifikasi dan backlog" diganti status terkini; aturan Gate 9/Gate 15 tidak diubah.
- Buku Panduan PDF diperbarui ke v1.2.0 (`docs/panduan-sistem-lengkap-v1.2.0.pdf`; tangkapan layar masih dari v1.1.1). Video panduan belum diperbarui dan masih edisi v1.1.1.

### Changed
- **Menu sidebar panel admin dipersingkat** agar tidak terpotong (ellipsis): label grup (`TAUTAN`, `ANALITIK`, `TATA KELOLA`, `IAM & KEAMANAN`, `SISTEM`) dan item (`Dasbor`, `Daftar Tautan`, `Buat Tautan`, `Persetujuan`, `Laporan Masuk`, `Analitik Klik`, `Log Audit`, `Pengguna`, `Unit Organisasi`, `Peran & Izin`, `Kebijakan Akses`, `Inspektur Akses`, `Pengaturan`). Judul layar lengkap tetap dipakai pada heading halaman dan tooltip (`title`) tautan sidebar. Panduan pengguna disinkronkan.
- Respons health menambah `role_separation` (boolean) dan `warnings` (`RUNTIME_ROLE_OWNS_TABLES`, `RESOLVER_SHARES_RUNTIME_ROLE`). Celah hardening mode satu role dilaporkan sebagai peringatan, bukan lagi menggagalkan health; CI/staging tetap mewajibkan `role_separation = true` (`tests/01`).

## [1.1.1] — Security Hardening Patch Release — 2026-11-03

### Security
- **Path traversal / arbitrary file read (high):** `/buka/assets/*` and `/buka/docs/*` joined the request path onto a filesystem path without confinement, so a request containing `..` segments could return application files (e.g. `artisan`, `composer.json`, `config/*`, `.env`) when the web server forwarded the raw path. Both routes now go through a confined resolver: extension allowlist, rejection of dot segments / backslashes / NUL / percent-encoding, and `realpath` containment inside the allowed roots. The SOP/document download route keeps working for real documents.
- **Spoofable client IP (high):** `CF-Connecting-IP`, `X-Forwarded-For` and `X-Real-IP` were trusted from any client, letting an attacker rotate forged IPs to bypass the per-IP login lockout and to falsify analytics. Forwarding headers (and Cloudflare geo headers) are now honoured only when the immediate peer is in the new `TRUSTED_PROXIES` list.
- **CAPTCHA answer exposed (medium):** the signed token carried the answer in plain base64. It now carries only a keyed digest; the HMAC key is derived from `APP_KEY` and the hard-coded fallback secret was removed (fails closed without a strong `APP_KEY`).
- **Privacy flag ignored (medium):** `ANALYTICS_RAW_EVENTS_ENABLED` / `raw_click_events_enabled` was never read, so per-visitor telemetry (full IP, city, coordinates, raw Referer) was always stored without retention. Telemetry is now opt-in; when enabled the IP is truncated (IPv4 /24, IPv6 /48 unless `ANALYTICS_STORE_FULL_IP=true`), only the Referer origin is kept, no location is fabricated, rows are purged by `schedule:run` after `ANALYTICS_ACCESS_LOG_RETENTION_DAYS` (default 90), and the RLS `SELECT` policy on `link_access_logs` is now unit-scoped with a global-only `DELETE` policy.
- **Hard-coded e-mail authorisation (medium):** protected-owner checks compared against a personal e-mail address in six places; they now use the `is_protected_owner` column.
- Temporary passwords for new/reset accounts are high-entropy (144 bits) instead of a fixed prefix + 6 hex digits; developer absolute path removed from `RenderQr`.

### Tests
- New `tests/08_security_hardening_smoke.php` (169 assertions) covering all of the above, including DB-backed RLS/retention checks; `smoke.sh` runs it and injects a per-run `APP_KEY`.
- Fixed two stale tests that were already failing on `v1.1.0`: login (`07`, now solves the CAPTCHA) and destination risk (`03`, a `.go.id` domain on the allowlist).

### Upgrade steps (required — behaviour changes)
1. **Apply the DB patch** to the running database: `database/sql/patches/20261103_access_logs_rls_v1.1.1.sql` (idempotent, runs in its own transaction; use `psql -v ON_ERROR_STOP=1 -f`). Fresh installs get it from `0020_*.sql`.
2. **Set `TRUSTED_PROXIES` in the server `.env`.** Behind Cloudflare use `TRUSTED_PROXIES="$(./scripts/cloudflare-ips.sh)"`. If left empty the app uses `REMOTE_ADDR` (the proxy), so all visitors share one login-throttle bucket.
3. **Decide on telemetry.** To keep the per-link visitor analytics screens populated set `ANALYTICS_RAW_EVENTS_ENABLED=true` (and optionally `ANALYTICS_STORE_FULL_IP=true` if you accept storing full IPs). Review against UU PDP 27/2022 retention/consent obligations.
4. Ensure `APP_KEY` is set (>= 32 bytes) in `.env`; CAPTCHA now refuses to work without it. Existing in-flight CAPTCHA tokens become invalid at deploy time (30 min lifetime).
5. After deploying verify: `curl --path-as-is -I "<base>/assets/images/../../../artisan"` and `…/docs/../.env` must NOT return 200; wrong-password logins from varying `CF-Connecting-IP` values must still lock out.
6. Consider reviewing web/CDN access logs for past requests containing `/../` or `%2e%2e` under `/buka/assets/` and `/buka/docs/`, and rotate `.env` secrets (DB passwords, `APP_KEY`) if any such request returned 200.

## [1.1.0] — Semantic Versioning Minor Release (Public Abuse Workflow, Admin Incident Triage, Link Visibility & Analytics Charts) — 2026-11-03

### Added
- **Dokumen Standar Operasional Prosedur (SOP AP) Berbasis PermenPAN-RB No. 35/2012 & SPBE No. 59/2020 (`docs/sop-pengelolaan-tautan.md`, `.html`, `.pdf`):**
  - Standar baku operasional administrasi organisasi pemilik deployment mencakup 7 sub-SOP: autentikasi staf & MFA, validasi allowlist anti-SSRF, kebijakan visibilitas publik vs tersembunyi, peninjauan independen dual-control SoD, pembaruan & rollback kriptografis SHA-256, triase aduan publik, serta ekstraksi telemetri pengunjung berprinsip privasi UU PDP No. 27/2022.
  - Dilengkapi format matriks simbolik alur, mutu baku (kelengkapan, waktu, output), peta proses bisnis (PermenPAN-RB No. 19/2018), dan 4 formulir instrumen kendali (F-01 s/d F-04).
- **Public Search & Abuse Reporting Workflow (`/buka/laporan`, `UI-018`):**
  - Interactive two-step search-and-report interface: search shortlinks by keyword and click the dedicated `⚠️ Laporkan Tautan Ini` button placed adjacent to `Buka Tautan ↗`.
  - 5 comprehensive abuse cause categories: `deadlink` (Tautan Rusak / 404 / 500), `not_for_public` (Dokumen Internal / Rahasia), `phishing` (Penipuan / Malware), `inaccurate_target` (Salah Sasaran / Informasi Usang), and `other` (Penyebab Lainnya).
  - Dynamic auto-selection and smooth scrolling to prefilled reporting form with description and optional reporter contact.
  - Dedicated `⚠️ Laporkan` button placed beside `Buka Tautan ↗` on all public directory cards (`/buka/`).
- **Admin Incident & Abuse Report Triage Management (`/buka/admin/reports`):**
  - Full-featured triage incident panel with real-time KPI indicator cards (Open / Perlu Tindakan, Investigating, Resolved / Suspended, Dismissed / Ditolak).
  - Multi-criteria filtering by keyword, report status, and cause category.
  - Quick triage action workflow: `investigate` (tandai investigasi), `hide` (otomatis ubah visibilitas link menjadi `unlisted`), `suspend` (tangguhkan link), `archive` (arsipkan link), dan `dismiss` (tolak laporan aman).
  - High-visibility triage alert banner on the main admin dashboard (`/buka/admin`, `UI-002`) notifying staff whenever open abuse reports require review.
- **Public vs Hidden Link Visibility Policy (`public` vs `unlisted`):**
  - Allows sensitive, departmental, or private campaign links to resolve directly via URL while remaining hidden from public directories, search listings, and search crawlers (`X-Robots-Tag: noindex, nofollow`).
  - Visibility toggle integrated into link creation (`UI-004`), link editing (`UI-006`), directory listing (`UI-003`), and dashboard (`UI-002`).
- **Interactive SVG Visualizations & Dashboard Analytics (`/buka/admin`, `UI-002`):**
  - 14-day daily visit trends SVG area chart with interactive tooltip data points.
  - Device distribution donut chart (Desktop, Mobile, Tablet, Bot).
  - Operating system distribution progress bars (Linux, Android, Windows, iOS, macOS).
  - Top 5 performing links ranking table with percentage shares.
- **Detailed Visitor Telemetry & Analytics per Shortlink (`/buka/admin/links/{id}/analytics`):**
  - Comprehensive telemetry per link: access timestamp, visitor IP, operating system, browser, country, city, geographic coordinates, and device classification.
  - Filterable by date range and search term, with instant CSV telemetry data export.
- **Universal Table Search & Pagination:**
  - Integrated search bar and pagination controls across all data-driven admin screens: links (`UI-003`), reports (`UI-018-ADMIN`), analytics (`UI-010`), and organizational units (`UI-013`).
- **Self-Hosted Accessible Math GovCaptcha Anti-Spam Protection (`/buka/laporan`, `UI-018`):**
  - High-security self-hosted math challenge generator (`GovCaptcha`) without third-party external dependencies or privacy tracking.
  - Accessible arithmetic challenge with dynamic AJAX refresh endpoint (`/buka/api/v1/captcha/new`), invisible honeypot trap, cryptographic time-lock (>= 3s), and rate limiting.
- **Admin Login Anti-Brute-Force & Bot Defense (`/buka/admin/login`, `UI-001`):**
  - Integrated self-hosted GovCaptcha math verification challenge with dynamic AJAX refresh (`/buka/api/v1/captcha/new`).
  - Invisible honeypot trap and cryptographic time-lock defense preventing automated headless bot submissions.
  - Enterprise IP and normalized email rate limiter (`AuthRateLimiter`) with automatic 15-minute temporary lockout upon 5 consecutive failed attempts (HTTP 429 Too Many Requests).
  - Progressive delay (500ms usleep) and real-time remaining attempt feedback in styled alert banner inside the login card.
- **Comprehensive Operational & Technical Manual Overhaul (`v1.1.0`):**
  - Fully regenerated 33-page comprehensive manual in PDF (`docs/panduan-sistem-lengkap.pdf`), Markdown (`docs/panduan-sistem-lengkap.md`), and printable HTML (`docs/panduan-sistem-lengkap.html`).
  - Covers all 21 system modules (`UI-001` through `UI-018-ADMIN`) with high-resolution production screenshots, step-by-step instructions, permissions, and security compliance callouts.
  - Published to dedicated immutable link: `/buka/docs/panduan-sistem-lengkap-v1.1.0.pdf`.
- **Application Version Indicators & Clean Vertical Navigation:**
  - Displays application release version badge (`v1.1.0`) on public landing topbar/footer, staff login card, and admin sidebar footer.
  - Eliminated dual scrollbars in sidebar navigation with clean single scroll and overflow containment.

### Changed
- Expanded database check constraint `shortlink.abuse_reports_category_check` to officially include `deadlink` and `not_for_public` categories.
- Updated `app/Domain/Ops/OpsAndSecurityService::submitPublicAbuseReport` to sanitize inputs, auto-resolve `link_id` and `unit_id`, and validate expanded categories.
- Bumped application SemVer to `v1.1.0` in `composer.json`, `config/shortlink.php`, and `PanelRegistry::APP_VERSION`.
- Recorded architecture decision `DEC-022` in `docs/decision-log.md`.

### Fixed
- Fixed SoD check constraint error on link creation for allowlisted Google Docs, and Google Drive domains.
- Fixed staff MFA toggle and password management for non-superadmin accounts.

## [1.0.0] — Post-Deploy Synthetic Verification & v1.0.0 Release (`#25`, `#26`) — 2026-11-01

### Added
- `scripts/post-deploy-verify.sh` — automated post-deployment synthetic smoke & security verification (`#26`, Steps 16–18): provisions and verifies the first 5 canonical example shortlinks using `X-Synthetic-Probe: 1` (`bot_class = 3`), verifies unwatermarked QR SVG generation, parent website coexistence, `404`/`410` responses, `/buka/api/v1/ops/health`, bounded scheduler heartbeat, and SHA-256 audit hash-chain integrity.

## [1.0.0-rc.1] — Phase II Implementation, PostgreSQL 18 RLS & Gate 15 Readiness Package — 2026-11-01

### Added
- **PostgreSQL-Only Physical Schema & Compulsory RLS (`database/sql/rls/0001..0030`, `app/Database/Migrator.php`, `#10`, `#12`, `#38`):**
  - 5 least-privilege PostgreSQL roles (`awshortlink_owner`, `awshortlink_migrator`, `awshortlink_app` `NOBYPASSRLS`, `awshortlink_resolver` `NOBYPASSRLS`, `awshortlink_backup` read-only `BYPASSRLS`).
  - 28 tables in schema `shortlink` with `ENABLE` + `FORCE ROW LEVEL SECURITY` and `105` RLS policies (`RLS-001..022`), transaction-local context functions (`ctx_actor()`, `ctx_unit_ids()`, `ctx_is_global()`), security-barrier view `shortlink.public_resolvable_links`, click counter function `shortlink.record_click(uuid, smallint, text)`, and serialized audit chain tail helper `shortlink.audit_chain_tail()`.
- **Core Domain, IAM, RBAC/ABAC & Resolver Implementation (`app/`, `public/`, `artisan`, `#11`, `#13`–`#20`, `#22`, `#27`–`#42`):**
  - `App\Support\PostgreSql`, `App\Support\UuidV7`, `App\Support\Totp`, `App\Domain\AccessControl\Database\RlsContext`.
  - `App\Domain\Resolver\SlugCanonicalizer` (`ALG-001`), `App\Domain\DestinationPolicy\UrlCanonicalizer` & `DestinationRiskClassifier` (`ALG-002`), `App\Domain\Resolver\ResolveSlug` (`ALG-003`).
  - `App\Domain\Links\LinkLifecycleService` (`ALG-004` draft creation, `If-Match` metadata updates, destination revisions, `POL-LINK-SOD` approval, atomic pointer swap, permanent `reserved_slugs` tombstone, emergency suspend, reinstate, archive, rollback) & `BulkCsvProcessor` (`#29`).
  - `App\Domain\Audit\AuditWriter` & `AuditChainVerifier` (SHA-256 hash-chained `link_audit_events` & `access_decision_audit`, `#18`).
  - `App\Domain\Identity\IdentityService` (organization-scoped user lifecycle, TOTP MFA onboarding, 30m/8h sessions, `unit_closure` hierarchy with cycle detection, last-`platform_owner` lockout guard, `#11`, `#39`).
  - `App\Domain\AccessControl\PermissionCatalog` (`PERM-001..062`), `Abac\RuleSchemaValidator`, `Abac\PolicyEvaluator`, `Gate\AuthorizationPipeline`, `RbacAbacService`, and `EffectiveAccessInspector` (`#19`, `#40`, `#41`, `#42`).
  - `App\Domain\Qr\RenderQr` (deterministic SVG/PNG QR generator with draft watermark, `#16`), `App\Domain\Analytics\BotClassifier`, `RecordClick`, `CohortSuppressor` ($k=10$), `AnalyticsService` (`#17`, `#28`, `#33`), and `App\Domain\Ops\OpsAndSecurityService` (scoped API credentials `#30`, OWASP SSRF-hardened link health checker `#31`, bounded scheduler `#32`, public abuse reporting & triage `#34`).
  - `App\Filament\PanelRegistry` (`UI-001..018` with WCAG 2.2 AA Indonesian markup) & `App\Http\Kernel` (`/buka/*` and `/buka/livewire/*` coexistence routing, `#20`, `#22`, `#36`).
  - `docs/adr/0008-p2-multidomain-directory-contextual-feasibility.md` (`#35`, `#36`, `#37`).
- **Automated Verification, Immutable Artifact Builder & Backup/Restore Rehearsal (`tests/01..06_*_smoke.php`, `scripts/ci.sh`, `#21`, `#23`, `#24`, `#43`):**
  - 6 PostgreSQL 18.4 test suites (`235` assertions covering `TST-001..019` and all 24 test vectors `TV-001..024`).
  - `scripts/build-artifact.sh` producing `build/awshortlink-release.tar.gz`, CycloneDX 1.5 `build/sbom.cdx.json`, and `build/SHA256SUMS`.
  - `scripts/rehearse-backup-restore.sh` rehearsing `pg_dump` (`awshortlink_backup`) and `pg_restore` into a clean PostgreSQL 18.4 database with verified `pg_policies` (`105`) and row counts (`permissions=62`, `unprotected_tables=0`).

### Gate status
- **Gate 15 (`#25`): Engineering & CI readiness complete (`v1.0.0-rc.1`); awaiting the deploying organisation's human Go/No-Go sign-off and live production host verification (`HOST-01..17` / `#26`).**

## [Unreleased] — specification v1.2.0-draft (Gate 9 Technical Readiness Package) — 2026-11-01

### Added
- `docs/adr/0007-resolved-design-decisions-des-001-015.md` — locked all 15 open design decisions (`DES-001..015`: UUIDv7 + BIGINT audit PKs, `unit_closure` hierarchy table, HTTP `404` on suspended link, editor own-link analytics scope, $k=10$ small-cohort suppression, mandatory TOTP MFA, raw click events off, `https://` only default, P0 role-publish + `POL-LINK-SOD`, `awshortlink_backup` role with row-count restore check, direct UPSERT click counter via `shortlink.record_click`, 30m/8h sessions, ASCII 3..64 slugs, organisation IT allowlist governance, internal P0 API contract) and pinned local/CI target environment to PostgreSQL 17/18 + PHP >=8.3 (`DEC-017`, `DEC-018`).
- `design/mock-server/server.mjs`, `design/mock-server/verify-contract.mjs`, `design/mock-server/README.md` — contract-driven OpenAPI 3.1 mock server and automated Gate 9 contract verifier (`SPEC-08` / `SPEC-09`), dynamically serving all 58 OpenAPI operations (`API-001..058`) and verifying `401`/`403`/`404`/`409`/`428` error semantics.
- Operator PostgreSQL/RLS SQL capability probe and PHP CLI extension check script in `docs/hosting-audit.md` (`SPEC-01`).
- Second-pass Gate 9 security & privacy re-review and `DPIA-001..008` register in `docs/threat-model-privacy.md` (`SPEC-03`).
- Complete 24-case deterministic algorithm test vector table (`TV-001..024`) and `ALG-001..005` catalog in `docs/redirect-algorithm.md` (`SPEC-07`).

### Changed
- `docs/api/openapi.yaml` — fixed syntax corruption around lines 279–345 and closed all 15 contract gaps from `design/system-design.md` §10.3: expanded to 58 operations (`API-001..058`) with `x-permission`, `x-ui-screens` covering `UI-001..018`, `If-Match`/`ETag` optimistic locking, RFC 9457 `ProblemDetails`, and concrete examples (`SPEC-08`).
- `docs/api/asyncapi.yaml` — expanded to 6 domain/security events (`EVT-001..006`) with explicit `x-producer`, `x-consumers`, and `schemaVersion: 1` (`SPEC-08`).
- `docs/data-model.md`, `docs/postgresql-rls-design.md` — added complete `TBL-001..022` classification/retention catalog, `PII-001..007` column inventory with data-subject rights paths, and `RLS-001..022` policy matrix (`SPEC-05`).
- `docs/access-control.md`, `docs/identity-rbac-abac.md` — expanded to full 62-permission catalog (`PERM-001..062`) across all 9 roles/persona levels (`SPEC-06`).
- `docs/traceability.md`, `docs/workflow-gates.md` — completed full bidirectional traceability matrix and Gate 9 Cross-Spec Review Readiness checklist (`SPEC-09`).

### Gate status
- **Gate 9 (`#9`): Technical specification checks PASS (`verify-contract.mjs` green); awaiting human sign-off** (Product Owner, Security/DPO Owner, usability session execution `UXT-001..014`). Implementation issues `#10`–`#43` remain blocked until human sign-off.
- **Gate 15 (`#25`): NOT APPROVED**; production deployment blocked pending implementation, staging UAT, and production host `HOST-01..17` verification.

## [Unreleased] — specification v1.1.0-draft — 2026-10-31

### Changed
- **PostgreSQL required exclusively** in development, integration, staging and production; deprecated the host-selected MySQL/MariaDB/PostgreSQL option (ADR-0004 superseded by ADR-0005).
- **Mandatory PostgreSQL Row-Level Security** and least-privilege DB roles on scoped private and IAM data; transaction-local context; public resolver restricted separately.
- **Managed admin and authenticated-user RBAC/ABAC** added as a P0 product capability: Users, Roles, Permissions, Assignments, Unit Hierarchies, ABAC Policy Versions and Effective Access Inspector (ADR-0006).
- Updated architecture, PRD REQ-021..025, UX UI-011..018, tests TST-015..019, security threats THR-016..021, no-SSH PostgreSQL operator deployment and OpenAPI IAM operations.
- Expanded planned backlog from 37 to 43 issues; added #38 PostgreSQL RLS, #39 users, #40 RBAC administration, #41 ABAC policy administration, #42 inspector/security tests and #43 PostgreSQL no-SSH operations.

### Added
- `design/system-design.md` — detailed system design (C4 L1–L3, modules, request flows, state machines, PostgreSQL DDL/RLS sketch, ABAC rule DSL, API mapping and contract gaps, security controls, issue #1–#43 mapping, open decisions DES-001..015). Draft, pending Gate 9.
- `design/ui-ux-design-system.md` — design tokens with measured contrast, component inventory, screen ↔ API ↔ permission map for UI-001..018, interaction patterns, Indonesian microcopy guide, WCAG 2.2 AA checklist, Filament 5 mapping.
- `design/` — design artefacts folder with index `design/README.md`: `design/system-design.md`, `design/ui-ux-design-system.md`, and the offline clickable prototype in `design/prototype/` (fictitious data, persona switcher, simulated fail-closed authorization) for SPEC-04 usability testing. Not production code; not user-validated.
- `docs/README.md`, `docs/ui-ux.md` — index and cross-links to the design artefacts.

### Moved
- Design artefacts moved from `docs/` and `prototype/` to the root `design/` folder with `git mv`; relative links updated and verified.

## [Unreleased] — initial specification v1.0.0-draft — 2026-10-31
- Initial master blueprint, no-SSH Laravel 13 + Filament 5 plan, PRD, UI, schema, threat model, API contracts, runbooks and issues #1–37.

References: [docs/issue-roadmap.md](docs/issue-roadmap.md), [docs/workflow-gates.md](docs/workflow-gates.md), [docs/decision-log.md](docs/decision-log.md).
