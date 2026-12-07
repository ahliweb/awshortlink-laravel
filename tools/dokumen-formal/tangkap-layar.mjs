#!/usr/bin/env bun
/**
 * Pengambil tangkap layar berulang untuk panduan PDF, SOP, dan video AW Shortlink.
 *
 * Mengambil setiap layar admin dan publik dari aplikasi yang sedang berjalan (BASE_URL) ke docs/screenshots/
 * dengan penamaan UI-NNN-nama.png, lalu menulis docs/screenshots/manifest.json (rute, peran, deskripsi,
 * dan kotak piksel elemen kunci untuk kotak sorotan video dan keterangan panduan).
 *
 * Prasyarat: aplikasi berjalan terhadap database uji terisolasi yang sudah diisi data SINTETIS
 * (lihat tools/dokumen-formal/README.md dan jalankan-lokal.sh). Skrip ini tidak menyentuh database;
 * ia hanya memakai peramban. Tidak ada unduhan jaringan saat tangkap: Chrome sistem dipakai
 * (/usr/bin/google-chrome atau CHROME_BIN) dan permintaan ke host luar diblokir.
 *
 * Lingkungan:
 *   BASE_URL                    default http://127.0.0.1:18080
 *   CHROME_BIN                  jalur Chrome/Chromium (default /usr/bin/google-chrome, lalu chromium)
 *   OUT_DIR                     default <repo>/docs/screenshots
 *   CAPTURE_PW                  kata sandi pengguna sintetis (diisi jalankan-lokal.sh; tidak dicetak)
 *   CAPTURE_TOTP_SECRET         rahasia TOTP akun demo non-produksi (kode dihitung di sini; tidak dicetak/ditulis)
 *   CAPTURE_OWNER_EMAIL/PW      akun demo pemilik platform (non-produksi)
 *   CAPTURE_APPROVER_EMAIL/PW   akun demo penyetuju keamanan independen (non-produksi)
 *
 * Tidak ada kata sandi, kode TOTP, atau token yang ditulis ke berkas atau dicetak; kolom kata sandi tampil
 * sebagai titik-titik dan kolom kode MFA dibiarkan kosong pada tangkapan formulir masuk.
 */
import { chromium } from "playwright-core";
import { createHmac } from "node:crypto";
import { existsSync, mkdirSync, readdirSync, rmSync, writeFileSync } from "node:fs";
import { dirname, join, resolve } from "node:path";
import { fileURLToPath } from "node:url";

const HERE = dirname(fileURLToPath(import.meta.url));
const REPO = resolve(HERE, "..", "..");
const BASE = (process.env.BASE_URL ?? "http://127.0.0.1:18080").replace(/\/+$/, "");
const OUT = resolve(process.env.OUT_DIR ?? join(REPO, "docs", "screenshots"));
const VERSI = (await Bun.file(join(REPO, "VERSION")).text()).trim();
const W = 1920;
const H = 1080;

const wajib = (nama) => {
  const v = process.env[nama];
  if (!v) {
    console.error(`Variabel lingkungan ${nama} wajib diisi (lihat jalankan-lokal.sh).`);
    process.exit(2);
  }
  return v;
};
const PW = wajib("CAPTURE_PW");
const TOTP_SECRET = wajib("CAPTURE_TOTP_SECRET");
const AKUN = {
  petugas: { email: "petugas.pemasaran@example.org", pw: PW, peran: "Petugas Pemasaran (contoh), peran Admin Unit" },
  admin: { email: "admin.utama@example.org", pw: PW, peran: "Admin Utama (contoh), peran Admin Utama" },
  penyetuju: { email: wajib("CAPTURE_APPROVER_EMAIL"), pw: wajib("CAPTURE_APPROVER_PW"), peran: "Penyetuju Keamanan Independen (akun demo), peran Penyetuju Tautan" },
  pemilik: { email: wajib("CAPTURE_OWNER_EMAIL"), pw: wajib("CAPTURE_OWNER_PW"), peran: "Pemilik Platform (akun demo), peran Pemilik Platform" },
};
const PERAN_TANPA_LOGIN = "Publik (tanpa masuk)";

// ---------------------------------------------------------------------------------------------------------
// Utilitas
// ---------------------------------------------------------------------------------------------------------
function base32(s) {
  const abjad = "ABCDEFGHIJKLMNOPQRSTUVWXYZ234567";
  let bits = "";
  for (const c of s.replace(/=+$/, "").toUpperCase()) bits += abjad.indexOf(c).toString(2).padStart(5, "0");
  const bytes = [];
  for (let i = 0; i + 8 <= bits.length; i += 8) bytes.push(parseInt(bits.slice(i, i + 8), 2));
  return Buffer.from(bytes);
}
function totp(rahasia, t = Date.now()) {
  const ctr = Buffer.alloc(8);
  ctr.writeBigUInt64BE(BigInt(Math.floor(t / 30000)));
  const h = createHmac("sha1", base32(rahasia)).update(ctr).digest();
  const o = h[h.length - 1] & 15;
  const n = ((h[o] & 0x7f) << 24) | (h[o + 1] << 16) | (h[o + 2] << 8) | h[o + 3];
  return String(n % 1_000_000).padStart(6, "0");
}
const tidur = (ms) => new Promise((r) => setTimeout(r, ms));
/** Tunggu sampai kode TOTP yang baru dihitung punya sisa umur cukup (mencegah kedaluwarsa di tengah kirim). */
async function kodeMfaSegar() {
  const sisa = 30000 - (Date.now() % 30000);
  if (sisa < 5000) await tidur(sisa + 300);
  return totp(TOTP_SECRET);
}

const CSS_STABIL = `
  *, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; scroll-behavior: auto !important; }
`;

const manifest = [];
const catatan = [];
const dibuat = new Set();

function cariChrome() {
  for (const p of [process.env.CHROME_BIN, "/usr/bin/google-chrome", "/usr/bin/google-chrome-stable", "/usr/bin/chromium", "/usr/bin/chromium-browser"]) {
    if (p && existsSync(p)) return p;
  }
  console.error("Chrome/Chromium tidak ditemukan. Set CHROME_BIN ke jalur peramban.");
  process.exit(2);
}

/** Konteks peramban: viewport tetap, lokal id-ID/WIB, host luar diblokir kecuali logo yang dipetakan ke server lokal. */
async function bukaKonteks(browser, { mobile = false } = {}) {
  const ctx = await browser.newContext({
    viewport: mobile ? { width: 390, height: 844 } : { width: W, height: H },
    deviceScaleFactor: mobile ? 2 : 1,
    isMobile: mobile,
    hasTouch: mobile,
    locale: "id-ID",
    timezoneId: "Asia/Jakarta",
    colorScheme: "light",
    reducedMotion: "reduce",
    userAgent: mobile
      ? "Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Mobile Safari/537.36"
      : "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36",
  });
  await ctx.route(/^https?:\/\//, async (route) => {
    const url = new URL(route.request().url());
    if (url.origin === new URL(BASE).origin) return route.continue();
    // Halaman memuat logo merek lewat alamat publik (BRAND_LOGO_URL / APP_URL); layani berkas logo yang sama dari
    // server lokal agar tampil tanpa jaringan luar.
    if (/brand-logo\.png$/.test(url.pathname)) {
      const r = await fetch(`${BASE}/buka/assets/images/brand-logo.png`).catch(() => null);
      if (r?.ok) return route.fulfill({ status: 200, contentType: "image/png", body: Buffer.from(await r.arrayBuffer()) });
    }
    return route.abort();
  });
  ctx.on("page", (p) => {
    p.on("dialog", (d) => d.accept());
    p.on("pageerror", (e) => catatan.push(`pageerror ${p.url()}: ${String(e).slice(0, 160)}`));
  });
  return ctx;
}

async function stabilkan(page) {
  await page.addStyleTag({ content: CSS_STABIL }).catch(() => {});
  await page.waitForLoadState("networkidle").catch(() => {});
  await page.evaluate(() => document.fonts?.ready).catch(() => {});
  await tidur(150);
}

async function buka(page, path) {
  const res = await page.goto(BASE + path, { waitUntil: "load" });
  await stabilkan(page);
  return res;
}

function ke(page, spec) {
  return typeof spec === "string" ? page.locator(spec).first() : spec.first();
}

/** Gulir sehingga elemen berada di tengah jendela lihat (bukan di bawah bilah atas). */
async function gulirKe(page, spec, blok = "start", offset = 90) {
  const loc = ke(page, spec);
  await loc.evaluate((el, o) => {
    const r = el.getBoundingClientRect();
    window.scrollTo(0, window.scrollY + r.top - o);
  }, offset);
  await tidur(120);
}

/**
 * Ambil satu tangkapan layar berukuran viewport penuh dan catat ke manifest.
 * boxes: { label: selektor|Locator } yang dihitung dari DOM; wajib 2 sampai 6 kotak yang tampak di dalam bingkai.
 */
async function ambil(page, { id, nama, rute, peran, deskripsi, boxes = {}, viewport = { w: W, h: H, dpr: 1 }, catatanKhusus }) {
  const berkas = `${id}-${nama}.png`;
  if (dibuat.has(berkas)) throw new Error(`Duplikat berkas ${berkas}`);
  dibuat.add(berkas);
  await stabilkan(page);
  await page.evaluate(() => document.activeElement?.blur?.()).catch(() => {});
  await page.mouse.move(60, 1072).catch(() => {});
  // Pada aplikasi, sidebar tidak menempel saat halaman digulir (html dan body sama-sama overflow-x:hidden).
  // Untuk tangkapan bergulir, sidebar digeser agar tetap memenuhi bingkai; dicatat di manifest (gulir_y).
  const gulirY = await page.evaluate(() => Math.round(window.scrollY)).catch(() => 0);
  if (gulirY > 0) await page.evaluate((y) => { const s = document.querySelector(".admin-sidebar"); if (s) s.style.transform = `translateY(${y}px)`; }, gulirY).catch(() => {});
  const kotak = [];
  for (const [label, spec] of Object.entries(boxes)) {
    const loc = ke(page, spec);
    const b = await loc.boundingBox().catch(() => null);
    if (!b) {
      catatan.push(`${berkas}: elemen "${label}" tidak ditemukan; dilewati`);
      continue;
    }
    const x = Math.max(0, b.x);
    const y = Math.max(0, b.y);
    const w = Math.min(viewport.w, b.x + b.width) - x;
    const h = Math.min(viewport.h, b.y + b.height) - y;
    if (w < 8 || h < 8) {
      catatan.push(`${berkas}: elemen "${label}" di luar bingkai; dilewati`);
      continue;
    }
    kotak.push({ label, x: Math.round(x), y: Math.round(y), w: Math.round(w), h: Math.round(h) });
  }
  if (kotak.length < 2) throw new Error(`${berkas}: kurang dari 2 kotak sorotan yang tampak (${kotak.length})`);
  if (kotak.length > 6) kotak.length = 6;
  await page.screenshot({ path: join(OUT, berkas), fullPage: false });
  const entri = {
    id: `${id}-${nama}`,
    berkas,
    rute,
    viewport: { lebar: viewport.w, tinggi: viewport.h, skala_piksel: viewport.dpr },
    peran,
    deskripsi,
    kotak,
  };
  if (gulirY > 0) entri.gulir_y = gulirY;
  if (catatanKhusus) entri.catatan = catatanKhusus;
  manifest.push(entri);
  console.log(`  [ok] ${berkas}  (${kotak.length} kotak)`);
}

/** Masuk lewat formulir sungguhan: selesaikan soal anti-spam, isi kata sandi dan kode MFA yang dihitung di sini. */
async function masuk(page, akun) {
  await buka(page, "/buka/admin/login");
  await isiFormulirMasuk(page, akun, { denganMfa: true });
  await Promise.all([page.waitForURL(/\/buka\/admin\/?(\?.*)?$/, { timeout: 20000 }), page.locator('button[type="submit"]').first().click()]);
  await stabilkan(page);
}

async function selesaikanSoal(page) {
  const teks = await page.locator("body").innerText();
  const m = /(\d+)\s*([+-])\s*(\d+)/.exec(teks);
  if (!m) throw new Error("Soal anti-spam tidak ditemukan di halaman masuk");
  const jawab = m[2] === "+" ? Number(m[1]) + Number(m[3]) : Number(m[1]) - Number(m[3]);
  await page.locator('input[name="captcha_answer"]').fill(String(jawab));
}

async function selesaikanSoalPublik(page) {
  const teks = await page.locator("body").innerText();
  const m = /(\d+)\s*([+-])\s*(\d+)/.exec(teks);
  if (!m) throw new Error("Soal anti-spam tidak ditemukan di formulir laporan");
  const jawab = m[2] === "+" ? Number(m[1]) + Number(m[3]) : Number(m[1]) - Number(m[3]);
  await page.locator('input[name="captcha_answer"]').fill(String(jawab));
}

async function isiFormulirMasuk(page, akun, { denganMfa, kataSandi } = {}) {
  await page.locator('input[name="email"]').fill(akun.email);
  await page.locator('input[name="password"]').fill(kataSandi ?? akun.pw);
  await selesaikanSoal(page);
  if (denganMfa) await page.locator('input[name="totp"]').fill(await kodeMfaSegar());
  await tidur(2300); // pengunci waktu anti-bot menolak kiriman < 2 detik setelah soal dimuat
}


function barisSlug(page, slug) {
  return page.locator("tr", { has: page.locator(`.mono:text-is("/buka/${slug}")`) }).first();
}

/** ID tautan dari DOM daftar tautan: tombol "Lihat QR" pada baris yang memuat slug. */
async function idTautan(page, slug) {
  await buka(page, `/buka/admin/links?q=${encodeURIComponent(slug)}`);
  const href = await barisSlug(page, slug).locator('a[href*="/qr"]').first().getAttribute("href");
  const m = /links\/([0-9a-f-]{36})\//.exec(href ?? "");
  if (!m) throw new Error(`ID tautan untuk slug ${slug} tidak ditemukan`);
  return m[1];
}

// ---------------------------------------------------------------------------------------------------------
// Alur tangkap
// ---------------------------------------------------------------------------------------------------------
mkdirSync(OUT, { recursive: true });
// LANGUAGE/LC_ALL membuat kolom tanggal Chrome tampil dd/mm/yyyy (format Indonesia), bukan mm/dd/yyyy.
const browser = await chromium.launch({
  executablePath: cariChrome(),
  args: ["--no-sandbox", "--lang=id-ID", "--font-render-hinting=none", "--disable-lcd-text"],
  env: { ...process.env, LANGUAGE: "id_ID:id", LC_ALL: "id_ID.UTF-8" },
});
const tanggalKedaluwarsa = (() => {
  const d = new Date(Date.now() + 86400000 * 30);
  return new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Jakarta" }).format(d); // YYYY-MM-DD
})();

try {
  // ======= A. Tamu: formulir masuk =======
  console.log("A. Formulir masuk");
  const tamu = await bukaKonteks(browser);
  const pTamu = await tamu.newPage();
  await buka(pTamu, "/buka/admin/login");
  await ambil(pTamu, {
    id: "UI-001", nama: "login", rute: "/buka/admin/login", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Halaman masuk panel admin: kolom email kerja, kata sandi, kode MFA 6 digit, soal hitung anti-spam, dan tombol Masuk Secara Aman.",
    boxes: { "Kolom email kerja": 'input[name="email"]', "Kolom kata sandi": 'input[name="password"]', "Kolom kode MFA": 'input[name="totp"]', "Soal anti-spam": 'input[name="captcha_answer"]', "Tombol Masuk Secara Aman": 'button[type="submit"]' },
  });
  await pTamu.locator('input[name="email"]').fill(AKUN.petugas.email);
  await pTamu.locator('input[name="password"]').fill(AKUN.petugas.pw);
  await selesaikanSoal(pTamu);
  await ambil(pTamu, {
    id: "UI-001", nama: "login-terisi", rute: "/buka/admin/login", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Formulir masuk setelah email dan kata sandi diisi (kata sandi tampil titik-titik) dan soal hitung dijawab; kolom kode MFA diisi dari aplikasi Authenticator saat masuk sungguhan (dikosongkan di tangkapan ini).",
    boxes: { "Kolom email kerja": 'input[name="email"]', "Kolom kata sandi": 'input[name="password"]', "Kolom kode MFA": 'input[name="totp"]', "Jawaban soal anti-spam": 'input[name="captcha_answer"]', "Tombol Masuk Secara Aman": 'button[type="submit"]' },
    catatanKhusus: "Kolom kode MFA sengaja kosong: tidak ada kode MFA yang ditulis ke tangkapan layar.",
  });
  // Percobaan gagal (kata sandi salah): pesan galat seragam dan sisa kesempatan.
  await pTamu.locator('input[name="password"]').fill("kata-sandi-salah-contoh");
  await tidur(2300);
  await Promise.all([pTamu.waitForLoadState("load"), pTamu.locator('button[type="submit"]').first().click()]);
  await stabilkan(pTamu);
  await ambil(pTamu, {
    id: "UI-001", nama: "login-gagal", rute: "/buka/admin/login", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Pesan galat seragam 'Email, kata sandi, atau kode MFA tidak valid' beserta sisa kesempatan sebelum akun/IP dikunci sementara 15 menit.",
    boxes: { "Pesan galat dan sisa kesempatan": 'text=Email, kata sandi, atau kode MFA tidak valid', "Kolom email kerja": 'input[name="email"]', "Kolom kata sandi": 'input[name="password"]' },
  });
  await tamu.close();

  // ======= B. Petugas Pemasaran =======
  console.log("B. Petugas Pemasaran");
  const ctxPetugas = await bukaKonteks(browser);
  const pPetugas = await ctxPetugas.newPage();
  await masuk(pPetugas, AKUN.petugas);
  await buka(pPetugas, "/buka/admin");
  await ambil(pPetugas, {
    id: "UI-002", nama: "dasbor-petugas", rute: "/buka/admin", peran: AKUN.petugas.peran,
    deskripsi: "Dasbor setelah masuk sebagai petugas unit: menu samping sesuai hak akses, tombol Buat Tautan, ringkasan tautan, dan tren kunjungan tautan milik sendiri.",
    boxes: { "Menu Buat Tautan (samping)": '.sidebar-link:has-text("Buat Tautan")', "Menu Daftar Tautan": '.sidebar-link:has-text("Daftar Tautan")', "Tombol Buat Tautan (atas)": ".topbar-btn-create", "Kartu ringkasan": ".stat-grid", "Tombol Keluar Sesi": ".sidebar-footer button" },
    catatanKhusus: "Pada v1.5.3 kartu Antrean Persetujuan menampilkan 0, grafik tren 0 klik, dan daftar tautan terpopuler kosong walau data ada (kueri dasbor berjalan tanpa konteks RLS); jangan dipakai untuk menjelaskan angka, hanya tata letak dan menu.",
  });
  await buka(pPetugas, "/buka/admin/links");
  await ambil(pPetugas, {
    id: "UI-003", nama: "links-petugas", rute: "/buka/admin/links", peran: AKUN.petugas.peran,
    deskripsi: "Daftar tautan sebagai petugas unit: hanya tautan yang dibuat sendiri tampil; ada pencarian, filter status dan visibilitas, serta tombol Tambah Tautan Baru.",
    boxes: { "Kolom pencarian": 'input[name="q"]', "Tombol Tambah Tautan Baru": ".card-header a.btn, a.btn:has-text('Tambah Tautan Baru')", "Tabel daftar tautan": ".table-wrap", "Filter": ".filter-card" },
  });

  // Formulir buat tautan: terisi lalu dikirim.
  await buka(pPetugas, "/buka/admin/links/create");
  await ambil(pPetugas, {
    id: "UI-004", nama: "create-link-kosong", rute: "/buka/admin/links/create", peran: AKUN.petugas.peran,
    deskripsi: "Formulir Buat Draf Tautan Pendek dalam keadaan kosong: judul, metode slug (otomatis atau manual), URL tujuan HTTPS, dan tanggal kedaluwarsa opsional.",
    boxes: { "Judul tautan": "#create-title", "Metode slug": 'input[name="slug_mode"]', "URL tujuan": "#create-destination", "Tanggal kedaluwarsa": "#create-expires-on" },
  });
  await pPetugas.locator("#create-title").fill("Pendaftaran Kelas Pelatihan Pelanggan (contoh)");
  await pPetugas.locator('input[name="slug_mode"][value="manual"]').check();
  await pPetugas.locator("#manual-slug-input").fill("kelas-ibu-hamil");
  await pPetugas.locator("#create-destination").fill("https://portal.example.go.id/kelas-ibu-hamil");
  await pPetugas.locator("#create-expires-on").fill(tanggalKedaluwarsa);
  await pPetugas.locator("#manual-slug-input").blur();
  await tidur(800);
  await ambil(pPetugas, {
    id: "UI-004", nama: "create-link", rute: "/buka/admin/links/create", peran: AKUN.petugas.peran,
    deskripsi: "Formulir Buat Tautan terisi dengan data contoh: judul, slug manual yang diperiksa ketersediaannya, URL tujuan HTTPS, dan tanggal kedaluwarsa (berlaku sampai 23.59 WIB pada tanggal itu).",
    boxes: { "Judul tautan": "#create-title", "Slug manual dan pemeriksaan ketersediaan": "#slug-manual-wrap", "URL tujuan": "#create-destination", "Tanggal kedaluwarsa": "#create-expires-on" },
  });
  await gulirKe(pPetugas, "#btn-submit-link", "center", 760);
  await ambil(pPetugas, {
    id: "UI-004", nama: "create-link-kirim", rute: "/buka/admin/links/create", peran: AKUN.petugas.peran,
    deskripsi: "Bagian bawah formulir Buat Tautan: pilihan visibilitas di direktori publik, kotak Terbitkan dan Aktifkan Sekarang, serta tombol Simpan dan Terbitkan Tautan.",
    boxes: { "Pilihan visibilitas": 'input[name="visibility"]', "Kotak terbitkan sekarang": 'input[name="publish_now"]', "Tombol Simpan dan Terbitkan": "#btn-submit-link", "Tombol Kembali ke Daftar": "a.btn:has-text('Kembali ke Daftar')" },
  });
  await Promise.all([pPetugas.waitForURL(/\/buka\/admin\/links/), pPetugas.locator("#btn-submit-link").click()]);
  await stabilkan(pPetugas);
  await ambil(pPetugas, {
    id: "UI-004", nama: "create-link-berhasil", rute: "/buka/admin/links?msg=...", peran: AKUN.petugas.peran,
    deskripsi: "Halaman daftar tautan setelah menyimpan: pesan konfirmasi bahwa tautan berisiko sedang diajukan ke antrean persetujuan peninjau independen.",
    boxes: { "Pesan konfirmasi": ".alert, .banner, [role='status'], [role='alert'], .status-banner", "Kolom pencarian": 'input[name="q"]', "Tabel daftar tautan": ".table-wrap" },
  });

  const idCuci = await idTautan(pPetugas, "promo-layanan");
  await buka(pPetugas, `/buka/admin/links/${idCuci}/qr`);
  await ambil(pPetugas, {
    id: "UI-007", nama: "qr-code", rute: "/buka/admin/links/{id}/qr", peran: AKUN.petugas.peran,
    deskripsi: "Pratinjau kode QR resmi bertanda logo merek untuk tautan /buka/promo-layanan, rincian tautan, serta tombol Unduh Gambar PNG dan Unduh Vektor SVG.",
    boxes: { "Kode QR": "svg", "Rincian tautan": "text=Rincian Tautan Singkat", "Tombol Unduh Gambar PNG": "a:has-text('Unduh Gambar PNG')", "Tombol Unduh Vektor SVG": "a:has-text('Unduh Vektor SVG')" },
  });

  await buka(pPetugas, "/buka/admin/approvals");
  await ambil(pPetugas, {
    id: "UI-006", nama: "approvals-petugas", rute: "/buka/admin/approvals", peran: AKUN.petugas.peran,
    deskripsi: "Antrean persetujuan bagi petugas unit: hanya item milik sendiri yang tampil, tanpa tombol setujui (tidak boleh menyetujui usulan sendiri).",
    boxes: { "Tab antrean dan status": ".filter-card ~ *:nth-child(1), a:has-text('Antrean Menunggu')", "Tabel antrean": ".table-wrap", "Kolom pencarian": 'input[name="q"]' },
  });

  await buka(pPetugas, "/buka/admin/settings");
  await ambil(pPetugas, {
    id: "UI-017", nama: "akses-dibatasi", rute: "/buka/admin/settings", peran: AKUN.petugas.peran,
    deskripsi: "Halaman Akses Dibatasi ketika petugas unit membuka Pengaturan yang bukan haknya; sistem menolak di sisi server (kode 403), bukan sekadar menyembunyikan menu.",
    boxes: { "Pesan akses ditolak": "main", "Menu samping": ".sidebar-nav", "Tombol Keluar Sesi": ".sidebar-footer button" },
  });
  await ctxPetugas.close();

  // ======= C. Penyetuju independen =======
  console.log("C. Penyetuju independen");
  const ctxPenyetuju = await bukaKonteks(browser);
  const pSetuju = await ctxPenyetuju.newPage();
  await masuk(pSetuju, AKUN.penyetuju);
  await buka(pSetuju, "/buka/admin/approvals");
  await ambil(pSetuju, {
    id: "UI-006", nama: "approvals", rute: "/buka/admin/approvals", peran: AKUN.penyetuju.peran,
    deskripsi: "Antrean persetujuan lengkap bagi peninjau independen: tab Antrean Menunggu, Tautan Aktif, dan Ditangguhkan; setiap item berisiko sedang atau tinggi punya klasifikasi risiko dan tombol Setujui dan Terbitkan.",
    boxes: { "Tab Antrean Menunggu": "a:has-text('Antrean Menunggu')", "Tab Tautan Aktif": "a:has-text('Tautan Aktif')", "Kolom klasifikasi risiko": "th:has-text('Klasifikasi Risiko')", "Tombol Setujui dan Terbitkan": "button:has-text('Setujui')", "Tabel antrean": ".table-wrap" },
  });
  // Tautan berisiko tinggi tanpa kedaluwarsa: peninjau wajib mengisi tanggal.
  const barisTinggi = barisSlug(pSetuju, "kuis-layanan");
  await gulirKe(pSetuju, barisTinggi, "start", 300);
  await barisTinggi.locator('input[type="date"]').fill(tanggalKedaluwarsa);
  await ambil(pSetuju, {
    id: "UI-006", nama: "approvals-tinggi", rute: "/buka/admin/approvals", peran: AKUN.penyetuju.peran,
    deskripsi: "Item berisiko tinggi tanpa tanggal kedaluwarsa: peninjau independen wajib mengisi tanggal kedaluwarsa (berlaku sampai 23.59 WIB) sebelum menekan Setujui dan Terbitkan.",
    boxes: { "Label risiko tinggi": barisTinggi.locator(".badge"), "Kolom tanggal kedaluwarsa": barisTinggi.locator('input[type="date"]'), "Tombol Setujui dan Terbitkan": barisTinggi.locator("button"), "Slug dan judul": barisTinggi.locator("td").first() },
  });
  await Promise.all([pSetuju.waitForURL(/msg=approved|msg=err/), barisTinggi.locator("button").first().click()]);
  await stabilkan(pSetuju);
  await ambil(pSetuju, {
    id: "UI-006", nama: "approvals-disetujui", rute: "/buka/admin/approvals?msg=approved", peran: AKUN.penyetuju.peran,
    deskripsi: "Antrean setelah satu tautan berisiko tinggi disetujui dan diterbitkan: pesan konfirmasi hijau dan item hilang dari antrean menunggu.",
    boxes: { "Pesan konfirmasi": ".alert, .banner, [role='status'], [role='alert'], .status-banner", "Tab Antrean Menunggu": "a:has-text('Antrean Menunggu')", "Tabel antrean": ".table-wrap" },
  });
  await ctxPenyetuju.close();

  // ======= D. Admin Utama (setuju mandiri) =======
  console.log("D. Admin Utama");
  const ctxAdmin = await bukaKonteks(browser);
  const pAdmin = await ctxAdmin.newPage();
  await masuk(pAdmin, AKUN.admin);
  await buka(pAdmin, "/buka/admin/approvals");
  const barisSendiri = barisSlug(pAdmin, "unduh-materi-promo");
  await ambil(pAdmin, {
    id: "UI-006", nama: "approvals-admin-sendiri", rute: "/buka/admin/approvals", peran: AKUN.admin.peran,
    deskripsi: "Admin Utama (dibebaskan dari pemisahan tugas sejak v1.5.0) melihat tombol Setujui dan Terbitkan pada usulannya sendiri yang berisiko sedang; peninjau lain tidak punya hak ini.",
    boxes: { "Item usulan sendiri": barisSendiri, "Tombol Setujui dan Terbitkan": barisSendiri.locator("button"), "Klasifikasi risiko": barisSendiri.locator(".badge"), "Tab Antrean Menunggu": "a:has-text('Antrean Menunggu')" },
  });
  await ctxAdmin.close();

  // ======= E. Pemilik platform =======
  console.log("E. Pemilik platform");
  const ctxPemilik = await bukaKonteks(browser);
  const p = await ctxPemilik.newPage();
  await masuk(p, AKUN.pemilik);
  const peran = AKUN.pemilik.peran;

  await buka(p, "/buka/admin");
  await ambil(p, {
    id: "UI-002", nama: "dashboard", rute: "/buka/admin", peran,
    deskripsi: "Dasbor ikhtisar untuk pemilik platform: menu lengkap, spanduk laporan masuk, kartu tautan aktif, antrean, integritas log audit, serta tren dan distribusi perangkat.",
    boxes: { "Menu samping": ".sidebar-nav", "Spanduk laporan masuk": "text=Terdapat", "Kartu ringkasan": ".stat-grid", "Tombol Buat Tautan": ".topbar-btn-create", "Grafik tren kunjungan": ".chart-card" },
    catatanKhusus: "Pada v1.5.3 kartu Antrean Persetujuan menampilkan 0, grafik tren 0 klik, dan daftar tautan terpopuler kosong walau data ada (kueri dasbor berjalan tanpa konteks RLS); jangan dipakai untuk menjelaskan angka, hanya tata letak dan menu.",
  });

  await buka(p, "/buka/admin/links");
  await ambil(p, {
    id: "UI-003", nama: "links", rute: "/buka/admin/links", peran,
    deskripsi: "Daftar semua tautan (pemilik melihat tautan semua pembuat) dengan slug, judul, URL tujuan, status, visibilitas, dan tombol Analitik, Buka, Edit, Hapus.",
    boxes: { "Kolom pencarian": 'input[name="q"]', "Tombol Tambah Tautan Baru": "a.btn:has-text('Tambah Tautan Baru')", "Kolom status": "th:has-text('Status')", "Tabel daftar tautan": ".table-wrap" },
  });
  // Baris edit sebaris (memperlihatkan tanggal kedaluwarsa).
  const barisWebinar = barisSlug(p, "registrasi-webinar");
  await barisWebinar.getByRole("button", { name: "Edit" }).first().click();
  await tidur(300);
  const formEdit = p.locator('form[action="/buka/admin/links/edit"]:visible').first();
  await gulirKe(p, formEdit, "start", 120);
  await ambil(p, {
    id: "UI-003", nama: "edit-link", rute: "/buka/admin/links", peran,
    deskripsi: "Formulir edit sebaris pada Daftar Tautan: slug, judul, URL tujuan, status, visibilitas, dan tanggal kedaluwarsa (untuk tautan aktif berisiko tinggi tanggal hanya boleh dimajukan).",
    boxes: { "Slug": formEdit.locator('input[name="slug"]'), "Judul": formEdit.locator('input[name="title"]'), "URL tujuan": formEdit.locator('input[name="destination_url"]'), "Status": formEdit.locator('select[name="status"]'), "Tanggal kedaluwarsa": formEdit.locator('input[type="date"]') },
  });

  await buka(p, "/buka/admin/approvals?tab=active");
  await ambil(p, {
    id: "UI-006", nama: "approvals-aktif", rute: "/buka/admin/approvals?tab=active", peran,
    deskripsi: "Tab Tautan Aktif pada Persetujuan: setiap tautan aktif punya tombol Tangguhkan Darurat untuk menghentikan tautan berbahaya seketika.",
    boxes: { "Tab Tautan Aktif": "a:has-text('Tautan Aktif')", "Tombol Tangguhkan Darurat": "button:has-text('Tangguhkan Darurat')", "Tabel tautan aktif": ".table-wrap" },
  });
  // Tangguhkan satu tautan (fiktif) agar status ditangguhkan dapat diperagakan.
  await Promise.all([p.waitForLoadState("load"), barisSlug(p, "kampanye-musim-ini").locator("button:has-text('Tangguhkan Darurat')").click()]);
  await stabilkan(p);
  await buka(p, "/buka/admin/approvals?tab=suspended");
  await ambil(p, {
    id: "UI-006", nama: "approvals-ditangguhkan", rute: "/buka/admin/approvals?tab=suspended", peran,
    deskripsi: "Tab Tautan Ditangguhkan: tautan yang dihentikan darurat tampil beserta tombol untuk mengaktifkan kembali setelah dinyatakan aman.",
    boxes: { "Tab Tautan Ditangguhkan": "a:has-text('Tautan Ditangguhkan')", "Tabel tautan ditangguhkan": ".table-wrap", "Kolom pencarian": 'input[name="q"]' },
  });

  await buka(p, "/buka/admin/analytics");
  await ambil(p, {
    id: "UI-010", nama: "analytics", rute: "/buka/admin/analytics", peran,
    deskripsi: "Analitik klik agregat: total klik, pengunjung terverifikasi, bot yang disaring, kepatuhan privasi k=10, dan statistik harian per tautan dengan tombol Analitik Detail.",
    boxes: { "Kartu ringkasan": ".stat-grid", "Kolom pencarian": 'input[name="q"]', "Tabel statistik harian": ".table-wrap", "Tombol Analitik Detail": "a:has-text('Analitik Detail')" },
  });
  await buka(p, `/buka/admin/links/${idCuci}/analytics`);
  await ambil(p, {
    id: "UI-010", nama: "detail-analytics", rute: "/buka/admin/links/{id}/analytics", peran,
    deskripsi: "Analitik detail satu tautan: total akses, pengunjung manusia, bot, pengunjung unik, serta sebaran sistem operasi, peramban, tipe perangkat, dan kota; tersedia ekspor CSV.",
    boxes: { "Tombol Kode QR": "a:has-text('Kode QR')", "Tombol Ekspor CSV": "a:has-text('Ekspor CSV')", "Kartu ringkasan": ".stat-grid", "Tombol Salin URL": "button:has-text('Salin')" },
  });

  await buka(p, "/buka/admin/audit");
  await ambil(p, {
    id: "UI-011", nama: "audit-trail", rute: "/buka/admin/audit", peran,
    deskripsi: "Log audit rantai hash SHA-256: status integritas VALID, tombol Verifikasi Ulang Rantai, pencarian, dan daftar peristiwa beserta hash.",
    boxes: { "Status integritas": "text=Status Integritas", "Tombol Verifikasi Ulang Rantai": "a:has-text('Verifikasi Ulang')", "Kolom pencarian": 'input[name="q"]', "Tabel peristiwa audit": ".table-wrap" },
  });

  await buka(p, "/buka/admin/users");
  await ambil(p, {
    id: "UI-012", nama: "user-management", rute: "/buka/admin/users", peran,
    deskripsi: "Manajemen pengguna: pencarian, filter peran dan status, tombol Tambah Petugas Baru, dan per akun tombol Edit dan Sandi, Nonaktifkan MFA, serta Tangguhkan.",
    boxes: { "Tombol Tambah Petugas Baru": "button:has-text('Tambah Petugas Baru')", "Kolom pencarian": 'input[name="q"]', "Filter peran dan status": ".filter-card", "Tombol Edit dan Sandi": "button:has-text('Edit & Sandi')", "Tabel pengguna": ".table-wrap" },
  });
  await p.locator("button:has-text('Tambah Petugas Baru')").click();
  await tidur(300);
  await p.locator("#nu-name").fill("Petugas Baru (contoh)");
  await p.locator("#nu-email").fill("petugas.baru@example.org");
  await gulirKe(p, "#create-user-card", "start", 90);
  await ambil(p, {
    id: "UI-012", nama: "user-add", rute: "/buka/admin/users", peran,
    deskripsi: "Formulir Daftarkan Akun Petugas Baru: nama, email kerja, unit organisasi, peran, kata sandi sementara, dan status MFA (diisi data contoh; kata sandi tidak ditampilkan).",
    boxes: { "Nama petugas": "#nu-name", "Email kerja": "#nu-email", "Unit organisasi": "#nu-unit", "Peran": '#create-user-card select[name="role_key"]', "Tombol simpan": '#create-user-card button[type="submit"]' },
  });

  await buka(p, "/buka/admin/units");
  await ambil(p, {
    id: "UI-013", nama: "unit-hierarchy", rute: "/buka/admin/units", peran,
    deskripsi: "Hierarki unit organisasi: akar organisasi, kantor pusat, divisi, dan cabang beserta pencarian dan formulir tambah unit.",
    boxes: { "Kolom pencarian": 'input[name="q"]', "Tabel hierarki unit": ".table-wrap", "Penomoran halaman": ".pagination" },
  });

  await buka(p, "/buka/admin/roles");
  await ambil(p, {
    id: "UI-014", nama: "rbac-roles", rute: "/buka/admin/roles", peran,
    deskripsi: "Peran RBAC: delapan peran bawaan beserta jumlah izin dan pengguna aktif, katalog 62 izin, dan mekanisme dual-control.",
    boxes: { "Kartu ringkasan": ".stat-grid", "Kolom pencarian": 'input[name="q"]', "Tabel peran": ".table-wrap" },
  });

  await buka(p, "/buka/admin/policies");
  await ambil(p, {
    id: "UI-015", nama: "abac-policies", rute: "/buka/admin/policies", peran,
    deskripsi: "Kebijakan ABAC deklaratif yang berlaku, antara lain pemisahan tugas pembuat dan penyetuju (POL-LINK-SOD) dan wajib MFA untuk hak istimewa.",
    boxes: { "Kartu ringkasan": ".stat-grid", "Kolom pencarian": 'input[name="q"]', "Tabel kebijakan": ".table-wrap" },
  });

  await buka(p, "/buka/admin/policies");
  await p.locator("#sim-url").fill("https://portal.example.go.id/survei-pelanggan");
  await Promise.all([p.waitForLoadState("load"), p.locator("button:has-text('Uji Simulasi')").click()]);
  await stabilkan(p);
  await gulirKe(p, "#sim-heading", "start", 90);
  await ambil(p, {
    id: "UI-015", nama: "abac-simulator", rute: "/buka/admin/policies#sim-heading", peran,
    deskripsi: "Kebijakan Akses, Simulator Evaluasi Tujuan Tautan: masukkan URL tujuan, tekan Uji Simulasi, lalu baca hasil kanonikalisasi, skema, aturan domain, dan tingkat risiko. Hanya-baca: tidak ada tautan yang dibuat.",
    boxes: { "Judul simulator": "#sim-heading", "Kolom URL tujuan yang diuji": "#sim-url", "Tombol Uji Simulasi": "button:has-text('Uji Simulasi')", "Hasil simulasi": "#sim-heading ~ div, section[aria-labelledby='sim-heading'] > div:last-child" },
  });

  await buka(p, "/buka/admin/access-inspector");
  // Sejak v1.5.5 (#84/#101) Inspektur Akses adalah formulir POST sisi server yang mengevaluasi izin sungguhan.
  await p.selectOption("#insp-perm", "links.create_draft");
  await Promise.all([p.waitForLoadState("networkidle"), p.locator("button:has-text('Periksa Hak Akses')").click()]);
  await p.locator('section[aria-labelledby="insp-verdict"]').waitFor();
  await ambil(p, {
    id: "UI-016", nama: "access-inspector", rute: "/buka/admin/access-inspector", peran,
    deskripsi: "Inspektur akses efektif: pilih pengguna subjek dan hak akses, tekan Periksa Hak Akses, lalu baca keputusan IZINKAN atau TOLAK beserta alasan, peran, cakupan unit, jejak ABAC, dan ringkasan RLS. Setiap pemeriksaan tercatat di log audit.",
    boxes: { "Pengguna subjek": "#insp-subject", "Pilihan hak akses": "#insp-perm", "Tombol Periksa Hak Akses": "button:has-text('Periksa Hak Akses')", "Hasil keputusan akses": 'section[aria-labelledby="insp-verdict"]' },
  });

  for (const [tab, nama, deskripsi, boxes] of [
    ["domains", "settings-ops", "Pengaturan, tab Aturan Domain Tujuan: daftar domain yang diizinkan beserta tingkat risiko dan kebijakan pemisahan tugas, serta formulir menambah aturan.", { "Tab Aturan Domain": "a:has-text('Aturan Domain Tujuan')", "Kolom pencarian": 'input[name="q"]', "Tabel aturan domain": ".table-wrap" }],
    ["csv", "settings-csv", "Pengaturan, tab Impor dan Ekspor CSV: ekspor seluruh tautan resmi ke berkas CSV dan struktur kolom impor yang didukung.", { "Tab Impor dan Ekspor CSV": "a:has-text('Impor & Ekspor CSV')", "Tombol Unduh Berkas CSV": "a:has-text('Unduh Berkas CSV')", "Struktur kolom": "text=Struktur Kolom" }],
  ]) {
    await buka(p, `/buka/admin/settings?tab=${tab}`);
    await ambil(p, { id: "UI-017", nama, rute: `/buka/admin/settings?tab=${tab}`, peran, deskripsi, boxes });
  }


  // ---- Kunci API (v1.5.7): buat, rahasia tampil sekali, daftar dengan kolom Pemilik, cabut dengan alasan ----
  await buka(p, "/buka/admin/settings?tab=api");
  await p.locator('input[name="name"]').fill("Integrasi Sistem CRM (contoh)");
  await gulirKe(p, "text=Buat Kunci API Baru", "start", 90);
  await ambil(p, {
    id: "UI-017", nama: "api-buat-formulir", rute: "/buka/admin/settings?tab=api", peran,
    deskripsi: "Pengaturan, tab Kunci API REST: formulir Buat Kunci API Baru dengan nama sistem terintegrasi, masa berlaku (hari), dan tombol Generate Kunci API.",
    boxes: { "Nama sistem atau aplikasi": 'input[name="name"]', "Masa berlaku (hari)": 'input[name="valid_days"]', "Tombol Generate Kunci API": "button:has-text('Generate Kunci API')" },
  });
  await Promise.all([p.waitForLoadState("load"), p.locator("button:has-text('Generate Kunci API')").click()]);
  await stabilkan(p);
  await ambil(p, {
    id: "UI-017", nama: "api-kunci-baru", rute: "/buka/admin/settings/api-keys/create", peran,
    deskripsi: "Halaman Kunci API berhasil dibuat: rahasia kunci (token acak sintetis) hanya tampil sekali, dengan peringatan menyalin sekarang dan tombol kembali ke daftar. Setelah halaman ditutup, kunci tidak dapat dilihat lagi.",
    boxes: { "Judul Kunci API berhasil dibuat": "h3:has-text('Kunci API berhasil dibuat')", "Peringatan tampil sekali": "text=Salin sekarang.", "Rahasia kunci": "#api-key-secret", "Tombol kembali ke daftar Kunci API": "a:has-text('Kembali ke daftar Kunci API')" },
    catatanKhusus: "Token pada tangkapan ini acak dan sintetis, dibuat pada database tangkap yang dibuang setelah selesai; bukan kunci produksi.",
  });
  await buka(p, "/buka/admin/settings?tab=api");
  await p.locator('input[name="name"]').fill("Uji coba lama (contoh)");
  await Promise.all([p.waitForLoadState("load"), p.locator("button:has-text('Generate Kunci API')").click()]);
  await buka(p, "/buka/admin/settings?tab=api");
  await ambil(p, {
    id: "UI-017", nama: "settings-api", rute: "/buka/admin/settings?tab=api", peran,
    deskripsi: "Pengaturan, tab Kunci API REST v1: daftar kunci dengan kolom Nama, Pemilik, Prefix Kunci, Batas Laju, Kedaluwarsa, dan Pencabutan (kolom alasan dan tombol Cabut per kunci). Akun global melihat semua kunci; akun lain hanya kunci miliknya. Token tidak ditampilkan.",
    boxes: { "Tab Kunci API": "a:has-text('Kunci API REST')", "Kolom Pemilik": "th:has-text('Pemilik')", "Prefix kunci": ".table-wrap .mono", "Kolom Pencabutan": "th:has-text('Pencabutan')", "Tombol Cabut": "button:has-text('Cabut')" },
  });
  const barisUji = p.locator("tr", { hasText: "Uji coba lama (contoh)" }).first();
  await barisUji.locator('input[name="reason"]').fill("Kunci uji coba tidak dipakai lagi");
  await ambil(p, {
    id: "UI-017", nama: "api-cabut", rute: "/buka/admin/settings?tab=api", peran,
    deskripsi: "Mencabut kunci API: alasan wajib diisi pada baris kunci (minimal 5 karakter, tanpa jendela konfirmasi lain), lalu tombol Cabut ditekan. Pencabutan tercatat di log audit.",
    boxes: { "Baris kunci yang dicabut": barisUji, "Kolom alasan pencabutan": barisUji.locator('input[name="reason"]'), "Tombol Cabut": barisUji.locator("button:has-text('Cabut')") },
  });
  await Promise.all([p.waitForURL(/msg=/), barisUji.locator("button:has-text('Cabut')").click()]);
  await stabilkan(p);
  await ambil(p, {
    id: "UI-017", nama: "api-dicabut", rute: "/buka/admin/settings?tab=api&msg=revoked", peran,
    deskripsi: "Setelah kunci dicabut: banner konfirmasi 'Kunci API berhasil dicabut' dan kunci itu hilang dari daftar kunci aktif.",
    boxes: { "Banner konfirmasi pencabutan": "text=Kunci API berhasil dicabut", "Tabel kunci API": ".table-wrap", "Tab Kunci API": "a:has-text('Kunci API REST')" },
  });

  // ---- Kesehatan sistem, penuh: bagian atas lalu rincian isolasi peran database ----
  await buka(p, "/buka/admin/settings?tab=health");
  await ambil(p, {
    id: "UI-017", nama: "settings-health", rute: "/buka/admin/settings?tab=health", peran,
    deskripsi: "Pengaturan, tab Kesehatan Sistem dan RLS (bagian atas): status postur sistem dan tabel pemeriksaan postur keamanan PostgreSQL RLS.",
    boxes: { "Tab Kesehatan Sistem": "a:has-text('Kesehatan Sistem')", "Status postur sistem": "text=Status Postur Sistem", "Tabel pemeriksaan postur": ".table-wrap" },
  });
  await gulirKe(p, "text=Rincian Isolasi Peran Database", "start", 90);
  await ambil(p, {
    id: "UI-017", nama: "settings-health-rincian", rute: "/buka/admin/settings?tab=health", peran,
    deskripsi: "Pengaturan, tab Kesehatan Sistem (bagian bawah): rincian isolasi peran database (peran aplikasi bukan pemilik tabel dan tanpa BYPASSRLS).",
    boxes: { "Rincian isolasi peran database": "text=Rincian Isolasi Peran Database", "Tabel rincian peran": ".table-wrap >> nth=-1" },
  });

  await buka(p, "/buka/admin/reports");
  await ambil(p, {
    id: "UI-018", nama: "admin-reports", rute: "/buka/admin/reports", peran,
    deskripsi: "Laporan masuk dari masyarakat: hitungan per status, filter, dan tabel laporan beserta penyebab (phishing, salah sasaran, tautan rusak), kontak pelapor, dan tombol Triase Laporan.",
    boxes: { "Hitungan laporan per status": ".stat-grid", "Filter pencarian": "form:has(button:has-text('Cari & Filter'))", "Tabel laporan": ".table-wrap", "Tombol Triase Laporan": "button:has-text('Triase Laporan'), a:has-text('Triase Laporan')" },
  });
  await ctxPemilik.close();

  // ======= E2. Penyetuju independen: antrean permintaan peran sensitif (terisi) =======
  console.log("E2. Antrean permintaan peran");
  const ctxAntrean = await bukaKonteks(browser);
  const pAntrean = await ctxAntrean.newPage();
  await masuk(pAntrean, AKUN.penyetuju);
  await buka(pAntrean, "/buka/admin/roles");
  const antrean = pAntrean.locator("h3:has-text('Permintaan Peran Menunggu Persetujuan')").first();
  await antrean.waitFor({ timeout: 5000 });
  await gulirKe(pAntrean, antrean, "start", 90);
  await ambil(pAntrean, {
    id: "UI-014", nama: "rbac-roles-antrean", rute: "/buka/admin/roles", peran: AKUN.penyetuju.peran,
    deskripsi: "Peran dan Hak Akses: antrean Permintaan Peran Menunggu Persetujuan yang terisi. Pemberian peran sensitif baru berlaku setelah pihak kedua memutuskan; penyetuju mengisi alasan (wajib bila menolak) lalu menekan Setujui atau Tolak. Pemohon dan pengguna target tidak dapat memutuskan permintaannya sendiri.",
    boxes: { "Judul antrean permintaan peran": antrean, "Tabel permintaan peran": "table:has(caption:has-text('permintaan pemberian peran'))", "Kolom alasan keputusan": 'input[name="reason"]', "Tombol Setujui": "button:has-text('Setujui')", "Tombol Tolak": "button:has-text('Tolak')" },
  });
  await ctxAntrean.close();

  // ======= F. Publik =======
  console.log("F. Publik");
  const ctxPub = await bukaKonteks(browser);
  const pub = await ctxPub.newPage();
  await buka(pub, "/buka/");
  await ambil(pub, {
    id: "UI-008", nama: "public-home", rute: "/buka/", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Beranda publik portal tautan: kotak pencarian tautan resmi, daftar tautan publik terverifikasi dengan tombol Buka Tautan dan Laporkan, serta menu Laporkan Penyalahgunaan.",
    boxes: { "Kotak pencarian": 'input[type="search"], input[name="q"]', "Tombol Cari Tautan": "button:has-text('Cari Tautan')", "Tombol Buka Tautan": "a:has-text('Buka Tautan')", "Tombol Laporkan": "a:has-text('Laporkan')", "Menu Laporkan Penyalahgunaan": "a:has-text('Laporkan Penyalahgunaan')" },
  });
  await buka(pub, "/buka/?q=promo");
  await ambil(pub, {
    id: "UI-008", nama: "public-search", rute: "/buka/?q=...", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Hasil pencarian di beranda publik untuk kata kunci 'promo': hanya tautan yang cocok yang tampil, lengkap dengan tujuan resmi yang aman.",
    boxes: { "Kotak pencarian": 'input[type="search"], input[name="q"]', "Tombol Cari Tautan": "button:has-text('Cari Tautan')", "Hasil pencarian": "a:has-text('Buka Tautan')" },
  });

  // Halaman pengalihan (tampil sekejap bagi pengunjung peramban); skrip pengalih dicabut agar dapat difoto.
  await pub.route(`${BASE}/buka/promo-layanan`, async (route) => {
    const r = await route.fetch({ maxRedirects: 0 });
    let body = await r.text();
    body = body.replace(/<script[\s\S]*?<\/script>/gi, "").replace(/<meta[^>]+http-equiv="refresh"[^>]*>/gi, "");
    await route.fulfill({ response: r, body });
  });
  await buka(pub, "/buka/promo-layanan");
  await pub.unroute(`${BASE}/buka/promo-layanan`);
  await ambil(pub, {
    id: "UI-009", nama: "halaman-pengalihan", rute: "/buka/{slug}", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Halaman perantara yang dilihat masyarakat saat membuka tautan pendek resmi: menyebut tautan resmi organisasi dan tujuan, lalu mengalihkan otomatis sekitar satu detik.",
    boxes: { "Logo dan label Tautan Resmi Terverifikasi": "text=Tautan Resmi Terverifikasi", "Judul tautan": "h1, h2", "Tombol Lanjutkan ke Tujuan": "a:has-text('Lanjutkan ke Tujuan'), button:has-text('Lanjutkan ke Tujuan')", "Catatan statistik layanan": "text=Untuk statistik layanan" },
    catatanKhusus: "Skrip pengalih otomatis dicabut hanya pada saat pengambilan agar halaman dapat difoto; di penggunaan nyata halaman ini hilang dalam sekitar satu detik.",
  });

  await buka(pub, "/buka/tautan-yang-tidak-ada");
  await ambil(pub, {
    id: "UI-009", nama: "status-page", rute: "/buka/{slug}", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Halaman status tautan tidak ditemukan (404) yang aman: tidak membocorkan tujuan pribadi dan mengarahkan pengguna kembali ke beranda atau menu Laporkan.",
    boxes: { "Judul status 404": "h1, h2", "Kotak pencarian tautan": 'input[type="search"], input[name="q"]', "Pesan tidak ada tautan yang cocok": "text=Tidak ada tautan resmi yang cocok dengan pencarian." },
    catatanKhusus: "Tautan yang tidak ada, ditangguhkan, atau kedaluwarsa tampil sama (404) kepada publik; halaman ini tidak membedakan sebabnya.",
  });
  await buka(pub, "/buka/laporan");
  await ambil(pub, {
    id: "UI-018", nama: "abuse-report", rute: "/buka/laporan", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Halaman Laporkan Penyalahgunaan Tautan Pendek: Langkah 1 mencari tautan bermasalah, Langkah 2 mengisi formulir laporan.",
    boxes: { "Kolom pencarian tautan": 'input[type="search"], input[name="q"]', "Tombol Cari Tautan": "button:has-text('Cari Tautan')", "Menu Laporkan Penyalahgunaan": "a:has-text('Laporkan Penyalahgunaan')" },
  });
  await buka(pub, "/buka/laporan?q=promo");
  await pub.locator('a:has-text("Laporkan Tautan Ini"), button:has-text("Laporkan Tautan Ini")').first().click();
  await tidur(500);
  await pub.locator('input[name="category"][value="inaccurate_target"]').check();
  await pub.locator('textarea[name="description"]').fill("Judul tautan tidak sesuai dengan isi halaman tujuan (contoh laporan untuk panduan).");
  await pub.locator('input[name="reporter_contact"]').fill("warga.contoh@example.org");
  await selesaikanSoalPublik(pub);
  await gulirKe(pub, "text=Tautan / Slug yang Dilaporkan", "start", 40);
  await ambil(pub, {
    id: "UI-018", nama: "abuse-report-form", rute: "/buka/laporan", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Langkah 2 formulir Laporkan Penyalahgunaan: slug yang dilaporkan, pilihan penyebab, uraian masalah, kontak pelapor (opsional), soal hitung anti-spam, dan tombol Kirim Laporan.",
    boxes: { "Slug yang dilaporkan": 'input[name="slug_reported"]', "Pilihan penyebab laporan": 'input[name="category"]', "Uraian masalah": 'textarea[name="description"]', "Soal hitung anti-spam": 'input[name="captcha_answer"]', "Tombol Kirim Laporan": "button:has-text('Kirim Laporan')" },
  });
  await tidur(2300);
  await Promise.all([pub.waitForURL(/msg=/), pub.locator("button:has-text('Kirim Laporan')").first().click()]);
  await stabilkan(pub);
  await ambil(pub, {
    id: "UI-018", nama: "abuse-report-terkirim", rute: "/buka/laporan?msg=reported", peran: PERAN_TANPA_LOGIN,
    deskripsi: "Konfirmasi setelah laporan terkirim: nomor laporan dan pesan bahwa tim administrator akan menindaklanjuti.",
    boxes: { "Kotak konfirmasi laporan terkirim": "text=Laporan Pengaduan Berhasil Dikirim", "Pencarian tautan (Langkah 1)": "text=Langkah 1", "Menu Beranda Direktori": "a:has-text('Beranda Direktori')" },
  });

  // Ponsel
  const ctxHp = await bukaKonteks(browser, { mobile: true });
  const hp = await ctxHp.newPage();
  await buka(hp, "/buka/");
  await ambil(hp, {
    id: "UI-008", nama: "public-mobile", rute: "/buka/", peran: PERAN_TANPA_LOGIN,
    viewport: { w: 390, h: 844, dpr: 2 },
    deskripsi: "Beranda publik di layar ponsel (390x844, skala piksel 2): menu, kotak pencarian, dan daftar tautan tersusun satu kolom.",
    boxes: { "Kotak pencarian": 'input[type="search"], input[name="q"]', "Tombol Cari Tautan": "button:has-text('Cari Tautan')", "Judul beranda": "h1, h2" },
  });
  await ctxHp.close();
  await ctxPub.close();
} finally {
  await browser.close();
}

// ---------------------------------------------------------------------------------------------------------
// Manifest dan pembersihan
// ---------------------------------------------------------------------------------------------------------
const urut = (a, b) => a.berkas.localeCompare(b.berkas);
manifest.sort(urut);
writeFileSync(
  join(OUT, "manifest.json"),
  JSON.stringify(
    {
      versi_aplikasi: VERSI,
      dibuat_oleh: "tools/dokumen-formal/tangkap-layar.mjs",
      data: "sintetis (pengguna fiktif, surel example.org, alamat IP rentang dokumentasi 203.0.113.0/24)",
      viewport_default: { lebar: W, tinggi: H, skala_piksel: 1 },
      catatan_koordinat: "kotak.x, y, w, h dalam piksel pada bingkai tangkapan layar (viewport; untuk ponsel dalam piksel CSS 390x844, gambar berukuran dua kali)",
      tangkapan: manifest,
    },
    null,
    2,
  ) + "\n",
);
console.log(`\n${manifest.length} tangkapan layar, manifest: ${join(OUT, "manifest.json")}`);
if (catatan.length) {
  console.log("Catatan:");
  for (const c of catatan) console.log(" -", c);
}
