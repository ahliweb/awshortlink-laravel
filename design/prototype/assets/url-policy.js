/*
 * Illustrative CLIENT-SIDE preview of the destination/slug policy from
 * docs/redirect-algorithm.md. In the real system the SERVER is authoritative
 * (#13, #14); this file only lets usability participants see the feedback.
 */
(function (global) {
  "use strict";

  const RESERVED = ["admin", "api", "login", "logout", "livewire", "qr", "preview", "build", "storage", "assets", "health", "filament", "docs", "laporan", "problems", "env", "artisan", "vendor", "public", "static"];
  const INSTITUTIONAL = ["ahliweb.com"];
  const DENY_HOSTS = ["bit.ly", "s.id", "tinyurl.com", "t.co", "goo.gl", "cutt.ly", "shorturl.at", "rebrand.ly"];
  const SENSITIVE_KEYS = ["nik", "no_rm", "norm", "rm", "rekam_medis", "token", "access_token", "auth", "password", "pass", "pwd", "session", "sid", "apikey", "api_key", "key", "signature", "sig", "otp", "bpjs", "no_kk"];
  const SLUG_RE = /^[a-z0-9](?:[a-z0-9]|-(?=[a-z0-9])){1,62}[a-z0-9]$/;

  function checkSlug(raw, takenSlugs) {
    const original = String(raw || "");
    const slug = original.trim().toLowerCase();
    const notes = [];
    if (slug !== original) notes.push("Dinormalisasi menjadi huruf kecil tanpa spasi.");
    if (!slug) return { ok: false, slug, code: "required", message: "Slug wajib diisi." };
    if (slug.length < 3) return { ok: false, slug, code: "too_short", message: "Minimal 3 karakter." };
    if (slug.length > 64) return { ok: false, slug, code: "too_long", message: "Maksimal 64 karakter." };
    if (!SLUG_RE.test(slug)) return { ok: false, slug, code: "pattern", message: "Gunakan huruf a–z, angka 0–9 dan tanda hubung tunggal; tidak boleh diawali/diakhiri tanda hubung." };
    if (RESERVED.includes(slug)) return { ok: false, slug, code: "reserved", message: "Slug ini dicadangkan sistem dan tidak dapat dipakai." };
    if (/(^|-)(nik|rm|pasien|rme)(-|$)/.test(slug)) return { ok: false, slug, code: "pii", message: "Slug tidak boleh memuat penanda data pasien/NIK/RME." };
    if ((takenSlugs || []).includes(slug)) {
      const n = 2; const suggestion = slug.slice(0, 60) + "-" + new Date().getFullYear();
      return { ok: false, slug, code: "conflict", message: "Slug sudah dipakai atau pernah dipublikasikan (cadangan permanen).", suggestion: suggestion !== slug ? suggestion : slug + "-" + n };
    }
    return { ok: true, slug, code: "available", message: "Tersedia.", notes };
  }

  function isIpLiteral(host) {
    return /^\d{1,3}(\.\d{1,3}){3}$/.test(host) || host.startsWith("[") || /^0x[0-9a-f]+$/i.test(host) || /^\d+$/.test(host);
  }

  function hostIn(host, list) {
    return list.some((d) => host === d || host.endsWith("." + d));
  }

  /* Returns { verdict: "approved"|"review"|"rejected", risk, canonical, host, path, problems[], notes[] } */
  function checkDestination(raw) {
    const problems = []; const notes = [];
    const input = String(raw || "").trim();
    if (!input) return { verdict: "rejected", risk: null, problems: [{ code: "required", msg: "URL tujuan wajib diisi." }], notes };
    if (input.length > 2048) problems.push({ code: "too_long", msg: "URL melebihi 2.048 karakter." });
    if (/[\u0000-\u001f\u007f\\]/.test(input)) problems.push({ code: "control_chars", msg: "URL memuat karakter kontrol atau backslash." });
    if (/^\/\//.test(input)) problems.push({ code: "scheme_relative", msg: "URL relatif-skema (//) tidak diizinkan." });

    let u;
    try { u = new URL(input); } catch (e) {
      problems.push({ code: "malformed", msg: "URL tidak valid. Sertakan https:// dan nama domain lengkap." });
      return { verdict: "rejected", risk: null, problems, notes };
    }
    if (u.protocol !== "https:") problems.push({ code: "scheme", msg: "Hanya skema https:// yang diizinkan (ditemukan " + u.protocol + ")." });
    if (u.username || u.password) problems.push({ code: "userinfo", msg: "URL tidak boleh memuat kredensial (user:pass@)." });
    const host = u.hostname.toLowerCase().replace(/\.$/, "");
    if (isIpLiteral(host)) problems.push({ code: "ip_literal", msg: "Alamat IP langsung tidak diizinkan; gunakan nama domain." });
    if (host === "localhost" || host.endsWith(".local") || host.endsWith(".internal") || host.endsWith(".localhost")) problems.push({ code: "local_host", msg: "Host lokal/internal tidak diizinkan." });
    if (u.port && u.port !== "443") problems.push({ code: "port", msg: "Port non-standar (" + u.port + ") tidak diizinkan." });
    if (hostIn(host, DENY_HOSTS)) problems.push({ code: "shortener", msg: "Pemendek URL pihak ketiga (" + host + ") dilarang — tautan berantai menyembunyikan tujuan akhir." });
    if (host.startsWith("xn--") || host.includes(".xn--")) notes.push("Domain IDN/punycode terdeteksi: " + host + " — periksa kemiripan visual (homograph).");
    for (const [k] of u.searchParams) {
      if (SENSITIVE_KEYS.includes(k.toLowerCase())) problems.push({ code: "sensitive_param", msg: "Parameter \"" + k + "\" dapat memuat data pribadi/rahasia (NIK, RM, token). Hapus dari URL." });
    }
    if (/\b\d{16}\b/.test(decodeURIComponent(u.pathname + u.search))) problems.push({ code: "nik_like", msg: "Terdeteksi 16 digit angka (mirip NIK). Data pribadi dilarang dalam URL." });
    if (u.hash) notes.push("Fragmen (#" + u.hash.slice(1, 24) + ") dihapus saat kanonisasi (system-design §11.1).");

    const canonical = problems.length ? null : (u.protocol + "//" + host + (u.pathname || "/") + u.search);
    let risk, verdict;
    if (problems.length) { verdict = "rejected"; risk = "blocked"; }
    else if (hostIn(host, INSTITUTIONAL)) { verdict = "approved"; risk = "low"; notes.push("Domain institusi (allowlist) — dapat dipublikasikan tanpa tinjauan tambahan bila kebijakan unit mengizinkan."); }
    else if (host.endsWith(".go.id")) { verdict = "review"; risk = "medium"; notes.push("Domain pemerintah di luar allowlist institusi — memerlukan tinjauan approver."); }
    else { verdict = "review"; risk = "high"; notes.push("Domain eksternal — TIDAK mewarisi kepercayaan domain organisasi. Wajib approver independen + bukti kepemilikan/alasan."); }
    return { verdict, risk, canonical, host, path: u.pathname + u.search, problems, notes };
  }

  global.UrlPolicy = { checkSlug, checkDestination, RESERVED, INSTITUTIONAL };
})(window);
