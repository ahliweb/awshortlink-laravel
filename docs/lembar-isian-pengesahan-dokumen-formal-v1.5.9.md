# Lembar Isian Pengesahan Dokumen Formal

> **Status: SOP DRAF (belum disahkan); Panduan Pengguna DRAF (belum disahkan).** Organisasi pemilik deployment (contoh: AhliWeb), AhliWeb. Versi aplikasi 1.5.9, versi dokumen 1.1.0.
> Diisi pejabat atau petugas tata naskah. Pembuat dokumen (termasuk alat bantu otomatis) tidak menandatangani, menetapkan nomor, atau mengisi tanggal. Versi cetak: `lembar-isian-pengesahan-dokumen-formal-v1.5.9.pdf`.

## A.1 Sudah ditetapkan

- **Panduan Pengguna: status**: DRAF (belum disahkan).

## A.2 Masih menunggu diisi

| No | Butir | Keterangan | Isian pejabat |
| --- | --- | --- | --- |
| 1 | Nomor urut SOP | Tiga digit dari buku agenda tata naskah. Pola nomor: SOP/AHLIWEB/TEK/{urut:3}/{bulan_romawi}/{tahun}. Nomor lengkap dihitung setelah nomor urut terisi; SOP tetap berlaku tanpa nomor sampai itu. | |
| 2 | Tanda tangan dan stempel penetap (SOP) | Diisi manual pada lembar pengesahan SOP cetak (bagian D). | |
| 3 | Tanda tangan pemeriksa (SOP) | Diisi manual pada lembar pengesahan SOP cetak (bagian D). | |
| 4 | SOP lain organisasi yang terkait | Daftar SOP organisasi yang berhubungan dengan SOP ini (butir 9 SOP). Tercetak titik-titik sampai diisi. | |
| 5 | Alamat organisasi | Alamat resmi satu baris untuk kop. | |
| 6 | Kontak organisasi | Telepon dan surel resmi. | |
| 7 | Tanggal revisi SOP | Tanggal revisi atau jadwal tinjau ulang (siklus 12 bulan). Nilai di profil hanya jadwal sementara; pejabat menetapkan nilai akhirnya. (nilai di profil: 2027-12-07) | |
| 8 | Panduan Pengguna: nomor, tanggal efektif, tanggal penetapan | Panduan masih draf. Isi bila pejabat juga ingin mengesahkannya; tanpa isian ini Panduan tetap draf. | |

## B. Konfirmasi nama dan identitas pejabat

| Peran | Jabatan | Nama | Identitas dan pangkat | Benar / koreksi |
| --- | --- | --- | --- | --- |
| Penetap | [Jabatan pimpinan penetap] | [Nama pimpinan penetap] | [Nomor identitas pegawai]; [Golongan atau pangkat] | |
| Pemeriksa | [Jabatan pemeriksa] | [Nama pemeriksa] | [Nomor identitas pegawai]; [Golongan atau pangkat] | |

## C. Dasar hukum: konfirmasi pemilik

Daftar bawaan memuat peraturan nasional yang berlaku umum; 0 dari 4 butir sudah ditandai diverifikasi di profil (tanggal terakhir [ ...... ]). Pemilik menyesuaikan daftar dengan peraturan yang berlaku bagi organisasinya dan memverifikasinya ke sumber resmi.

| No | Dasar hukum | Konfirmasi pemilik |
| --- | --- | --- |
| 1 | Undang-Undang Nomor 27 Tahun 2022 tentang Pelindungan Data Pribadi (LNRI Tahun 2022 No. 196, TLNRI No. 6820). Sumber: https://peraturan.bpk.go.id/Details/229798 | [ ] Sesuai [ ] Ubah: |
| 2 | Undang-Undang Nomor 1 Tahun 2024 tentang Perubahan Kedua atas UU No. 11 Tahun 2008 tentang Informasi dan Transaksi Elektronik (LNRI Tahun 2024 No. 1, TLNRI No. 6905). Sumber: https://peraturan.bpk.go.id/Details/274494 | [ ] Sesuai [ ] Ubah: |
| 3 | Peraturan Pemerintah Nomor 71 Tahun 2019 tentang Penyelenggaraan Sistem dan Transaksi Elektronik (LNRI Tahun 2019 No. 185, TLNRI No. 6400). Sumber: https://peraturan.bpk.go.id/Details/122030 | [ ] Sesuai [ ] Ubah: |
| 4 | [Peraturan atau kebijakan internal organisasi yang berlaku (isi oleh pemilik deployment)]. Sumber: [ ...... ] | [ ] Sesuai [ ] Ubah: |

## D. Pengesahan SOP

| Ditetapkan di [Kota penetapan], tanggal ........................ | Diperiksa oleh |
| --- | --- |
| [Jabatan pimpinan penetap]<br><br><br>Tanda tangan dan stempel<br>**[Nama pimpinan penetap]**<br>[Nomor identitas pegawai] | [Jabatan pemeriksa]<br><br><br>Tanda tangan<br>**[Nama pemeriksa]**<br>[Nomor identitas pegawai] |

## E. Langkah setelah lembar diisi

1. Pemilik mengirim nilai isian A.2, konfirmasi B, dan keputusan C kepada pengelola teknis; lembar bertanda tangan dipindai dan disimpan organisasi.
2. Agent mencatat nilai itu ke `docs/dokumen-formal.profil.json` apa adanya.
3. Agent membangun ulang dokumen: `bash scripts/generate-dokumen-formal.sh` (status per dokumen di blok `dokumen.sop` profil).
4. Agent menjalankan pemeriksa `dokumen-formal-cek.mjs`; hasil harus nol galat.
5. Agent membuka PR berisi dokumen baru; pengesahan resmi tetap pada tanda tangan dan stempel pejabat.
