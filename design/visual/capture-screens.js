/*
 * Captures PNG screenshots of every prototype screen (desktop 1440 px and
 * mobile 360 px). Regenerate with:
 *   node design/visual/capture-screens.js
 * Requires Playwright with the pre-installed Chromium (no network needed).
 * Output: design/visual/desktop-1440/*.png and design/visual/mobile-360/*.png
 * The prototype uses fictitious data only; see design/prototype/README.md.
 */
const { chromium } = require("playwright");
const path = require("path");
const fs = require("fs");

const ROOT = path.resolve(__dirname, "..", "prototype");
const INDEX = "file://" + path.join(ROOT, "index.html");
const OUT = path.resolve(__dirname);

// [id, slug-title, hash, persona (optional), action (optional), {modal: true} (optional)]
const SCREENS = [
  ["01-peta-layar", "Peta layar prototipe", "#/"],
  ["02-dasbor", "Dasbor (UI-001)", "#/dashboard"],
  ["03-tautan-daftar", "Daftar tautan (UI-002)", "#/links"],
  ["04-tautan-memuat", "Daftar tautan — state memuat", "#/links?state=loading"],
  ["05-tautan-kosong", "Daftar tautan — state kosong", "#/links?state=empty"],
  ["06-tautan-galat", "Daftar tautan — state galat", "#/links?state=error"],
  ["07-tautan-editor-lingkup", "Daftar tautan — editor (lingkup unit)", "#/links", "p-editor"],
  ["08-tautan-baru", "Buat tautan (UI-003)", "#/links/new"],
  ["09-tautan-baru-galat", "Buat tautan — galat validasi", "#/links/new", null, "submit-empty"],
  ["10-tautan-ubah", "Ubah tautan — slug terkunci (UI-003)", "#/links/lnk-promo62/edit"],
  ["11-tautan-detail", "Detail tautan (UI-004)", "#/links/lnk-promo62"],
  ["12-tautan-versi", "Detail — riwayat versi destinasi", "#/links/lnk-promo62?tab=versions"],
  ["13-tautan-qr-tab", "Detail — tab QR", "#/links/lnk-promo62?tab=qr"],
  ["14-tautan-audit-tab", "Detail — tab audit", "#/links/lnk-promo62?tab=audit"],
  ["15-tautan-ditangguhkan", "Detail — tautan ditangguhkan", "#/links/lnk-hoaks"],
  ["16-tautan-diajukan", "Detail — tautan menunggu tinjauan", "#/links/lnk-katalog"],
  ["17-dialog-tangguhkan", "Dialog konfirmasi tangguhkan (berketik)", "#/links/lnk-kampanye-wa", null, "suspend", { modal: true }],
  ["18-qr", "Kode QR (UI-005)", "#/qr/lnk-promo62"],
  ["19-analitik", "Analitik agregat (UI-006)", "#/analytics"],
  ["20-analitik-tautan", "Analitik — per tautan", "#/analytics?link=lnk-promo62"],
  ["21-analitik-analis", "Analitik — analis (ekspor dibatasi)", "#/analytics", "p-analyst"],
  ["22-tinjauan", "Antrean tinjauan (UI-007)", "#/review", "p-approver"],
  ["23-tinjauan-diri-sendiri", "Tinjauan — pemisahan tugas (self-approval)", "#/review/rev-3", "p-approver"],
  ["24-jejak-audit", "Jejak audit", "#/audit"],
  ["25-unit", "Unit & hierarki (UI-017)", "#/units"],
  ["26-unit-di-luar-lingkup", "Unit — di luar lingkup (dikunci)", "#/units/u-root", "p-unit"],
  ["27-status-hosting", "Status hosting (UI-010)", "#/system"],
  ["28-pengguna", "Pengguna (UI-011)", "#/users"],
  ["29-pengguna-detail", "Pengguna — panel detail & aksi", "#/users/usr-04"],
  ["30-pengguna-ditolak", "Pengguna — akses ditolak (editor)", "#/users", "p-editor"],
  ["31-dialog-undang", "Dialog undang pengguna", "#/users", null, "invite", { modal: true }],
  ["32-peran", "Peran (UI-012)", "#/roles"],
  ["33-matriks-izin", "Matriks izin (UI-013)", "#/permissions"],
  ["34-matriks-izin-sorot", "Matriks izin — sorot peran (Pemilik)", "#/permissions?role=unit_admin", "p-owner"],
  ["35-kebijakan-daftar", "Kebijakan ABAC — daftar", "#/policies"],
  ["36-kebijakan-aktif", "Kebijakan ABAC — versi aktif (immutable)", "#/policies/pol-approve"],
  ["37-kebijakan-draf", "Kebijakan ABAC — draf & simulasi", "#/policies/pol-export", "p-owner"],
  ["38-penugasan-unit", "Penugasan peran — admin unit (plafon)", "#/assignments", "p-unit"],
  ["39-penugasan-admin", "Penugasan peran — admin utama", "#/assignments?user=usr-04", "p-admin"],
  ["40-inspektur-tolak", "Inspektur akses — ditolak (ABAC)", "#/inspector?s=0"],
  ["41-inspektur-izin", "Inspektur akses — diizinkan", "#/inspector?s=1"],
  ["42-ruang-kerja", "Ruang kerja saya (UI-018)", "#/me", "p-editor"],
  ["43-katalog-state", "Katalog state komponen", "#/states"],
  ["44-masuk", "Masuk (UI-008)", "#/login"],
  ["45-masuk-mfa", "Verifikasi dua langkah (MFA)", "#/login/mfa"],
  ["46-masuk-terkunci", "Akun terkunci", "#/login/locked"],
  ["47-publik-beranda", "Halaman publik /buka/ — beranda", "#/p/landing"],
  ["48-publik-404", "Publik — 404 tidak ditemukan", "#/p/404"],
  ["49-publik-410", "Publik — 410 tautan berakhir", "#/p/410"],
  ["50-publik-503", "Publik — 503 sementara tidak tersedia", "#/p/503"],
  ["51-publik-lapor", "Publik — laporkan tautan (P1)", "#/p/report"],
  ["52-publik-privasi", "Publik — pemberitahuan privasi (draf)", "#/p/privacy"],
  ["53-publik-pengalihan", "Simulasi resolver — 302 (tanpa halaman antara)", "#/p/redirect/promo62"],
  ["54-publik-diarsipkan", "Simulasi resolver — tautan diarsipkan (410)", "#/p/redirect/info-layanan-lama"]
];

const VIEWPORTS = {
  "desktop-1440": { width: 1440, height: 900 },
  "mobile-360": { width: 360, height: 780 }
};

async function run() {
  const browser = await chromium.launch();
  const errors = [];
  let count = 0;
  for (const [name, vp] of Object.entries(VIEWPORTS)) {
    const dir = path.join(OUT, name);
    fs.mkdirSync(dir, { recursive: true });
    for (const [id, , hash, persona, action, opts = {}] of SCREENS) {
      const ctx = await browser.newContext({ viewport: vp, deviceScaleFactor: 1, colorScheme: "light", reducedMotion: "reduce" });
      if (persona) await ctx.addInitScript((p) => { try { sessionStorage.setItem("aw.persona", p); } catch (e) {} }, persona);
      const page = await ctx.newPage();
      page.on("pageerror", (e) => errors.push(`${name}/${id}: ${e.message}`));
      page.on("console", (m) => { if (m.type() === "error") errors.push(`${name}/${id}: ${m.text()}`); });
      await page.goto(INDEX + hash, { waitUntil: "load" });
      await page.waitForTimeout(250);
      if (action === "submit-empty") await page.click('button[value="submit"]');
      if (action === "suspend") { await page.click("[data-action=suspend]"); await page.waitForTimeout(150); await page.fill("#mdl-reason", "Laporan phishing (contoh)"); await page.fill("#mdl-typed", "TANGGUHKAN"); }
      if (action === "invite") { await page.click("[data-action=invite]"); await page.waitForTimeout(150); }
      await page.waitForTimeout(150);
      const file = path.join(dir, `${id}.png`);
      await page.screenshot({ path: file, fullPage: !opts.modal });
      await ctx.close();
      count++;
    }
  }
  await browser.close();
  console.log(`captured ${count} PNG files`);
  if (errors.length) { console.log("ERRORS:\n" + errors.join("\n")); process.exitCode = 1; }
}
run().catch((e) => { console.error(e); process.exit(1); });
