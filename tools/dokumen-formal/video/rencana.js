/*!
 * rencana.js: perencanaan murni video panduan Portal Tautan Resmi (tanpa DOM, tanpa waktu nyata).
 *
 * Dipakai dua pihak dengan kode yang sama:
 *   - index.html (komposisi) lewat <script src="rencana.js"> -> window.RencanaVideo
 *   - bangun.mjs lewat require -> jadwal efek suara dan pemeriksaan laju kamera
 * Masukan: props.rencana (adegan dengan beat dari bangun.mjs) dan props.tangkapan (kotak dan ukuran gambar
 * dari docs/screenshots/manifest.json). Tidak ada koordinat tulisan tangan: semua kotak sorot, kamera, dan
 * kursor diturunkan dari kotak manifest.
 */
(function (akar) {
  "use strict";

  var W = 1920, H = 1080;
  // Panggung: tempat tangkapan layar tampil. Header di atas (0..100), dok langkah dan caption di bawah (>= 764).
  var PANGGUNG = { atas: 112, bawah: 756, cy: 434, lebarOverview: 1560, tinggiOverview: 620 };
  var JEDA_KAMERA = 34;      // frame perjalanan kamera ke kotak berikut
  var ZMAKS = 2.1;           // zoom maksimum
  var TUNDA_AWAL = 6;        // adegan baru: kamera menunggu sebentar setelah transisi
  var KLIK_SETELAH = 42;     // frame sesudah awal beat saat klik terjadi
  var SOROT_SETELAH = 14;    // sorotan muncul setelah kamera hampir tiba

  function k01(x) { return Math.min(1, Math.max(0, x)); }
  function gabung(rs) {
    var x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
    rs.forEach(function (r) { x0 = Math.min(x0, r.x); y0 = Math.min(y0, r.y); x1 = Math.max(x1, r.x + r.w); y1 = Math.max(y1, r.y + r.h); });
    return { x: x0, y: y0, w: x1 - x0, h: y1 - y0 };
  }

  // keadaan kamera: { cx, cy, z } = titik gambar yang tampil di (960, PANGGUNG.cy) dengan zoom z
  function overview(nw, nh) {
    return { cx: nw / 2, cy: nh / 2, z: Math.min(PANGGUNG.lebarOverview / nw, PANGGUNG.tinggiOverview / nh) };
  }
  function fokus(nw, nh, U) {
    var ov = overview(nw, nh);
    var z = Math.min(1344 / U.w, 300 / U.h, ZMAKS);
    if (z <= ov.z * 1.12) return ov;
    var cx = U.x + U.w / 2, cy = U.y + U.h / 2;
    var setengah = PANGGUNG.cy - PANGGUNG.atas, bawah = PANGGUNG.bawah - PANGGUNG.cy;
    // gambar harus menutup panggung; bila lebih kecil, taruh di tengah
    if (z * nw >= W) cx = Math.min(Math.max(cx, 960 / z), nw - 960 / z); else cx = nw / 2;
    if (z * nh >= PANGGUNG.bawah - PANGGUNG.atas) cy = Math.min(Math.max(cy, setengah / z), nh - bawah / z); else cy = nh / 2;
    return { cx: cx, cy: cy, z: z };
  }
  // keadaan -> titik Kamera.jalur (pusat bingkai 960, 540)
  function keTitik(st, pada) {
    return { pada: pada, x: st.cx, y: st.cy + (H / 2 - PANGGUNG.cy) / st.z, zoom: st.z };
  }

  function salin(o) { return JSON.parse(JSON.stringify(o)); }

  // Jenis peralihan menuju adegan si: kartu bab memakai 'tumpuk', lainnya 'pudarMelalui'; tangkapan yang sama berlanjut tanpa peralihan
  function peralihanKe(R, si) {
    if (si === 0) return null;
    var A = R.adegan[si], P = R.adegan[si - 1];
    if (A.jenis === "layar" && P.jenis === "layar" && A.layar === P.layar) return null;
    if (A.jenis === "kartu" || P.jenis === "kartu" || A.jenis === "bagian" || P.jenis === "bagian") return { jenis: "tumpuk", durasi: 16, arah: "kiri" };
    return { jenis: "pudarMelalui", durasi: 14 };
  }

  /**
   * hitung(props) -> { adegan, peralihan[], peristiwa[] }
   * adegan[i].beat[j]: rects, st (keadaan kamera sasaran), sama, kursorTarget, kursorDari, kursorSekarang
   * adegan[i].titikKamera: titik untuk Kamera.jalur (hanya adegan layar)
   */
  function hitung(props) {
    var R = props.rencana, tangkapan = props.tangkapan;
    var adegan = salin(R.adegan), peralihan = [], peristiwa = [];
    adegan.forEach(function (A, si) {
      peralihan.push(peralihanKe({ adegan: adegan }, si));
      if (A.jenis !== "layar") return;
      var info = tangkapan[A.layar];
      if (!info) throw new Error("tangkapan tidak ada di manifest: " + A.layar);
      var nw = info.lebarGambar, nh = info.tinggiGambar, sk = nw / info.viewport.lebar;
      var terakhir = null, kursor = null;
      A.beat.forEach(function (b) {
        var f = b.fokus;
        if (f === undefined && terakhir) { // lanjutan: kamera dan sorotan tetap
          b.rects = terakhir.rects; b.st = terakhir.st; b.sama = true; b.klik = false; b.kursorTarget = null;
        } else {
          var rects = [];
          if (typeof f === "string" && f !== "layar") f = [f];
          if (Array.isArray(f)) f.forEach(function (lab) {
            var kt = info.kotak.filter(function (k) { return k.label === lab; })[0];
            if (!kt) throw new Error("label tidak ada: " + A.layar + " / " + lab);
            rects.push({ x: kt.x * sk, y: kt.y * sk, w: kt.w * sk, h: kt.h * sk });
          });
          b.rects = rects;
          b.st = rects.length ? fokus(nw, nh, gabung(rects)) : overview(nw, nh);
          b.sama = false;
          b.kursorTarget = null;
          if (rects.length && b.kursor !== false) {
            var r = rects[0], u = gabung(rects);
            if (b.kursor === true || (u.w <= 700 * sk && u.h <= 220 * sk)) {
              b.kursorTarget = r.w <= 320 * sk ? { x: r.x + r.w * 0.72, y: r.y + r.h * 0.78 } : { x: r.x + r.w * 0.3, y: r.y + r.h * 0.72 };
            }
          }
        }
        // sisipan zoom (detail) untuk elemen kecil: potongan gambar diperbesar di sudut panggung yang bebas dari sorotan
        if (b.sama && terakhir && terakhir.inset) b.inset = terakhir.inset;
        else if (b.inset && b.rects.length && !b.sama) {
          var uu = gabung(b.rects), srcW = Math.max(190, Math.min(420, uu.w + 120)), srcH = Math.round(srcW * 9 / 16);
          if (srcH < uu.h + 60) { srcH = Math.round(uu.h + 60); srcW = Math.round(srcH * 16 / 9); }
          srcW = Math.min(srcW, nw); srcH = Math.min(srcH, nh);
          var sx = Math.min(Math.max(uu.x + uu.w / 2 - srcW / 2, 0), nw - srcW), sy = Math.min(Math.max(uu.y + uu.h / 2 - srcH / 2, 0), nh - srcH);
          var DW = 560, DH = 315, z = b.st.z;
          var bx0 = (uu.x - b.st.cx) * z + 960 - 40, bx1 = (uu.x + uu.w - b.st.cx) * z + 960 + 40;
          var by0 = (uu.y - b.st.cy) * z + PANGGUNG.cy - 40, by1 = (uu.y + uu.h - b.st.cy) * z + PANGGUNG.cy + 40;
          var kand = [[1920 - 112 - DW, PANGGUNG.atas + 16], [112, PANGGUNG.atas + 16], [1920 - 112 - DW, PANGGUNG.bawah - DH - 16], [112, PANGGUNG.bawah - DH - 16]];
          var pilih = kand[0];
          for (var ki = 0; ki < kand.length; ki++) {
            var kx = kand[ki][0], ky = kand[ki][1];
            if (bx1 < kx || bx0 > kx + DW || by1 < ky || by0 > ky + DH) { pilih = kand[ki]; break; }
          }
          b.inset = { sx: sx, sy: sy, sw: srcW, sh: srcH, dx: pilih[0], dy: pilih[1], dw: DW, dh: DH };
        } else if (b.inset) b.inset = null;
        if (b.kursorTarget) { b.kursorDari = kursor || { x: nw * 0.7, y: nh * 0.85 }; kursor = b.kursorTarget; }
        else b.kursorDari = kursor;
        b.kursorSekarang = kursor;
        terakhir = b;
      });
      // titik kamera: tahan di keadaan sebelumnya sampai beat mulai, lalu berpindah selama JEDA_KAMERA
      var awal = null;
      for (var j = si - 1; j >= 0 && !awal; j--) {
        if (adegan[j].jenis !== "layar" || adegan[j].layar !== A.layar) break;
        var pb = adegan[j].beat; awal = pb[pb.length - 1].st;
      }
      var st0 = awal || overview(nw, nh);
      A.kameraAwal = st0;
      var titik = [keTitik(st0, 0)], cur = st0;
      A.beat.forEach(function (b, i) {
        var ts = b.mulai + (i === 0 ? TUNDA_AWAL : 0);
        var batas = i + 1 < A.beat.length ? A.beat[i + 1].mulai - 1 : A.durasi - 1;
        var ta = Math.max(ts + 1, Math.min(ts + JEDA_KAMERA, batas));
        if (ts > titik[titik.length - 1].pada) titik.push(keTitik(cur, ts));
        if (ta > titik[titik.length - 1].pada) titik.push(keTitik(b.st, ta));
        cur = b.st;
      });
      A.titikKamera = titik;
    });

    // peristiwa untuk efek suara prosedural (frame absolut pada garis waktu video)
    adegan.forEach(function (A, si) {
      var p = peralihan[si];
      if (A.jenis === "pembuka") peristiwa.push({ frame: A.mulai + 14, jenis: "ding" });
      if (A.jenis === "penutup") peristiwa.push({ frame: A.mulai + 6, jenis: "ding" });
      if (p && p.jenis === "tumpuk") peristiwa.push({ frame: A.mulai, jenis: "whoosh" });
      if (A.jenis === "kartu" || A.jenis === "bagian") peristiwa.push({ frame: A.mulai + 12, jenis: "pop" });
      if (A.jenis !== "layar") return;
      A.beat.forEach(function (b) {
        if (!b.sama && b.rects && b.rects.length && b.nomor) peristiwa.push({ frame: A.mulai + b.mulai + SOROT_SETELAH, jenis: "pop" });
        if (b.klik && b.kursorTarget) peristiwa.push({ frame: A.mulai + b.mulai + KLIK_SETELAH, jenis: "klik" });
      });
    });
    peristiwa.sort(function (a, b) { return a.frame - b.frame; });
    return { adegan: adegan, peralihan: peralihan, peristiwa: peristiwa };
  }

  var api = {
    PANGGUNG: PANGGUNG, JEDA_KAMERA: JEDA_KAMERA, ZMAKS: ZMAKS, TUNDA_AWAL: TUNDA_AWAL, KLIK_SETELAH: KLIK_SETELAH, SOROT_SETELAH: SOROT_SETELAH,
    hitung: hitung, overview: overview, fokus: fokus, gabung: gabung, k01: k01, keTitik: keTitik,
  };
  akar.RencanaVideo = api;
  if (typeof module !== "undefined" && module.exports) module.exports = api;
})(typeof window !== "undefined" ? window : globalThis);
