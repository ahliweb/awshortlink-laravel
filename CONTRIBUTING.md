# Berkontribusi ke AW Shortlink

Dokumen proses ini berbahasa Indonesia. Kontrak kerja yang mengikat ada di [AGENTS.md](AGENTS.md) (Inggris); halaman ini merangkum cara bekerja sehari-hari. Bila berbeda, **AGENTS.md menang**. Urutan baca: [README.md](README.md), [docs/README.md](docs/README.md), [docs/decision-log.md](docs/decision-log.md) dan [ADR](docs/adr/README.md), [AGENTS.md](AGENTS.md).

Tidak ada rahasia, data pribadi nyata, NIK, atau rekam medis di berkas tracked, issue, PR, chat, atau alat AI; sebut nama variabel dan hitungan saja.

## Menyiapkan lingkungan

Semua pekerjaan Composer, Node, dan uji berjalan di **mesin build tepercaya**, bukan di server produksi (produksi tanpa SSH, tanpa Composer/Node, tanpa installer web).

- PHP >= 8.3 dan Laravel 13 / Filament 5; basis data **hanya PostgreSQL** (SQLite, MySQL, MariaDB dilarang di semua lingkungan; ADR-0005).
- Docker dengan `docker compose`, `openssl`, dan citra PHP CLI lokal `awshortlink-php:local` (dipakai `scripts/smoke.sh` dan `scripts/ci.sh`; bangun sekali dengan `docker build -t awshortlink-php:local docker/php`, atau set `PHP_IMAGE`).
- Node untuk `design/mock-server/verify-contract.mjs`.
- Salin `.env.example` ke `.env` (di-gitignore) bila perlu; **jangan commit `.env`**, `auth.json`, atau dump. Kredensial uji di `compose.test.yml` hanya untuk database uji sekali pakai.
- Database uji: PostgreSQL 18.7 di kontainer `postgres-test` (`compose.test.yml`, `127.0.0.1:54328`, `tmpfs`). Suite dapat menghapus dan membuat ulang data, jadi **tidak pernah** diarahkan ke database development, staging, atau production.

## Pemeriksaan

| Perintah | Fungsi |
| --- | --- |
| `bash scripts/ci.sh` | Gerbang penuh: PostgreSQL 18.7 uji + pemisahan role, lint sintaks PHP dan format string, verifikasi kontrak OpenAPI 3.1 / AsyncAPI 3.0 + mock server, seluruh suite smoke, build artefak + SBOM, rehearsal backup/restore, verifikasi pasca-deploy sintetis |
| `bash scripts/smoke.sh` | Hanya suite PHP `tests/NN_*.php` (butuh PostgreSQL uji dan role sudah diterapkan, seperti langkah 1 `ci.sh`) |
| `docker run -e APP_ENV=testing ... awshortlink-php:local php tests/NN_nama.php` | Satu suite pada database uji terisolasi |

- Suite uji ada di `tests/NN_*.php` dan **didaftarkan di `scripts/smoke.sh`**. Setiap perbaikan atau fitur membawa suite (uji positif **dan** negatif, termasuk penolakan tanpa perubahan data) serta entri `TST-*` di [docs/testing-quality.md](docs/testing-quality.md).
- Otorisasi gagal-tertutup di lapisan aplikasi **dan** batas query/RLS; tidak cukup menyembunyikan menu.
- Jalankan `scripts/ci.sh` dari **checkout utama**, bukan dari worktree. Untuk pekerjaan paralel di worktree, gunakan database uji terisolasi per agent.

## Branch dan commit

- Satu branch per tujuan, dibuat dari `main` lokal mutakhir (`main` melacak `origin/main`). Awalan yang dipakai: `fix/`, `feat/`, `chore/`, `docs/` (mis. `fix/edit-form-no-self-activation`).
- **Commit atomik** dengan awalan konvensional dan scope seperti di `git log`: `fix(links): ...`, `feat(acl): ...`, `test(rbac): ...`, `chore(test): register suite 12, changelog and TST-EDIT-001`, `docs(adr): ...`. Pesan menjelaskan *mengapa*, bukan hanya *apa*.
- Migrasi dan patch SQL (`database/sql/`) dapat dibalik bila mungkin dan idempoten; perubahan destruktif butuh expand/contract terdokumentasi dan uji restore backup. Patch yang wajib diterapkan sebelum deploy dicatat di bagian "Upgrade steps" CHANGELOG.
- Jangan menyentuh berkas yang bukan milik tujuan PR; temuan lain jadi PR atau isu terpisah.

## Pull request dan gerbang merge

Check PR otomatis berjalan lewat GitHub Actions (`.github/workflows/ci.yml`). Gerbang merge adalah proses, dan wajib dipenuhi seluruhnya:

1. PR dibuka ke `ahliweb/awshortlink-laravel` dengan deskripsi: tujuan, klasifikasi perubahan (dokumen, software, atau keduanya), ID keterlacakan (REQ/THR/TST/ADR), risiko, dan langkah upgrade bila ada.
2. `bash scripts/ci.sh` dijalankan dari checkout utama pada SHA head PR; **keluarannya ditempel di PR**.
3. Semua check di `gh pr checks <PR>` berstatus `SUCCESS`, diperiksa lewat status keluar atau JSON (bukan output yang disalurkan ke `tail`). Temuan pemindai rahasia diperiksa satu per satu.
4. Dokumentasi sudah sama dengan kondisi nyata (PRD, UI, data model, API, ADR, uji, dan runbook sesuai dampak).
5. Persetujuan manusia untuk merge. Merge memakai merge commit: `gh pr merge <PR> --merge`.
6. Setelah merge: hapus branch lokal/remote yang sudah merged dan worktree sementara (`git worktree remove`, lalu `git worktree prune`).

## Versi, CHANGELOG, dan tag rilis

- SemVer 2.0.0. Sumber versi: berkas [VERSION](VERSION) dan [CHANGELOG.md](CHANGELOG.md) (Indonesia, bagian `## [x.y.z] — judul — tanggal`; bagian belum dirilis ditandai "belum dirilis"). Direktori Release Changeset dan blok metadata Version/Changeset per dokumen **tidak dipakai**; riwayat ada di git dan CHANGELOG.
- Commit rilis menaikkan `VERSION`, `composer.json` (`version`), `config/shortlink.php` (`app_version`), `PanelRegistry::APP_VERSION`, tanggal CHANGELOG, dan `CHANGELOG.md`.
- Rilis = tag beranotasi `vX.Y.Z` **pada merge commit**, didorong setelah konfirmasi manusia. Tag bukan deploy.
- Dokumen formal (Buku Panduan PDF, SOP PDF, video) dibuat ulang hanya atas keputusan pemilik. Pejabat, nomor resmi, dan tanggal efektif ditetapkan manusia; AI tidak menandatangani atau mengisinya.

## Deployment

Produksi dilakukan operator **tanpa SSH** dari artefak yang dibangun di mesin tepercaya (`scripts/build-artifact.sh`), mengikuti [docs/deployment-no-ssh.md](docs/deployment-no-ssh.md) dan [docs/operations-runbook.md](docs/operations-runbook.md). **Tidak ada deploy produksi tanpa Go/No-Go Gerbang 15 yang ditandatangani dan persetujuan manusia** ([docs/workflow-gates.md](docs/workflow-gates.md)). rute publik `/buka/*` hanya setelah terbukti aman didelegasikan oleh server web situs induk. Jangan menimpa `.htaccess` induk dan jangan membuat endpoint installer, artisan, atau migrasi yang terjangkau web.

## Keamanan

Model ancaman: [docs/threat-model-privacy.md](docs/threat-model-privacy.md). Rahasia yang ternyata sudah ter-commit: berhenti dan beri tahu pemilik; jangan menulis ulang sejarah git sendiri.

## Definition of Done

- [ ] Tujuan tunggal dan atomik; commit atomik dengan awalan konvensional.
- [ ] Uji positif dan negatif ada dan lulus pada PostgreSQL; suite didaftarkan di `scripts/smoke.sh`; entri `TST-*` di `docs/testing-quality.md`.
- [ ] Otorisasi gagal-tertutup di aplikasi dan query/RLS; tidak ada rahasia, data pribadi nyata, atau NIK.
- [ ] Dokumen terkait diperbarui bersama (PRD, UI, data model, API, ADR, keterlacakan, runbook sesuai dampak) dan `CHANGELOG.md` ditambah.
- [ ] `bash scripts/ci.sh` hijau dari checkout utama, keluaran ditempel di PR; semua `gh pr checks` `SUCCESS`.
- [ ] Persetujuan manusia untuk merge; setelah merge, branch dan worktree sementara dibersihkan.
- [ ] Untuk rilis: `VERSION` dan berkas versi dinaikkan, tag beranotasi pada merge commit di `private`. Untuk produksi: Gate 15 ditandatangani.
