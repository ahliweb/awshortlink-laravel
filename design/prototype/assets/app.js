/*
 * AW Shortlink — clickable UI prototype (SPEC-04 #4, workflow step 4).
 * Vanilla JS, hash routing, in-memory mock data. NOT production code:
 * Gate 9 (#9) is NO-GO, so this exists only for usability validation and
 * to freeze screen ↔ API ↔ permission mapping before implementation.
 * Authorization shown here is a UX SIMULATION; real enforcement is
 * Laravel Policy/Gate + ABAC + PostgreSQL RLS (design/system-design.md).
 */
(function () {
  "use strict";
  const M = window.MOCK;
  const P = window.UrlPolicy;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  /* ------------------------------------------------------------------ */
  /* Utilities                                                          */
  /* ------------------------------------------------------------------ */
  const esc = (v) => String(v == null ? "" : v).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  const TZ = "Asia/Pontianak"; // WIB
  const fmtDT = (iso) => iso ? new Intl.DateTimeFormat("id-ID", { timeZone: TZ, day: "2-digit", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" }).format(new Date(iso)) + " WIB" : "—";
  const fmtD = (iso) => iso ? new Intl.DateTimeFormat("id-ID", { timeZone: TZ, day: "2-digit", month: "short", year: "numeric" }).format(new Date(iso)) : "—";
  const fmtN = (n) => new Intl.NumberFormat("id-ID").format(n);
  const reqId = () => "req_" + Math.random().toString(36).slice(2, 10);
  const unitName = (id) => (M.units.find((u) => u.id === id) || {}).name || id;
  const unitCode = (id) => (M.units.find((u) => u.id === id) || {}).code || id;
  const userName = (id) => (M.users.find((u) => u.id === id) || {}).name || id;
  const roleLabel = (key) => (M.roles.find((r) => r.key === key) || {}).label || key;
  const shortUrl = (slug) => M.ORIGIN + "/buka/" + slug;
  const splitUrl = (url) => { try { const u = new URL(url); return { host: u.hostname, path: u.pathname + u.search + u.hash }; } catch (e) { return { host: url, path: "" }; } };

  /* ------------------------------------------------------------------ */
  /* Icons (simple inline SVG, stroke = currentColor, aria-hidden)      */
  /* ------------------------------------------------------------------ */
  const ICONS = {
    home: '<path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1.2 1.2"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1.2-1.2"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    qr: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M14 20h.01M17 20h4v-3"/>',
    chart: '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    inbox: '<path d="M3 13l3-8h12l3 8v6a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1z"/><path d="M3 13h5l1 3h6l1-3h5"/>',
    audit: '<path d="M9 4h6l1 2h3v15H5V6h3z"/><path d="M9 12l2 2 4-4"/>',
    tree: '<rect x="9" y="2" width="6" height="5" rx="1"/><rect x="2" y="17" width="6" height="5" rx="1"/><rect x="16" y="17" width="6" height="5" rx="1"/><path d="M12 7v5M5 17v-3h14v3"/>',
    users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18 14a6 6 0 0 1 3.5 6"/>',
    shield: '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
    grid: '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
    sliders: '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
    key: '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/>',
    search: '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
    server: '<rect x="3" y="4" width="18" height="7" rx="1.5"/><rect x="3" y="13" width="18" height="7" rx="1.5"/><path d="M7 7.5h.01M7 16.5h.01"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    map: '<path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>',
    layers: '<path d="M12 3l9 5-9 5-9-5z"/><path d="M3 13l9 5 9-5"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
    check: '<path d="M5 12l5 5 9-10"/>',
    x: '<path d="M6 6l12 12M18 6L6 18"/>',
    alert: '<path d="M12 3l10 18H2z"/><path d="M12 10v5M12 18h.01"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/>',
    lock: '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    copy: '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>',
    download: '<path d="M12 3v12M7 10l5 5 5-5M4 21h16"/>',
    pause: '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
    archive: '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9M10 13h4"/>',
    edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M14 6l4 4"/>',
    send: '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    external: '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
    flag: '<path d="M5 21V4M5 4h11l-2 4 2 4H5"/>',
    play: '<path d="M7 4l13 8-13 8z"/>',
    arrowRight: '<path d="M5 12h14M13 6l6 6-6 6"/>',
    logout: '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 17l5-5-5-5M15 12H3"/>',
    eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    bot: '<rect x="4" y="8" width="16" height="12" rx="2"/><path d="M12 4v4M8 14h.01M16 14h.01"/>',
    refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>'
  };
  const icon = (n, extra = "") => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" ${extra}>${ICONS[n] || ""}</svg>`;

  /* ------------------------------------------------------------------ */
  /* Persona & authorization SIMULATION                                 */
  /* ------------------------------------------------------------------ */
  const PERSONA_USER = { "p-owner": "usr-01", "p-admin": "usr-02", "p-unit": "usr-03", "p-editor": "usr-04", "p-approver": "usr-05", "p-analyst": "usr-06", "p-auditor": "usr-07" };
  const state = {
    personaId: (function () { try { return sessionStorage.getItem("aw.persona") || "p-admin"; } catch (e) { return "p-admin"; } })(),
    linkSort: { key: "updatedAt", dir: "desc" },
    linkFilter: { q: "", status: "", unit: "", risk: "" }
  };
  const persona = () => M.personas.find((p) => p.id === state.personaId) || M.personas[1];
  const me = () => M.users.find((u) => u.id === PERSONA_USER[persona().id]);
  /** returns "Y" (global), "S" (scoped) or false */
  function can(perm) {
    const row = M.grantTable[perm];
    if (!row) return false;
    const v = row[persona().role];
    return v === "Y" || v === "S" ? v : false;
  }
  function inScope(unitId) {
    const ids = persona().unitIds;
    if (ids.includes("*") || ids.includes("u-root")) return true; // u-root = root, descendant scope
    return ids.includes(unitId);
  }
  const scopeLabel = () => {
    const ids = persona().unitIds;
    if (ids.includes("*")) return "Global";
    if (ids.includes("u-root")) return "Organisasi + turunan";
    return ids.map(unitCode).join(", ");
  };

  /* ------------------------------------------------------------------ */
  /* Status vocab                                                       */
  /* ------------------------------------------------------------------ */
  const STATUS = {
    draft: { label: "Draf", cls: "b-gray", http: "404", note: "Belum dipublikasikan" },
    submitted: { label: "Menunggu tinjauan", cls: "b-warning", http: "404", note: "Belum dapat diakses publik" },
    scheduled: { label: "Terjadwal", cls: "b-info", http: "404", note: "Aktif saat waktu publikasi tiba" },
    active: { label: "Aktif", cls: "b-success", http: "302", note: "Mengalihkan ke destinasi tersetujui" },
    suspended: { label: "Ditangguhkan", cls: "b-danger", http: "404/410*", note: "Keputusan respons publik menunggu Gate 9" },
    expired: { label: "Kedaluwarsa", cls: "b-gray", http: "410", note: "Halaman 'tautan berakhir'" },
    archived: { label: "Diarsipkan", cls: "b-violet", http: "410", note: "Slug dicadangkan permanen" },
    rejected: { label: "Ditolak", cls: "b-danger", http: "404", note: "Perlu revisi sebelum diajukan ulang" }
  };
  const RISK = {
    low: { label: "Rendah", cls: "b-success", note: "Domain institusi (allowlist)" },
    medium: { label: "Sedang", cls: "b-warning", note: "go.id di luar allowlist" },
    high: { label: "Tinggi", cls: "b-danger", note: "Domain eksternal" },
    blocked: { label: "Diblokir", cls: "b-danger", note: "Melanggar kebijakan" }
  };
  const badge = (map, key) => { const m = map[key] || { label: key, cls: "b-gray" }; return `<span class="badge ${m.cls}">${esc(m.label)}</span>`; };
  const uiId = (id) => `<span class="ui-id" title="ID layar untuk keterlacakan">${esc(id)}</span>`;
  const issue = (n) => `<a class="ui-id" href="https://github.com/ahliweb/awshortlink-laravel/issues/${n}" target="_blank" rel="noopener noreferrer">#${n}</a>`;

  /* ------------------------------------------------------------------ */
  /* Toast / live region / modal                                        */
  /* ------------------------------------------------------------------ */
  function toast(msg, tone = "success") {
    const host = $("#toasts");
    const el = document.createElement("div");
    el.className = "toast " + tone;
    el.setAttribute("role", tone === "danger" ? "alert" : "status");
    el.innerHTML = icon(tone === "success" ? "check" : tone === "danger" ? "x" : "alert") + `<div>${msg}</div>`;
    host.appendChild(el);
    setTimeout(() => el.remove(), 5200);
  }
  function announce(msg) { const lr = $("#live"); lr.textContent = ""; setTimeout(() => { lr.textContent = msg; }, 30); }

  /**
   * Accessible confirm dialog. opts: {title, body, tone, confirmLabel, requireText, withReason, onConfirm(reason)}
   */
  function modal(opts) {
    const d = document.createElement("dialog");
    d.setAttribute("aria-labelledby", "mdl-title");
    const tone = opts.tone || "info";
    const toneBg = { danger: "var(--danger-50)", warning: "var(--warning-50)", info: "var(--info-50)", success: "var(--success-50)" }[tone];
    const toneFg = { danger: "var(--danger-600)", warning: "var(--warning-700)", info: "var(--info-600)", success: "var(--success-600)" }[tone];
    d.innerHTML = `
      <form method="dialog">
        <div class="modal-head">
          <div class="ill" style="background:${toneBg};color:${toneFg}">${icon(tone === "danger" ? "alert" : tone === "success" ? "check" : "info", 'width="20" height="20"')}</div>
          <div><h2 id="mdl-title">${esc(opts.title)}</h2></div>
        </div>
        <div class="modal-body stack">
          <div>${opts.body || ""}</div>
          ${opts.withReason ? `<div class="field"><label for="mdl-reason">Alasan (wajib, dicatat di audit)<span class="req">*</span></label><textarea id="mdl-reason" required minlength="8" placeholder="Contoh: Laporan phishing #INC-2026-015 dari Humas"></textarea></div>` : ""}
          ${opts.requireText ? `<div class="field"><label for="mdl-typed">Ketik <code>${esc(opts.requireText)}</code> untuk mengonfirmasi</label><input id="mdl-typed" type="text" autocomplete="off" spellcheck="false"></div>` : ""}
          <p class="error-text" id="mdl-err" hidden></p>
        </div>
        <div class="modal-foot">
          <button class="btn" value="cancel" type="submit">Batal</button>
          ${opts.confirmLabel ? `<button class="btn ${tone === "danger" ? "btn-danger" : "btn-primary"}" value="ok" id="mdl-ok" type="submit">${esc(opts.confirmLabel)}</button>` : ""}
        </div>
      </form>`;
    document.body.appendChild(d);
    const prevFocus = document.activeElement;
    d.addEventListener("close", () => { d.remove(); if (prevFocus && prevFocus.focus) prevFocus.focus(); });
    const ok = $("#mdl-ok", d);
    if (ok) ok.addEventListener("click", (e) => {
      const err = $("#mdl-err", d);
      const reason = opts.withReason ? $("#mdl-reason", d).value.trim() : "";
      if (opts.withReason && reason.length < 8) { e.preventDefault(); err.hidden = false; err.textContent = "Alasan minimal 8 karakter."; $("#mdl-reason", d).setAttribute("aria-invalid", "true"); $("#mdl-reason", d).focus(); return; }
      if (opts.requireText && $("#mdl-typed", d).value.trim() !== opts.requireText) { e.preventDefault(); err.hidden = false; err.textContent = "Teks konfirmasi tidak sesuai."; $("#mdl-typed", d).setAttribute("aria-invalid", "true"); $("#mdl-typed", d).focus(); return; }
      if (opts.onConfirm) setTimeout(() => opts.onConfirm(reason), 0);
    });
    d.showModal();
    return d;
  }

  function pushAudit(action, target, reason) {
    const prev = M.audit[0] ? M.audit[0].hash : "0000…0000";
    const h = Math.random().toString(16).slice(2, 6) + "…" + Math.random().toString(16).slice(2, 6);
    M.audit.unshift({ id: "ev-" + (1049 + Math.floor(Math.random() * 900)), at: new Date().toISOString(), actor: me().name, action, target, reason: reason || "—", hash: h, prev });
  }

  /* ------------------------------------------------------------------ */
  /* Navigation model                                                   */
  /* ------------------------------------------------------------------ */
  const NAV = [
    { group: "Ringkasan", items: [
      { href: "#/dashboard", label: "Dasbor", icon: "home", perm: "links.list_internal", match: /^\/dashboard/ }
    ] },
    { group: "Tautan", items: [
      { href: "#/links", label: "Tautan Pendek", icon: "link", perm: "links.list_internal", match: /^\/links(?!\/new)/ },
      { href: "#/links/new", label: "Buat Tautan", icon: "plus", perm: "links.create_draft", match: /^\/links\/new/ },
      { href: "#/review", label: "Antrean Tinjauan", icon: "inbox", perm: "links.approve", match: /^\/review/, count: () => M.reviews.length, p1: true },
      { href: "#/qr", label: "Kode QR", icon: "qr", perm: "qr.generate_public", match: /^\/qr/ },
      { href: "#/analytics", label: "Analitik", icon: "chart", perm: "analytics.view", match: /^\/analytics/ }
    ] },
    { group: "Tata Kelola", items: [
      { href: "#/audit", label: "Jejak Audit", icon: "audit", perm: "audit.view", match: /^\/audit/ },
      { href: "#/units", label: "Unit & Hierarki", icon: "tree", perm: "units.read", match: /^\/units/ }
    ] },
    { group: "Manajemen Akses", items: [
      { href: "#/users", label: "Pengguna", icon: "users", perm: "users.read", match: /^\/users/ },
      { href: "#/roles", label: "Peran", icon: "shield", perm: "roles.read", match: /^\/roles/ },
      { href: "#/permissions", label: "Matriks Izin", icon: "grid", perm: "permissions.read", match: /^\/permissions/ },
      { href: "#/policies", label: "Kebijakan ABAC", icon: "sliders", perm: "policies.read", match: /^\/policies/ },
      { href: "#/assignments", label: "Penugasan Peran", icon: "key", perm: "user_roles.assign", match: /^\/assignments/ },
      { href: "#/inspector", label: "Inspektur Akses", icon: "eye", perm: "access.inspect", match: /^\/inspector/ }
    ] },
    { group: "Sistem", items: [
      { href: "#/system", label: "Status Hosting", icon: "server", perm: "system.health", match: /^\/system/ }
    ] },
    { group: "Akun", items: [
      { href: "#/me", label: "Ruang Kerja Saya", icon: "user", perm: null, match: /^\/me/ }
    ] },
    { group: "Prototipe", items: [
      { href: "#/", label: "Peta Layar", icon: "map", perm: null, match: /^\/$/ },
      { href: "#/states", label: "Katalog State", icon: "layers", perm: null, match: /^\/states/ },
      { href: "#/p/landing", label: "Halaman Publik /buka/", icon: "globe", perm: null, match: /^\/p\// }
    ] }
  ];

  /* ------------------------------------------------------------------ */
  /* Shell                                                              */
  /* ------------------------------------------------------------------ */
  function shell(path, inner) {
    const p = persona();
    const nav = NAV.map((g) => {
      const items = g.items.filter((it) => !it.perm || can(it.perm));
      if (!items.length) return "";
      return `<div class="nav-group"><div class="nav-group-label">${esc(g.group)}</div>${items.map((it) => {
        const cur = it.match.test(path) ? ' aria-current="page"' : "";
        const extra = it.count ? `<span class="count" aria-label="${it.count()} menunggu">${it.count()}</span>` : it.p1 ? '<span class="tag-p1">P1</span>' : "";
        return `<a href="${it.href}"${cur}>${icon(it.icon)}<span>${esc(it.label)}</span>${extra}</a>`;
      }).join("")}</div>`;
    }).join("");
    return `
    <div class="app">
      <aside class="sidebar" id="sidebar" aria-label="Navigasi utama">
        <a class="brand" href="#/dashboard">
          <span class="brand-mark">${icon("link", 'width="20" height="20"')}</span>
          <span><span class="brand-name">AW Shortlink</span><br><span class="brand-sub">AhliWeb</span></span>
        </a>
        <nav class="nav">${nav}</nav>
        <div class="sidebar-foot">Prototipe v0.1 · data fiktif<br>Gate 9: <strong class="text-danger">NO-GO</strong></div>
      </aside>
      <div class="main">
        <header class="topbar">
          <button class="btn btn-ghost btn-icon menu-btn" id="menuBtn" aria-controls="sidebar" aria-expanded="false" aria-label="Buka menu">${icon("menu")}</button>
          <div class="search" role="search">${icon("search")}<label class="sr-only" for="gsearch">Cari tautan</label><input id="gsearch" type="search" placeholder="Cari slug atau judul tautan…" autocomplete="off"></div>
          <div class="spacer"></div>
          <div class="persona" title="Hanya untuk uji usability: mensimulasikan peran & lingkup">
            <label for="personaSel">Mode peran (prototipe)</label>
            <select id="personaSel">${M.personas.map((x) => `<option value="${x.id}" ${x.id === p.id ? "selected" : ""}>${esc(roleLabel(x.role))} — ${esc(x.unitIds.includes("*") ? "Global" : x.unitIds.map(unitCode).join(","))}</option>`).join("")}</select>
          </div>
          <a class="avatar" href="#/me" title="${esc(p.name)} · ${esc(roleLabel(p.role))}" aria-label="Ruang kerja ${esc(p.name)}">${esc(p.initials)}</a>
        </header>
        <main class="content" id="main" tabindex="-1">${inner}</main>
      </div>
    </div>`;
  }

  function pageHead({ title, ui, desc, crumbs, actions, issues }) {
    return `<div class="page-head">
      <div>
        ${crumbs ? `<nav aria-label="Breadcrumb"><ol class="breadcrumb">${crumbs.map((c) => `<li>${c[1] ? `<a href="${c[1]}">${esc(c[0])}</a>` : `<span aria-current="page">${esc(c[0])}</span>`}</li>`).join("")}</ol></nav>` : ""}
        <div class="eyebrow">${ui ? uiId(ui) : ""}${(issues || []).map(issue).join("")}</div>
        <h1 tabindex="-1" id="pageTitle">${esc(title)}</h1>
        ${desc ? `<p>${desc}</p>` : ""}
      </div>
      ${actions ? `<div class="page-actions">${actions}</div>` : ""}
    </div>`;
  }

  /* ------------------------------------------------------------------ */
  /* Generic states                                                     */
  /* ------------------------------------------------------------------ */
  const stateBlock = (kind, title, body, action) => `
    <div class="state ${kind}">
      <div class="ill">${icon(kind === "denied" ? "lock" : kind === "error" ? "alert" : kind === "notfound" ? "search" : "inbox")}</div>
      <h2>${esc(title)}</h2><p>${body}</p>${action || ""}
    </div>`;
  const skeletonRows = (n, cols) => Array.from({ length: n }).map(() => `<tr>${Array.from({ length: cols }).map((_, i) => `<td><div class="skeleton" style="width:${[60, 85, 50, 40, 30, 45][i % 6]}%"></div></td>`).join("")}</tr>`).join("");

  function viewDenied(route) {
    const rid = reqId();
    return {
      title: "Akses ditolak",
      html: pageHead({ title: "Akses ditolak", ui: "UI-016 / fail-closed" }) + `<div class="card">${stateBlock("denied", "Anda tidak memiliki izin untuk halaman ini",
        `Peran <strong>${esc(roleLabel(persona().role))}</strong> (lingkup ${esc(scopeLabel())}) tidak memiliki izin <code>${esc(route.perm)}</code>.
        Menyembunyikan menu bukan kontrol keamanan: permintaan langsung ke URL ini juga ditolak oleh Laravel Policy, ABAC dan RLS PostgreSQL.<br><br>
        <span class="muted">Kode: <code>forbidden.missing_permission</code> · ID permintaan: <code>${rid}</code></span>`,
        `<div class="row" style="justify-content:center"><a class="btn" href="#/me">Lihat hak akses saya</a><a class="btn btn-primary" href="#/dashboard">Kembali ke dasbor</a></div>`)}</div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Hub (screen map)                                             */
  /* ------------------------------------------------------------------ */
  const SCREENS = [
    ["UI-001", "Dasbor", "#/dashboard", "REQ-005/009", [15, 17]],
    ["UI-002", "Daftar tautan", "#/links", "REQ-005", [15]],
    ["UI-003", "Buat / ubah tautan", "#/links/new", "REQ-002/003/004", [13, 15]],
    ["UI-004", "Detail & riwayat versi", "#/links/lnk-promo62", "REQ-003/007/010", [15, 18]],
    ["UI-005", "Ekspor QR", "#/qr/lnk-promo62", "REQ-008", [16]],
    ["UI-006", "Analitik agregat", "#/analytics", "REQ-009/018", [17, 33]],
    ["UI-007", "Antrean tinjauan (P1)", "#/review", "REQ-013", [27]],
    ["UI-008", "Masuk + MFA", "#/login", "REQ-005", [11]],
    ["UI-009", "Halaman publik & galat", "#/p/landing", "REQ-012", [20]],
    ["UI-010", "Status hosting", "#/system", "REQ-011/021", [1, 43]],
    ["UI-011", "Manajemen pengguna", "#/users", "REQ-022", [39]],
    ["UI-012", "Manajemen peran", "#/roles", "REQ-023", [40]],
    ["UI-013", "Matriks izin", "#/permissions", "REQ-023", [40]],
    ["UI-014", "Pembangun aturan ABAC", "#/policies/pol-approve", "REQ-023", [41]],
    ["UI-015", "Penugasan peran", "#/assignments", "REQ-022", [40]],
    ["UI-016", "Inspektur akses efektif", "#/inspector", "REQ-025", [42]],
    ["UI-017", "Hierarki unit", "#/units", "REQ-006/022", [39]],
    ["UI-018", "Ruang kerja pengguna", "#/me", "REQ-022", [39]]
  ];
  function viewHub() {
    return {
      title: "Peta layar prototipe",
      html: pageHead({ title: "Peta layar prototipe", ui: "SPEC-04", issues: [4],
        desc: "Prototipe klikabel untuk validasi usability (langkah 4) sebelum Gate 9. Semua data fiktif; tidak ada backend. Gunakan <strong>Mode peran</strong> di bilah atas untuk menguji tampilan tiap persona dan penolakan akses (fail-closed)." }) + `
      <div class="alert alert-warning mb-0" role="note">${icon("alert")}<div><span class="title">Bukan bukti implementasi</span>
        <p>Prototipe ini <strong>belum divalidasi</strong> oleh pengguna. Hasil uji UXT-001..014 harus dicatat sesuai <code>docs/user-research-plan.md</code> sebelum kontrak data dibekukan.</p></div></div>
      <h2 class="mt-6" style="margin-bottom:12px">Layar (UI-001 … UI-018)</h2>
      <div class="hub-grid">${SCREENS.map((s) => `<a class="hub-item" href="${s[2]}"><div class="row-between">${uiId(s[0])}<span class="muted text-xs">${esc(s[3])}</span></div><div class="cell-title">${esc(s[1])}</div><div class="cell-sub">Issue: ${s[4].map((n) => "#" + n).join(", ")}</div></a>`).join("")}</div>
      <h2 class="mt-6" style="margin-bottom:12px">Skenario uji usability (tugas)</h2>
      <div class="card card-flush"><div class="card-body"><div class="table-wrap"><table class="stack-sm-table">
        <thead><tr><th>Kode</th><th>Tugas</th><th>Persona</th><th>Mulai di</th></tr></thead><tbody>
        ${[
          ["UXT-001", "Buat tautan aman ke halaman organisasi", "Editor Pemasaran", "#/links/new"],
          ["UXT-002", "Tangani slug yang sudah dipakai (coba 'survei' atau 'admin')", "Editor Pemasaran", "#/links/new"],
          ["UXT-003", "Ganti destinasi ke domain eksternal → menunggu persetujuan", "Editor Pemasaran", "#/links/lnk-kampanye/edit"],
          ["UXT-004", "Unduh QR dan pastikan URL yang dikodekan benar", "Admin Unit", "#/qr/lnk-promo62"],
          ["UXT-005", "Jelaskan beda 'klik valid' vs 'dugaan bot'", "Analis", "#/analytics"],
          ["UXT-006", "Tangguhkan tautan mencurigakan", "Admin Utama", "#/links/lnk-kampanye-wa"],
          ["UXT-007", "Temukan tautan yang sudah kedaluwarsa/diarsipkan", "Admin Utama", "#/links"],
          ["UXT-008", "Kenali peringatan risiko destinasi eksternal", "Approver", "#/review"],
          ["UXT-009", "Beri peran editor ber-lingkup unit kepada staf baru", "Admin Utama", "#/assignments"],
          ["UXT-010", "Admin unit mencoba memberi peran Admin Utama (harus ditolak)", "Admin Unit", "#/assignments"],
          ["UXT-011", "Lihat peran efektif & status MFA sendiri", "Editor Pemasaran", "#/me"],
          ["UXT-012", "Draf → simulasi → ajukan kebijakan ABAC", "Pemilik Platform", "#/policies/pol-export"],
          ["UXT-013", "Auditor membaca alasan penolakan tanpa data privat", "Auditor", "#/inspector"],
          ["UXT-014", "Cabut sesi & peran pengguna yang dikompromikan", "Admin Utama", "#/users"]
        ].map((r) => `<tr><td data-label="Kode"><span class="ui-id">${r[0]}</span></td><td data-label="Tugas">${esc(r[1])}</td><td data-label="Persona">${esc(r[2])}</td><td data-label="Mulai di"><a href="${r[3]}">${esc(r[3])}</a></td></tr>`).join("")}
        </tbody></table></div></div></div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Dashboard (UI-001)                                           */
  /* ------------------------------------------------------------------ */
  function barsSvg(data, opts = {}) {
    const w = 720, h = 240, pad = { l: 44, r: 8, t: 10, b: 26 };
    const max = Math.max(...data.map((d) => d.valid + d.bots)) || 1;
    const nice = Math.ceil(max / 200) * 200;
    const bw = (w - pad.l - pad.r) / data.length;
    const y = (v) => h - pad.b - (v / nice) * (h - pad.t - pad.b);
    let g = "";
    for (let i = 0; i <= 4; i++) { const v = (nice / 4) * i; g += `<line class="grid-line" x1="${pad.l}" x2="${w - pad.r}" y1="${y(v)}" y2="${y(v)}"/><text class="axis" x="${pad.l - 8}" y="${y(v) + 4}" text-anchor="end">${fmtN(v)}</text>`; }
    const bars = data.map((d, i) => {
      const x = pad.l + i * bw + bw * 0.18, ww = bw * 0.64;
      const label = `${fmtD(d.date + "T12:00:00Z")}: ${fmtN(d.valid)} klik valid, ${fmtN(d.bots)} dugaan bot`;
      return `<g><title>${label}</title><rect x="${x}" y="${y(d.valid)}" width="${ww}" height="${h - pad.b - y(d.valid)}" rx="2" fill="var(--brand-500)"/><rect x="${x}" y="${y(d.valid + d.bots)}" width="${ww}" height="${y(d.valid) - y(d.valid + d.bots)}" rx="2" fill="var(--gray-300)"/>${i % 5 === 0 ? `<text class="axis" x="${x + ww / 2}" y="${h - 8}" text-anchor="middle">${d.date.slice(8, 10)}/${d.date.slice(5, 7)}</text>` : ""}</g>`;
    }).join("");
    return `<svg class="chart" viewBox="0 0 ${w} ${h}" role="img" aria-label="${esc(opts.label || "Grafik batang klik harian")}" preserveAspectRatio="none">${g}${bars}</svg>`;
  }
  function dataTableFor(data) {
    return `<details class="mt-2"><summary class="text-xs muted" style="cursor:pointer">Tampilkan data tabel (aksesibel)</summary><div class="table-wrap" style="max-height:220px;overflow:auto"><table><thead><tr><th>Tanggal</th><th class="num">Klik valid</th><th class="num">Dugaan bot</th></tr></thead><tbody>${data.map((d) => `<tr><td>${fmtD(d.date + "T12:00:00Z")}</td><td class="num">${fmtN(d.valid)}</td><td class="num">${fmtN(d.bots)}</td></tr>`).join("")}</tbody></table></div></details>`;
  }

  function viewDashboard() {
    const visible = M.links.filter((l) => inScope(l.unitId));
    const active = visible.filter((l) => l.status === "active").length;
    const pending = visible.filter((l) => l.status === "submitted").length + (can("links.approve") ? M.reviews.length - 1 : 0);
    const total30 = M.analytics.overall.reduce((a, d) => a + d.valid, 0);
    const bots30 = M.analytics.overall.reduce((a, d) => a + d.bots, 0);
    const susp = visible.filter((l) => l.status === "suspended");
    const top = visible.filter((l) => l.status === "active").sort((a, b) => b.clicks30 - a.clicks30).slice(0, 5);
    const tile = (ic, bg, fg, label, value, meta) => `<div class="card stat"><div class="label"><span class="icon" style="background:${bg};color:${fg}">${icon(ic)}</span>${label}</div><div class="value">${value}</div><div class="meta">${meta}</div></div>`;
    return {
      title: "Dasbor",
      html: pageHead({ title: "Selamat datang, " + persona().name.split(" ")[0], ui: "UI-001", issues: [15, 17],
        desc: `Ringkasan untuk lingkup <strong>${esc(scopeLabel())}</strong> · data per ${fmtDT(M.analytics.asOf)}.`,
        actions: (can("links.create_draft") ? `<a class="btn btn-primary" href="#/links/new">${icon("plus")}Buat tautan</a>` : "") + (can("analytics.view") ? `<a class="btn" href="#/analytics">${icon("chart")}Analitik</a>` : "") }) + `
      ${susp.length ? `<div class="alert alert-danger" role="alert" style="margin-bottom:20px">${icon("alert")}<div><span class="title">${susp.length} tautan ditangguhkan karena dugaan penyalahgunaan</span><p>${susp.map((l) => `<a href="#/links/${l.id}"><span class="slug">/buka/${esc(l.slug)}</span></a>`).join(" ")} — tidak mengalihkan pengunjung. Tinjau insiden sebelum memulihkan.</p></div></div>` : ""}
      <div class="grid grid-4">
        ${tile("link", "var(--brand-50)", "var(--brand-700)", "Tautan aktif", fmtN(active), `${fmtN(visible.length)} total dalam lingkup`)}
        ${tile("inbox", "var(--warning-50)", "var(--warning-700)", "Menunggu tinjauan", fmtN(Math.max(pending, 0)), "Termasuk perubahan destinasi")}
        ${tile("chart", "var(--info-50)", "var(--info-700)", "Klik valid (30 hari)", fmtN(total30), "Perkiraan, bukan jumlah orang")}
        ${tile("bot", "var(--gray-100)", "var(--gray-600)", "Dugaan bot (30 hari)", fmtN(bots30), Math.round((bots30 / (total30 + bots30)) * 100) + "% dari seluruh permintaan")}
      </div>
      <div class="grid grid-main-side mt-6">
        <section class="card" aria-labelledby="trendT">
          <div class="card-head"><div><h2 id="trendT">Tren klik harian</h2><p>Klik valid vs dugaan bot · 30 hari terakhir</p></div><div class="legend"><span><i style="background:var(--brand-500)"></i>Klik valid</span><span><i style="background:var(--gray-300)"></i>Dugaan bot</span></div></div>
          <div class="card-body">${can("analytics.view") ? barsSvg(M.analytics.overall) + dataTableFor(M.analytics.overall) : stateBlock("denied", "Statistik tidak tersedia untuk peran Anda", "Izin <code>analytics.view</code> diperlukan.")}</div>
        </section>
        <section class="card" aria-labelledby="todoT">
          <div class="card-head"><h2 id="todoT">Perlu tindakan</h2></div>
          <div class="card-body stack-sm">
            ${M.reviews.filter(() => can("links.approve")).map((r) => { const l = M.links.find((x) => x.id === r.linkId); return `<a class="dir-item" href="#/review/${r.id}" style="padding:12px"><div style="flex:1"><div class="row-between"><span class="slug">/buka/${esc(l.slug)}</span>${badge(RISK, r.risk)}</div><div class="cell-sub mt-2">${r.kind === "new" ? "Tautan baru" : "Perubahan destinasi v" + r.version} · ${esc(userName(r.submittedBy))}</div></div></a>`; }).join("") || ""}
            ${visible.filter((l) => l.status === "draft" || l.status === "rejected").map((l) => `<a class="dir-item" href="#/links/${l.id}" style="padding:12px"><div style="flex:1"><div class="row-between"><span class="slug">/buka/${esc(l.slug)}</span>${badge(STATUS, l.status)}</div><div class="cell-sub mt-2">${esc(l.title)}</div></div></a>`).join("")}
            ${visible.filter((l) => l.expiresAt && l.status === "active" && new Date(l.expiresAt) - new Date("2026-10-31") < 1000 * 86400 * 60).map((l) => `<div class="alert alert-neutral">${icon("clock")}<div><strong>/buka/${esc(l.slug)}</strong> berakhir ${fmtD(l.expiresAt)}. Perpanjang atau siapkan halaman pengganti.</div></div>`).join("")}
          </div>
        </section>
      </div>
      <section class="card mt-6" aria-labelledby="topT">
        <div class="card-head"><div><h2 id="topT">Tautan teratas</h2><p>Berdasarkan klik valid 30 hari</p></div><a class="btn btn-sm" href="#/links">Lihat semua</a></div>
        <div class="card-body" style="padding:0"><div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Tautan</th><th>Unit</th><th>Destinasi</th><th class="num">Klik valid</th></tr></thead><tbody>
        ${top.map((l) => `<tr><td data-label="Tautan"><a href="#/links/${l.id}" class="cell-title">${esc(l.title)}</a><div><span class="slug">/buka/${esc(l.slug)}</span></div></td><td data-label="Unit">${esc(unitCode(l.unitId))}</td><td data-label="Destinasi"><strong>${esc(splitUrl(l.destination).host)}</strong></td><td class="num" data-label="Klik valid">${fmtN(l.clicks30)}</td></tr>`).join("") || `<tr><td colspan="4">${stateBlock("empty", "Belum ada tautan aktif", "Tautan yang sudah dipublikasikan akan muncul di sini.")}</td></tr>`}
        </tbody></table></div></div>
      </section>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Link list (UI-002)                                           */
  /* ------------------------------------------------------------------ */
  function viewLinks(params, query) {
    const sim = query.get("state");
    const f = state.linkFilter;
    let rows = M.links.filter((l) => inScope(l.unitId));
    const totalScoped = rows.length;
    if (f.q) rows = rows.filter((l) => (l.slug + " " + l.title).toLowerCase().includes(f.q.toLowerCase()));
    if (f.status) rows = rows.filter((l) => l.status === f.status);
    if (f.unit) rows = rows.filter((l) => l.unitId === f.unit);
    if (f.risk) rows = rows.filter((l) => l.risk === f.risk);
    const { key, dir } = state.linkSort;
    rows.sort((a, b) => { const va = a[key] || "", vb = b[key] || ""; return (va > vb ? 1 : va < vb ? -1 : 0) * (dir === "asc" ? 1 : -1); });
    const sortBtn = (k, label) => `<button class="sort" data-sort="${k}" aria-label="Urutkan ${label}">${label}${state.linkSort.key === k ? (state.linkSort.dir === "asc" ? " ▲" : " ▼") : ""}</button>`;
    const ariaSort = (k) => state.linkSort.key === k ? (state.linkSort.dir === "asc" ? "ascending" : "descending") : "none";
    let body;
    if (sim === "loading") body = skeletonRows(6, 6);
    else if (sim === "error") body = `<tr><td colspan="6">${stateBlock("error", "Gagal memuat daftar tautan", `Server tidak merespons. Data Anda aman; coba lagi. <br><span class="muted">ID permintaan: <code>${reqId()}</code></span>`, `<a class="btn" href="#/links">${icon("refresh")}Coba lagi</a>`)}</td></tr>`;
    else if (sim === "empty" || totalScoped === 0) body = `<tr><td colspan="6">${stateBlock("empty", "Belum ada tautan di lingkup Anda", "Mulai dengan membuat draf tautan. Tautan baru perlu lolos kebijakan destinasi sebelum dipublikasikan.", can("links.create_draft") ? `<a class="btn btn-primary" href="#/links/new">${icon("plus")}Buat tautan pertama</a>` : "")}</td></tr>`;
    else if (!rows.length) body = `<tr><td colspan="6">${stateBlock("notfound", "Tidak ada hasil", "Tidak ada tautan yang cocok dengan filter. Ubah kata kunci atau reset filter.", `<button class="btn" data-action="reset-filter">Reset filter</button>`)}</td></tr>`;
    else body = rows.map((l) => {
      const d = splitUrl(l.destination);
      return `<tr>
        <td data-label="Tautan"><a href="#/links/${l.id}" class="cell-title">${esc(l.title)}</a><div class="row" style="gap:6px;margin-top:2px"><span class="slug">/buka/${esc(l.slug)}</span>${l.campaign ? `<span class="badge b-brand no-dot">${esc(l.campaign)}</span>` : ""}</div></td>
        <td data-label="Destinasi"><strong>${esc(d.host)}</strong><div class="cell-sub" style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(d.path)}</div></td>
        <td data-label="Status">${badge(STATUS, l.status)}<div class="cell-sub">Risiko ${esc(RISK[l.risk].label.toLowerCase())}</div></td>
        <td data-label="Unit"><span title="${esc(unitName(l.unitId))}">${esc(unitCode(l.unitId))}</span></td>
        <td class="num" data-label="Klik 30 hari">${l.clicks30 ? fmtN(l.clicks30) : "—"}</td>
        <td data-label="Diperbarui"><span class="text-xs">${fmtD(l.updatedAt)}</span><div class="cell-sub">v${l.version}</div></td>
      </tr>`;
    }).join("");
    const units = M.units.filter((u) => inScope(u.id));
    return {
      title: "Tautan pendek",
      html: pageHead({ title: "Tautan pendek", ui: "UI-002", issues: [15],
        desc: `Menampilkan tautan dalam lingkup <strong>${esc(scopeLabel())}</strong>. Data di luar lingkup tidak dikirim ke peramban (RLS), bukan sekadar disembunyikan.`,
        actions: `<button class="btn" disabled title="CSV impor/ekspor adalah P1 (#29)">${icon("download")}Ekspor CSV <span class="tag-p1" style="margin-left:4px">P1</span></button>` + (can("links.create_draft") ? `<a class="btn btn-primary" href="#/links/new">${icon("plus")}Buat tautan</a>` : "") }) + `
      <div class="card">
        <form class="toolbar" id="linkFilter" role="search" aria-label="Filter tautan">
          <div class="grow"><label class="sr-only" for="fq">Cari</label><input id="fq" type="search" value="${esc(f.q)}" placeholder="Cari slug atau judul"></div>
          <label class="sr-only" for="fs">Status</label><select id="fs"><option value="">Semua status</option>${Object.entries(STATUS).map(([k, v]) => `<option value="${k}" ${f.status === k ? "selected" : ""}>${v.label}</option>`).join("")}</select>
          <label class="sr-only" for="fu">Unit</label><select id="fu"><option value="">Semua unit</option>${units.map((u) => `<option value="${u.id}" ${f.unit === u.id ? "selected" : ""}>${esc(u.code)}</option>`).join("")}</select>
          <label class="sr-only" for="fr">Risiko</label><select id="fr"><option value="">Semua risiko</option>${["low", "medium", "high"].map((k) => `<option value="${k}" ${f.risk === k ? "selected" : ""}>Risiko ${RISK[k].label.toLowerCase()}</option>`).join("")}</select>
          <span class="muted text-xs" style="margin-left:auto">Simulasi state:</span>
          <div class="btn-group" role="group" aria-label="Simulasi state daftar">${[["", "Normal"], ["loading", "Memuat"], ["empty", "Kosong"], ["error", "Galat"]].map(([k, l]) => `<a class="btn btn-sm" href="#/links${k ? "?state=" + k : ""}" aria-pressed="${(sim || "") === k}">${l}</a>`).join("")}</div>
        </form>
        <div class="table-wrap"><table class="stack-sm-table" aria-describedby="linkCount" ${sim === "loading" ? 'aria-busy="true"' : ""}>
          <thead><tr>
            <th aria-sort="${ariaSort("title")}">${sortBtn("title", "Tautan")}</th><th>Destinasi (host kanonik)</th><th aria-sort="${ariaSort("status")}">${sortBtn("status", "Status")}</th><th>Unit</th><th class="num" aria-sort="${ariaSort("clicks30")}">${sortBtn("clicks30", "Klik 30 hari")}</th><th aria-sort="${ariaSort("updatedAt")}">${sortBtn("updatedAt", "Diperbarui")}</th>
          </tr></thead>
          <tbody>${body}</tbody>
        </table></div>
        <div class="pagination"><span id="linkCount">${sim ? "—" : `Menampilkan ${rows.length} dari ${totalScoped} tautan dalam lingkup`}</span><div class="row"><button class="btn btn-sm" disabled>Sebelumnya</button><span>Hal. 1 / 1</span><button class="btn btn-sm" disabled>Berikutnya</button></div></div>
      </div>`,
      mount() {
        const form = $("#linkFilter");
        const apply = () => { state.linkFilter = { q: $("#fq").value, status: $("#fs").value, unit: $("#fu").value, risk: $("#fr").value }; render(); setTimeout(() => { const el = $("#fq"); if (el && document.activeElement !== el && state.linkFilter.q) { el.focus(); el.setSelectionRange(el.value.length, el.value.length); } }, 0); };
        form.addEventListener("submit", (e) => { e.preventDefault(); apply(); });
        ["#fs", "#fu", "#fr"].forEach((s) => $(s).addEventListener("change", apply));
        let t; $("#fq").addEventListener("input", () => { clearTimeout(t); t = setTimeout(apply, 350); });
        $$("[data-sort]").forEach((b) => b.addEventListener("click", () => { const k = b.dataset.sort; state.linkSort = { key: k, dir: state.linkSort.key === k && state.linkSort.dir === "desc" ? "asc" : "desc" }; render(); }));
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Link form (UI-003)                                           */
  /* ------------------------------------------------------------------ */
  function verdictCard(res) {
    if (!res) return `<div class="alert alert-neutral">${icon("info")}<div>Masukkan URL lalu tekan <strong>Validasi</strong>. Kebijakan dievaluasi ulang oleh server saat simpan, ajukan dan setujui.</div></div>`;
    if (res.verdict === "rejected") return `<div class="alert alert-danger" role="alert">${icon("x")}<div><span class="title">Destinasi ditolak kebijakan</span><ul style="margin:4px 0 0;padding-left:18px">${res.problems.map((p) => `<li>${esc(p.msg)} <code class="text-xs">${esc(p.code)}</code></li>`).join("")}</ul></div></div>`;
    const tone = res.verdict === "approved" ? "success" : res.risk === "high" ? "danger" : "warning";
    return `<div class="alert alert-${tone}" role="status">${icon(res.verdict === "approved" ? "check" : "alert")}<div>
      <span class="title">${res.verdict === "approved" ? "DISETUJUI KEBIJAKAN — domain institusi" : "PERLU TINJAUAN — risiko " + RISK[res.risk].label.toLowerCase()}</span>
      <div class="dest mt-2" style="background:#fff"><div class="text-xs muted">Host tujuan (kanonik)</div><div class="host">${esc(res.host)}</div><div class="path">${esc(res.path)}</div></div>
      ${res.notes.map((n) => `<p class="mt-2 mb-0 text-xs">${esc(n)}</p>`).join("")}
    </div></div>`;
  }

  function viewLinkForm(params) {
    const editing = params.id ? M.links.find((l) => l.id === params.id) : null;
    if (params.id && (!editing || !inScope(editing.unitId))) return viewNotFound();
    if (editing && !can("links.update_draft")) return viewDenied({ perm: "links.update_draft" });
    const units = M.units.filter((u) => u.status === "active" && inScope(u.id));
    const title = editing ? "Ubah tautan" : "Buat tautan pendek";
    const v = editing || { title: "", slug: "", destination: "", unitId: units[0] && units[0].id, expiresAt: null, campaign: "" };
    return {
      title,
      html: pageHead({ title, ui: "UI-003", issues: [13, 15],
        crumbs: [["Tautan", "#/links"], editing ? ["/buka/" + editing.slug, "#/links/" + editing.id] : null, [editing ? "Ubah" : "Baru"]].filter(Boolean),
        desc: editing ? `Perubahan destinasi membuat <strong>versi v${editing.version + 1}</strong>. Versi v${editing.version} tetap melayani pengunjung sampai v${editing.version + 1} disetujui — QR tercetak tidak perlu diganti.` : "Tautan publik hanya dapat dibuat oleh staf terautentikasi. Slug yang sudah dipublikasikan dicadangkan permanen dan tidak bisa dipakai ulang." }) + `
      <div id="errSummary" tabindex="-1"></div>
      <form class="card" id="linkForm" novalidate>
        <div class="card-body">
          <div class="form-section">
            <div class="desc"><h3>Identitas tautan</h3><p>Judul internal & unit pemilik menentukan siapa yang boleh mengelola tautan ini.</p></div>
            <div class="stack">
              <div class="field"><label for="f-title">Judul tautan<span class="req">*</span></label><input id="f-title" type="text" maxlength="150" value="${esc(v.title)}" aria-describedby="f-title-hint" required><span class="hint" id="f-title-hint">2–150 karakter. Tampil di daftar internal & direktori publik bila disetujui.</span></div>
              <div class="grid grid-2">
                <div class="field"><label for="f-unit">Unit pemilik<span class="req">*</span></label><select id="f-unit" ${editing ? "disabled" : ""}>${units.map((u) => `<option value="${u.id}" ${v.unitId === u.id ? "selected" : ""}>${esc(u.name)}</option>`).join("")}</select><span class="hint">Hanya unit dalam lingkup Anda (${esc(scopeLabel())}).${editing ? " Pemindahan unit melalui alur transfer terkontrol." : ""}</span></div>
                <div class="field"><label for="f-camp">Kampanye <span class="tag-p1">P1</span></label><select id="f-camp"><option value="">— Tanpa kampanye —</option>${["Promo 2026", "Kampanye Layanan", "Katalog 2026", "Survei"].map((c) => `<option ${v.campaign === c ? "selected" : ""}>${c}</option>`).join("")}</select></div>
              </div>
            </div>
          </div>
          <div class="form-section">
            <div class="desc"><h3>Alamat publik</h3><p>Huruf kecil a–z, angka, tanda hubung tunggal. 3–64 karakter.</p></div>
            <div class="stack">
              <div class="field">
                <label for="f-slug">Slug publik<span class="req">*</span></label>
                <div class="input-group"><span class="prefix">…/buka/</span><input id="f-slug" type="text" value="${esc(v.slug)}" ${editing && editing.publishedAt ? "readonly aria-readonly=\"true\"" : ""} autocomplete="off" spellcheck="false" aria-describedby="f-slug-msg"><button type="button" class="btn" id="btnSlug" ${editing && editing.publishedAt ? "disabled" : ""}>Cek</button></div>
                <div id="f-slug-msg" class="hint" aria-live="polite">${editing && editing.publishedAt ? icon("lock", 'width="12" height="12"') + " Slug terkunci: sudah dipublikasikan " + fmtD(editing.publishedAt) + "." : "Contoh: <code>kampanye-layanan</code>. Coba juga <code>skm</code> (konflik) atau <code>admin</code> (dicadangkan)."}</div>
              </div>
              <div class="alert alert-neutral">${icon("link")}<div>Pratinjau URL pendek: <strong class="mono" id="slugPreview">${esc(shortUrl(v.slug || "…"))}</strong></div></div>
            </div>
          </div>
          <div class="form-section">
            <div class="desc"><h3>Destinasi</h3><p>Hanya https://. Dilarang: kredensial, IP langsung, port non-standar, pemendek pihak ketiga, parameter NIK/RM/token.</p></div>
            <div class="stack">
              <div class="field">
                <label for="f-dest">URL tujuan<span class="req">*</span></label>
                <div class="input-group"><input id="f-dest" type="url" inputmode="url" value="${esc(v.destination)}" placeholder="https://ahliweb.com/…" autocomplete="off" spellcheck="false" aria-describedby="f-dest-hint"><button type="button" class="btn" id="btnDest">Validasi</button></div>
                <span class="hint" id="f-dest-hint">Coba: <button type="button" class="btn btn-ghost btn-sm" data-try="https://ahliweb.com/kampanye/layanan">domain institusi</button><button type="button" class="btn btn-ghost btn-sm" data-try="https://katalog.example.org/produk">go.id lain</button><button type="button" class="btn btn-ghost btn-sm" data-try="https://forms.gle/contoh">eksternal</button><button type="button" class="btn btn-ghost btn-sm" data-try="http://user:pw@10.0.0.5:8080/?nik=6201010101010001">berbahaya</button></span>
              </div>
              <div id="verdict">${verdictCard(v.destination ? P.checkDestination(v.destination) : null)}</div>
            </div>
          </div>
          <div class="form-section">
            <div class="desc"><h3>Masa berlaku</h3><p>Kedaluwarsa ditegakkan saat permintaan (tanpa bergantung cron).</p></div>
            <div class="grid grid-2">
              <div class="field"><label for="f-pub">Mulai tayang (opsional)</label><input id="f-pub" type="datetime-local"><span class="hint">Kosong = segera setelah disetujui. Zona waktu WIB.</span></div>
              <div class="field"><label for="f-exp">Berakhir (opsional)</label><input id="f-exp" type="datetime-local" value="${v.expiresAt ? v.expiresAt.slice(0, 16) : ""}"><span class="hint">Setelah berakhir, pengunjung melihat halaman 410 "tautan berakhir".</span></div>
            </div>
          </div>
          ${editing ? `<div class="form-section"><div class="desc"><h3>Kontrol konkurensi</h3><p>Mencegah menimpa perubahan orang lain (If-Match / expected_version).</p></div><div class="stack-sm"><div class="row"><span class="badge b-info no-dot">Versi yang Anda ubah: v${editing.version}</span><button type="button" class="btn btn-sm btn-ghost" id="btnStale">Simulasikan konflik versi (409)</button></div></div></div>` : ""}
        </div>
        <div class="form-actions">
          <a class="btn" href="${editing ? "#/links/" + editing.id : "#/links"}">Batal</a>
          <button type="submit" class="btn" name="intent" value="draft">Simpan draf</button>
          <button type="submit" class="btn btn-primary" name="intent" value="submit">${icon("send")}Simpan & ajukan tinjauan</button>
        </div>
      </form>`,
      mount() {
        const form = $("#linkForm");
        let dirty = false;
        form.addEventListener("input", () => { dirty = true; });
        const taken = M.links.map((l) => l.slug).filter((s) => !editing || s !== editing.slug);
        const slugEl = $("#f-slug"), msg = $("#f-slug-msg");
        const runSlug = () => {
          const r = P.checkSlug(slugEl.value, taken);
          $("#slugPreview").textContent = shortUrl(r.slug || "…");
          slugEl.setAttribute("aria-invalid", r.ok ? "false" : "true");
          msg.className = r.ok ? "hint text-success" : "error-text";
          msg.innerHTML = (r.ok ? icon("check", 'width="12" height="12"') + " " : icon("x", 'width="12" height="12"') + " ") + esc(r.message) + (r.suggestion ? ` Saran: <button type="button" class="btn btn-sm" data-suggest="${esc(r.suggestion)}">${esc(r.suggestion)}</button>` : "");
          const sb = $("[data-suggest]", msg); if (sb) sb.addEventListener("click", () => { slugEl.value = sb.dataset.suggest; runSlug(); slugEl.focus(); });
          return r;
        };
        if (!(editing && editing.publishedAt)) { $("#btnSlug").addEventListener("click", runSlug); slugEl.addEventListener("blur", () => { if (slugEl.value) runSlug(); }); slugEl.addEventListener("input", () => { $("#slugPreview").textContent = shortUrl(slugEl.value.trim().toLowerCase() || "…"); }); }
        const destEl = $("#f-dest");
        const runDest = () => { const r = P.checkDestination(destEl.value); $("#verdict").innerHTML = verdictCard(r); destEl.setAttribute("aria-invalid", r.verdict === "rejected" ? "true" : "false"); return r; };
        $("#btnDest").addEventListener("click", runDest);
        $$("[data-try]").forEach((b) => b.addEventListener("click", () => { destEl.value = b.dataset.try; runDest(); }));
        const stale = $("#btnStale");
        if (stale) stale.addEventListener("click", () => modal({ title: "Tautan telah diubah orang lain", tone: "warning",
          body: `<p><strong>Sari Wulandari</strong> menyimpan versi <strong>v${editing.version + 1}</strong> pada ${fmtDT(new Date().toISOString())} saat Anda mengedit v${editing.version}.</p><p>Perubahan Anda belum disimpan. Muat ulang untuk melihat perubahan terbaru, lalu terapkan ulang suntingan Anda.</p><p class="muted text-xs">HTTP 409 · <code>conflict.stale_version</code> · ${reqId()}</p>`, confirmLabel: "Muat versi terbaru", onConfirm: () => toast("Versi terbaru dimuat (simulasi).", "warning") }));
        form.addEventListener("submit", (e) => {
          e.preventDefault();
          const intent = (e.submitter && e.submitter.value) || "draft";
          const errs = [];
          const t = $("#f-title");
          if (t.value.trim().length < 2) { errs.push(["f-title", "Judul tautan minimal 2 karakter."]); t.setAttribute("aria-invalid", "true"); } else t.setAttribute("aria-invalid", "false");
          if (!(editing && editing.publishedAt)) { const s = runSlug(); if (!s.ok) errs.push(["f-slug", "Slug: " + s.message]); }
          const d = runDest(); if (d.verdict === "rejected") errs.push(["f-dest", "Destinasi: " + (d.problems[0] ? d.problems[0].msg : "tidak valid")]);
          const es = $("#errSummary");
          if (errs.length) {
            es.innerHTML = `<div class="error-summary" role="alert" style="margin-bottom:20px"><h2>Periksa ${errs.length} isian berikut</h2><ul>${errs.map(([id, m]) => `<li><a href="#${id}" data-focus="${id}">${esc(m)}</a></li>`).join("")}</ul></div>`;
            $$("[data-focus]", es).forEach((a) => a.addEventListener("click", (ev) => { ev.preventDefault(); $("#" + a.dataset.focus).focus(); }));
            es.focus();
            return;
          }
          es.innerHTML = "";
          dirty = false;
          if (editing) {
            editing.title = t.value.trim();
            if (d.canonical !== editing.destination) {
              editing.version += 1;
              if (intent === "submit") M.reviews.unshift({ id: "rev-" + Date.now(), linkId: editing.id, kind: "change", submittedBy: me().id, submittedAt: new Date().toISOString(), version: editing.version, risk: d.risk, before: editing.destination, after: d.canonical, reason: d.notes[0] || "" });
            }
            pushAudit(intent === "submit" ? "link.change_submitted" : "link.draft_updated", editing.slug + " v" + editing.version, "—");
            toast(intent === "submit" ? `Perubahan v${editing.version} diajukan. Versi lama tetap aktif sampai disetujui.` : "Draf disimpan.");
            location.hash = "#/links/" + editing.id;
          } else {
            const slug = P.checkSlug(slugEl.value, taken).slug;
            const id = "lnk-" + slug;
            const status = intent === "submit" ? "submitted" : "draft";
            M.links.unshift({ id, slug, title: t.value.trim(), unitId: $("#f-unit").value, creatorId: me().id, campaign: $("#f-camp").value || null, status, version: 1, risk: d.risk, destination: d.canonical, publishedAt: null, expiresAt: $("#f-exp").value ? $("#f-exp").value + ":00+07:00" : null, updatedAt: new Date().toISOString(), clicks30: 0 });
            if (intent === "submit") M.reviews.unshift({ id: "rev-" + Date.now(), linkId: id, kind: "new", submittedBy: me().id, submittedAt: new Date().toISOString(), version: 1, risk: d.risk, before: null, after: d.canonical, reason: d.notes[0] || "" });
            pushAudit(intent === "submit" ? "link.submitted" : "link.draft_created", slug + " v1", "—");
            toast(intent === "submit" ? `<strong>/buka/${esc(slug)}</strong> diajukan untuk ditinjau.` : `Draf <strong>/buka/${esc(slug)}</strong> disimpan.`);
            location.hash = "#/links/" + id;
          }
        });
        window.onbeforeunload = () => (dirty ? "Perubahan belum disimpan." : undefined);
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Link detail (UI-004)                                         */
  /* ------------------------------------------------------------------ */
  function viewNotFound() {
    return { title: "Tidak ditemukan", html: pageHead({ title: "Tidak ditemukan" }) + `<div class="card">${stateBlock("notfound", "Tautan tidak ditemukan atau di luar lingkup Anda", "Untuk mencegah kebocoran informasi, sistem tidak membedakan antara “tidak ada” dan “tidak berizin” (HTTP 404).", `<a class="btn" href="#/links">Kembali ke daftar</a>`)}</div>` };
  }
  const actionBtn = (perm, html, attrs = "", why = "") => can(perm) ? `<button class="btn" ${attrs}>${html}</button>` : `<button class="btn" disabled aria-disabled="true" title="${esc(why || "Perlu izin " + perm)}">${html}</button>`;

  function viewLinkDetail(params, query) {
    const l = M.links.find((x) => x.id === params.id);
    if (!l || !inScope(l.unitId)) return viewNotFound();
    const tab = query.get("tab") || "overview";
    const d = splitUrl(l.destination);
    const st = STATUS[l.status];
    const versions = Array.from({ length: l.version }).map((_, i) => {
      const n = l.version - i;
      return { n, url: i === 0 ? l.destination : M.ORIGIN + "/arsip/" + l.slug + "-v" + n, by: i === 0 ? userName(l.creatorId) : "Hendra Gunawan", approvedBy: n === l.version && ["submitted", "draft", "rejected"].includes(l.status) ? null : "Dewi Anggraini", at: new Date(new Date(l.updatedAt) - i * 86400000 * 9).toISOString(), current: i === 0 && l.status === "active" };
    });
    const tabs = [["overview", "Ringkasan"], ["versions", "Versi destinasi (" + l.version + ")"], ["qr", "Kode QR"], ["audit", "Audit"]];
    let panel = "";
    if (tab === "overview") panel = `
      <div class="grid grid-main-side">
        <div class="card"><div class="card-head"><h2>Detail</h2></div><div class="card-body">
          <dl class="kv">
            <dt>URL pendek</dt><dd><div class="row"><strong class="mono">${esc(shortUrl(l.slug))}</strong><button class="btn btn-sm" data-copy="${esc(shortUrl(l.slug))}">${icon("copy")}Salin</button></div></dd>
            <dt>Destinasi aktif</dt><dd><div class="dest"><div class="text-xs muted">Host kanonik</div><div class="host">${esc(d.host)}</div><div class="path">${esc(d.path)}</div></div></dd>
            <dt>Status</dt><dd>${badge(STATUS, l.status)} <span class="muted text-xs">${esc(st.note)}</span></dd>
            <dt>Respons publik</dt><dd><code>HTTP ${esc(st.http)}</code>${l.status === "active" ? " · <code>Cache-Control: no-store</code> · <code>Referrer-Policy: no-referrer</code>" : ""}${l.status === "suspended" ? '<div class="hint">* 404 vs 410 untuk tautan ditangguhkan adalah keputusan terbuka (DES) di Gate 9.</div>' : ""}</dd>
            <dt>Risiko destinasi</dt><dd>${badge(RISK, l.risk)} <span class="muted text-xs">${esc(RISK[l.risk].note)}</span></dd>
            <dt>Unit pemilik</dt><dd>${esc(unitName(l.unitId))}</dd>
            <dt>Pembuat</dt><dd>${esc(userName(l.creatorId))}</dd>
            <dt>Kampanye</dt><dd>${esc(l.campaign || "—")}</dd>
            <dt>Dipublikasikan</dt><dd>${fmtDT(l.publishedAt)}</dd>
            <dt>Berakhir</dt><dd>${fmtDT(l.expiresAt)}</dd>
          </dl></div></div>
        <div class="stack">
          <div class="card"><div class="card-head"><h2>Siklus hidup</h2></div><div class="card-body">
            <ol class="stepper" aria-label="Tahap siklus hidup">${["Draf", "Diajukan", "Disetujui", "Aktif"].map((s, i) => { const idx = { draft: 0, rejected: 0, submitted: 1, scheduled: 2, active: 3, suspended: 3, expired: 3, archived: 3 }[l.status]; return `<li class="${i < idx ? "done" : i === idx ? "current" : ""}" ${i === idx ? 'aria-current="step"' : ""}>${s}</li>`; }).join("")}</ol>
            ${l.status === "suspended" ? `<div class="alert alert-danger mt-4">${icon("pause")}<div><span class="title">Ditangguhkan</span>Pengunjung tidak dialihkan. Pemulihan memerlukan peninjauan insiden.</div></div>` : ""}
            ${l.status === "rejected" ? `<div class="alert alert-danger mt-4">${icon("x")}<div><span class="title">Ditolak oleh Dewi Anggraini</span>“Pemendek pihak ketiga (bit.ly) dilarang.” Perbaiki destinasi lalu ajukan ulang.</div></div>` : ""}
          </div></div>
          <div class="card"><div class="card-head"><h2>Klik 30 hari</h2>${can("analytics.view") ? `<a class="btn btn-sm" href="#/analytics?link=${l.id}">Detail</a>` : ""}</div><div class="card-body">
            ${can("analytics.view") ? (l.clicks30 ? `<div class="stat" style="padding:0"><div class="value">${fmtN(l.clicks30)}</div><div class="meta">klik valid (perkiraan) · bukan jumlah orang unik</div></div>` : `<p class="muted mb-0">Belum ada data klik.</p>`) : `<p class="muted mb-0">Perlu izin <code>analytics.view</code>.</p>`}
          </div></div>
        </div>
      </div>`;
    if (tab === "versions") panel = `<div class="card"><div class="card-head"><div><h2>Riwayat versi destinasi</h2><p>Versi tidak dapat diubah (immutable). Penunjuk versi aktif hanya berpindah melalui transaksi persetujuan.</p></div></div><div class="card-body"><ul class="timeline">${versions.map((v) => `<li><span class="dot" style="${v.current ? "background:var(--success-50);color:var(--success-700)" : ""}">${icon(v.current ? "check" : "clock")}</span><div class="row-between"><strong>v${v.n} ${v.current ? '<span class="badge b-success">Aktif</span>' : ""}</strong><span class="when">${fmtDT(v.at)}</span></div><div class="dest mt-2"><div class="host">${esc(splitUrl(v.url).host)}</div><div class="path">${esc(splitUrl(v.url).path)}</div></div><div class="cell-sub mt-2">Diajukan ${esc(v.by)} · ${v.approvedBy ? "Disetujui " + esc(v.approvedBy) : '<span class="text-warning">Belum disetujui</span>'}</div></li>`).join("")}</ul></div></div>`;
    if (tab === "qr") panel = qrPanel(l);
    if (tab === "audit") panel = `<div class="card card-flush"><div class="card-body">${auditTable(M.audit.filter((a) => a.target.startsWith(l.slug + " ")), true)}</div></div>`;

    const acts = [];
    if (["draft", "rejected", "active"].includes(l.status)) acts.push(can("links.update_draft") ? `<a class="btn" href="#/links/${l.id}/edit">${icon("edit")}Ubah</a>` : actionBtn("links.update_draft", icon("edit") + "Ubah"));
    if (["draft", "rejected"].includes(l.status)) acts.push(actionBtn("links.submit", icon("send") + "Ajukan", `data-action="submit" data-id="${l.id}"`));
    if (l.status === "active") acts.push(actionBtn("links.suspend", icon("pause") + "Tangguhkan", `data-action="suspend" data-id="${l.id}" style="color:var(--danger-700)"`, "Hanya Admin Utama / approver berwenang (links.suspend)"));
    if (l.status === "suspended") acts.push(actionBtn("links.suspend", icon("refresh") + "Pulihkan…", `data-action="restore" data-id="${l.id}"`));
    if (["active", "expired", "suspended"].includes(l.status)) acts.push(actionBtn("links.archive", icon("archive") + "Arsipkan", `data-action="archive" data-id="${l.id}"`));
    return {
      title: l.title,
      html: pageHead({ title: l.title, ui: "UI-004", issues: [15, 18], crumbs: [["Tautan", "#/links"], ["/buka/" + l.slug]],
        desc: `<span class="slug">/buka/${esc(l.slug)}</span> &nbsp;${badge(STATUS, l.status)} &nbsp;<span class="muted">v${l.version} · diperbarui ${fmtDT(l.updatedAt)}</span>`, actions: acts.join("") }) + `
      <div class="tabs" role="tablist" aria-label="Bagian detail tautan">${tabs.map(([k, lab]) => `<a role="tab" href="#/links/${l.id}?tab=${k}" aria-selected="${tab === k}" ${tab === k ? 'aria-current="page"' : ""}>${esc(lab)}</a>`).join("")}</div>
      <div role="tabpanel">${panel}</div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* QR (UI-005)                                                        */
  /* ------------------------------------------------------------------ */
  function hashStr(s) { let h = 2166136261; for (let i = 0; i < s.length; i++) { h ^= s.charCodeAt(i); h = Math.imul(h, 16777619); } return h >>> 0; }
  /** ILLUSTRATIVE pattern only — not a scannable QR. Real generator: #16 (server-side, safe SVG). */
  function qrIllustration(text, quiet = 4) {
    const n = 29; let seed = hashStr(text);
    const rnd = () => { seed ^= seed << 13; seed ^= seed >>> 17; seed ^= seed << 5; return ((seed >>> 0) % 1000) / 1000; };
    const cells = [];
    const finder = (x, y) => { for (let i = 0; i < 7; i++) for (let j = 0; j < 7; j++) { const edge = i === 0 || i === 6 || j === 0 || j === 6; const core = i >= 2 && i <= 4 && j >= 2 && j <= 4; if (edge || core) cells.push([x + i, y + j]); } };
    const inFinder = (x, y) => (x < 8 && y < 8) || (x > n - 9 && y < 8) || (x < 8 && y > n - 9);
    for (let x = 0; x < n; x++) for (let y = 0; y < n; y++) { if (inFinder(x, y)) continue; if ((x === 6 || y === 6) ? (x + y) % 2 === 0 : rnd() > 0.52) cells.push([x, y]); }
    finder(0, 0); finder(n - 7, 0); finder(0, n - 7);
    const size = n + quiet * 2;
    return `<svg viewBox="0 0 ${size} ${size}" role="img" aria-label="Ilustrasi kode QR untuk ${esc(text)} (bukan kode yang dapat dipindai)" shape-rendering="crispEdges"><rect width="${size}" height="${size}" fill="#fff"/>${cells.map(([x, y]) => `<rect x="${x + quiet}" y="${y + quiet}" width="1" height="1" fill="#111827"/>`).join("")}</svg>`;
  }
  function qrPanel(l) {
    const isPublic = l.status === "active" || l.status === "scheduled";
    return `<div class="grid grid-main-side">
      <div class="card"><div class="card-head"><div><h2>Pratinjau</h2><p>Konten QR selalu URL pendek — templat/logo tidak dapat mengganti isi yang dikodekan.</p></div></div><div class="card-body">
        <div class="qr-frame ${isPublic ? "" : "watermark"}" id="qrFrame">${qrIllustration(shortUrl(l.slug))}</div>
        <p class="text-xs muted mt-2" style="text-align:center">Ilustrasi prototipe — <strong>bukan QR yang dapat dipindai</strong>. Generator nyata (#16) diuji dengan pemindai mesin (TST-005).</p>
        <div class="dest mt-4"><div class="text-xs muted">Isi yang dikodekan</div><div class="host mono" style="font-size:14px">${esc(shortUrl(l.slug))}</div></div>
      </div></div>
      <form class="card" id="qrForm"><div class="card-head"><h2>Opsi ekspor</h2></div><div class="card-body stack">
        ${isPublic ? "" : `<div class="alert alert-warning">${icon("alert")}<div><span class="title">Tautan belum aktif</span>QR draf diberi watermark dan tidak boleh dicetak untuk publik.</div></div>`}
        <fieldset><legend>Format</legend><div class="radio-cards"><label class="radio-card"><input type="radio" name="fmt" value="svg" checked><span><strong>SVG</strong><br><span class="hint">Vektor, untuk cetak</span></span></label><label class="radio-card"><input type="radio" name="fmt" value="png"><span><strong>PNG</strong><br><span class="hint">Untuk media sosial</span></span></label></div></fieldset>
        <div class="field"><label for="qsize">Ukuran PNG</label><select id="qsize"><option>512 px</option><option selected>1024 px</option><option>2048 px</option></select></div>
        <div class="field"><label for="qec">Koreksi galat</label><select id="qec"><option>L (7%)</option><option selected>M (15%)</option><option>Q (25%)</option><option>H (30%) — wajib bila memakai logo</option></select></div>
        <div class="field"><label for="qquiet">Zona tenang (modul)</label><input id="qquiet" type="number" min="4" max="10" value="4"><span class="hint">Minimal 4 modul sesuai ISO/IEC 18004.</span></div>
        <label class="check"><input type="checkbox" id="qlogo"> <span>Tambahkan logo organisasi di tengah<br><span class="hint">Mengurangi keandalan pindai; uji cetak sebelum distribusi.</span></span></label>
        <label class="check"><input type="checkbox" id="qcap" checked> <span>Cantumkan URL pendek di bawah QR (aksesibilitas)</span></label>
      </div><div class="card-foot row" style="justify-content:flex-end">
        <button class="btn" type="button" data-copy="${esc(shortUrl(l.slug))}">${icon("copy")}Salin URL</button>
        ${can("qr.generate_public") ? `<button class="btn btn-primary" type="submit">${icon("download")}Unduh</button>` : `<button class="btn btn-primary" disabled title="Perlu izin qr.generate_public">${icon("download")}Unduh</button>`}
      </div></form>
    </div>`;
  }
  function viewQr(params) {
    const visible = M.links.filter((l) => inScope(l.unitId) && ["active", "scheduled", "draft", "submitted"].includes(l.status));
    const l = params.id ? M.links.find((x) => x.id === params.id) : visible[0];
    if (!l || !inScope(l.unitId)) return viewNotFound();
    return {
      title: "Kode QR",
      html: pageHead({ title: "Kode QR dinamis", ui: "UI-005", issues: [16], desc: "QR mengodekan URL pendek yang stabil. Saat destinasi berganti, QR tercetak tetap berlaku." }) + `
        <div class="field" style="max-width:520px;margin-bottom:20px"><label for="qrPick">Tautan</label><select id="qrPick">${visible.map((x) => `<option value="${x.id}" ${x.id === l.id ? "selected" : ""}>/buka/${esc(x.slug)} — ${esc(x.title)}</option>`).join("")}</select></div>
        ${qrPanel(l)}`,
      mount() {
        $("#qrPick").addEventListener("change", (e) => { location.hash = "#/qr/" + e.target.value; });
        const f = $("#qrForm"); if (f) f.addEventListener("submit", (e) => { e.preventDefault(); const fmt = f.querySelector("input[name=fmt]:checked").value.toUpperCase(); pushAudit("qr.exported", l.slug + " " + fmt, "—"); toast(`QR ${fmt} untuk <strong>/buka/${esc(l.slug)}</strong> diunduh (simulasi). Checksum dicatat.`); });
        const logo = $("#qlogo"); if (logo) logo.addEventListener("change", () => { if (logo.checked) { $("#qec").value = "H (30%) — wajib bila memakai logo"; announce("Koreksi galat diubah ke H karena logo aktif"); toast("Koreksi galat otomatis diubah ke H karena logo.", "warning"); } });
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Analytics (UI-006)                                           */
  /* ------------------------------------------------------------------ */
  function viewAnalytics(params, query) {
    const linkId = query.get("link");
    const l = linkId ? M.links.find((x) => x.id === linkId) : null;
    if (l && !inScope(l.unitId)) return viewNotFound();
    const data = (l && M.analytics.byLink[l.id]) || M.analytics.overall;
    const valid = data.reduce((a, d) => a + d.valid, 0), bots = data.reduce((a, d) => a + d.bots, 0);
    const maxCh = Math.max(...M.analytics.channels.map((c) => c.valid));
    const visible = M.links.filter((x) => inScope(x.unitId) && x.clicks30 > 0).sort((a, b) => b.clicks30 - a.clicks30);
    return {
      title: "Analitik",
      html: pageHead({ title: l ? "Analitik — /buka/" + l.slug : "Analitik agregat", ui: "UI-006", issues: [17, 33],
        desc: `Hanya hitungan agregat harian. Tidak ada IP, sidik jari peramban, atau data pribadi yang disimpan (ADR-0003). Data per <strong>${fmtDT(M.analytics.asOf)}</strong>.`,
        actions: `<div class="field" style="min-width:220px"><label class="sr-only" for="anLink">Tautan</label><select id="anLink"><option value="">Semua tautan dalam lingkup</option>${visible.map((x) => `<option value="${x.id}" ${l && l.id === x.id ? "selected" : ""}>/buka/${esc(x.slug)}</option>`).join("")}</select></div><select aria-label="Rentang waktu" style="width:auto"><option>30 hari terakhir</option><option>7 hari</option><option>90 hari</option></select>` + (can("analytics.export") ? `<button class="btn" data-action="export-analytics">${icon("download")}Ekspor agregat</button>` : `<button class="btn" disabled title="Perlu izin analytics.export">${icon("lock")}Ekspor</button>`) }) + `
      <div class="grid grid-4">
        <div class="card stat"><div class="label">Klik valid</div><div class="value">${fmtN(valid)}</div><div class="meta">Permintaan GET yang lolos kebijakan & bukan bot</div></div>
        <div class="card stat"><div class="label">Dugaan bot</div><div class="value">${fmtN(bots)}</div><div class="meta">Klasifikasi heuristik — perkiraan</div></div>
        <div class="card stat"><div class="label">Total permintaan</div><div class="value">${fmtN(valid + bots)}</div><div class="meta">Tidak termasuk HEAD & slug tak dikenal</div></div>
        <div class="card stat"><div class="label">Kelengkapan data</div><div class="value" style="color:var(--success-700)">99,8%</div><div class="meta">0,2% penghitung terlewat (dilaporkan, tidak diisi ulang)</div></div>
      </div>
      <div class="alert alert-info mt-6">${icon("info")}<div><span class="title">Cara membaca angka ini</span><p>“Klik valid” adalah <strong>jumlah kunjungan</strong>, bukan jumlah orang. Satu orang dapat memindai QR berkali-kali; beberapa orang dapat berbagi satu perangkat. Jangan gunakan sebagai indikator capaian layanan kesehatan.</p></div></div>
      <div class="grid grid-main-side mt-6">
        <section class="card"><div class="card-head"><div><h2>Tren harian</h2><p>Batang hijau = klik valid; abu-abu = dugaan bot</p></div><div class="legend"><span><i style="background:var(--brand-500)"></i>Klik valid</span><span><i style="background:var(--gray-300)"></i>Dugaan bot</span></div></div><div class="card-body">${barsSvg(data)}${dataTableFor(data)}</div></section>
        <section class="card"><div class="card-head"><div><h2>Per kanal</h2><p>Dari tautan bertanda kanal (P1 #28)</p></div></div><div class="card-body stack-sm">
          ${M.analytics.channels.map((c) => c.valid < 10 ? `<div class="bar-row"><span>${esc(c.label)}</span><div class="bar-track"></div><span class="num muted" title="Disamarkan: kohort kecil">&lt; 10</span></div>` : `<div class="bar-row"><span>${esc(c.label)}</span><div class="bar-track"><div class="bar-fill" style="width:${(c.valid / maxCh) * 100}%"></div></div><span class="num">${fmtN(c.valid)}</span></div>`).join("")}
          <p class="hint mt-2">Nilai &lt; 10 disamarkan untuk mengurangi risiko identifikasi ulang.</p>
        </div></section>
      </div>
      <section class="card mt-6"><div class="card-head"><h2>Per tautan</h2></div><div class="card-body" style="padding:0"><div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Tautan</th><th>Unit</th><th class="num">Klik valid</th><th class="num">Porsi</th></tr></thead><tbody>
        ${visible.map((x) => `<tr><td data-label="Tautan"><a href="#/analytics?link=${x.id}" class="cell-title">${esc(x.title)}</a><div><span class="slug">/buka/${esc(x.slug)}</span></div></td><td data-label="Unit">${esc(unitCode(x.unitId))}</td><td class="num" data-label="Klik valid">${fmtN(x.clicks30)}</td><td class="num" data-label="Porsi">${Math.round((x.clicks30 / visible.reduce((a, y) => a + y.clicks30, 0)) * 100)}%</td></tr>`).join("") || `<tr><td colspan="4">${stateBlock("empty", "Belum ada data", "Statistik muncul setelah tautan aktif menerima kunjungan.")}</td></tr>`}
      </tbody></table></div></div></section>`,
      mount() { $("#anLink").addEventListener("change", (e) => { location.hash = "#/analytics" + (e.target.value ? "?link=" + e.target.value : ""); }); }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Review queue (UI-007, P1)                                    */
  /* ------------------------------------------------------------------ */
  function viewReview(params) {
    const list = M.reviews.filter((r) => { const l = M.links.find((x) => x.id === r.linkId); return l && inScope(l.unitId); });
    const cur = params.id ? list.find((r) => r.id === params.id) : list[0];
    const head = pageHead({ title: "Antrean tinjauan", ui: "UI-007", issues: [27], desc: "Pemisahan tugas: approver tidak dapat menyetujui pengajuan miliknya sendiri. Destinasi berisiko tinggi wajib MFA dan approver independen." });
    if (!list.length) return { title: "Antrean tinjauan", html: head + `<div class="card">${stateBlock("empty", "Tidak ada yang perlu ditinjau", "Semua pengajuan dalam lingkup Anda sudah diproses.")}</div>` };
    const l = M.links.find((x) => x.id === cur.linkId);
    const self = cur.submittedBy === me().id;
    const b = cur.before ? splitUrl(cur.before) : null, a = splitUrl(cur.after);
    return {
      title: "Antrean tinjauan",
      html: head + `<div class="grid" style="grid-template-columns:minmax(260px,340px) minmax(0,1fr)">
        <div class="card card-flush"><div class="card-head"><h2>${list.length} menunggu</h2></div><div class="card-body"><ul style="list-style:none;margin:0;padding:0">${list.map((r) => { const x = M.links.find((y) => y.id === r.linkId); return `<li><a href="#/review/${r.id}" style="display:block;padding:14px 18px;border-bottom:1px solid var(--gray-100);text-decoration:none;color:inherit;${r.id === cur.id ? "background:var(--brand-50);box-shadow:inset 3px 0 0 var(--brand-600)" : ""}" ${r.id === cur.id ? 'aria-current="true"' : ""}><div class="row-between"><span class="slug">/buka/${esc(x.slug)}</span>${badge(RISK, r.risk)}</div><div class="cell-sub mt-2">${r.kind === "new" ? "Tautan baru" : "Perubahan → v" + r.version} · ${esc(userName(r.submittedBy))} · ${fmtD(r.submittedAt)}</div></a></li>`; }).join("")}</ul></div></div>
        <div class="stack">
          <div class="card"><div class="card-head"><div><h2>${esc(l.title)}</h2><p>${cur.kind === "new" ? "Pengajuan tautan baru" : "Perubahan destinasi v" + (cur.version - 1) + " → v" + cur.version} · diajukan ${esc(userName(cur.submittedBy))}, ${fmtDT(cur.submittedAt)}</p></div>${badge(RISK, cur.risk)}</div>
            <div class="card-body stack">
              ${self ? `<div class="alert alert-danger" role="alert">${icon("lock")}<div><span class="title">Anda tidak dapat menyetujui pengajuan Anda sendiri</span>Kebijakan <code>links.approve.separation_of_duties v4</code>. Minta approver lain dalam lingkup yang sama.</div></div>` : ""}
              <div><div class="label" style="margin-bottom:8px">Destinasi (host kanonik ditampilkan penuh)</div>
                <div class="diff">${b ? `<div class="dest before"><div class="text-xs muted">Sebelum · v${cur.version - 1} (aktif)</div><div class="host">${esc(b.host)}</div><div class="path">${esc(b.path)}</div></div><div class="arrow">${icon("arrowRight", 'width="22" height="22"')}</div>` : `<div class="dest"><div class="text-xs muted">Sebelum</div><div class="muted">— (tautan baru)</div></div><div class="arrow">${icon("arrowRight", 'width="22" height="22"')}</div>`}<div class="dest after"><div class="text-xs muted">Sesudah · v${cur.version} (diusulkan)</div><div class="host">${esc(a.host)}</div><div class="path">${esc(a.path)}</div></div></div></div>
              <div class="alert alert-${cur.risk === "high" ? "danger" : cur.risk === "medium" ? "warning" : "success"}">${icon("info")}<div><span class="title">Alasan klasifikasi risiko</span>${esc(cur.reason)}</div></div>
              <fieldset><legend>Daftar periksa approver</legend><div class="stack-sm">
                <label class="check"><input type="checkbox" class="chk"> <span>Domain tujuan milik/diakui organisasi resmi atau ada bukti kepemilikan</span></label>
                <label class="check"><input type="checkbox" class="chk"> <span>Tidak memuat data pribadi, token atau parameter rahasia</span></label>
                <label class="check"><input type="checkbox" class="chk"> <span>Konten sesuai program & masa berlaku</span></label>
                ${cur.risk === "high" ? `<label class="check"><input type="checkbox" class="chk"> <span>Saya telah membuka destinasi di lingkungan aman dan tidak menemukan indikasi phishing</span></label>` : ""}
              </div></fieldset>
            </div>
            <div class="card-foot row" style="justify-content:flex-end">
              <button class="btn" data-action="review-reject" data-id="${cur.id}" ${self ? "disabled" : ""}>${icon("x")}Tolak…</button>
              <button class="btn" data-action="review-changes" data-id="${cur.id}" ${self ? "disabled" : ""}>Minta perbaikan</button>
              <button class="btn btn-primary" id="btnApprove" data-action="review-approve" data-id="${cur.id}" disabled>${icon("check")}Setujui & publikasikan</button>
            </div>
          </div>
          <p class="hint">Persetujuan mengikat ke versi v${cur.version} yang tidak dapat diubah. Bila pengaju mengubah lagi, persetujuan ini batal (409).</p>
        </div>
      </div>`,
      mount() {
        const chks = $$(".chk"), btn = $("#btnApprove");
        const upd = () => { btn.disabled = self || !chks.every((c) => c.checked); };
        chks.forEach((c) => c.addEventListener("change", upd));
        if (self) btn.title = "Tidak boleh menyetujui pengajuan sendiri";
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Audit                                                        */
  /* ------------------------------------------------------------------ */
  function auditTable(rows, compact) {
    if (!rows.length) return stateBlock("empty", "Belum ada peristiwa audit", "Setiap perubahan penting dicatat di sini dalam transaksi yang sama.");
    return `<div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Waktu</th><th>Aktor</th><th>Aksi</th><th>Objek</th><th>Alasan</th>${compact ? "" : '<th class="hide-sm">Rantai hash</th>'}</tr></thead><tbody>
      ${rows.map((e) => `<tr><td data-label="Waktu" class="text-xs">${fmtDT(e.at)}</td><td data-label="Aktor">${esc(e.actor)}</td><td data-label="Aksi"><code class="text-xs">${esc(e.action)}</code></td><td data-label="Objek">${esc(e.target)}</td><td data-label="Alasan">${esc(e.reason)}</td>${compact ? "" : `<td class="hide-sm"><span class="hash" title="hash sebelumnya ${esc(e.prev)}">${esc(e.hash)}</span></td>`}</tr>`).join("")}
    </tbody></table></div>`;
  }
  function viewAudit() {
    return {
      title: "Jejak audit",
      html: pageHead({ title: "Jejak audit", ui: "AUDIT", issues: [18], desc: "Catatan append-only dengan rantai hash. Tidak memuat kata sandi, token, atau URL dengan parameter rahasia. Auditor hanya dapat membaca.",
        actions: `<button class="btn" data-action="verify-chain">${icon("shield")}Verifikasi rantai</button>` }) + `
      <div class="card"><div class="toolbar"><div class="grow"><input type="search" placeholder="Cari aktor, aksi, objek" aria-label="Cari audit"></div><select aria-label="Jenis aksi" style="width:auto"><option>Semua aksi</option><option>link.*</option><option>user.*</option><option>user_role.*</option><option>abac_policy.*</option></select><input type="date" aria-label="Dari tanggal" value="2026-10-01"><input type="date" aria-label="Sampai tanggal" value="2026-10-31"></div>${auditTable(M.audit)}</div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Units (UI-017)                                               */
  /* ------------------------------------------------------------------ */
  function viewUnits(params) {
    const sel = M.units.find((u) => u.id === (params.id || "u-cab-ut")) || M.units[0];
    const node = (u) => { const kids = M.units.filter((c) => c.parentId === u.id); const vis = inScope(u.id); return `<li><a class="node ${u.id === sel.id ? "sel" : ""}" href="#/units/${u.id}" style="text-decoration:none;color:inherit;${vis ? "" : "opacity:.45"}" ${u.id === sel.id ? 'aria-current="true"' : ""}>${icon(u.type === "cabang" ? "home" : u.type === "organisasi" ? "shield" : "layers", 'width="16" height="16"')}<span>${esc(u.name)}</span>${u.status === "inactive" ? '<span class="badge b-gray">Nonaktif</span>' : ""}${vis ? "" : `<span class="sr-only">(di luar lingkup)</span>${icon("lock", 'width="12" height="12"')}`}</a>${kids.length ? `<ul>${kids.map(node).join("")}</ul>` : ""}</li>`; };
    const members = M.users.filter((u) => u.unitId === sel.id);
    const allowed = inScope(sel.id);
    return {
      title: "Unit & hierarki",
      html: pageHead({ title: "Unit & hierarki", ui: "UI-017", issues: [39], desc: "Struktur organisasi menentukan lingkup data (RLS). Lingkup <em>descendant</em> mencakup unit turunan. Admin unit tidak dapat mengubah unit lain.",
        actions: can("units.manage") ? `<button class="btn btn-primary" data-action="todo">${icon("plus")}Tambah unit</button>` : "" }) + `
      <div class="grid" style="grid-template-columns:minmax(280px,380px) minmax(0,1fr)">
        <div class="card"><div class="card-head"><h2>Struktur</h2></div><div class="card-body"><ul class="tree">${M.units.filter((u) => !u.parentId).map(node).join("")}</ul></div></div>
        <div class="card">${allowed ? `<div class="card-head"><div><h2>${esc(sel.name)}</h2><p>Kode ${esc(sel.code)} · ${esc(sel.type)} · ${sel.status === "active" ? "aktif" : "nonaktif"}</p></div>${can("units.manage") ? `<button class="btn btn-sm" data-action="todo">${icon("edit")}Ubah</button>` : ""}</div>
          <div class="card-body"><div class="grid grid-3" style="margin-bottom:20px"><div><div class="muted text-xs">Anggota</div><div class="stat" style="padding:0"><div class="value" style="font-size:24px">${members.length}</div></div></div><div><div class="muted text-xs">Tautan</div><div class="stat" style="padding:0"><div class="value" style="font-size:24px">${M.links.filter((l) => l.unitId === sel.id).length}</div></div></div><div><div class="muted text-xs">Admin unit</div><div style="margin-top:8px">${members.filter((m) => m.roles.includes("unit_admin")).map((m) => esc(m.name)).join(", ") || "—"}</div></div></div>
          <h3 style="margin-bottom:8px">Keanggotaan</h3>
          ${members.length ? `<div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Nama</th><th>Peran</th><th>Status</th></tr></thead><tbody>${members.map((m) => `<tr><td data-label="Nama">${esc(m.name)}</td><td data-label="Peran">${m.roles.map((r) => `<span class="badge b-brand no-dot">${esc(roleLabel(r))}</span>`).join(" ")}</td><td data-label="Status">${userStatusBadge(m.status)}</td></tr>`).join("")}</tbody></table></div>` : `<p class="muted">Belum ada anggota.</p>`}
          </div>` : stateBlock("denied", "Di luar lingkup Anda", "Anda dapat melihat struktur, tetapi detail anggota dan tautan unit ini dilindungi RLS.")}</div>
      </div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: System status (UI-010)                                       */
  /* ------------------------------------------------------------------ */
  function viewSystem() {
    const st = { ok: ["b-success", "OK"], unknown: ["b-warning", "Belum diverifikasi"], unavailable: ["b-gray", "Tidak tersedia"], fail: ["b-danger", "Gagal"] };
    return {
      title: "Status hosting",
      html: pageHead({ title: "Status hosting & basis data", ui: "UI-010", issues: [1, 38, 43], desc: "Hanya admin. Tidak menampilkan rahasia, kredensial, atau path server lengkap." }) + `
      <div class="alert alert-warning">${icon("alert")}<div><span class="title">Belum ada rilis</span>Seluruh pemeriksaan berstatus “belum diverifikasi” sampai audit hosting SPEC-01 selesai. Ini sesuai keadaan nyata repositori (spesifikasi saja).</div></div>
      <div class="grid grid-main-side mt-6">
        <div class="card"><div class="card-head"><h2>Pemeriksaan</h2><button class="btn btn-sm" data-action="recheck">${icon("refresh")}Periksa ulang</button></div><div class="card-body" style="padding:0"><div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Komponen</th><th>Status</th><th>Catatan</th></tr></thead><tbody>
          ${M.system.checks.map((c) => `<tr><td data-label="Komponen" class="cell-title">${esc(c.label)}</td><td data-label="Status"><span class="badge ${st[c.status][0]}">${st[c.status][1]}</span></td><td data-label="Catatan" class="text-xs">${esc(c.note)}</td></tr>`).join("")}
        </tbody></table></div></div></div>
        <div class="card"><div class="card-head"><h2>Build</h2></div><div class="card-body"><dl class="kv" style="grid-template-columns:110px 1fr">${Object.entries({ Versi: M.system.build.version, Commit: M.system.build.sha, Dibangun: M.system.build.builtAt, "SHA-256": M.system.build.artifactSha256 }).map(([k, v]) => `<dt>${k}</dt><dd class="mono text-xs">${esc(v)}</dd>`).join("")}</dl>
          <hr><h3 style="margin-bottom:8px">Sintetis</h3><p class="text-xs muted">Probe GET /buka/health-probe (slug sintetis) dari jaringan Indonesia — p95 target ≤ 300 ms (usulan, belum diukur).</p></div></div>
      </div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Users (UI-011)                                               */
  /* ------------------------------------------------------------------ */
  function userStatusBadge(s) { return badge({ active: { label: "Aktif", cls: "b-success" }, invited: { label: "Diundang", cls: "b-info" }, suspended: { label: "Ditangguhkan", cls: "b-danger" }, disabled: { label: "Dinonaktifkan", cls: "b-gray" } }, s); }
  function viewUsers(params) {
    const rows = M.users.filter((u) => inScope(u.unitId));
    const sel = params.id ? rows.find((u) => u.id === params.id) : null;
    if (params.id && !sel) return viewNotFound();
    const drawer = sel ? `<div class="card"><div class="card-head"><div class="row"><span class="avatar">${esc(sel.name.split(" ").map((s) => s[0]).join("").slice(0, 2))}</span><div><h2>${esc(sel.name)}</h2><p>${esc(sel.email)}</p></div></div><a class="btn btn-sm btn-ghost" href="#/users" aria-label="Tutup detail">${icon("x")}</a></div>
      <div class="card-body stack"><dl class="kv" style="grid-template-columns:130px 1fr"><dt>Status</dt><dd>${userStatusBadge(sel.status)}</dd><dt>Unit</dt><dd>${esc(unitName(sel.unitId))}</dd><dt>Peran</dt><dd>${sel.roles.map((r) => `<span class="badge b-brand no-dot">${esc(roleLabel(r))}</span>`).join(" ")}</dd><dt>MFA</dt><dd>${sel.mfa ? '<span class="badge b-success">Aktif (TOTP)</span>' : '<span class="badge b-warning">Belum aktif</span>'}</dd><dt>Login terakhir</dt><dd>${fmtDT(sel.lastLogin)}</dd><dt>Sesi aktif</dt><dd>${sel.sessions}</dd></dl>
      ${!sel.mfa ? `<div class="alert alert-warning">${icon("alert")}<div>Pengguna tanpa MFA tidak dapat melakukan aksi berisiko tinggi (kebijakan ABAC).</div></div>` : ""}
      ${sel.id === me().id ? `<div class="alert alert-info">${icon("info")}<div>Ini akun Anda. Anda tidak dapat mengubah peran atau menonaktifkan diri sendiri.</div></div>` : ""}
      </div>
      <div class="card-foot row" style="justify-content:flex-end">
        ${actionBtn("users.disable", icon("logout") + "Cabut semua sesi", `data-action="revoke-sessions" data-id="${sel.id}" ${sel.sessions ? "" : "disabled"}`)}
        ${sel.status === "active" ? actionBtn("users.disable", icon("pause") + "Tangguhkan…", `data-action="suspend-user" data-id="${sel.id}" ${sel.id === me().id ? "disabled" : ""}`) : sel.status === "suspended" ? actionBtn("users.disable", "Aktifkan kembali…", `data-action="reactivate-user" data-id="${sel.id}"`) : ""}
        ${can("user_roles.assign") ? `<a class="btn btn-primary" href="#/assignments?user=${sel.id}">${icon("key")}Kelola peran</a>` : ""}
      </div></div>` : "";
    return {
      title: "Pengguna",
      html: pageHead({ title: "Pengguna", ui: "UI-011", issues: [39], desc: `Lingkup ${esc(scopeLabel())}. Tidak ada kata sandi yang ditampilkan atau disimpan dalam bentuk teks. Undangan berlaku 72 jam.`,
        actions: can("users.invite") ? `<button class="btn btn-primary" data-action="invite">${icon("plus")}Undang pengguna</button>` : "" }) + `
      <div class="grid ${sel ? "grid-main-side" : ""}">
        <div class="card"><div class="toolbar"><div class="grow"><input type="search" placeholder="Cari nama atau email" aria-label="Cari pengguna"></div><select aria-label="Status" style="width:auto"><option>Semua status</option><option>Aktif</option><option>Diundang</option><option>Ditangguhkan</option><option>Dinonaktifkan</option></select><select aria-label="MFA" style="width:auto"><option>MFA: semua</option><option>MFA aktif</option><option>Tanpa MFA</option></select></div>
          <div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Pengguna</th><th>Unit</th><th>Peran</th><th>Status</th><th class="hide-sm">MFA</th><th class="hide-sm">Login terakhir</th></tr></thead><tbody>
          ${rows.map((u) => `<tr ${sel && sel.id === u.id ? 'style="background:var(--brand-50)"' : ""}><td data-label="Pengguna"><a class="cell-title" href="#/users/${u.id}">${esc(u.name)}</a><div class="cell-sub">${esc(u.email)}</div></td><td data-label="Unit">${esc(unitCode(u.unitId))}</td><td data-label="Peran">${u.roles.map((r) => `<span class="badge b-brand no-dot">${esc(roleLabel(r))}</span>`).join(" ")}</td><td data-label="Status">${userStatusBadge(u.status)}</td><td class="hide-sm">${u.mfa ? icon("check", 'width="16" style="color:var(--success-600)"') + '<span class="sr-only">MFA aktif</span>' : '<span class="badge b-warning no-dot">Tidak</span>'}</td><td class="hide-sm text-xs">${fmtDT(u.lastLogin)}</td></tr>`).join("")}
          </tbody></table></div></div>
        ${drawer}
      </div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Roles (UI-012)                                               */
  /* ------------------------------------------------------------------ */
  function viewRoles() {
    return {
      title: "Peran",
      html: pageHead({ title: "Peran", ui: "UI-012", issues: [40], desc: "Peran bawaan dilindungi (tidak dapat dihapus, kunci tidak berubah). Peran kustom berversi dan wajib persetujuan independen sebelum aktif.",
        actions: can("roles.create") ? `<button class="btn btn-primary" data-action="todo">${icon("plus")}Peran kustom</button>` : `<button class="btn" disabled title="Hanya Pemilik Platform (roles.create)">${icon("lock")}Peran kustom</button>` }) + `
      <div class="grid grid-3">${M.roles.map((r) => `<div class="card"><div class="card-body stack-sm">
        <div class="row-between"><code class="text-xs">${esc(r.key)}</code>${r.protected ? `<span class="badge b-gray no-dot">${icon("lock", 'width="11" height="11"')} Dilindungi</span>` : `<span class="badge b-warning">Draf</span>`}</div>
        <h3>${esc(r.label)}</h3><p class="muted text-xs mb-0">${esc(r.desc)}</p>
        <div class="row-between mt-2"><span class="text-xs muted">${r.members} anggota · v${r.version}</span><a class="btn btn-sm" href="#/permissions?role=${r.key}">Lihat izin</a></div>
      </div></div>`).join("")}</div>
      <div class="alert alert-neutral mt-6">${icon("info")}<div><span class="title">Invarian</span>Peran <code>platform_owner</code> harus selalu memiliki minimal 1 anggota aktif dengan MFA. Sistem menolak pencabutan/penonaktifan pemilik terakhir.</div></div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Permission matrix (UI-013)                                   */
  /* ------------------------------------------------------------------ */
  function viewPermissions(params, query) {
    const roleKeys = ["platform_owner", "org_admin", "unit_admin", "editor", "approver", "analyst", "auditor", "authenticated_user"];
    const editable = can("roles.permissions.update") === "Y";
    const hl = query.get("role");
    const SENSITIVE = ["roles.permissions.update", "policies.publish", "settings.security", "user_roles.assign", "users.disable", "links.approve", "links.suspend"];
    const cell = (v) => v === "Y" ? '<span class="cellmark y" title="Global">✓</span>' : v === "S" ? '<span class="cellmark s" title="Terbatas lingkup">lingkup</span>' : '<span class="cellmark n" aria-label="Tidak">—</span>';
    return {
      title: "Matriks izin",
      html: pageHead({ title: "Matriks izin", ui: "UI-013", issues: [40], desc: "Katalog <code>resource.action</code> dikelola di kode sumber; tidak ada string izin bebas tanpa penegakan. ✓ = global, “lingkup” = dibatasi unit/kepemilikan.",
        actions: editable ? `<button class="btn" id="btnEditMx">${icon("edit")}Usulkan perubahan</button>` : `<span class="badge b-gray no-dot">${icon("lock", 'width="11" height="11"')} Baca saja untuk peran Anda</span>` }) + `
      <div id="mxNotice"></div>
      <div class="card card-flush"><div class="card-body"><div class="table-wrap" style="max-height:70vh"><table class="matrix" id="mx">
        <thead><tr><th scope="col">Izin</th>${roleKeys.map((k) => `<th scope="col" ${hl === k ? 'style="background:var(--brand-50);color:var(--brand-700)"' : ""}>${esc(roleLabel(k))}</th>`).join("")}<th scope="col" style="background:var(--warning-50)">Editor Kampanye Humas <span class="badge b-warning no-dot">draf</span></th></tr></thead>
        <tbody>${M.permissionGroups.map((g) => `<tr class="grp"><td colspan="${roleKeys.length + 2}">${esc(g.group)}</td></tr>` + g.items.map((p) => `<tr><td><code class="text-xs">${esc(p)}</code>${SENSITIVE.includes(p) ? ` <span class="badge b-danger no-dot" title="Izin sensitif — perubahan butuh persetujuan independen + MFA">sensitif</span>` : ""}</td>${roleKeys.map((k) => `<td ${hl === k ? 'style="background:var(--brand-50)"' : ""}>${cell(M.grantTable[p][k])}</td>`).join("")}<td style="background:#fffdf5"><input type="checkbox" class="mxc" data-perm="${p}" aria-label="${esc(p)} untuk Editor Kampanye Humas" ${["links.list_internal", "links.create_draft", "links.update_draft", "links.submit", "campaigns.read", "analytics.view"].includes(p) ? "checked" : ""} disabled></td></tr>`).join("")).join("")}</tbody>
      </table></div></div></div>`,
      mount() {
        const b = $("#btnEditMx"); if (!b) return;
        const initial = new Map($$(".mxc").map((c) => [c.dataset.perm, c.checked]));
        b.addEventListener("click", () => {
          $$(".mxc").forEach((c) => (c.disabled = false));
          b.disabled = true;
          const upd = () => {
            const changed = $$(".mxc").filter((c) => c.checked !== initial.get(c.dataset.perm));
            $$(".mxc").forEach((c) => c.parentElement.classList.toggle("changed", c.checked !== initial.get(c.dataset.perm)));
            const sens = changed.filter((c) => SENSITIVE.includes(c.dataset.perm) && c.checked);
            $("#mxNotice").innerHTML = changed.length ? `<div class="alert ${sens.length ? "alert-danger" : "alert-warning"}" style="margin-bottom:16px">${icon("alert")}<div><span class="title">${changed.length} perubahan belum diajukan</span>${changed.map((c) => `<code>${c.checked ? "+" : "−"} ${esc(c.dataset.perm)}</code>`).join(" ")}${sens.length ? `<p class="mt-2 mb-0"><strong>Peringatan eskalasi hak:</strong> izin sensitif ditambahkan. Wajib MFA ulang dan approver independen.</p>` : ""}<div class="row mt-2"><button class="btn btn-sm btn-primary" data-action="submit-matrix">Ajukan untuk persetujuan</button></div></div></div>` : "";
          };
          $$(".mxc").forEach((c) => c.addEventListener("change", upd));
          toast("Mode usulan aktif: hanya kolom peran kustom (draf) yang dapat diubah.", "warning");
        });
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: ABAC policies (UI-014)                                       */
  /* ------------------------------------------------------------------ */
  const ATTRS = [
    ["actor.mfa_verified", "Aktor: MFA terverifikasi", "bool"], ["actor.id", "Aktor: ID", "ref"], ["actor.unit_ids", "Aktor: unit aktif", "list"],
    ["actor.account_status", "Aktor: status akun", "enum"], ["resource.unit_id", "Sumber: unit pemilik", "ref"], ["resource.creator_id", "Sumber: pembuat", "ref"],
    ["resource.risk_level", "Sumber: tingkat risiko", "enum"], ["resource.status", "Sumber: status", "enum"], ["env.time_wib", "Lingkungan: jam (WIB)", "time"],
    ["env.emergency_state", "Lingkungan: keadaan darurat", "bool"], ["request.cohort_min", "Permintaan: kohort minimum", "number"]
  ];
  const OPS = [["eq", "sama dengan"], ["neq", "tidak sama dengan"], ["in", "termasuk dalam"], ["not_in", "tidak termasuk"], ["gte", "≥"], ["lte", "≤"], ["is_true", "bernilai benar"]];
  function ruleRow(r, i) {
    return `<div class="rule"><div><label class="sr-only" for="ra${i}">Atribut</label><select id="ra${i}" class="r-attr">${ATTRS.map(([k, l]) => `<option value="${k}" ${r[0] === k ? "selected" : ""}>${l}</option>`).join("")}</select></div>
      <div><label class="sr-only" for="ro${i}">Operator</label><select id="ro${i}" class="r-op">${OPS.map(([k, l]) => `<option value="${k}" ${r[1] === k ? "selected" : ""}>${l}</option>`).join("")}</select></div>
      <div><label class="sr-only" for="rv${i}">Nilai</label><input id="rv${i}" class="r-val" type="text" value="${esc(r[2])}"></div>
      <button type="button" class="btn btn-ghost btn-icon" data-remove-rule aria-label="Hapus kondisi">${icon("x")}</button></div>`;
  }
  function viewPolicies(params) {
    if (!params.id) {
      return {
        title: "Kebijakan ABAC",
        html: pageHead({ title: "Kebijakan ABAC", ui: "UI-014", issues: [41], desc: "Aturan deklaratif dengan atribut & operator yang di-whitelist — tanpa skrip PHP/SQL. Setiap versi disimulasikan, ditinjau independen, lalu diaktifkan; dapat di-rollback.",
          actions: can("policies.create") ? `<a class="btn btn-primary" href="#/policies/pol-export">${icon("plus")}Kebijakan baru</a>` : "" }) + `
        <div class="card card-flush"><div class="card-body"><div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Kebijakan</th><th>Sumber.aksi</th><th>Versi</th><th>Status</th><th>Pemilik</th><th>Diperbarui</th></tr></thead><tbody>
        ${M.policies.map((p) => `<tr><td data-label="Kebijakan"><a class="cell-title" href="#/policies/${p.id}">${esc(p.key)}</a><div class="cell-sub">${esc(p.desc)}</div></td><td data-label="Sumber.aksi"><code class="text-xs">${p.resource}.${p.action}</code></td><td data-label="Versi">v${p.version}</td><td data-label="Status">${badge({ active: { label: "Aktif", cls: "b-success" }, draft: { label: "Draf", cls: "b-gray" } }, p.status)}</td><td data-label="Pemilik">${esc(p.owner)}</td><td data-label="Diperbarui" class="text-xs">${fmtD(p.updated + "T12:00:00Z")}</td></tr>`).join("")}
        </tbody></table></div></div></div>`
      };
    }
    const pol = M.policies.find((p) => p.id === params.id);
    if (!pol) return viewNotFound();
    const isApprove = pol.id === "pol-approve";
    const allow = isApprove ? [["actor.account_status", "eq", "active"], ["resource.unit_id", "in", "actor.unit_ids"], ["resource.status", "eq", "submitted"]] : [["actor.account_status", "eq", "active"], ["resource.unit_id", "in", "actor.unit_ids"], ["request.cohort_min", "gte", "10"], ["env.time_wib", "lte", "17:00"]];
    const deny = isApprove ? [["resource.creator_id", "eq", "actor.id"], ["resource.risk_level", "eq", "high"]] : [["env.emergency_state", "is_true", ""]];
    const editable = can("policies.create") && pol.status !== "active";
    const stage = pol.status === "active" ? 4 : 0;
    const vectors = isApprove ? [
      ["Approver unit sama, risiko rendah, bukan pembuat", "ALLOW", "ALLOW"],
      ["Approver = pembuat (self-approval)", "DENY", "DENY"],
      ["Risiko tinggi, approver independen, tanpa MFA", "DENY", "DENY"],
      ["Approver unit lain (Cabang B)", "DENY", "DENY"],
      ["Akun ditangguhkan", "DENY", "DENY"]
    ] : [
      ["Analis Layanan ekspor kohort ≥ 10, jam 10.00", "ALLOW", "ALLOW"],
      ["Ekspor kohort 7", "DENY", "DENY"],
      ["Ekspor jam 21.00", "DENY", "DENY"],
      ["Keadaan darurat aktif", "DENY", "—"]
    ];
    return {
      title: pol.key,
      html: pageHead({ title: pol.key, ui: "UI-014", issues: [41], crumbs: [["Kebijakan ABAC", "#/policies"], [pol.key]], desc: esc(pol.desc) }) + `
      <div class="card" style="margin-bottom:20px"><div class="card-body"><ol class="stepper" aria-label="Siklus versi kebijakan">${["Draf", "Simulasi", "Diajukan", "Ditinjau independen", "Aktif"].map((s, i) => `<li class="${i < stage ? "done" : i === stage ? "current" : ""}" ${i === stage ? 'aria-current="step"' : ""}>${s}</li>`).join("")}</ol></div></div>
      ${pol.status === "active" ? `<div class="alert alert-info" style="margin-bottom:20px">${icon("lock")}<div><span class="title">Versi aktif v${pol.version} tidak dapat diubah</span>Buat versi v${pol.version + 1} sebagai draf untuk mengusulkan perubahan. Rollback ke v${pol.version - 1} tersedia dengan persetujuan.</div></div>` : ""}
      <div class="grid grid-main-side">
        <form class="card" id="polForm"><div class="card-head"><div><h2>Aturan v${pol.version}${pol.status === "draft" ? " (draf)" : ""}</h2><p>Target: <code>${pol.resource}.${pol.action}</code> · DENY selalu mengalahkan ALLOW</p></div></div>
          <div class="card-body stack">
            <div class="rule-group"><div class="row-between"><strong>IZINKAN bila SEMUA kondisi terpenuhi</strong><span class="joiner">ALL</span></div><div id="allowRules">${allow.map((r, i) => ruleRow(r, "a" + i)).join("")}</div>${editable ? `<button type="button" class="btn btn-sm mt-2" data-add-rule="allowRules">${icon("plus")}Tambah kondisi</button>` : ""}</div>
            <div class="rule-group deny"><div class="row-between"><strong>TOLAK bila SALAH SATU terpenuhi</strong><span class="joiner" style="background:var(--danger-50);color:var(--danger-700)">ANY · override</span></div><div id="denyRules">${deny.map((r, i) => ruleRow(r, "d" + i)).join("")}</div>${editable ? `<button type="button" class="btn btn-sm mt-2" data-add-rule="denyRules">${icon("plus")}Tambah kondisi</button>` : ""}
              ${isApprove ? `<p class="hint mt-2">Kondisi “risiko tinggi” pada blok TOLAK berlaku kecuali <code>actor.mfa_verified</code> = benar dan approver ≠ pembuat (pengecualian terstruktur, bukan skrip).</p>` : ""}</div>
            <details><summary class="text-xs" style="cursor:pointer;font-weight:600">Pratinjau JSON (skema tervalidasi, disimpan sebagai JSONB immutable)</summary><pre class="json mt-2" id="polJson"></pre></details>
          </div>
          <div class="card-foot row" style="justify-content:flex-end">
            ${pol.status === "active" ? `<button type="button" class="btn" data-action="todo">Rollback ke v${pol.version - 1}…</button><button type="button" class="btn btn-primary" data-action="todo" ${can("policies.create") ? "" : "disabled"}>Buat draf v${pol.version + 1}</button>` : `<button type="button" class="btn" ${editable ? "" : "disabled"} data-action="save-policy">Simpan draf</button><button type="button" class="btn" id="btnSim" ${can("policies.simulate") ? "" : "disabled"}>${icon("play")}Jalankan simulasi</button><button type="button" class="btn btn-primary" id="btnSubmitPol" disabled title="Jalankan simulasi terlebih dahulu">${icon("send")}Ajukan tinjauan</button>`}
          </div></form>
        <div class="stack">
          <div class="card"><div class="card-head"><div><h2>Vektor uji simulasi</h2><p>Hasil yang diharapkan vs aktual</p></div></div><div class="card-body" style="padding:0"><table id="vecTable"><thead><tr><th>Skenario</th><th>Harapan</th><th>Hasil</th></tr></thead><tbody>${vectors.map((v) => `<tr><td class="text-xs">${esc(v[0])}</td><td><span class="badge ${v[1] === "ALLOW" ? "b-success" : "b-danger"} no-dot">${v[1]}</span></td><td class="vres">${pol.status === "active" ? `<span class="badge ${v[2] === "ALLOW" ? "b-success" : "b-danger"} no-dot">${v[2]}</span>` : '<span class="muted text-xs">belum dijalankan</span>'}</td></tr>`).join("")}</tbody></table></div></div>
          <div class="card"><div class="card-head"><h2>Tata kelola</h2></div><div class="card-body"><dl class="kv" style="grid-template-columns:120px 1fr"><dt>Pemilik</dt><dd>${esc(pol.owner)}</dd><dt>Penyusun</dt><dd>${esc(me().name)}</dd><dt>Peninjau</dt><dd>Wajib berbeda dari penyusun + MFA</dd><dt>Checksum</dt><dd class="hash">sha256:7c1e…${hashStr(pol.key).toString(16).slice(0, 4)}</dd></dl></div></div>
        </div>
      </div>`,
      mount() {
        const form = $("#polForm");
        const sync = () => {
          const read = (id) => $$("#" + id + " .rule").map((r) => ({ attr: $(".r-attr", r).value, op: $(".r-op", r).value, value: $(".r-val", r).value }));
          $("#polJson").textContent = JSON.stringify({ schema: "awshortlink.abac/v1", target: pol.resource + "." + pol.action, version: pol.version, effect_order: "deny_overrides", allow: { all: read("allowRules") }, deny: { any: read("denyRules") } }, null, 2);
        };
        sync();
        $$("select, input, [data-remove-rule]", form).forEach((el) => { el.disabled = !editable; if (!editable && el.matches("[data-remove-rule]")) el.hidden = true; });
        form.addEventListener("input", sync); form.addEventListener("change", sync);
        $$("[data-add-rule]", form).forEach((b) => { b.disabled = false; b.addEventListener("click", () => { const host = $("#" + b.dataset.addRule); host.insertAdjacentHTML("beforeend", ruleRow(["actor.mfa_verified", "is_true", ""], "n" + Date.now())); sync(); $(".rule:last-child select", host).focus(); }); });
        form.addEventListener("click", (e) => { const rm = e.target.closest("[data-remove-rule]"); if (rm && editable) { rm.closest(".rule").remove(); sync(); } });
        const sim = $("#btnSim");
        if (sim) { sim.disabled = !can("policies.simulate"); sim.addEventListener("click", () => {
          $$("#vecTable .vres").forEach((td) => (td.innerHTML = '<div class="skeleton" style="width:60px"></div>'));
          setTimeout(() => {
            let allPass = true;
            $$("#vecTable tbody tr").forEach((tr, i) => { const v = vectors[i]; const res = v[2] === "—" ? (v[1]) : v[2]; const pass = res === v[1]; allPass = allPass && pass; $(".vres", tr).innerHTML = `<span class="badge ${res === "ALLOW" ? "b-success" : "b-danger"} no-dot">${res}</span> ${pass ? icon("check", 'width="14" style="color:var(--success-600)"') : icon("x", 'width="14" style="color:var(--danger-600)"')}`; });
            const sb = $("#btnSubmitPol"); sb.disabled = !allPass || !can("policies.create"); sb.title = allPass ? "" : "Ada vektor gagal";
            announce(allPass ? "Simulasi selesai: semua vektor lolos" : "Simulasi selesai: ada vektor gagal");
            toast(allPass ? `Simulasi: ${vectors.length}/${vectors.length} vektor sesuai harapan.` : "Simulasi: ada vektor yang gagal.", allPass ? "success" : "danger");
          }, 700);
        }); }
        const sb = $("#btnSubmitPol");
        if (sb) sb.addEventListener("click", () => modal({ title: "Ajukan kebijakan untuk tinjauan independen", tone: "info", withReason: true, confirmLabel: "Ajukan", body: `<p>Versi <strong>v${pol.version}</strong> akan dikunci (checksum) dan dikirim ke peninjau. Anda <strong>tidak</strong> dapat menyetujui kebijakan yang Anda susun sendiri.</p>`, onConfirm: (reason) => { pushAudit("abac_policy.submitted", pol.key + " v" + pol.version, reason); toast("Kebijakan diajukan. Menunggu peninjau independen."); } }));
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Assignments (UI-015)                                         */
  /* ------------------------------------------------------------------ */
  const CEILING = { platform_owner: ["platform_owner", "org_admin", "unit_admin", "editor", "approver", "analyst", "auditor", "authenticated_user"], org_admin: ["unit_admin", "editor", "approver", "analyst", "auditor", "authenticated_user"], unit_admin: ["editor", "analyst", "authenticated_user"] };
  function viewAssignments(params, query) {
    const preUser = query.get("user");
    const grantable = CEILING[persona().role] || [];
    const users = M.users.filter((u) => inScope(u.unitId) && u.status !== "disabled" && u.id !== me().id); // self-grant is never offered (and is rejected server-side)
    const units = M.units.filter((u) => inScope(u.id) && u.status === "active");
    const stBadge = { active: ["b-success", "Aktif"], scheduled: ["b-info", "Terjadwal"], revoked: ["b-gray", "Dicabut"], pending: ["b-warning", "Menunggu persetujuan"], expired: ["b-gray", "Kedaluwarsa"] };
    return {
      title: "Penugasan peran",
      html: pageHead({ title: "Penugasan peran", ui: "UI-015", issues: [40], desc: `Hibah peran ber-lingkup dengan masa berlaku. Plafon delegasi Anda (${esc(roleLabel(persona().role))}): ${grantable.length ? grantable.map((k) => `<code>${k}</code>`).join(" ") : "tidak ada"}.` }) + `
      <div class="grid grid-main-side">
        <div class="card card-flush"><div class="card-head"><h2>Hibah aktif & riwayat</h2><span class="muted text-xs">Riwayat tidak dapat dihapus</span></div><div class="card-body"><div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Pengguna</th><th>Peran</th><th>Lingkup</th><th>Berlaku</th><th>Status</th><th></th></tr></thead><tbody>
          ${M.assignments.filter((a) => inScope(a.unitId)).map((a) => `<tr><td data-label="Pengguna" class="cell-title">${esc(a.user)}</td><td data-label="Peran"><span class="badge b-brand no-dot">${esc(roleLabel(a.role))}</span></td><td data-label="Lingkup"><span class="text-xs muted">${esc(a.scopeType)}</span><div>${esc(a.scope)}</div></td><td data-label="Berlaku" class="text-xs">${fmtD(a.from + "T12:00:00Z")} – ${a.until ? fmtD(a.until + "T12:00:00Z") : "∞"}</td><td data-label="Status"><span class="badge ${stBadge[a.status][0]}">${stBadge[a.status][1]}</span>${a.status === "pending" ? '<div class="cell-sub">Hibah global — dual control</div>' : ""}</td><td>${a.status === "active" && can("user_roles.revoke") && a.user !== me().name ? `<button class="btn btn-sm" data-action="revoke-grant" data-id="${a.id}">Cabut…</button>` : ""}</td></tr>`).join("")}
        </tbody></table></div></div></div>
        <form class="card" id="grantForm" novalidate><div class="card-head"><h2>Hibah baru</h2></div><div class="card-body stack">
          <div class="field"><label for="g-user">Pengguna<span class="req">*</span></label><select id="g-user">${users.map((u) => `<option value="${u.id}" ${preUser === u.id ? "selected" : ""}>${esc(u.name)} — ${esc(unitCode(u.unitId))}</option>`).join("")}</select><span class="hint">Akun Anda sendiri tidak ditampilkan: hibah untuk diri sendiri selalu ditolak.</span></div>
          <div class="field"><label for="g-role">Peran<span class="req">*</span></label><select id="g-role">${M.roles.filter((r) => r.status === "active").map((r) => `<option value="${r.key}" ${r.key === grantable[1] || (grantable.length === 1 && r.key === grantable[0]) ? "selected" : ""}>${esc(r.label)}${grantable.includes(r.key) ? "" : " (di atas plafon Anda)"}</option>`).join("")}</select><span class="hint">Peran di atas plafon tetap ditampilkan agar penolakan dapat dijelaskan.</span></div>
          <fieldset><legend>Jenis lingkup</legend><div class="radio-cards">${[["unit", "Unit", "Hanya unit terpilih"], ["descendant", "Unit + turunan", "Termasuk sub-unit"], ["owned", "Milik sendiri", "Hanya sumber yang dibuat"], ["global", "Global", "Semua unit — dual control"]].map(([k, l, h], i) => `<label class="radio-card"><input type="radio" name="g-scope" value="${k}" ${i === 0 ? "checked" : ""}><span><strong>${l}</strong><br><span class="hint">${h}</span></span></label>`).join("")}</div></fieldset>
          <div class="field"><label for="g-unit">Unit</label><select id="g-unit">${units.map((u) => `<option value="${u.id}">${esc(u.name)}</option>`).join("")}</select></div>
          <div class="grid grid-2"><div class="field"><label for="g-from">Mulai<span class="req">*</span></label><input id="g-from" type="date" value="2026-11-01"></div><div class="field"><label for="g-until">Berakhir</label><input id="g-until" type="date"><span class="hint">Disarankan untuk hibah sementara.</span></div></div>
          <div class="field"><label for="g-reason">Alasan<span class="req">*</span></label><textarea id="g-reason" placeholder="Contoh: Staf pemasaran baru, SK No. …"></textarea></div>
          <div id="grantMsg" aria-live="polite"></div>
        </div><div class="card-foot row" style="justify-content:flex-end"><button class="btn btn-primary" type="submit" ${can("user_roles.assign") ? "" : "disabled"}>Berikan peran</button></div></form>
      </div>`,
      mount() {
        const form = $("#grantForm");
        form.addEventListener("submit", (e) => {
          e.preventDefault();
          const role = $("#g-role").value, scope = form.querySelector("input[name=g-scope]:checked").value, user = M.users.find((u) => u.id === $("#g-user").value), reason = $("#g-reason").value.trim();
          const msg = $("#grantMsg");
          if (user.id === me().id) { msg.innerHTML = `<div class="alert alert-danger" role="alert">${icon("lock")}<div><span class="title">Ditolak: tidak boleh memberi peran kepada diri sendiri</span><code>forbidden.self_grant</code></div></div>`; return; }
          if (!grantable.includes(role)) { msg.innerHTML = `<div class="alert alert-danger" role="alert">${icon("lock")}<div><span class="title">Ditolak: melebihi plafon delegasi</span>Peran <code>${esc(role)}</code> berada di atas plafon ${esc(roleLabel(persona().role))}. Kebijakan <code>user_roles.assign.delegation_ceiling v3</code>.<br><span class="text-xs">ID permintaan ${reqId()} · tercatat di audit akses</span></div></div>`; pushAudit("access.denied", "assign " + role + " → " + user.name, "delegation_ceiling"); return; }
          if (scope === "global" && persona().role !== "platform_owner" && persona().role !== "org_admin") { msg.innerHTML = `<div class="alert alert-danger" role="alert">${icon("lock")}<div><span class="title">Ditolak: lingkup global di luar wewenang Anda</span></div></div>`; return; }
          if (reason.length < 8) { msg.innerHTML = `<div class="alert alert-warning" role="alert">${icon("alert")}<div>Alasan wajib diisi (min. 8 karakter).</div></div>`; $("#g-reason").setAttribute("aria-invalid", "true"); $("#g-reason").focus(); return; }
          const sensitive = scope === "global" || ["org_admin", "platform_owner", "approver"].includes(role);
          M.assignments.unshift({ id: "as-" + Date.now(), unitId: scope === "global" ? "u-root" : $("#g-unit").value, user: user.name, role, scopeType: scope, scope: scope === "global" ? "Global" : unitName($("#g-unit").value), from: $("#g-from").value, until: $("#g-until").value || null, approvedBy: sensitive ? null : me().name, status: sensitive ? "pending" : "active" });
          pushAudit(sensitive ? "access_change.requested" : "user_role.assigned", user.name + " → " + role, reason);
          toast(sensitive ? "Hibah sensitif diajukan — menunggu persetujuan independen." : `Peran ${esc(roleLabel(role))} diberikan kepada ${esc(user.name)}.`);
          render();
        });
      }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: Effective access inspector (UI-016)                          */
  /* ------------------------------------------------------------------ */
  const SCENARIOS = [
    { label: "Editor Pemasaran mengubah tautan Cabang Utara", user: "usr-04", action: "links.update_draft", res: "lnk-panduan", verdict: "deny", fail: 3, reason: "abac.unit_scope_mismatch", note: "RBAC lolos (editor punya links.update_draft lingkup), ABAC gagal: resource.unit_id ∉ actor.unit_ids. RLS juga akan mengembalikan 0 baris." },
    { label: "Editor Pemasaran mengubah draf di unitnya sendiri", user: "usr-04", action: "links.update_draft", res: "lnk-katalog", verdict: "allow", fail: -1, reason: "allow", note: "Semua lapisan mengizinkan." },
    { label: "Approver menyetujui pengajuannya sendiri", user: "usr-05", action: "links.approve", res: "lnk-kampanye", verdict: "deny", fail: 3, reason: "abac.self_approval_forbidden", note: "Kebijakan links.approve.separation_of_duties v4 (DENY override)." },
    { label: "Analis membaca jejak audit", user: "usr-06", action: "audit.view", res: "audit", verdict: "deny", fail: 2, reason: "rbac.missing_permission", note: "Peran analyst tidak memiliki audit.view." },
    { label: "Akun ditangguhkan mencoba membuat draf", user: "usr-09", action: "links.create_draft", res: "lnk-hoaks", verdict: "deny", fail: 0, reason: "account.suspended", note: "Ditolak di lapisan pertama; sesi telah dicabut." },
    { label: "Analis Layanan melihat statistik Promo 62", user: "usr-06", action: "analytics.view", res: "lnk-promo62", verdict: "allow", fail: -1, reason: "allow", note: "Agregat saja; kohort < 10 disamarkan." }
  ];
  function viewInspector(params, query) {
    const si = Number(query.get("s") || 0);
    const sc = SCENARIOS[si] || SCENARIOS[0];
    const steps = [["Identitas & status akun", "account"], ["MFA / kekuatan sesi", "mfa"], ["RBAC: izin peran", "rbac"], ["ABAC: kebijakan berversi", "abac"], ["Laravel Policy / Gate", "policy"], ["PostgreSQL RLS (lingkup baris)", "rls"]];
    const u = M.users.find((x) => x.id === sc.user);
    const l = M.links.find((x) => x.id === sc.res);
    return {
      title: "Inspektur akses",
      html: pageHead({ title: "Inspektur akses efektif", ui: "UI-016", issues: [42], desc: "Menjelaskan mengapa suatu aksi diizinkan/ditolak beserta versi kebijakan — tanpa menampilkan data privat unit lain. Hasil inspeksi juga diaudit." }) + `
      <div class="grid grid-main-side">
        <div class="stack">
          <form class="card" id="inspForm"><div class="card-head"><h2>Pertanyaan</h2></div><div class="card-body grid grid-3">
            <div class="field"><label for="i-user">Aktor</label><select id="i-user">${M.users.filter((x) => inScope(x.unitId)).map((x) => `<option ${x.id === sc.user ? "selected" : ""}>${esc(x.name)}</option>`).join("")}</select></div>
            <div class="field"><label for="i-act">Aksi</label><select id="i-act">${Object.keys(M.grantTable).map((p) => `<option ${p === sc.action ? "selected" : ""}>${p}</option>`).join("")}</select></div>
            <div class="field"><label for="i-res">Sumber</label><select id="i-res"><option>${l ? "/buka/" + esc(l.slug) + " (" + esc(unitCode(l.unitId)) + ")" : "Jejak audit"}</option></select></div>
          </div><div class="card-foot row" style="justify-content:flex-end"><button class="btn btn-primary" type="submit">${icon("eye")}Periksa</button></div></form>
          <div class="verdict ${sc.verdict}" role="status"><div class="big">${sc.verdict === "allow" ? "DIIZINKAN" : "DITOLAK"}</div><div><div><strong>${esc(u.name)}</strong> → <code>${esc(sc.action)}</code></div><div class="text-xs">Kode alasan: <code>${esc(sc.reason)}</code> · kebijakan aktif ${sc.action.startsWith("links.approve") ? "links.approve v4" : "links.write.unit_scope v2"} · ${reqId()}</div></div></div>
          <div class="card"><div class="card-head"><div><h2>Jejak keputusan</h2><p>Semua lapisan harus mengizinkan (deny-by-default)</p></div></div><div class="card-body"><ol class="trace">
            ${steps.map(([t], i) => { const cls = sc.fail === -1 || i < sc.fail ? "pass" : i === sc.fail ? "fail" : "skip"; return `<li class="${cls}"><span class="n">${i + 1}</span><div><strong>${t}</strong>${cls === "fail" ? `<div class="text-xs text-danger">${esc(sc.note)}</div>` : cls === "skip" ? '<div class="text-xs muted">Tidak dievaluasi (sudah ditolak)</div>' : ""}</div><span class="badge ${cls === "pass" ? "b-success" : cls === "fail" ? "b-danger" : "b-gray"} no-dot">${cls === "pass" ? "lolos" : cls === "fail" ? "tolak" : "—"}</span></li>`; }).join("")}
          </ol>${sc.verdict === "allow" ? `<p class="hint mt-4">${esc(sc.note)}</p>` : ""}</div></div>
        </div>
        <div class="card"><div class="card-head"><h2>Skenario cepat</h2></div><div class="card-body stack-sm">${SCENARIOS.map((s, i) => `<a class="dir-item" href="#/inspector?s=${i}" style="padding:12px;${i === si ? "border-color:var(--brand-500);background:var(--brand-50)" : ""}" ${i === si ? 'aria-current="true"' : ""}><span class="badge ${s.verdict === "allow" ? "b-success" : "b-danger"} no-dot">${s.verdict === "allow" ? "IZIN" : "TOLAK"}</span><span class="text-xs">${esc(s.label)}</span></a>`).join("")}</div></div>
      </div>`,
      mount() { $("#inspForm").addEventListener("submit", (e) => { e.preventDefault(); location.hash = "#/inspector?s=" + ((si + 1) % SCENARIOS.length); }); }
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: My workspace (UI-018)                                        */
  /* ------------------------------------------------------------------ */
  function viewMe() {
    const u = me(), p = persona();
    const myLinks = M.links.filter((l) => l.creatorId === u.id);
    const perms = Object.keys(M.grantTable).filter((k) => can(k));
    return {
      title: "Ruang kerja saya",
      html: pageHead({ title: "Ruang kerja saya", ui: "UI-018", issues: [39], desc: "Profil, keamanan akun dan hak akses efektif Anda. Anda tidak dapat mengubah peran sendiri." }) + `
      <div class="grid grid-3">
        <div class="card"><div class="card-head"><h2>Profil</h2></div><div class="card-body"><div class="row" style="margin-bottom:16px"><span class="avatar" style="width:48px;height:48px">${esc(p.initials)}</span><div><strong>${esc(u.name)}</strong><div class="cell-sub">${esc(u.email)}</div></div></div><dl class="kv" style="grid-template-columns:90px 1fr"><dt>Unit</dt><dd>${esc(unitName(u.unitId))}</dd><dt>Lingkup</dt><dd>${esc(scopeLabel())}</dd></dl></div></div>
        <div class="card"><div class="card-head"><h2>Keamanan</h2></div><div class="card-body stack-sm">
          <div class="row-between"><span>Autentikasi dua faktor</span>${p.mfa ? '<span class="badge b-success">Aktif</span>' : '<span class="badge b-warning">Belum aktif</span>'}</div>
          ${p.mfa ? "" : `<div class="alert alert-warning">${icon("alert")}<div>Aktifkan MFA. Tanpa MFA, aksi berisiko tinggi akan ditolak.</div></div>`}
          <button class="btn btn-sm" data-action="todo">${p.mfa ? "Kelola perangkat MFA" : "Aktifkan MFA"}</button>
          <hr style="margin:8px 0"><div class="label">Sesi aktif</div>
          <div class="row-between text-xs"><span>${icon("server", 'width="14"')} Chrome · Jakarta · sesi ini</span><span class="badge b-success no-dot">Saat ini</span></div>
          <div class="row-between text-xs"><span>Firefox · 2 hari lalu</span><button class="btn btn-sm" data-action="revoke-own">Cabut</button></div>
        </div></div>
        <div class="card"><div class="card-head"><h2>Peran saya</h2></div><div class="card-body stack-sm">
          <div><span class="badge b-brand no-dot">${esc(roleLabel(p.role))}</span> <span class="text-xs muted">@ ${esc(scopeLabel())}</span></div>
          <details><summary class="text-xs" style="cursor:pointer;font-weight:600">${perms.length} izin efektif</summary><div class="row mt-2" style="gap:4px">${perms.map((k) => `<code class="text-xs" style="background:var(--gray-100);padding:1px 6px;border-radius:4px">${k}${can(k) === "S" ? "*" : ""}</code>`).join("")}</div><p class="hint mt-2">* dibatasi lingkup unit</p></details>
          <a class="btn btn-sm" href="#/inspector">Mengapa saya tidak bisa…?</a>
        </div></div>
      </div>
      <section class="card mt-6"><div class="card-head"><h2>Tautan yang saya buat</h2>${can("links.create_draft") ? `<a class="btn btn-sm btn-primary" href="#/links/new">${icon("plus")}Buat</a>` : ""}</div><div class="card-body" style="padding:0">${myLinks.length ? `<div class="table-wrap"><table class="stack-sm-table"><thead><tr><th>Tautan</th><th>Status</th><th>Diperbarui</th></tr></thead><tbody>${myLinks.map((l) => `<tr><td data-label="Tautan"><a href="#/links/${l.id}" class="cell-title">${esc(l.title)}</a><div><span class="slug">/buka/${esc(l.slug)}</span></div></td><td data-label="Status">${badge(STATUS, l.status)}</td><td data-label="Diperbarui" class="text-xs">${fmtDT(l.updatedAt)}</td></tr>`).join("")}</tbody></table></div>` : stateBlock("empty", "Belum ada tautan", "Tautan yang Anda buat akan muncul di sini.")}</div></section>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* VIEW: State catalog                                                */
  /* ------------------------------------------------------------------ */
  function viewStates() {
    return {
      title: "Katalog state",
      html: pageHead({ title: "Katalog state komponen", ui: "DESIGN-SYSTEM", desc: "Setiap layar wajib mendukung state berikut (ui-ux.md). Dipakai pada uji aksesibilitas & review desain." }) + `
      <div class="grid grid-2">
        <div class="card"><div class="card-head"><h2>Memuat</h2><code class="text-xs">aria-busy="true"</code></div><div class="card-body stack-sm"><div class="skeleton" style="width:60%"></div><div class="skeleton" style="width:90%"></div><div class="skeleton" style="width:40%"></div></div></div>
        <div class="card">${stateBlock("empty", "Kosong", "Jelaskan mengapa kosong dan apa langkah berikutnya.", '<button class="btn btn-primary btn-sm">Aksi utama</button>')}</div>
        <div class="card">${stateBlock("error", "Galat server (5xx)", "Pesan aman tanpa detail teknis; sertakan ID permintaan. <code>req_8f2a…</code>", '<button class="btn btn-sm">Coba lagi</button>')}</div>
        <div class="card">${stateBlock("denied", "Akses ditolak (403)", "Sebutkan izin yang kurang, bukan data yang disembunyikan.")}</div>
        <div class="card"><div class="card-body"><div class="alert alert-warning">${icon("alert")}<div><span class="title">Konflik versi (409)</span>Data telah diubah orang lain. Muat ulang lalu terapkan ulang perubahan Anda.</div></div></div></div>
        <div class="card"><div class="card-body"><div class="error-summary"><h2>Periksa 2 isian berikut</h2><ul><li><a href="#/states">Slug: sudah dipakai</a></li><li><a href="#/states">Destinasi: hanya https://</a></li></ul></div></div></div>
        <div class="card"><div class="card-body stack-sm"><div class="label">Badge status tautan</div><div class="row">${Object.keys(STATUS).map((k) => badge(STATUS, k)).join("")}</div><div class="label mt-2">Badge risiko destinasi</div><div class="row">${Object.keys(RISK).map((k) => badge(RISK, k)).join("")}</div></div></div>
        <div class="card"><div class="card-body stack-sm"><div class="label">Tombol</div><div class="row"><button class="btn btn-primary">Utama</button><button class="btn">Sekunder</button><button class="btn btn-danger">Destruktif</button><button class="btn btn-ghost">Ghost</button><button class="btn" disabled>Nonaktif</button></div><div class="label mt-2">Notifikasi</div><div class="row"><button class="btn btn-sm" data-action="demo-toast">Tampilkan toast</button><button class="btn btn-sm" data-action="demo-modal">Modal konfirmasi berketik</button></div></div></div>
      </div>`
    };
  }

  /* ------------------------------------------------------------------ */
  /* PUBLIC pages (UI-009) & AUTH (UI-008)                              */
  /* ------------------------------------------------------------------ */
  function publicLayout(inner) {
    return `<div class="public">
      <header class="public-head"><div class="inner"><a class="brand" href="#/p/landing" style="border:0;padding:0;height:auto"><span class="brand-mark">${icon("link", 'width="20" height="20"')}</span><span><span class="brand-name">Tautan Resmi AhliWeb</span><br><span class="brand-sub">ahliweb.com</span></span></a><a class="btn btn-sm btn-ghost" href="#/">${icon("map")}Peta prototipe</a></div></header>
      <main class="public-main" id="main" tabindex="-1">${inner}</main>
      <footer class="public-foot"><div class="inner row-between"><span>© AhliWeb · Tautan pendek resmi hanya dibuat oleh staf berwenang.</span><span><a href="#/p/report">Laporkan tautan mencurigakan</a> · <a href="#/p/privacy">Privasi</a></span></div></footer>
    </div>`;
  }
  function viewPublic(kind) {
    const pubDir = M.links.filter((l) => l.status === "active" && ["promo62", "survei", "cabang", "materi-pelatihan", "kampanye-layanan"].includes(l.slug));
    if (kind === "landing") return { title: "Tautan resmi AhliWeb", html: publicLayout(`
      <section class="public-hero"><span class="badge b-brand no-dot" style="margin-bottom:12px">${icon("shield", 'width="12" height="12"')} s.ahliweb.com/buka/</span><h1>Tautan pendek resmi AhliWeb</h1><p>Alamat <strong>/buka/…</strong> hanya diterbitkan oleh AhliWeb. Sebelum membuka tautan dari pesan berantai, pastikan alamatnya diawali <strong>s.ahliweb.com/buka/</strong>.</p></section>
      <form class="public-card mt-6" role="search" id="pubSearch"><label class="label" for="pq">Cari layanan atau program</label><div class="input-group mt-2"><input id="pq" type="search" placeholder="Contoh: cabang, kampanye, survei"><button class="btn btn-primary" type="submit">${icon("search")}Cari</button></div><p class="hint mt-2">Hanya menampilkan tautan publik yang telah disetujui. Direktori ini opsional dan menunggu persetujuan institusi (#20).</p></form>
      <h2 class="mt-6" style="margin-bottom:12px">Tautan populer</h2>
      <div class="grid grid-2">${pubDir.map((l) => `<a class="dir-item" href="#/p/redirect/${l.slug}"><span class="stat"><span class="icon" style="background:var(--brand-50);color:var(--brand-700);width:40px;height:40px">${icon("link")}</span></span><div style="flex:1"><div class="cell-title">${esc(l.title)}</div><div class="slug" style="display:inline-block;margin-top:4px">/buka/${esc(l.slug)}</div><div class="cell-sub mt-2">Menuju: <strong>${esc(splitUrl(l.destination).host)}</strong>${l.risk !== "low" ? ' <span class="badge b-warning no-dot">situs di luar AhliWeb</span>' : ""}</div></div></a>`).join("")}</div>
      <div class="alert alert-info mt-6">${icon("info")}<div><span class="title">Privasi</span>Kami hanya menghitung jumlah kunjungan per hari. Kami tidak menyimpan alamat IP, lokasi, atau identitas Anda.</div></div>`) };
    if (kind === "404") return { title: "Tautan tidak ditemukan", html: publicLayout(`<div class="error-page"><div class="error-code" aria-hidden="true">404</div><h1 class="mt-4">Tautan tidak ditemukan</h1><p class="mt-2">Alamat yang Anda buka tidak terdaftar, belum aktif, atau sudah tidak tersedia. Periksa kembali ejaannya.</p><div class="row mt-6" style="justify-content:center"><a class="btn btn-primary" href="#/p/landing">Lihat tautan resmi</a><a class="btn" href="#/p/report">Laporkan masalah</a></div><p class="hint mt-6">HTTP 404 · tidak ada pengalihan otomatis ke situs lain.</p></div>`) };
    if (kind === "410") return { title: "Tautan telah berakhir", html: publicLayout(`<div class="error-page e410"><div class="error-code" aria-hidden="true">410</div><h1 class="mt-4">Tautan ini telah berakhir</h1><p class="mt-2">Program atau informasi pada tautan ini sudah selesai masa berlakunya. Informasi terbaru tersedia di situs resmi AhliWeb.</p><div class="row mt-6" style="justify-content:center"><a class="btn btn-primary" href="#/p/landing">Lihat tautan resmi</a></div><p class="hint mt-6">HTTP 410 · slug dicadangkan permanen dan tidak akan dipakai untuk tujuan lain.</p></div>`) };
    if (kind === "503") return { title: "Layanan sementara tidak tersedia", html: publicLayout(`<div class="error-page e503"><div class="error-code" aria-hidden="true">503</div><h1 class="mt-4">Layanan sementara tidak tersedia</h1><p class="mt-2">Kami tidak dapat memastikan tujuan tautan ini dengan aman saat ini. Silakan coba beberapa menit lagi.</p><div class="row mt-6" style="justify-content:center"><a class="btn btn-primary" href="#/p/503">Coba lagi</a></div><p class="hint mt-6">HTTP 503 · Retry-After · gagal-tertutup: tidak mengalihkan bila status tautan tidak dapat diverifikasi.</p></div>`) };
    if (kind === "report") return { title: "Laporkan tautan", html: publicLayout(`<div style="max-width:620px;margin:0 auto"><h1>Laporkan tautan mencurigakan</h1><p class="mt-2 muted">Laporan diteruskan ke tim administrator. Jangan cantumkan data pribadi atau data pasien. <span class="tag-p1">P1 #34</span></p><form class="public-card stack mt-4" id="reportForm"><div class="field"><label for="rp-url">Alamat tautan<span class="req">*</span></label><input id="rp-url" type="url" placeholder="https://s.ahliweb.com/buka/…"></div><div class="field"><label for="rp-why">Apa yang terjadi?<span class="req">*</span></label><select id="rp-why"><option>Mengarah ke situs palsu/phishing</option><option>Konten tidak sesuai</option><option>Tautan rusak</option><option>Lainnya</option></select></div><div class="field"><label for="rp-note">Keterangan (opsional)</label><textarea id="rp-note"></textarea></div><div class="field"><label for="rp-mail">Email untuk tindak lanjut (opsional)</label><input id="rp-mail" type="email"><span class="hint">Hanya dipakai untuk laporan ini; dihapus setelah kasus ditutup.</span></div><button class="btn btn-primary btn-lg" type="submit">Kirim laporan</button></form></div>`), mount() { $("#reportForm").addEventListener("submit", (e) => { e.preventDefault(); toast("Laporan terkirim. Nomor tiket: LAP-2026-0042 (simulasi)."); }); } };
    if (kind === "privacy") return { title: "Privasi", html: publicLayout(`<div style="max-width:720px;margin:0 auto" class="stack"><h1>Pemberitahuan privasi (draf)</h1><div class="alert alert-warning">${icon("alert")}<div>Teks final menunggu keputusan pengendali data / DPO sesuai UU No. 27/2022.</div></div><div class="public-card stack-sm"><h2>Apa yang kami catat</h2><p>Jumlah kunjungan per tautan per hari dan perkiraan lalu lintas otomatis (bot). Tidak ada alamat IP lengkap, cookie pelacak, sidik jari perangkat, atau lokasi presisi.</p><h2>Berapa lama</h2><p>Agregat harian diusulkan ≤ 13 bulan, sesuai jadwal retensi arsip yang disetujui.</p><h2>Tujuan tautan</h2><p>Situs tujuan di luar AhliWeb memiliki kebijakan privasinya sendiri.</p></div></div>`) };
    return null;
  }
  function viewRedirectSim(slug) {
    const l = M.links.find((x) => x.slug === slug);
    const st = l ? l.status : null;
    if (!l || ["draft", "submitted", "scheduled", "rejected"].includes(st)) return viewPublic("404");
    if (st === "expired" || st === "archived") return viewPublic("410");
    if (st === "suspended") return viewPublic("404");
    const d = splitUrl(l.destination);
    return { title: "Pengalihan", html: publicLayout(`<div class="error-page"><div class="public-card stack" style="text-align:left"><span class="badge b-info no-dot">Simulasi resolver · bukan halaman yang dilihat warga</span><h1 style="font-size:22px">GET /buka/${esc(slug)}</h1><pre class="json">HTTP/1.1 302 Found
Location: ${esc(l.destination)}
Cache-Control: no-store
Referrer-Policy: no-referrer
X-Content-Type-Options: nosniff</pre><p class="text-xs muted mb-0">Pada sistem nyata, peramban langsung berpindah ke <strong>${esc(d.host)}</strong> tanpa halaman antara. Penghitung klik tidak memblokir pengalihan; tidak ada pengambilan DNS/HTTP ke tujuan.</p><a class="btn" href="#/p/landing">Kembali</a></div></div>`) };
  }

  function viewLogin(step) {
    const aside = `<aside class="auth-aside"><div class="row"><span class="brand-mark">${icon("link", 'width="20" height="20"')}</span><strong style="color:#fff">AW Shortlink</strong></div><div><h2>Kelola tautan resmi dengan aman dan akuntabel.</h2><ul class="mt-4"><li>Setiap perubahan tercatat dan dapat ditelusuri</li><li>Destinasi diperiksa kebijakan sebelum tayang</li><li>Akses dibatasi per unit kerja</li></ul></div><p class="text-xs" style="color:#a7e8dc">Hanya untuk staf berwenang AhliWeb.</p></aside>`;
    if (step === "mfa") return { title: "Verifikasi dua langkah", bare: true, html: `<div class="auth">${aside}<main class="auth-main" id="main" tabindex="-1"><form class="auth-card stack" id="mfaForm"><span class="ui-id">UI-008</span><h1>Verifikasi dua langkah</h1><p class="muted">Masukkan 6 digit kode dari aplikasi autentikator Anda.</p><fieldset><legend class="sr-only">Kode 6 digit</legend><div class="otp">${Array.from({ length: 6 }).map((_, i) => `<input type="text" inputmode="numeric" maxlength="1" aria-label="Digit ${i + 1}" autocomplete="${i === 0 ? "one-time-code" : "off"}">`).join("")}</div></fieldset><div id="mfaErr" aria-live="assertive"></div><button class="btn btn-primary btn-lg" type="submit">Verifikasi</button><a href="#/login" class="text-xs">Gunakan kode pemulihan</a></form></main></div>`,
      mount() { const ins = $$(".otp input"); ins[0].focus(); ins.forEach((el, i) => el.addEventListener("input", () => { el.value = el.value.replace(/\D/g, ""); if (el.value && ins[i + 1]) ins[i + 1].focus(); })); $("#mfaForm").addEventListener("submit", (e) => { e.preventDefault(); const code = ins.map((x) => x.value).join(""); if (code.length < 6) { $("#mfaErr").innerHTML = `<p class="error-text">${icon("x", 'width="14"')} Kode harus 6 digit.</p>`; ins[code.length].focus(); return; } location.hash = "#/dashboard"; toast("Berhasil masuk. Sesi berakhir otomatis setelah 30 menit tidak aktif."); }); } };
    if (step === "locked") return { title: "Akun terkunci", bare: true, html: `<div class="auth">${aside}<main class="auth-main" id="main" tabindex="-1"><div class="auth-card stack"><div class="alert alert-danger">${icon("lock")}<div><span class="title">Akun terkunci sementara</span>Terlalu banyak percobaan gagal. Coba lagi dalam 15 menit atau hubungi admin utama.</div></div><a class="btn" href="#/login">Kembali</a></div></main></div>` };
    return { title: "Masuk", bare: true, html: `<div class="auth">${aside}<main class="auth-main" id="main" tabindex="-1"><form class="auth-card stack" id="loginForm" novalidate><span class="ui-id">UI-008</span><h1>Masuk ke panel</h1><p class="muted">Gunakan akun yang diberikan admin utama. Tidak ada pendaftaran mandiri.</p><div id="loginErr" aria-live="assertive"></div><div class="field"><label for="l-email">Email kerja</label><input id="l-email" type="email" autocomplete="username" value="sari.w@contoh.invalid"></div><div class="field"><div class="row-between"><label for="l-pw">Kata sandi</label><a class="text-xs" href="#/login">Lupa kata sandi?</a></div><input id="l-pw" type="password" autocomplete="current-password"></div><button class="btn btn-primary btn-lg" type="submit">Masuk</button><p class="hint">Coba: kosongkan kata sandi → galat · ketik <code>salah</code> → kredensial salah · ketik <code>kunci</code> → akun terkunci.</p></form></main></div>`,
      mount() { $("#loginForm").addEventListener("submit", (e) => { e.preventDefault(); const pw = $("#l-pw").value; const er = $("#loginErr"); if (!pw) { er.innerHTML = `<div class="alert alert-danger">${icon("x")}<div>Kata sandi wajib diisi.</div></div>`; $("#l-pw").setAttribute("aria-invalid", "true"); $("#l-pw").focus(); return; } if (pw === "kunci") { location.hash = "#/login/locked"; return; } if (pw === "salah") { er.innerHTML = `<div class="alert alert-danger">${icon("x")}<div>Email atau kata sandi tidak sesuai.<br><span class="text-xs">Pesan sengaja umum agar tidak membocorkan keberadaan akun.</span></div></div>`; return; } location.hash = "#/login/mfa"; }); } };
  }

  /* ------------------------------------------------------------------ */
  /* Router                                                             */
  /* ------------------------------------------------------------------ */
  const ROUTES = [
    [/^\/$/, viewHub, null],
    [/^\/dashboard$/, viewDashboard, "links.list_internal"],
    [/^\/links$/, viewLinks, "links.list_internal"],
    [/^\/links\/new$/, viewLinkForm, "links.create_draft"],
    [/^\/links\/(?<id>[\w-]+)\/edit$/, viewLinkForm, "links.list_internal"],
    [/^\/links\/(?<id>[\w-]+)$/, viewLinkDetail, "links.list_internal"],
    [/^\/qr(?:\/(?<id>[\w-]+))?$/, viewQr, "qr.generate_public"],
    [/^\/analytics$/, viewAnalytics, "analytics.view"],
    [/^\/review(?:\/(?<id>[\w-]+))?$/, viewReview, "links.approve"],
    [/^\/audit$/, viewAudit, "audit.view"],
    [/^\/units(?:\/(?<id>[\w-]+))?$/, viewUnits, "units.read"],
    [/^\/system$/, viewSystem, "system.health"],
    [/^\/users(?:\/(?<id>[\w-]+))?$/, viewUsers, "users.read"],
    [/^\/roles$/, viewRoles, "roles.read"],
    [/^\/permissions$/, viewPermissions, "permissions.read"],
    [/^\/policies(?:\/(?<id>[\w-]+))?$/, viewPolicies, "policies.read"],
    [/^\/assignments$/, viewAssignments, "user_roles.assign"],
    [/^\/inspector$/, viewInspector, "access.inspect"],
    [/^\/me$/, viewMe, null],
    [/^\/states$/, viewStates, null]
  ];

  function render() {
    window.onbeforeunload = null;
    const raw = location.hash.replace(/^#/, "") || "/";
    const [path, qs] = raw.split("?");
    const query = new URLSearchParams(qs || "");
    const app = $("#app");
    let view;
    if (path.startsWith("/p/")) {
      const seg = path.slice(3);
      view = seg.startsWith("redirect/") ? viewRedirectSim(seg.slice(9)) : viewPublic(seg) || viewPublic("404");
      app.innerHTML = view.html;
    } else if (path.startsWith("/login")) {
      view = viewLogin(path.split("/")[2]);
      app.innerHTML = view.html;
    } else {
      const match = ROUTES.find(([re]) => re.test(path));
      if (!match) view = viewNotFound();
      else {
        const [re, fn, perm] = match;
        const params = (path.match(re).groups) || {};
        view = perm && !can(perm) ? viewDenied({ perm }) : fn(params, query);
      }
      app.innerHTML = shell(path, view.html);
      bindShell();
    }
    document.title = (view.title || "AW Shortlink") + " · AW Shortlink (prototipe)";
    if (view.mount) view.mount();
    const h = $("#pageTitle") || $("#main h1") || $("#main");
    if (h && render.navigated) { if (!h.hasAttribute("tabindex")) h.setAttribute("tabindex", "-1"); h.focus({ preventScroll: false }); }
    render.navigated = true;
    announce(view.title || "");
  }

  function bindShell() {
    const sel = $("#personaSel");
    if (sel) sel.addEventListener("change", () => {
      state.personaId = sel.value;
      try { sessionStorage.setItem("aw.persona", sel.value); } catch (e) { /* ignore */ }
      state.linkFilter = { q: "", status: "", unit: "", risk: "" };
      render();
      toast(`Mode peran: <strong>${esc(roleLabel(persona().role))}</strong> · lingkup ${esc(scopeLabel())}`, "warning");
    });
    const mb = $("#menuBtn"), sb = $("#sidebar");
    if (mb) mb.addEventListener("click", () => {
      const open = !sb.classList.contains("open");
      sb.classList.toggle("open", open); mb.setAttribute("aria-expanded", String(open));
      let scrim = $(".scrim");
      if (open && !scrim) { scrim = document.createElement("div"); scrim.className = "scrim"; scrim.addEventListener("click", () => mb.click()); document.body.appendChild(scrim); }
      if (!open && scrim) scrim.remove();
      if (open) { const first = $("a", sb); if (first) first.focus(); }
    });
    const gs = $("#gsearch");
    if (gs) gs.addEventListener("keydown", (e) => { if (e.key === "Enter") { state.linkFilter.q = gs.value; location.hash = "#/links"; render(); } });
  }

  /* ------------------------------------------------------------------ */
  /* Global action delegation                                           */
  /* ------------------------------------------------------------------ */
  document.addEventListener("click", (e) => {
    const copy = e.target.closest("[data-copy]");
    if (copy) { e.preventDefault(); const t = copy.dataset.copy; (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(() => toast("URL disalin: <code>" + esc(t) + "</code>"), () => toast("Salin manual: " + esc(t), "warning")); return; }
    const a = e.target.closest("[data-action]");
    if (!a || a.disabled) return;
    const id = a.dataset.id;
    const link = id ? M.links.find((l) => l.id === id) : null;
    const act = a.dataset.action;
    const done = (msg, tone) => { render(); toast(msg, tone); };
    switch (act) {
      case "reset-filter": state.linkFilter = { q: "", status: "", unit: "", risk: "" }; render(); break;
      case "submit": link.status = "submitted"; pushAudit("link.submitted", link.slug + " v" + link.version, "—"); M.reviews.unshift({ id: "rev-" + Date.now(), linkId: link.id, kind: "new", submittedBy: me().id, submittedAt: new Date().toISOString(), version: link.version, risk: link.risk, before: null, after: link.destination, reason: RISK[link.risk].note }); done("Diajukan untuk ditinjau."); break;
      case "suspend":
        modal({ title: "Tangguhkan /buka/" + link.slug + "?", tone: "danger", withReason: true, requireText: "TANGGUHKAN", confirmLabel: "Tangguhkan sekarang",
          body: `<p>Pengunjung akan segera berhenti dialihkan (berlaku pada permintaan berikutnya, tanpa cache). QR tercetak akan menampilkan halaman tidak tersedia.</p><div class="dest"><div class="text-xs muted">Destinasi saat ini</div><div class="host">${esc(splitUrl(link.destination).host)}</div></div>`,
          onConfirm: (r) => { link.status = "suspended"; pushAudit("link.suspended", link.slug + " v" + link.version, r); done(`<strong>/buka/${esc(link.slug)}</strong> ditangguhkan. Tercatat di audit.`, "warning"); } });
        break;
      case "restore": modal({ title: "Pulihkan tautan?", tone: "warning", withReason: true, confirmLabel: "Ajukan pemulihan", body: "<p>Pemulihan tautan yang ditangguhkan memerlukan persetujuan approver kedua dan penutupan insiden.</p>", onConfirm: (r) => { pushAudit("link.restore_requested", link.slug, r); done("Permintaan pemulihan diajukan."); } }); break;
      case "archive": modal({ title: "Arsipkan /buka/" + link.slug + "?", tone: "warning", withReason: true, confirmLabel: "Arsipkan", body: "<p>Pengunjung akan melihat halaman 410 “tautan berakhir”. Slug <strong>tidak akan pernah</strong> dapat dipakai untuk tujuan lain.</p>", onConfirm: (r) => { link.status = "archived"; pushAudit("link.archived", link.slug, r); done("Tautan diarsipkan."); } }); break;
      case "review-approve": { const r = M.reviews.find((x) => x.id === id); const l = M.links.find((x) => x.id === r.linkId); if (r.submittedBy === me().id) { toast("Ditolak: tidak boleh menyetujui pengajuan sendiri.", "danger"); return; } modal({ title: "Setujui & publikasikan v" + r.version + "?", tone: r.risk === "high" ? "warning" : "success", confirmLabel: "Setujui", withReason: r.risk === "high",
          body: `<p>Destinasi <strong>${esc(splitUrl(r.after).host)}</strong> akan menjadi versi aktif untuk <span class="slug">/buka/${esc(l.slug)}</span>.</p>${r.risk === "high" ? '<div class="alert alert-warning">' + icon("lock") + '<div>Risiko tinggi: sistem akan meminta verifikasi MFA ulang (step-up) sebelum persetujuan disimpan.</div></div>' : ""}`,
          onConfirm: (reason) => { l.status = "active"; l.destination = r.after; l.risk = r.risk; l.publishedAt = l.publishedAt || new Date().toISOString(); M.reviews = M.reviews.filter((x) => x.id !== id); pushAudit("link.approved", l.slug + " v" + r.version, reason || "—"); location.hash = "#/review"; toast(`v${r.version} disetujui dan aktif.`); } }); break; }
      case "review-reject": { const r = M.reviews.find((x) => x.id === id); const l = M.links.find((x) => x.id === r.linkId); modal({ title: "Tolak pengajuan?", tone: "danger", withReason: true, confirmLabel: "Tolak", body: "<p>Alasan akan dikirim ke pengaju dan dicatat di audit.</p>", onConfirm: (reason) => { if (r.kind === "new") l.status = "rejected"; M.reviews = M.reviews.filter((x) => x.id !== id); pushAudit("link.rejected", l.slug + " v" + r.version, reason); location.hash = "#/review"; toast("Pengajuan ditolak.", "warning"); } }); break; }
      case "review-changes": toast("Permintaan perbaikan dikirim ke pengaju (simulasi)."); break;
      case "invite": {
        const grantable = CEILING[persona().role] || [];
        modal({ title: "Undang pengguna", tone: "info", confirmLabel: "Kirim undangan",
          body: `<div class="stack"><div class="field"><label for="inv-name">Nama lengkap</label><input id="inv-name" type="text"></div><div class="field"><label for="inv-mail">Email kerja</label><input id="inv-mail" type="email" placeholder="nama@contoh.invalid"></div><div class="field"><label for="inv-unit">Unit</label><select id="inv-unit">${M.units.filter((u) => inScope(u.id) && u.status === "active").map((u) => `<option>${esc(u.name)}</option>`).join("")}</select></div><div class="field"><label for="inv-role">Peran awal</label><select id="inv-role">${grantable.map((k) => `<option>${esc(roleLabel(k))}</option>`).join("")}</select><span class="hint">Hanya peran dalam plafon delegasi Anda. MFA wajib diaktifkan saat aktivasi.</span></div></div>`,
          onConfirm: () => { pushAudit("user.invited", "(undangan baru)", "—"); toast("Undangan dikirim; berlaku 72 jam (simulasi)."); } });
        break;
      }
      case "revoke-sessions": { const u = M.users.find((x) => x.id === id); modal({ title: "Cabut semua sesi " + u.name + "?", tone: "warning", withReason: true, confirmLabel: "Cabut sesi", body: "<p>Pengguna akan keluar dari semua perangkat dan token API-nya dicabut. Peran tidak berubah.</p>", onConfirm: (r) => { u.sessions = 0; pushAudit("user.sessions_revoked", u.name, r); done("Semua sesi dicabut."); } }); break; }
      case "suspend-user": { const u = M.users.find((x) => x.id === id);
        if (u.roles.includes("platform_owner") && M.users.filter((x) => x.roles.includes("platform_owner") && x.status === "active").length <= 1) { modal({ title: "Tidak dapat menangguhkan pemilik terakhir", tone: "danger", body: "<p>Sistem harus selalu memiliki minimal satu <strong>Pemilik Platform</strong> aktif dengan MFA. Tetapkan pemilik lain terlebih dahulu.</p><p class='muted text-xs'><code>conflict.last_protected_owner</code></p>" }); return; }
        modal({ title: "Tangguhkan " + u.name + "?", tone: "danger", withReason: true, requireText: u.name.split(" ")[0].toUpperCase(), confirmLabel: "Tangguhkan akun", body: "<p>Semua sesi & token dicabut seketika; hibah peran dibekukan (tidak dihapus).</p>", onConfirm: (r) => { u.status = "suspended"; u.sessions = 0; pushAudit("user.suspended", u.name, r); done(`${esc(u.name)} ditangguhkan.`, "warning"); } }); break; }
      case "reactivate-user": { const u = M.users.find((x) => x.id === id); modal({ title: "Aktifkan kembali " + u.name + "?", tone: "warning", withReason: true, confirmLabel: "Ajukan aktivasi", body: "<p>Aktivasi akun yang ditangguhkan karena insiden memerlukan persetujuan kedua.</p>", onConfirm: (r) => { pushAudit("access_change.requested", "reactivate " + u.name, r); done("Permintaan aktivasi diajukan."); } }); break; }
      case "revoke-grant": { const g = M.assignments.find((x) => x.id === id); modal({ title: "Cabut peran " + roleLabel(g.role) + " dari " + g.user + "?", tone: "danger", withReason: true, confirmLabel: "Cabut", body: "<p>Berlaku seketika pada permintaan berikutnya, termasuk sesi yang sedang aktif.</p>", onConfirm: (r) => { g.status = "revoked"; g.until = new Date().toISOString().slice(0, 10); pushAudit("user_role.revoked", g.user + " ← " + g.role, r); done("Peran dicabut."); } }); break; }
      case "submit-matrix": modal({ title: "Ajukan perubahan izin", tone: "warning", withReason: true, confirmLabel: "Ajukan", body: "<p>Perubahan peran kustom membuat versi baru dan memerlukan approver independen + MFA ulang.</p>", onConfirm: (r) => { pushAudit("role.permissions_change_requested", "humas_campaign_editor v2", r); toast("Usulan diajukan."); } }); break;
      case "verify-chain": toast(`Rantai hash ${M.audit.length} peristiwa terverifikasi utuh (simulasi).`); break;
      case "export-analytics": modal({ title: "Ekspor agregat", tone: "info", confirmLabel: "Unduh CSV", body: "<p>File berisi agregat harian per tautan/kanal. Nilai &lt; 10 disamarkan. Sel diawali <code>= + - @</code> di-escape untuk mencegah injeksi formula.</p>", onConfirm: () => { pushAudit("analytics.exported", "agregat 30 hari", "—"); toast("Ekspor dibuat (simulasi)."); } }); break;
      case "recheck": toast("Pemeriksaan dijalankan: status tetap ‘belum diverifikasi’ sampai host diaudit.", "warning"); break;
      case "revoke-own": toast("Sesi Firefox dicabut."); a.closest(".row-between").remove(); break;
      case "demo-toast": toast("Contoh notifikasi berhasil."); break;
      case "demo-modal": modal({ title: "Contoh konfirmasi berketik", tone: "danger", requireText: "HAPUS", withReason: true, confirmLabel: "Konfirmasi", body: "<p>Pola untuk aksi destruktif/darurat.</p>", onConfirm: () => toast("Dikonfirmasi.") }); break;
      case "save-policy": toast("Draf kebijakan disimpan (belum aktif)."); break;
      default: toast("Tidak tersedia di prototipe — alur ini didokumentasikan di design/system-design.md.", "warning");
    }
  });

  window.addEventListener("hashchange", render);
  document.addEventListener("keydown", (e) => {
    if (e.key === "/" && !/input|textarea|select/i.test(document.activeElement.tagName)) { const gs = $("#gsearch"); if (gs) { e.preventDefault(); gs.focus(); } }
    if (e.key === "Escape") { const sb = $("#sidebar.open"); if (sb) $("#menuBtn").click(); }
  });
  render();
})();
