#!/usr/bin/env bun
/**
 * Membangun video panduan AW Shortlink (Portal Tautan Resmi) dengan renderer awvd.
 *
 *   bun run video                       # dari tools/dokumen-formal: seluruh alur sampai MP4
 *   bun run video -- --cek              # hanya validasi skrip terhadap manifest tangkapan layar (tanpa TTS dan render)
 *   bun run video -- --tanpa-render     # sampai narasi, caption, props, dan pemutar (tanpa MP4)
 *   bun run video -- --still 600 --still 1500   # PNG frame ke out/still/ (setelah narasi), tanpa MP4
 *   bun run video -- --sintesis-ulang   # abaikan cache narasi dan panggil Edge TTS lagi
 *   bun run video -- --versi 1.5.4      # menimpa versi dari berkas VERSION
 *   bun run video -- --tulis-docs       # juga menulis docs/*.vtt dan docs/video-operasional.html (dilacak git; untuk render final)
 *   bun run video -- --caption pop-on   # mode caption burn-in: sorot-kata (bawaan), pop-on, paint-on, roll-up
 *   bun run video -- --kurangi-gerak    # kamera, kursor, dan teks tanpa gerak besar (potong lalu tahan, pudar saja)
 *   bun run video -- --blur-gerak 3     # motion blur sub-frame (render N kali lebih lama)
 *   bun run video -- --tanpa-sfx        # tanpa efek suara prosedural
 *
 * Alur: skrip.json + docs/screenshots/manifest.json + docs/dokumen-formal.profil.json
 *   1. validasi (label kotak sorot harus ada di manifest; angka tanpa 'bacaan' ditolak)
 *   2. narasi: Microsoft Edge TTS per kalimat, dibekukan di .cache/video/narasi (git-ignored) dan dicatat
 *      di narasi-manifest.json (dilacak git: hash teks, suara, kecepatan, sha256 WAV). Kalimat yang teks,
 *      suara, dan kecepatannya tidak berubah dipakai dari cache tanpa memanggil layanan.
 *   3. awvd narasi -> caption.vtt/srt, kata.json (waktu kata), rencana audio (lint cps profil audiens)
 *   4. rencana adegan (waktu dari kata.json) + props; kotak sorot, kamera, kursor dari manifest (video/rencana.js)
 *   5. awvd sfx (efek suara prosedural) + awvd audio -> campuran.wav (narasi + efek, kenyaringan web)
 *   6. awvd render (H.264, kenyaringan web -16 LUFS, subtitle lunak, caption burn-in) -> out/video-panduan-operasional-vX.Y.Z.mp4;
 *      lalu remux -c copy TANPA stream subtitle (caption sudah dibakar; VTT terpisah) dan periksa dengan dokumen-formal-cek.mjs --mp4
 *   7. tulis sha256 dan salinan VTT ke out/; hanya dengan --tulis-docs: salin VTT ke docs/ (dilacak) dan bangun docs/video-operasional.html
 * MP4 tidak masuk git (out/ diabaikan). Tidak ada nomor, tanggal efektif, atau tanda tangan yang diisi di sini.
 */
import { parseArgs } from "node:util";
import { createHash } from "node:crypto";
import { existsSync, mkdirSync, readFileSync, writeFileSync, copyFileSync, rmSync, readdirSync } from "node:fs";
import { dirname, join, relative, resolve } from "node:path";
import { createRequire } from "node:module";

const VID = import.meta.dir;
const ALAT = resolve(VID, "..");
const AKAR = resolve(ALAT, "../..");
const AWVD = join(ALAT, "node_modules/awvd/scripts");
const CACHE = join(ALAT, ".cache/video");
const OUT = join(ALAT, "out");
const TANGKAP = join(AKAR, "docs/screenshots");

const { values: opt } = parseArgs({
  options: {
    versi: { type: "string" }, cek: { type: "boolean" }, "tanpa-render": { type: "boolean" },
    still: { type: "string", multiple: true }, "sintesis-ulang": { type: "boolean" },
    paralel: { type: "string" }, crf: { type: "string" }, dari: { type: "string" }, sampai: { type: "string" },
    "skala": { type: "string" }, draf: { type: "boolean" }, bantuan: { type: "boolean", short: "h" },
    "tulis-docs": { type: "boolean" }, caption: { type: "string" }, "kurangi-gerak": { type: "boolean" },
    "blur-gerak": { type: "string" }, "tanpa-sfx": { type: "boolean" }, "cache-segmen": { type: "boolean" },
    kecepatan: { type: "string" },
  },
});
if (opt.bantuan) { console.log(readFileSync(import.meta.path, "utf8").split("*/")[0].replace(/^#!.*\n\/\*\*?\n?/, "")); process.exit(0); }

const sha = (b) => createHash("sha256").update(b).digest("hex");
const bacaJson = (p) => JSON.parse(readFileSync(p, "utf8"));
const tulisJson = (p, o) => { mkdirSync(dirname(p), { recursive: true }); writeFileSync(p, JSON.stringify(o, null, 2) + "\n"); };
function gagal(pesan) { console.error("GAGAL: " + pesan); process.exit(1); }
function jalankan(cmd, { cwd = ALAT, diam = false } = {}) {
  const r = Bun.spawnSync(cmd, { cwd, stdout: diam ? "pipe" : "inherit", stderr: diam ? "pipe" : "inherit" });
  return { kode: r.exitCode, out: diam ? r.stdout.toString() : "", err: diam ? r.stderr.toString() : "" };
}
const detik = (f, fps) => f / fps;
const mmss = (s) => `${String(Math.floor(s / 60)).padStart(2, "0")}:${String(Math.round(s % 60)).padStart(2, "0")}`;

// ------------------------------------------------------------------ masukan
const versi = opt.versi ?? readFileSync(join(AKAR, "VERSION"), "utf8").trim();
if (!/^\d+\.\d+\.\d+$/.test(versi)) gagal(`versi tidak valid: ${versi}`);
const profil = bacaJson(join(AKAR, "docs/dokumen-formal.profil.json"));
const V = profil.video;
const [lebarV, tinggiV] = V.resolusi.split("x").map(Number);
if (lebarV !== 1920 || tinggiV !== 1080) gagal(`komposisi dirancang untuk 1920x1080, profil meminta ${V.resolusi}`);
const FPS = V.fps;
const manifest = bacaJson(join(TANGKAP, "manifest.json"));
const tangkapan = Object.fromEntries(manifest.tangkapan.map((t) => [t.id, t]));
const skrip = bacaJson(join(VID, "skrip.json"));
const NAMA = `video-panduan-operasional-v${versi}`;
// Public URL base of the MP4 and VTT, relative to the player page <base>/docs/video-operasional.html. The video is a
// STATIC file under <base>/assets/video/ served directly by the web server (native Content-Length and HTTP Range),
// because responses streamed through PHP on this host carry no Content-Length and the CDN in front cannot then
// answer Range requests from its cache (Safari requires Range for video). See docs/deployment-no-ssh.md.
const URL_VIDEO = "../assets/video/";

// ------------------------------------------------------------------ 1. validasi
function validasi() {
  const galat = [], peringatan = [];
  const ids = new Set(), babIds = new Set(skrip.bab.map((b) => b.id));
  for (const a of skrip.adegan) {
    if (ids.has(a.id)) galat.push(`adegan ganda: ${a.id}`);
    ids.add(a.id);
    if (!babIds.has(a.bab)) galat.push(`${a.id}: bab tidak dikenal ${a.bab}`);
    if (!a.kalimat?.length) galat.push(`${a.id}: tanpa kalimat`);
    if (a.jenis === "layar") {
      const t = tangkapan[a.layar];
      if (!t) { galat.push(`${a.id}: layar ${a.layar} tidak ada di manifest`); continue; }
      if (!existsSync(join(TANGKAP, t.berkas))) galat.push(`${a.id}: berkas ${t.berkas} tidak ada`);
      const labels = new Set(t.kotak.map((k) => k.label));
      const dupe = t.kotak.map((k) => k.label).filter((l, i, arr) => arr.indexOf(l) !== i);
      a.kalimat.forEach((k, i) => {
        const f = k.fokus;
        const daftar = f == null || f === "layar" ? [] : Array.isArray(f) ? f : [f];
        for (const l of daftar) {
          if (!labels.has(l)) galat.push(`${a.id}[${i}]: label kotak "${l}" tidak ada di ${a.layar}; tersedia: ${[...labels].join(" | ")}`);
          else if (dupe.includes(l)) peringatan.push(`${a.id}[${i}]: label "${l}" ganda di ${a.layar} (kotak pertama dipakai)`);
          else {
            const kt = t.kotak.find((q) => q.label === l);
            if (kt.w < 30 && kt.h < 30 && Math.max(kt.w, kt.h) < 22) peringatan.push(`${a.id}[${i}]: kotak "${l}" sangat kecil (${kt.w}x${kt.h}); cek apakah itu elemen yang dimaksud`);
          }
        }
      });
    }
    if (a.jenis === "bagian" && !(skrip.grup ?? []).some((g) => g.id === a.grup)) galat.push(`${a.id}: grup ${a.grup} tidak ada`);
    if (a.jenis === "daftar" || a.jenis === "peta") {
      for (const b of a.butir) if (b.kalimat >= a.kalimat.length) galat.push(`${a.id}: butir "${b.judul}" menunjuk kalimat ${b.kalimat} yang tidak ada`);
    }
    a.kalimat.forEach((k, i) => {
      if (/[<>]/.test(k.teks)) galat.push(`${a.id}[${i}]: karakter < atau > dilarang`);
      if (/\d/.test(k.bacaan ?? k.teks) && !k.bacaan) galat.push(`${a.id}[${i}]: angka tanpa 'bacaan' (tulis dengan huruf)`);
      if (k.bacaan && /\d/.test(k.bacaan)) galat.push(`${a.id}[${i}]: 'bacaan' masih memuat angka`);
    });
  }
  // logo salinan harus sama dengan logo aplikasi
  const asli = join(AKAR, "public/assets/images/brand-logo.png"), salinan = join(VID, "aset/brand-logo.png");
  if (sha(readFileSync(asli)) !== sha(readFileSync(salinan))) galat.push("aset/brand-logo.png berbeda dari public/assets/images/brand-logo.png; salin ulang dan perbarui sha256 di aset.json");
  if (manifest.versi_aplikasi && manifest.versi_aplikasi !== versi) peringatan.push(`manifest tangkapan layar versi ${manifest.versi_aplikasi} tetapi video dibangun untuk ${versi}: ambil ulang tangkapan layar (bun run tangkap) sebelum rilis`);
  return { galat, peringatan };
}
const cekV = validasi();
cekV.peringatan.forEach((p) => console.warn("peringatan: " + p));
if (cekV.galat.length) { cekV.galat.forEach((g) => console.error("galat: " + g)); gagal(`${cekV.galat.length} galat skrip`); }
console.log(`skrip valid: ${skrip.adegan.length} adegan, ${skrip.adegan.reduce((n, a) => n + a.kalimat.length, 0)} kalimat, versi ${versi}`);
if (opt.cek) process.exit(0);

// ------------------------------------------------------------------ 2. narasi (Edge TTS, dibekukan)
// Kecepatan -8% (bukan V.kecepatan "+0%" milik dokumen formal): dengan +0% 15 cue melewati 14 cps profil lansia (maks 15,5);
// dengan -8% dan satu kalimat dipecah semua cue lolos. Timpa lewat --kecepatan=... atau video.kecepatan_video di profil.
const SUARA = V.suara, KECEPATAN = opt.kecepatan ?? V.kecepatan_video ?? "-8%", NADA = "+0Hz";
const MODE_CAPTION = opt.caption ?? V.caption_mode ?? "sorot-kata";
if (!["pop-on", "sorot-kata", "paint-on", "roll-up"].includes(MODE_CAPTION)) gagal(`--caption tidak dikenal: ${MODE_CAPTION}`);
const KURANGI_GERAK = Boolean(opt["kurangi-gerak"] ?? V.kurangi_gerak ?? false);
const dirNarasi = join(CACHE, "narasi");
mkdirSync(dirNarasi, { recursive: true });
const manifestNarasiP = join(VID, "narasi-manifest.json");
const manifestLama = existsSync(manifestNarasiP) ? bacaJson(manifestNarasiP) : { entri: {} };
const kalimatDaftar = [];
for (const a of skrip.adegan) a.kalimat.forEach((k, i) => {
  const id = `${a.id}-${i + 1}`, ucap = k.bacaan ?? k.teks;
  const kunci = sha(JSON.stringify({ v: 1, suara: SUARA, kecepatan: KECEPATAN, nada: NADA, ucap })).slice(0, 20);
  kalimatDaftar.push({ id, adegan: a.id, ucap, kunci, wav: join(dirNarasi, `${kunci}.wav`) });
});

async function sintesis() {
  const perlu = kalimatDaftar.filter((k) => opt["sintesis-ulang"] || !existsSync(k.wav));
  if (!perlu.length) { console.log(`narasi: ${kalimatDaftar.length} kalimat dari cache beku (tanpa memanggil Edge TTS)`); return; }
  console.log(`narasi: ${perlu.length} dari ${kalimatDaftar.length} kalimat disintesis (Microsoft Edge TTS, suara ${SUARA}, kecepatan ${KECEPATAN})`);
  const berkasDaftar = join(CACHE, "sintesis-daftar.json");
  tulisJson(berkasDaftar, perlu.map((k) => ({ keluaran: k.wav.replace(/\.wav$/, ".mp3"), teks: k.ucap, suara: SUARA, kecepatan: KECEPATAN, nada: NADA })));
  const r = jalankan(["python3", join(VID, "sintesis-edge.py"), berkasDaftar]);
  if (r.kode !== 0) gagal("sintesis Edge TTS gagal (butuh paket python edge-tts dan akses internet ke layanan)");
  for (const k of perlu) {
    const mp3 = k.wav.replace(/\.wav$/, ".mp3");
    const c = jalankan(["ffmpeg", "-y", "-v", "error", "-i", mp3, "-ar", "48000", "-ac", "1", "-c:a", "pcm_s16le", k.wav], { diam: true });
    if (c.kode !== 0 || !existsSync(k.wav)) gagal(`ffmpeg gagal mengubah ${mp3}: ${c.err}`);
    rmSync(mp3);
  }
}
await sintesis();

function durasiWav(p) {
  const r = jalankan(["ffprobe", "-v", "error", "-show_entries", "format=duration", "-of", "csv=p=0", p], { diam: true });
  return Math.round(parseFloat(r.out) * 1000) / 1000;
}
const manifestBaru = {
  versi: 1,
  catatan: "Narasi dibekukan: WAV (48 kHz mono) tinggal di .cache/video/narasi (git-ignored); berkas ini mencatat hash agar render ulang dapat diperiksa. Teks, suara, dan kecepatan yang sama dipakai dari cache tanpa memanggil layanan. Jika cache hilang, sintesis ulang dapat menghasilkan audio yang sedikit berbeda (sha256 WAV tidak dijamin sama); bangun.mjs memperingatkannya.",
  layanan: "Microsoft Edge TTS (paket python edge-tts)", suara: SUARA, kecepatan: KECEPATAN, nada: NADA,
  label: "Suara narasi: sintetis (Microsoft Edge TTS)",
  entri: {},
};
const berubah = [];
for (const k of kalimatDaftar) {
  const wavSha = sha(readFileSync(k.wav));
  const lama = manifestLama.entri?.[k.id];
  if (lama && lama.kunci === k.kunci && lama.wavSha256 !== wavSha) berubah.push(k.id);
  manifestBaru.entri[k.id] = { kunci: k.kunci, teksSha256: sha(k.ucap), wavSha256: wavSha, durasiDetik: durasiWav(k.wav) };
}
tulisJson(manifestNarasiP, manifestBaru);
if (berubah.length) console.warn(`peringatan: ${berubah.length} kalimat dengan teks sama menghasilkan audio berbeda dari manifest (sintesis ulang): ${berubah.slice(0, 6).join(", ")}${berubah.length > 6 ? ", ..." : ""}`);

// ------------------------------------------------------------------ 3. awvd narasi
const naskah = {
  versi: 1, fps: FPS, bahasa: "id", klasifikasi: "publik", jenisKonten: "umum",
  catatan: "Dibangkitkan bangun.mjs dari skrip.json. Jangan disunting tangan.",
  ukuran: { lebar: lebarV, tinggi: tinggiV },
  audiens: ["umum", "lansia"], // profil paling ketat dipakai: cps 14 (lansia); ukuran teks komposisi memenuhi keduanya (lihat README)
  caption: { maksKarakter: 42, maksBaris: 2, tahanMaks: 1.2, mode: MODE_CAPTION, posisi: "bawah" },
  suara: { mesin: "berkas-beku", jedaAwal: 0.4, jedaKalimat: 0.4, jedaAdegan: 0.5 },
  penutur: { narator: { nama: "Narator", italik: false, label: false } },
  adegan: skrip.adegan.map((a) => ({
    id: a.id,
    ...(a.durasiMin ? { durasiMin: a.durasiMin } : {}),
    kalimat: a.kalimat.map((k, i) => {
      const e = kalimatDaftar.find((q) => q.id === `${a.id}-${i + 1}`);
      return { teks: k.teks, ...(k.bacaan ? { bacaan: k.bacaan } : {}), berkas: `narasi/${relative(dirNarasi, e.wav)}` };
    }),
  })),
};
const naskahP = join(CACHE, "naskah.json"), dirKeluaran = join(CACHE, "narasi-out");
tulisJson(naskahP, naskah);
rmSync(dirKeluaran, { recursive: true, force: true });
const nr = jalankan(["bun", join(AWVD, "narasi.mjs"), naskahP, "--out", dirKeluaran], { diam: true });
process.stdout.write(nr.out); process.stderr.write(nr.err);
if (nr.kode !== 0) {
  const lap = existsSync(join(dirKeluaran, "laporan.json")) ? bacaJson(join(dirKeluaran, "laporan.json")) : null;
  if (lap?.gagal?.length) lap.gagal.slice(0, 40).forEach((g) => console.error("lint gagal: " + (typeof g === "string" ? g : JSON.stringify(g))));
  gagal(`awvd narasi keluar dengan kode ${nr.kode}`);
}
const kata = bacaJson(join(dirKeluaran, "kata.json"));
const vtt = readFileSync(join(dirKeluaran, "caption.vtt"), "utf8");

// ------------------------------------------------------------------ 4. rencana adegan dan props
const DAHULU = 8; // kamera mulai bergerak sedikit sebelum kata pertama kalimat
const adegan = [];
for (const a of skrip.adegan) {
  const ka = kata.adegan.find((q) => q.id === a.id);
  if (!ka) gagal(`adegan ${a.id} tidak ada di kata.json`);
  const beats = a.kalimat.map((k, i) => {
    const kw = kata.kata.filter((w) => w.adegan === a.id && w.kalimat === i);
    if (!kw.length) gagal(`kalimat ${a.id}[${i}] tanpa kata di kata.json (cek nama bidang kalimat)`);
    return { kal: i, awal: Math.min(...kw.map((w) => w.mulaiFrame)), akhir: Math.max(...kw.map((w) => w.akhirFrame)) };
  });
  const rb = a.kalimat.map((k, i) => {
    const { teks, bacaan, ...aksi } = k;
    const mulai = i === 0 ? 0 : Math.max(1, beats[i].awal - DAHULU - ka.mulaiFrame);
    return { ...aksi, mulai, teks };
  });
  for (let i = 1; i < rb.length; i++) if (rb[i].mulai <= rb[i - 1].mulai) rb[i].mulai = rb[i - 1].mulai + 1;
  const { kalimat, ...sisa } = a;
  adegan.push({ ...sisa, mulai: ka.mulaiFrame, durasi: ka.durasiFrame, beat: rb });
}
const durasiFrame = kata.durasiFrame;
const bab = skrip.bab.map((b, i) => {
  const as = adegan.filter((a) => a.bab === b.id);
  const mulai = as[0].mulai, akhir = i + 1 < skrip.bab.length ? adegan.find((a) => a.bab === skrip.bab[i + 1].id).mulai : durasiFrame;
  return { ...b, mulai, akhir };
});
const idPakai = new Set(adegan.filter((a) => a.layar).map((a) => a.layar));
function ukuranPng(p) { // IHDR: lebar dan tinggi 4 byte big-endian pada offset 16 dan 20
  const b = readFileSync(p);
  if (b.length < 24 || b.readUInt32BE(0) !== 0x89504e47) gagal(`bukan PNG: ${p}`);
  return { lebar: b.readUInt32BE(16), tinggi: b.readUInt32BE(20) };
}
const props = {
  fps: FPS, versi, durasiFrame,
  gerak: KURANGI_GERAK ? "kurangiGerak" : "standar",
  captionMode: MODE_CAPTION,
  grup: skrip.grup,
  rencana: { bab, adegan },
  tangkapan: Object.fromEntries([...idPakai].map((id) => {
    const d = ukuranPng(join(TANGKAP, tangkapan[id].berkas));
    return [id, { berkas: tangkapan[id].berkas, viewport: tangkapan[id].viewport, kotak: tangkapan[id].kotak, lebarGambar: d.lebar, tinggiGambar: d.tinggi }];
  })),
  gambarAkar: "../../../docs/screenshots/",
  logo: "aset/brand-logo.png",
  organisasi: { induk: profil.organisasi.nama_induk, nama: profil.organisasi.nama },
  urlProduksi: profil.produk.url_produksi,
  vtt, kata,
  kredit: [
    `Portal Tautan Resmi, versi ${versi}`,
    "Dikembangkan oleh ahliweb.com",
    "Suara narasi: sintetis (Microsoft Edge TTS)",
    "Tangkapan layar: data contoh (fiktif)",
    "Dibuat dengan awvd (lisensi MIT)",
    "Logo: AhliWeb",
  ],
};
const propsP = join(CACHE, "props.json");
tulisJson(propsP, props);

// perencanaan murni (sama dengan yang dipakai komposisi): peristiwa untuk efek suara dan pemeriksaan laju kamera
const req = createRequire(import.meta.url);
globalThis.window = globalThis;
req(join(AWVD, "runtime.js")); // memasang helper global yang dibutuhkan kamera.js
const Kamera = req(join(AWVD, "kamera.js"));
const RV = req(join(VID, "rencana.js"));
const rencanaHitung = RV.hitung(props);
{
  let seg = 0, lewat = 0, adeganLewat = 0, lajuMaks = 0;
  for (const A of rencanaHitung.adegan) {
    if (!A.titikKamera) continue;
    const lj = Kamera.periksaLaju(A.titikKamera, { lebar: lebarV, tinggi: tinggiV, fps: FPS });
    seg += lj.segmen.length;
    const n = lj.segmen.filter((q) => q.peringatan.length).length;
    lewat += n; if (n) adeganLewat++;
    for (const q of lj.segmen) lajuMaks = Math.max(lajuMaks, q.lajuZoom);
  }
  console.log(`kamera: ${seg} segmen, ${lewat} melewati ambang laju zoom/pan di ${adeganLewat} adegan (zoom maks ${(lajuMaks * 100).toFixed(0)} %/detik; ambang ${(Kamera.ambang.zoomPerDetik * 100).toFixed(0)} %/detik, keputusan desain)${KURANGI_GERAK ? "; --kurangi-gerak aktif: potong lalu tahan" : "; gunakan --kurangi-gerak untuk penonton peka gerak"}`);
}

const ringkasBab = bab.map((b) => ({ id: b.id, judul: b.judul, mulai: b.mulai / FPS, akhir: b.akhir / FPS }));
console.log("durasi per bab:");
ringkasBab.forEach((b) => console.log(`  ${b.id} ${mmss(b.mulai)}  ${(b.akhir - b.mulai).toFixed(1).padStart(6)} s  ${b.judul}`));
console.log(`durasi total: ${(durasiFrame / FPS).toFixed(1)} s (${mmss(durasiFrame / FPS)}), ${durasiFrame} frame`);

// ------------------------------------------------------------------ 5. efek suara dan audio
// Efek prosedural awvd (tanpa sampel pihak ketiga), pelan di bawah narasi. Sejak awvd #187 (batas 3600 detik) satu WAV cukup.
const GAIN_SFX = { klik: -17, pop: -20, whoosh: -22, ding: -24 };
const rencanaAudioP = join(dirKeluaran, "rencana-audio.json");
const rencanaAudio = bacaJson(rencanaAudioP);
if (!opt["tanpa-sfx"]) {
  const dirSfx = join(CACHE, "sfx");
  rmSync(dirSfx, { recursive: true, force: true }); mkdirSync(dirSfx, { recursive: true });
  const sfxJson = join(dirSfx, "sfx.json"), wav = join(dirSfx, "sfx.wav");
  tulisJson(sfxJson, { fps: FPS, durasi: Math.floor(durasiFrame / FPS * 100) / 100, efek: rencanaHitung.peristiwa.map((e, i) => ({ frame: e.frame, jenis: e.jenis, gainDb: GAIN_SFX[e.jenis], seed: i + 1 })) });
  const sr = jalankan(["bun", join(AWVD, "sfx.mjs"), sfxJson, "--out", wav], { diam: true });
  if (sr.kode !== 0) gagal(`awvd sfx keluar dengan kode ${sr.kode}: ${sr.err}`);
  rencanaAudio.efek = [{ id: "sfx", berkas: wav, mulai: 0, gainDb: 0 }];
  const hitungJenis = {};
  for (const e of rencanaHitung.peristiwa) hitungJenis[e.jenis] = (hitungJenis[e.jenis] ?? 0) + 1;
  console.log(`efek suara: ${rencanaHitung.peristiwa.length} peristiwa (${Object.entries(hitungJenis).map(([j, n]) => `${j} ${n}`).join(", ")}) dalam satu berkas WAV`);
  tulisJson(rencanaAudioP, rencanaAudio);
}
const campuran = join(CACHE, "campuran.wav");
const ar = jalankan(["bun", join(AWVD, "audio.mjs"), rencanaAudioP, "--fps", String(FPS), "--out", campuran], { diam: true });
process.stdout.write(ar.out); process.stderr.write(ar.err);
if (ar.kode !== 0) gagal(`awvd audio keluar dengan kode ${ar.kode}`);

// ------------------------------------------------------------------ 6. render
const komposisi = join(VID, "index.html");
const opsiRender = [];
if (opt.paralel) opsiRender.push("--paralel", opt.paralel);
if (opt.crf) opsiRender.push("--crf", opt.crf);
if (opt.skala) opsiRender.push("--skala", opt.skala);
if (opt.draf) opsiRender.push("--tangkap", "jpeg");
if (opt["blur-gerak"]) opsiRender.push("--blur-gerak", opt["blur-gerak"]);
if (opt["cache-segmen"]) opsiRender.push("--cache-segmen");

if (opt.still?.length) {
  mkdirSync(join(OUT, "still"), { recursive: true });
  for (const n of opt.still) {
    const r = jalankan(["bun", join(AWVD, "render.mjs"), komposisi, "--props-file", propsP, "--still", String(n), "--out", join(OUT, "still", `f${String(n).padStart(6, "0")}.png`)]);
    if (r.kode !== 0) gagal(`render --still ${n} gagal`);
  }
  console.log(`still ditulis ke ${relative(AKAR, join(OUT, "still"))}`);
  process.exit(0);
}

// berkas luaran yang dilacak git (docs/*.vtt dan docs/video-operasional.html) ditulis HANYA dengan --tulis-docs
// (render final oleh orchestrator); tanpa itu draf hanya menulis ke out/ (diabaikan git).
const vttDocs = join(AKAR, `docs/${NAMA}.vtt`);
mkdirSync(OUT, { recursive: true });
const vttOut = join(OUT, `${NAMA}.vtt`);
writeFileSync(vttOut, vtt);
if (opt["tulis-docs"]) {
  writeFileSync(vttDocs, vtt);
  bangunPemutar();
  console.log(`VTT: ${relative(AKAR, vttDocs)}; pemutar: docs/video-operasional.html`);
} else console.log(`VTT draf: ${relative(AKAR, vttOut)} (docs/ tidak disentuh; pakai --tulis-docs untuk render final)`);
if (opt["tanpa-render"]) process.exit(0);

mkdirSync(OUT, { recursive: true });
const mp4 = join(OUT, `${NAMA}.mp4`);
const rr = jalankan(["bun", join(AWVD, "render.mjs"), komposisi, "--props-file", propsP, "--out", mp4,
  "--audio", campuran, "--kenyaringan", "web", "--subtitle", join(dirKeluaran, "caption.vtt"), "--bahasa", "ind",
  ...(opt.dari ? ["--dari", opt.dari] : []), ...(opt.sampai ? ["--sampai", opt.sampai] : []), ...opsiRender]);
if (rr.kode !== 0) gagal(`render gagal (kode ${rr.kode})`);
// Caption sudah dibakar ke video (karaoke) dan VTT disajikan terpisah (profil video.subtitle = "terpisah": pemutar lewat
// menu CC, transkrip, berkas .vtt). Stream subtitle lunak di MP4 membuat Safari dan VLC menampilkannya sekali lagi
// (caption dobel). Menandainya default=0 tidak mungkin: muxer MP4 ffmpeg selalu mengaktifkan trek pertama tiap jenis,
// sehingga trek subtitle tunggal tetap terbaca default=1 (dibuktikan 2026-12-07 dengan ffmpeg 6.1). Jadi stream subtitle
// dibuang lewat remux tanpa encode ulang, lalu diperiksa dengan pemeriksa dokumen formal.
{
  const sementara = mp4.replace(/\.mp4$/, ".remux.mp4");
  const rx = jalankan(["ffmpeg", "-y", "-v", "error", "-i", mp4, "-map", "0", "-map", "-0:s", "-c", "copy", "-movflags", "+faststart", sementara], { diam: true });
  if (rx.kode !== 0 || !existsSync(sementara)) gagal(`remux tanpa subtitle lunak gagal: ${rx.err}`);
  rmSync(mp4);
  copyFileSync(sementara, mp4);
  rmSync(sementara);
  const ck = jalankan(["bun", join(AKAR, "scripts/dokumen-formal-cek.mjs"), "--profil", join(AKAR, "docs/dokumen-formal.profil.json"), "--mp4", mp4], { diam: true });
  if (ck.kode !== 0) gagal(`pemeriksaan MP4 gagal:\n${ck.out}`);
  console.log("subtitle lunak: tidak ada di MP4, VTT terpisah (diperiksa dokumen-formal-cek.mjs --mp4)");
}
const hash = sha(readFileSync(mp4));
writeFileSync(join(OUT, `${NAMA}.mp4.sha256`), `${hash}  ${NAMA}.mp4\n`);
console.log(`MP4: ${relative(AKAR, mp4)}\nsha256: ${hash}`);

// ------------------------------------------------------------------ pemutar
function bangunPemutar() {
  const tpl = readFileSync(join(VID, "pemutar.template.html"), "utf8");
  const cues = [];
  for (const blok of vtt.split(/\r?\n\r?\n/)) {
    const m = blok.match(/(\d\d:)?(\d\d):(\d\d)\.(\d\d\d) --> (\d\d:)?(\d\d):(\d\d)\.(\d\d\d)\s*\n([\s\S]+)/);
    if (!m) continue;
    const t = (h, mm, ss, ms) => (h ? parseInt(h) : 0) * 3600 + parseInt(mm) * 60 + parseInt(ss) + parseInt(ms) / 1000;
    cues.push({ mulai: t(m[1], m[2], m[3], m[4]), akhir: t(m[5], m[6], m[7], m[8]), teks: m[9].replace(/<[^>]+>/g, "").replace(/\n/g, " ").trim() });
  }
  const babData = bab.map((b) => ({ id: b.id, judul: b.judul, ringkas: b.ringkas ?? "", mulai: Math.round(b.mulai / FPS * 100) / 100, akhir: Math.round(b.akhir / FPS * 100) / 100 }));
  const data = { versi, berkas: `${URL_VIDEO}${NAMA}.mp4`, vtt: `${URL_VIDEO}${NAMA}.vtt`, durasi: Math.round(durasiFrame / FPS * 100) / 100, bab: babData, cue: cues.map((c) => ({ ...c, mulai: Math.round(c.mulai * 1000) / 1000, akhir: Math.round(c.akhir * 1000) / 1000 })) };
  const esc = (s) => s.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;");
  const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, "0")}`;
  const bacaBab = (b) => cues.filter((c) => c.mulai >= b.mulai - 0.001 && c.mulai < b.akhir);
  const daftarBab = babData.map((b, i) => `<li><a href="${URL_VIDEO}${NAMA}.mp4#t=${b.mulai}" data-mulai="${b.mulai}" data-bab="${b.id}"><span class="no">${i === 0 ? "" : i}</span><span class="jd">${esc(b.judul)}</span><span class="wk">${fmt(b.mulai)}</span></a></li>`).join("\n          ");
  const transkrip = babData.map((b) => `<section id="tr-${b.id}"><h3>${esc(b.judul)} <small>(mulai ${fmt(b.mulai)})</small></h3><p>${bacaBab(b).map((c) => esc(c.teks)).join(" ")}</p></section>`).join("\n      ");
  const html = tpl
    .replaceAll("{{VERSI}}", versi).replaceAll("{{BERKAS_MP4}}", `${URL_VIDEO}${NAMA}.mp4`).replaceAll("{{BERKAS_VTT}}", `${URL_VIDEO}${NAMA}.vtt`)
    .replaceAll("{{DURASI}}", fmt(durasiFrame / FPS)).replaceAll("{{DAFTAR_BAB}}", daftarBab).replaceAll("{{TRANSKRIP}}", transkrip)
    .replaceAll("{{DATA_JSON}}", JSON.stringify(data).replace(/</g, "\\u003c"));
  writeFileSync(join(AKAR, "docs/video-operasional.html"), html);
}
