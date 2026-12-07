#!/usr/bin/env bun
/**
 * Pemeriksa profil dan keluaran dokumen formal (panduan PDF, SOP PDF, video).
 *
 * Standar: standar dokumen formal panduan, SOP, dan video untuk organisasi pemilik deployment.
 *
 * Pemakaian:
 *   bun scripts/dokumen-formal-cek.mjs --profil docs/dokumen-formal.profil.json
 *   bun scripts/dokumen-formal-cek.mjs --profil <profil> --berkas a.pdf b.html c.md
 *   bun scripts/dokumen-formal-cek.mjs --profil <profil> --ketat   # peringatan = gagal
 *   bun scripts/dokumen-formal-cek.mjs --profil <profil> --tanggal 2026-11-03
 *   bun scripts/dokumen-formal-cek.mjs --profil <profil> --versi-aplikasi "$(cat VERSION)" --berkas a.pdf
 *
 * Gerbang D1 (profil) selalu jalan; D5 (keluaran) jalan bila --berkas diberikan.
 * D9 (dokumen mengikuti aplikasi berjalan) jalan bila --versi-aplikasi diberikan:
 * produk.versi harus sama dengan versi aplikasi, dan muncul di tiap keluaran.
 * Berkas .pdf dibaca lewat `pdftotext` (poppler-utils); berkas lain sebagai teks.
 * Saat status draft, dokumen.urut dan dokumen.tanggal_efektif boleh placeholder [...] (peringatan).
 * Status diatur per dokumen: `dokumen.status` berlaku bagi panduan; blok `dokumen.sop` (status, urut, tanggal_penetapan,
 * tanggal_efektif) menimpa nilai itu bagi SOP (berkas yang namanya diawali `sop-`). SOP berstatus disahkan: nomor urut boleh
 * belum ada (peringatan), tetapi tanggal_penetapan dan tanggal_efektif wajib; keluarannya TIDAK boleh memuat penanda draf
 * (DRAF, DRAFT, "belum disahkan", "berstatus draf", "(belum ditetapkan)") maupun kurung siku tempat kosong.
 * Pemeriksaan video (gagal bila caption tampil dobel):
 *   --pemutar <html...>  pemutar/templat tidak boleh memasang text track dengan mode "showing" atau <track default>
 *   --mp4 <berkas...>    MP4 tidak boleh memuat stream subtitle lunak (caption dibakar; VTT terpisah) (ffprobe)
 * Kode keluar: 0 lolos, 1 ada galat (atau peringatan dengan --ketat), 2 salah pakai.
 */
import { readFileSync, existsSync } from "node:fs";
import { spawnSync } from "node:child_process";

const BASI_HARI = 180;
const JENIS = ["pemerintah", "swasta"];
const PERAN = ["penetap", "pemeriksa", "pembuat"];
const STATUS = ["draft", "disahkan"];
const KERANGKA = ["permenpanrb-35-2012", "iso-9001-7.5", "internal"];
const TTS = ["edge", "lokal"];
const SUBTITLE = ["terpisah", "tertanam", "tidak-ada"];
const ROMAWI = ["I", "II", "III", "IV", "V", "VI", "VII", "VIII", "IX", "X", "XI", "XII"];
// Nilai yang masih placeholder: [..], TODO, {{ }}
const PLACEHOLDER = /\[[^\]]*\]|\bTODO\b|\{\{|\}\}/;

const args = process.argv.slice(2);
const opt = (nama) => {
  const i = args.indexOf(nama);
  return i === -1 ? undefined : args[i + 1];
};
const daftarSetelah = (nama) => {
  const i = args.indexOf(nama);
  if (i === -1) return [];
  const hasil = [];
  for (const a of args.slice(i + 1)) {
    if (a.startsWith("--")) break;
    hasil.push(a);
  }
  return hasil;
};

const profilPath = opt("--profil");
if (!profilPath) {
  console.error("Salah pakai: --profil <berkas.json> wajib. Lihat kepala skrip.");
  process.exit(2);
}
const sekarang = opt("--tanggal") ?? new Date().toISOString().slice(0, 10);
const ketat = args.includes("--ketat");
const versiAplikasi = opt("--versi-aplikasi")?.trim().replace(/^v/, "");

const galat = [];
const peringatan = [];
const err = (m) => galat.push(m);
const warn = (m) => peringatan.push(m);

const isoValid = (s) =>
  typeof s === "string" && /^\d{4}-\d{2}-\d{2}$/.test(s) && !Number.isNaN(Date.parse(s));
const hariAntara = (a, b) => Math.floor((Date.parse(b) - Date.parse(a)) / 86400000);
const ada = (v) => typeof v === "string" && v.trim() !== "";

let profil;
try {
  profil = JSON.parse(readFileSync(profilPath, "utf8"));
} catch (e) {
  console.error(`Profil tidak dapat dibaca: ${e.message}`);
  process.exit(1);
}

const dokDasar = { ...(profil.dokumen ?? {}) };
const blokSop = dokDasar.sop ?? {};
delete dokDasar.sop;
const views = { panduan: dokDasar, sop: { ...dokDasar, ...blokSop } };
const disahkan = Object.values(views).every((v) => v.status === "disahkan"); // semua dokumen resmi
const adaResmi = Object.values(views).some((v) => v.status === "disahkan"); // setidaknya satu dokumen resmi
const tglId = (iso) => {
  const B = ["Januari","Februari","Maret","April","Mei","Juni","Juli","Agustus","September","Oktober","November","Desember"];
  const [t, b, h] = iso.split("-").map(Number);
  return `${h} ${B[b - 1]} ${t}`;
};
// Placeholder: galat bila disahkan, peringatan bila draft.
const cekIsi = (jalur, nilai) => {
  if (!ada(nilai)) return err(`${jalur}: wajib diisi`);
  if (PLACEHOLDER.test(nilai)) (disahkan ? err : warn)(`${jalur}: masih placeholder ("${nilai}")`);
};

// ---------- D1: profil ----------
if (!JENIS.includes(profil.jenis)) err(`jenis: harus salah satu dari ${JENIS.join(", ")}`);
const pem = profil.jenis === "pemerintah";

const org = profil.organisasi ?? {};
for (const k of ["nama_induk", "nama", "kode_instansi", "kode_unit", "alamat"]) {
  cekIsi(`organisasi.${k}`, org[k]);
}
for (const k of ["kontak", "situs"]) if (ada(org[k]) && PLACEHOLDER.test(org[k])) warn(`organisasi.${k}: masih placeholder`);

const pejabat = Array.isArray(profil.pejabat) ? profil.pejabat : [];
if (pejabat.length === 0) err("pejabat: minimal satu entri");
for (const [i, p] of pejabat.entries()) {
  const j = `pejabat[${i}]`;
  if (!PERAN.includes(p.peran)) err(`${j}.peran: harus salah satu dari ${PERAN.join(", ")}`);
  cekIsi(`${j}.jabatan`, p.jabatan);
  if (typeof p.tampilkan_nama !== "boolean") err(`${j}.tampilkan_nama: harus true atau false`);
  if (p.tampilkan_nama) {
    cekIsi(`${j}.nama`, p.nama);
    // Pengesahan pemerintah memuat nama beserta NIP (PermenPAN-RB 35/2012).
    if (pem && p.peran === "penetap") cekIsi(`${j}.identitas`, p.identitas);
  }
}
if (!pejabat.some((p) => p.peran === "penetap")) err("pejabat: peran `penetap` wajib ada");
if (!pejabat.some((p) => p.peran === "pemeriksa")) warn("pejabat: tidak ada peran `pemeriksa`");

cekIsi("dokumen.pola_nomor", dokDasar.pola_nomor);
if (!KERANGKA.includes(dokDasar.kerangka_sop)) err(`dokumen.kerangka_sop: harus salah satu dari ${KERANGKA.join(", ")}`);
if (pem && dokDasar.kerangka_sop !== "permenpanrb-35-2012") warn("dokumen.kerangka_sop: instansi pemerintah biasanya `permenpanrb-35-2012`");
if (!pem && dokDasar.kerangka_sop === "permenpanrb-35-2012") warn("dokumen.kerangka_sop: PermenPAN-RB 35/2012 untuk administrasi pemerintahan, bukan swasta");
if (!/^\d+\.\d+\.\d+$/.test(dokDasar.versi ?? "")) err("dokumen.versi: format X.Y.Z");
if (!Number.isInteger(dokDasar.siklus_tinjau_bulan) || dokDasar.siklus_tinjau_bulan < 1) err("dokumen.siklus_tinjau_bulan: bilangan bulat >= 1");

// Per dokumen. Draft boleh membawa placeholder untuk nomor urut dan tanggal efektif (AI agent tidak menetapkan keduanya;
// pejabat yang menetapkan): peringatan. Disahkan: tanggal wajib nyata; nomor urut boleh belum ada (peringatan).
function cekDokumen(nama, dok) {
  const j = nama === "sop" ? "dokumen.sop" : "dokumen";
  const res = dok.status === "disahkan";
  if (!STATUS.includes(dok.status)) err(`${j}.status: harus salah satu dari ${STATUS.join(", ")}`);
  const placeholder = (v) => !res && typeof v === "string" && PLACEHOLDER.test(v);
  if (res && (dok.urut == null || (typeof dok.urut === "string" && (dok.urut.trim() === "" || PLACEHOLDER.test(dok.urut))))) {
    warn(`${j}.urut: belum ada (nomor SOP belum diberikan); tercetak titik-titik`);
  } else if (placeholder(dok.urut)) warn(`${j}.urut: masih placeholder ("${dok.urut}"), nomor sementara`);
  else if (!Number.isInteger(dok.urut) || dok.urut < 1) err(`${j}.urut: bilangan bulat >= 1`);
  for (const k of ["tanggal_pembuatan", "tanggal_revisi", "tanggal_efektif"]) {
    if (k === "tanggal_efektif" && placeholder(dok[k])) warn(`${j}.${k}: masih placeholder ("${dok[k]}"), diisi saat disahkan`);
    else if (!isoValid(dok[k])) err(`${j}.${k}: format YYYY-MM-DD`);
  }
  if (res) {
    if (!isoValid(dok.tanggal_penetapan)) err(`${j}.tanggal_penetapan: wajib YYYY-MM-DD bila disahkan`);
    else if (isoValid(dok.tanggal_pembuatan) && dok.tanggal_penetapan < dok.tanggal_pembuatan) err(`${j}.tanggal_penetapan: lebih awal dari tanggal_pembuatan`);
    cekIsi("dokumen.tempat_penetapan", dok.tempat_penetapan);
  }
  if (isoValid(dok.tanggal_pembuatan) && isoValid(dok.tanggal_efektif) && dok.tanggal_efektif < dok.tanggal_pembuatan) {
    err(`${j}.tanggal_efektif: lebih awal dari tanggal_pembuatan`);
  }
  if (isoValid(dok.tanggal_revisi) && isoValid(dok.tanggal_efektif) && dok.tanggal_revisi < dok.tanggal_efektif) {
    err(`${j}.tanggal_revisi: lebih awal dari tanggal_efektif`);
  }
}
for (const [nama, v] of Object.entries(views)) cekDokumen(nama, v);

const hukum = Array.isArray(profil.dasar_hukum) ? profil.dasar_hukum : [];
if (hukum.length === 0) (pem ? err : warn)("dasar_hukum: kosong");
for (const [i, h] of hukum.entries()) {
  const j = `dasar_hukum[${i}]`;
  cekIsi(`${j}.uraian`, h.uraian);
  if (h.diverifikasi_pada == null) {
    (adaResmi ? err : warn)(`${j}.diverifikasi_pada: belum diverifikasi`);
  } else if (!isoValid(h.diverifikasi_pada)) {
    err(`${j}.diverifikasi_pada: format YYYY-MM-DD atau null`);
  } else if (h.diverifikasi_pada > sekarang) {
    err(`${j}.diverifikasi_pada: tanggal di masa depan`);
  } else if (hariAntara(h.diverifikasi_pada, sekarang) > BASI_HARI) {
    (adaResmi ? err : warn)(`${j}.diverifikasi_pada: lebih dari ${BASI_HARI} hari, verifikasi ulang`);
  }
}

const vid = profil.video ?? {};
if (!TTS.includes(vid.tts)) err(`video.tts: harus salah satu dari ${TTS.join(", ")}`);
if (!SUBTITLE.includes(vid.subtitle)) err(`video.subtitle: harus salah satu dari ${SUBTITLE.join(", ")}`);
if (vid.tts === "edge") warn("video.tts: `edge` mengirim naskah ke layanan daring; hanya untuk konten yang akan publik");
if (vid.subtitle === "tertanam") warn("video.subtitle: `tertanam` tidak terbaca pembaca layar; sediakan juga berkas VTT/SRT");

const larangan = Array.isArray(profil.larangan_sisa) ? profil.larangan_sisa.filter(ada) : [];
const laranganNyata = larangan.filter((s) => !PLACEHOLDER.test(s));
if (laranganNyata.length === 0) warn("larangan_sisa: belum ada kata asal yang dilarang; pemeriksa D5 tidak dapat menangkap sisa organisasi lama");

// ---------- nomor dokumen ----------
function nomorDokumen(dok) {
  if (!ada(dok.pola_nomor) || !isoValid(dok.tanggal_efektif) || !Number.isInteger(dok.urut)) return null;
  const [thn, bln] = dok.tanggal_efektif.split("-");
  const nilai = {
    kode_instansi: org.kode_instansi ?? "",
    kode_unit: org.kode_unit ?? "",
    bulan_romawi: ROMAWI[Number(bln) - 1],
    tahun: thn,
  };
  return dok.pola_nomor.replace(/\{(\w+)(?::(\d+))?\}/g, (_, k, lebar) => {
    if (k === "urut") return String(dok.urut ?? "").padStart(Number(lebar ?? 0), "0");
    if (k in nilai) return nilai[k];
    err(`dokumen.pola_nomor: token tidak dikenal {${k}}`);
    return `{${k}}`;
  });
}
const nomorDari = { panduan: nomorDokumen(views.panduan), sop: nomorDokumen(views.sop) };
const nomor = nomorDari.panduan ?? nomorDari.sop;

// ---------- D9: dokumen mengikuti aplikasi berjalan ----------
const versiProduk = String(profil.produk?.versi ?? "").trim().replace(/^v/, "");
if (versiAplikasi !== undefined) {
  if (!/^\d+\.\d+\.\d+/.test(versiAplikasi)) {
    err(`--versi-aplikasi: "${versiAplikasi}" bukan versi X.Y.Z`);
  } else if (versiProduk !== versiAplikasi) {
    (disahkan ? err : warn)(
      `produk.versi "${versiProduk || "?"}" berbeda dari versi aplikasi "${versiAplikasi}": terbitkan ulang dokumen, ` +
        "atau naikkan produk.versi setelah memastikan rilis itu tidak mengubah layar, alur, hak akses, atau aturan data",
    );
  }
}
const cekVersiDiBerkas = versiAplikasi !== undefined && /^\d+\.\d+\.\d+/.test(versiProduk);

// ---------- D5: keluaran ----------
function bacaTeks(berkas) {
  if (!existsSync(berkas)) {
    err(`${berkas}: tidak ditemukan`);
    return null;
  }
  if (berkas.toLowerCase().endsWith(".pdf")) {
    const r = spawnSync("pdftotext", ["-layout", berkas, "-"], { encoding: "utf8", maxBuffer: 256 * 1024 * 1024 });
    if (r.error || r.status !== 0) {
      err(`${berkas}: pdftotext gagal (${r.error?.message ?? r.stderr.trim()})`);
      return null;
    }
    return r.stdout;
  }
  return readFileSync(berkas, "utf8");
}
// Teks PDF memotong baris dan mengganti spasi; bandingkan tanpa beda spasi dan huruf besar.
const norm = (s) => s.replace(/\s+/g, " ").toLowerCase();

const berkasList = daftarSetelah("--berkas");
for (const berkas of berkasList) {
  const teks = bacaTeks(berkas);
  if (teks == null) continue;
  const n = norm(teks);
  const jenisDok = /(^|\/)sop-[^/]*$/.test(berkas) ? "sop" : "panduan";
  const view = views[jenisDok];
  const res = view.status === "disahkan";
  const nomorBerkas = nomorDari[jenisDok];
  if (n.trim().length < 50) {
    err(`${berkas}: hampir tanpa teks (halaman kosong atau gambar saja?)`);
    continue;
  }
  for (const kata of laranganNyata) {
    const hitung = n.split(norm(kata)).length - 1;
    if (hitung > 0) err(`${berkas}: memuat kata terlarang "${kata}" (${hitung}x)`);
  }
  if (/\{\{|\}\}|\bTODO\b/.test(teks)) err(`${berkas}: memuat placeholder templat ({{ }} atau TODO)`);
  if (nomorBerkas && !n.includes(norm(nomorBerkas))) {
    (res ? err : warn)(`${berkas}: nomor dokumen "${nomorBerkas}" tidak ditemukan`);
  }
  for (const p of pejabat) {
    if (ada(p.jabatan) && !PLACEHOLDER.test(p.jabatan) && !n.includes(norm(p.jabatan))) {
      (res ? err : warn)(`${berkas}: jabatan "${p.jabatan}" tidak ditemukan`);
    }
    // Pejabat yang menolak ditampilkan namanya tidak boleh muncul.
    if (p.tampilkan_nama === false && ada(p.nama) && !PLACEHOLDER.test(p.nama) && n.includes(norm(p.nama))) {
      err(`${berkas}: nama pejabat "${p.nama}" muncul padahal tampilkan_nama=false`);
    }
  }
  if (cekVersiDiBerkas && !n.includes(norm(versiProduk))) {
    warn(`${berkas}: versi produk "${versiProduk}" tidak ditemukan; keluaran tidak menyatakan versi aplikasi yang digambarkannya`);
  }
  if (!res && !/draf|draft/.test(n)) warn(`${berkas}: status draft tetapi teks tidak menandai dokumen sebagai draf`);
  if (res) {
    // Dokumen resmi: tanpa penanda draf dan tanpa kurung siku tempat kosong. Dicocokkan pada teks asli (huruf besar):
    // kata "draft" huruf kecil sah di isi SOP (log links.draft_created, status tautan Draf).
    const penandaBesar = /\bDRAFT?\b/;
    const pm = teks.match(penandaBesar) ?? teks.match(/belum disahkan|berstatus draf|\(belum ditetapkan\)/i);
    if (pm) err(`${berkas}: dokumen disahkan tetapi memuat penanda draf "${pm[0]}"`);
    const kb = teks.match(/\[\s*\.{2,}\s*\]|\[\.\.\.\]/) ?? (berkas.toLowerCase().endsWith(".pdf") ? teks.match(/\[[^\]\n]*\]/) : null);
    if (kb) err(`${berkas}: dokumen disahkan tetapi memuat kurung siku tempat kosong "${kb[0]}"`);
    for (const k of ["tanggal_penetapan", "tanggal_efektif"]) {
      if (isoValid(view[k]) && !n.includes(norm(tglId(view[k])))) err(`${berkas}: tanggal ${k} "${tglId(view[k])}" tidak ditemukan`);
    }
  }
}

// ---------- video: caption tidak boleh tampil dobel ----------
// Kalimat caption sudah dibakar ke video (karaoke). Dua penyebab tampil dobel: (1) pemutar memasang text track dengan
// mode "showing"; (2) stream subtitle lunak di MP4 (muxer MP4 selalu mengaktifkan trek pertama, terbaca default=1), sehingga
// Safari dan VLC menampilkannya. VTT disajikan terpisah (profil video.subtitle = "terpisah").
const pemutarList = daftarSetelah("--pemutar");
for (const berkas of pemutarList) {
  if (!existsSync(berkas)) { err(`${berkas}: tidak ditemukan`); continue; }
  const t = readFileSync(berkas, "utf8");
  if (/\.mode\s*=\s*["']showing["']/.test(t)) err(`${berkas}: text track dipasang dengan mode "showing" (caption tampil dobel); pakai "hidden"`);
  if (/<track\b[^>]*\bdefault\b/i.test(t)) err(`${berkas}: elemen <track default> membuat caption tampil dobel`);
}
const mp4List = daftarSetelah("--mp4");
for (const berkas of mp4List) {
  if (!existsSync(berkas)) { err(`${berkas}: tidak ditemukan`); continue; }
  const r = spawnSync("ffprobe", ["-v", "error", "-select_streams", "s", "-show_entries", "stream=index,codec_name:stream_disposition=default",
    "-of", "json", berkas], { encoding: "utf8" });
  if (r.error || r.status !== 0) { err(`${berkas}: ffprobe gagal (${r.error?.message ?? r.stderr.trim()})`); continue; }
  const subs = JSON.parse(r.stdout).streams ?? [];
  // muxer MP4 selalu mengaktifkan trek subtitle pertama (terbaca default=1), jadi trek apa pun membuat caption dobel
  for (const st of subs) {
    err(`${berkas}: stream subtitle lunak #${st.index} (${st.codec_name}, default=${st.disposition?.default ?? "?"}) ada di MP4; caption sudah dibakar dan VTT terpisah, jadi Safari/VLC menampilkannya dobel`);
  }
}

// ---------- laporan ----------
console.log(`Profil   : ${profilPath}`);
console.log(`Jenis    : ${profil.jenis ?? "?"}   Status: panduan ${views.panduan.status ?? "?"}, SOP ${views.sop.status ?? "?"}   Tanggal acuan: ${sekarang}`);
if (nomor) console.log(`Nomor    : ${nomor}`);
if (versiAplikasi !== undefined) console.log(`Versi    : produk ${versiProduk || "?"} / aplikasi ${versiAplikasi}`);
console.log(`Berkas   : ${berkasList.length === 0 ? "(tidak ada; hanya D1)" : berkasList.join(", ")}`);
if (pemutarList.length) console.log(`Pemutar  : ${pemutarList.join(", ")}`);
if (mp4List.length) console.log(`MP4      : ${mp4List.join(", ")}`);
for (const m of peringatan) console.log(`PERINGATAN ${m}`);
for (const m of galat) console.log(`GALAT      ${m}`);
console.log(`\n${galat.length} galat, ${peringatan.length} peringatan`);
process.exit(galat.length > 0 || (ketat && peringatan.length > 0) ? 1 : 0);
