/*
 * AW Shortlink prototype — MOCK DATA ONLY.
 * Every person, account and number below is FICTITIOUS. Slugs are the
 * illustrative examples from README.md and are NOT registered or deployed.
 * Shapes follow docs/api/openapi.yaml (Link, Analytics, ...) so screens can
 * later be wired to a Prism/OpenAPI mock (SPEC-08 #8) without redesign.
 */
(function (global) {
  "use strict";

  const units = [
    { id: "u-root", parentId: null, code: "AHLIWEB", name: "AhliWeb", type: "organisasi", status: "active" },
    { id: "u-sekr",   parentId: "u-root", code: "HQ", name: "Kantor Pusat", type: "divisi", status: "active" },
    { id: "u-layanan", parentId: "u-root", code: "LAYANAN", name: "Divisi Layanan Pelanggan", type: "divisi", status: "active" },
    { id: "u-pemasaran",    parentId: "u-root", code: "PEMASARAN", name: "Divisi Pemasaran", type: "divisi", status: "active" },
    { id: "u-teknologi", parentId: "u-root", code: "TEKNOLOGI", name: "Divisi Teknologi", type: "divisi", status: "active" },
    { id: "u-cab-ut", parentId: "u-root", code: "CAB-UT", name: "Cabang Utara", type: "cabang", status: "active" },
    { id: "u-cab-tm", parentId: "u-root", code: "CAB-TM", name: "Cabang Timur", type: "cabang", status: "active" },
    { id: "u-cab-sl", parentId: "u-root", code: "CAB-SL", name: "Cabang Selatan", type: "cabang", status: "active" },
    { id: "u-cab-bt", parentId: "u-root", code: "CAB-BT", name: "Cabang Barat", type: "cabang", status: "inactive" }
  ];

  /* Roles — keys from docs/identity-rbac-abac.md */
  const roles = [
    { id: "r1", key: "platform_owner", label: "Pemilik Platform", protected: true, status: "active", version: 3, members: 2, desc: "Kunci tertinggi; persetujuan ganda untuk kebijakan & peran global." },
    { id: "r2", key: "org_admin", label: "Admin Utama", protected: true, status: "active", version: 5, members: 3, desc: "Kelola pengguna, unit dan semua tautan sesuai mandat." },
    { id: "r3", key: "unit_admin", label: "Admin Unit", protected: true, status: "active", version: 4, members: 7, desc: "Kelola anggota dan tautan unitnya, hibah di bawah plafon delegasi." },
    { id: "r4", key: "editor", label: "Editor", protected: true, status: "active", version: 2, members: 14, desc: "Membuat dan mengajukan draf tautan di unitnya." },
    { id: "r5", key: "approver", label: "Approver", protected: true, status: "active", version: 2, members: 4, desc: "Meninjau & menyetujui destinasi; tidak boleh menyetujui milik sendiri." },
    { id: "r6", key: "analyst", label: "Analis", protected: true, status: "active", version: 1, members: 3, desc: "Membaca statistik agregat sesuai lingkup." },
    { id: "r7", key: "auditor", label: "Auditor", protected: true, status: "active", version: 1, members: 2, desc: "Hanya baca jejak audit yang disetujui." },
    { id: "r8", key: "authenticated_user", label: "Pengguna Terautentikasi", protected: true, status: "active", version: 1, members: 38, desc: "Ruang kerja pribadi; tanpa hak kelola." },
    { id: "r9", key: "humas_campaign_editor", label: "Editor Kampanye Humas", protected: false, status: "draft", version: 1, members: 0, desc: "Peran kustom (draf) — menunggu persetujuan independen." }
  ];

  /* Permission catalog (source-controlled in real system) */
  const permissionGroups = [
    { group: "Tautan", items: ["links.list_internal", "links.create_draft", "links.update_draft", "links.submit", "links.approve", "links.suspend", "links.archive"] },
    { group: "QR & Analitik", items: ["qr.generate_public", "analytics.view", "analytics.export"] },
    { group: "Kampanye", items: ["campaigns.read", "campaigns.manage"] },
    { group: "Audit", items: ["audit.view"] },
    { group: "Identitas & Unit", items: ["users.read", "users.invite", "users.disable", "units.read", "units.manage"] },
    { group: "Peran & Hibah", items: ["roles.read", "roles.create", "roles.permissions.update", "user_roles.assign", "user_roles.revoke", "permissions.read"] },
    { group: "Kebijakan ABAC", items: ["policies.read", "policies.create", "policies.simulate", "policies.publish", "access.inspect"] },
    { group: "Sistem", items: ["api_keys.manage", "settings.security", "system.health"] }
  ];

  /* role -> permission -> "Y" (global/full) | "S" (scoped) | "-"  */
  const A = "Y", S = "S", N = "-";
  const grantTable = {
    "links.list_internal":     { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: S, analyst: S, auditor: S, authenticated_user: N },
    "links.create_draft":      { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "links.update_draft":      { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "links.submit":            { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "links.approve":           { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: S, analyst: N, auditor: N, authenticated_user: N },
    "links.suspend":           { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: S, analyst: N, auditor: N, authenticated_user: N },
    "links.archive":           { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "qr.generate_public":      { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: S, analyst: N, auditor: N, authenticated_user: N },
    "analytics.view":          { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: S, analyst: S, auditor: S, authenticated_user: N },
    "analytics.export":        { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: S, auditor: N, authenticated_user: N },
    "campaigns.read":          { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: S, analyst: S, auditor: S, authenticated_user: N },
    "campaigns.manage":        { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "audit.view":              { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: S, analyst: N, auditor: S, authenticated_user: N },
    "users.read":              { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: S, authenticated_user: N },
    "users.invite":            { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "users.disable":           { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "units.read":              { platform_owner: A, org_admin: A, unit_admin: S, editor: S, approver: S, analyst: S, auditor: S, authenticated_user: N },
    "units.manage":            { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "roles.read":              { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: S, authenticated_user: N },
    "roles.create":            { platform_owner: A, org_admin: N, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "roles.permissions.update":{ platform_owner: A, org_admin: N, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "user_roles.assign":       { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "user_roles.revoke":       { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "permissions.read":        { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: S, authenticated_user: N },
    "policies.read":           { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: N, analyst: N, auditor: S, authenticated_user: N },
    "policies.create":         { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "policies.simulate":       { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: N, analyst: N, auditor: S, authenticated_user: N },
    "policies.publish":        { platform_owner: A, org_admin: N, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "access.inspect":          { platform_owner: A, org_admin: A, unit_admin: S, editor: N, approver: N, analyst: N, auditor: S, authenticated_user: N },
    "api_keys.manage":         { platform_owner: S, org_admin: S, unit_admin: S, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "settings.security":       { platform_owner: A, org_admin: N, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N },
    "system.health":           { platform_owner: A, org_admin: A, unit_admin: N, editor: N, approver: N, analyst: N, auditor: N, authenticated_user: N }
  };

  /* Prototype personas (role switcher). All names fictitious. */
  const personas = [
    { id: "p-owner",    name: "Andi Pratama (fiktif)",   initials: "AP", role: "platform_owner", unitIds: ["*"], mfa: true },
    { id: "p-admin",    name: "Sari Wulandari (fiktif)", initials: "SW", role: "org_admin", unitIds: ["*"], mfa: true },
    { id: "p-unit",     name: "Budi Santoso (fiktif)",   initials: "BS", role: "unit_admin", unitIds: ["u-cab-ut"], mfa: true },
    { id: "p-editor",   name: "Rina Lestari (fiktif)",   initials: "RL", role: "editor", unitIds: ["u-pemasaran"], mfa: true },
    { id: "p-approver", name: "Dewi Anggraini (fiktif)", initials: "DA", role: "approver", unitIds: ["u-root"], mfa: true },
    { id: "p-analyst",  name: "Yoga Saputra (fiktif)",   initials: "YS", role: "analyst", unitIds: ["u-layanan", "u-pemasaran"], mfa: false },
    { id: "p-auditor",  name: "Maya Kurnia (fiktif)",    initials: "MK", role: "auditor", unitIds: ["u-root"], mfa: true }
  ];

  const users = [
    { id: "usr-01", name: "Andi Pratama", email: "andi.p@contoh.invalid", unitId: "u-root", roles: ["platform_owner"], status: "active", mfa: true, lastLogin: "2026-10-31T08:12:00+07:00", sessions: 1 },
    { id: "usr-02", name: "Sari Wulandari", email: "sari.w@contoh.invalid", unitId: "u-root", roles: ["org_admin"], status: "active", mfa: true, lastLogin: "2026-10-31T09:40:00+07:00", sessions: 2 },
    { id: "usr-03", name: "Budi Santoso", email: "budi.s@contoh.invalid", unitId: "u-cab-ut", roles: ["unit_admin"], status: "active", mfa: true, lastLogin: "2026-10-30T14:05:00+07:00", sessions: 1 },
    { id: "usr-04", name: "Rina Lestari", email: "rina.l@contoh.invalid", unitId: "u-pemasaran", roles: ["editor"], status: "active", mfa: true, lastLogin: "2026-10-31T07:55:00+07:00", sessions: 1 },
    { id: "usr-05", name: "Dewi Anggraini", email: "dewi.a@contoh.invalid", unitId: "u-root", roles: ["approver"], status: "active", mfa: true, lastLogin: "2026-10-31T10:02:00+07:00", sessions: 1 },
    { id: "usr-06", name: "Yoga Saputra", email: "yoga.s@contoh.invalid", unitId: "u-layanan", roles: ["analyst"], status: "active", mfa: false, lastLogin: "2026-10-28T11:20:00+07:00", sessions: 0 },
    { id: "usr-07", name: "Maya Kurnia", email: "maya.k@contoh.invalid", unitId: "u-root", roles: ["auditor"], status: "active", mfa: true, lastLogin: "2026-10-29T16:44:00+07:00", sessions: 0 },
    { id: "usr-08", name: "Fajar Hidayat", email: "fajar.h@contoh.invalid", unitId: "u-cab-ut", roles: ["editor"], status: "invited", mfa: false, lastLogin: null, sessions: 0 },
    { id: "usr-09", name: "Lina Marlina", email: "lina.m@contoh.invalid", unitId: "u-cab-tm", roles: ["editor"], status: "suspended", mfa: true, lastLogin: "2026-09-12T09:00:00+07:00", sessions: 0 },
    { id: "usr-10", name: "Hendra Gunawan", email: "hendra.g@contoh.invalid", unitId: "u-layanan", roles: ["editor", "analyst"], status: "active", mfa: true, lastLogin: "2026-10-31T06:58:00+07:00", sessions: 1 },
    { id: "usr-11", name: "Putri Ayu", email: "putri.a@contoh.invalid", unitId: "u-cab-ut", roles: ["editor"], status: "active", mfa: true, lastLogin: "2026-10-30T10:30:00+07:00", sessions: 1 },
    { id: "usr-12", name: "Agus Salim", email: "agus.s@contoh.invalid", unitId: "u-teknologi", roles: ["unit_admin"], status: "disabled", mfa: true, lastLogin: "2026-06-01T08:00:00+07:00", sessions: 0 }
  ];

  const ORIGIN = "https://ahliweb.com";

  /* Links — statuses from openapi Link.status (+ scheduled, rejected from state machine) */
  const links = [
    { id: "lnk-promo62", slug: "promo62", title: "Promo Layanan ke-62", unitId: "u-layanan", creatorId: "usr-10", campaign: "Promo 2026", status: "active", version: 3, risk: "low",
      destination: ORIGIN + "/promo-62/index.html", publishedAt: "2026-10-01T08:00:00+07:00", expiresAt: "2026-12-31T23:59:00+07:00", updatedAt: "2026-10-28T09:20:00+07:00", clicks30: 4821 },
    { id: "lnk-survei", slug: "survei", title: "Survei Kepuasan Pelanggan 2026", unitId: "u-teknologi", creatorId: "usr-02", campaign: "Survei", status: "active", version: 2, risk: "high",
      destination: "https://docs.google.com/forms/d/e/1FAIpQLS-contoh/viewform", publishedAt: "2026-07-01T08:00:00+07:00", expiresAt: "2026-12-15T23:59:00+07:00", updatedAt: "2026-09-02T13:00:00+07:00", clicks30: 1290 },
    { id: "lnk-cabang", slug: "cabang", title: "Direktori Cabang", unitId: "u-teknologi", creatorId: "usr-02", campaign: null, status: "active", version: 1, risk: "low",
      destination: ORIGIN + "/direktori/cabang", publishedAt: "2026-05-11T08:00:00+07:00", expiresAt: null, updatedAt: "2026-05-11T08:00:00+07:00", clicks30: 2210 },
    { id: "lnk-materi", slug: "materi-pelatihan", title: "Materi Pelatihan Mitra", unitId: "u-layanan", creatorId: "usr-10", campaign: null, status: "active", version: 4, risk: "medium",
      destination: "https://lms.example.org/courses/contoh-mitra", publishedAt: "2026-03-02T08:00:00+07:00", expiresAt: null, updatedAt: "2026-10-20T15:10:00+07:00", clicks30: 640 },
    { id: "lnk-kampanye", slug: "kampanye-layanan", title: "Kampanye Layanan — Paket Plus", unitId: "u-pemasaran", creatorId: "usr-04", campaign: "Kampanye Layanan", status: "active", version: 2, risk: "low",
      destination: ORIGIN + "/kampanye/layanan", publishedAt: "2026-09-15T08:00:00+07:00", expiresAt: "2027-03-31T23:59:00+07:00", updatedAt: "2026-10-05T10:00:00+07:00", clicks30: 3105 },
    { id: "lnk-kampanye-wa", slug: "kampanye-layanan-wa", title: "Kampanye Layanan — kanal WhatsApp", unitId: "u-pemasaran", creatorId: "usr-04", campaign: "Kampanye Layanan", status: "active", version: 1, risk: "low",
      destination: ORIGIN + "/kampanye/layanan?utm_source=whatsapp&utm_medium=pesan", publishedAt: "2026-09-15T08:00:00+07:00", expiresAt: "2027-03-31T23:59:00+07:00", updatedAt: "2026-09-15T08:00:00+07:00", clicks30: 1877 },
    { id: "lnk-katalog", slug: "katalog-2026", title: "Jadwal Katalog Produk Nasional", unitId: "u-pemasaran", creatorId: "usr-04", campaign: "Katalog 2026", status: "submitted", version: 1, risk: "medium",
      destination: "https://katalog.example.org/produk/jadwal", publishedAt: null, expiresAt: "2026-12-31T23:59:00+07:00", updatedAt: "2026-10-31T08:45:00+07:00", clicks30: 0 },
    { id: "lnk-panduan", slug: "panduan-baru", title: "Edukasi Layanan Pelanggan", unitId: "u-cab-ut", creatorId: "usr-11", campaign: null, status: "draft", version: 1, risk: "low",
      destination: ORIGIN + "/edukasi/layanan", publishedAt: null, expiresAt: null, updatedAt: "2026-10-30T16:20:00+07:00", clicks30: 0 },
    { id: "lnk-hoaks", slug: "info-hadiah", title: "Info Hadiah (dilaporkan mengarah ke situs palsu)", unitId: "u-cab-tm", creatorId: "usr-09", campaign: null, status: "suspended", version: 2, risk: "high",
      destination: "https://hadiah-gratis-promo.example/daftar", publishedAt: "2026-08-01T08:00:00+07:00", expiresAt: null, updatedAt: "2026-10-27T21:14:00+07:00", clicks30: 92 },
    { id: "lnk-lama", slug: "info-layanan-lama", title: "Informasi Layanan Lama (arsip)", unitId: "u-pemasaran", creatorId: "usr-02", campaign: null, status: "archived", version: 6, risk: "low",
      destination: ORIGIN + "/arsip/layanan-lama", publishedAt: "2020-03-20T08:00:00+07:00", expiresAt: null, updatedAt: "2025-01-10T08:00:00+07:00", clicks30: 0 },
    { id: "lnk-webinar", slug: "jadwal-webinar-sept", title: "Jadwal Webinar September", unitId: "u-cab-ut", creatorId: "usr-03", campaign: null, status: "expired", version: 1, risk: "low",
      destination: ORIGIN + "/webinar/2026-09", publishedAt: "2026-08-28T08:00:00+07:00", expiresAt: "2026-09-30T23:59:00+07:00", updatedAt: "2026-08-28T08:00:00+07:00", clicks30: 0 },
    { id: "lnk-lomba", slug: "lomba-promo", title: "Lomba Foto Promo 62 (dijadwalkan)", unitId: "u-layanan", creatorId: "usr-10", campaign: "Promo 2026", status: "scheduled", version: 1, risk: "low",
      destination: ORIGIN + "/promo-62/lomba", publishedAt: "2026-11-05T08:00:00+07:00", expiresAt: "2026-11-30T23:59:00+07:00", updatedAt: "2026-10-29T11:00:00+07:00", clicks30: 0 },
    { id: "lnk-uji", slug: "uji-coba-gratis", title: "Ajakan Uji Coba Gratis", unitId: "u-pemasaran", creatorId: "usr-04", campaign: null, status: "rejected", version: 1, risk: "high",
      destination: "https://bit.ly/contoh-skrining", publishedAt: null, expiresAt: null, updatedAt: "2026-10-26T09:00:00+07:00", clicks30: 0 }
  ];

  /* Pending reviews (UI-007) */
  const reviews = [
    { id: "rev-1", linkId: "lnk-katalog", kind: "new", submittedBy: "usr-04", submittedAt: "2026-10-31T08:45:00+07:00", version: 1, risk: "medium",
      before: null, after: "https://katalog.example.org/produk/jadwal", reason: "Domain go.id di luar daftar institusi — perlu tinjauan." },
    { id: "rev-2", linkId: "lnk-materi", kind: "change", submittedBy: "usr-10", submittedAt: "2026-10-30T15:10:00+07:00", version: 5, risk: "high",
      before: "https://lms.example.org/courses/contoh-mitra", after: "https://drive.google.com/drive/folders/contoh-materi", reason: "Destinasi eksternal (non-go.id) — berisiko tinggi, wajib approver independen." },
    { id: "rev-3", linkId: "lnk-kampanye", kind: "change", submittedBy: "usr-05", submittedAt: "2026-10-29T10:00:00+07:00", version: 3, risk: "low",
      before: ORIGIN + "/kampanye/layanan", after: ORIGIN + "/kampanye/layanan-2026", reason: "Domain institusi (allowlist)." }
  ];

  const audit = [
    { id: "ev-1048", at: "2026-10-31T10:02:11+07:00", actor: "Dewi Anggraini", action: "link.approved", target: "kampanye-layanan v2", reason: "Sesuai materi Divisi Pemasaran", hash: "9f2c…a71e", prev: "41bd…09c2" },
    { id: "ev-1047", at: "2026-10-31T08:45:03+07:00", actor: "Rina Lestari", action: "link.submitted", target: "katalog-2026 v1", reason: "Katalog 2026", hash: "41bd…09c2", prev: "c0e1…77fa" },
    { id: "ev-1046", at: "2026-10-30T16:20:40+07:00", actor: "Putri Ayu", action: "link.draft_created", target: "panduan-baru v1", reason: "—", hash: "c0e1…77fa", prev: "5a90…be13" },
    { id: "ev-1045", at: "2026-10-30T14:07:55+07:00", actor: "Sari Wulandari", action: "user_role.assigned", target: "Fajar Hidayat → editor @ CAB-UT", reason: "Staf baru pemasaran", hash: "5a90…be13", prev: "e3d4…1c88" },
    { id: "ev-1044", at: "2026-10-29T09:12:30+07:00", actor: "Andi Pratama", action: "abac_policy.activated", target: "links.approve v4", reason: "Larangan self-approval risiko tinggi", hash: "e3d4…1c88", prev: "77ab…3f02" },
    { id: "ev-1043", at: "2026-10-27T21:14:09+07:00", actor: "Sari Wulandari", action: "link.suspended", target: "info-hadiah v2", reason: "Laporan phishing #INC-2026-014", hash: "77ab…3f02", prev: "1b6e…d4a0" },
    { id: "ev-1042", at: "2026-10-27T21:15:40+07:00", actor: "Sari Wulandari", action: "user.suspended", target: "Lina Marlina", reason: "Investigasi akun #INC-2026-014; sesi dicabut", hash: "1b6e…d4a0", prev: "aa01…5e77" },
    { id: "ev-1041", at: "2026-10-26T09:00:12+07:00", actor: "Dewi Anggraini", action: "link.rejected", target: "uji-coba-gratis v1", reason: "Pemendek pihak ketiga (bit.ly) dilarang", hash: "aa01…5e77", prev: "0d9c…6b21" }
  ];

  /* ABAC policies */
  const policies = [
    { id: "pol-approve", key: "links.approve.separation_of_duties", resource: "links", action: "approve", version: 4, status: "active", owner: "Pemilik Platform",
      desc: "Approver ≠ pembuat; destinasi risiko tinggi wajib MFA dan approver independen.", updated: "2026-10-29" },
    { id: "pol-unit", key: "links.write.unit_scope", resource: "links", action: "update_draft", version: 2, status: "active", owner: "Admin Utama",
      desc: "Penulisan hanya pada unit milik aktor (atau turunan bila hibah descendant).", updated: "2026-10-12" },
    { id: "pol-grant", key: "user_roles.assign.delegation_ceiling", resource: "user_roles", action: "assign", version: 3, status: "active", owner: "Pemilik Platform",
      desc: "Pemberi hibah tidak boleh memberi izin di atas plafon delegasinya.", updated: "2026-10-20" },
    { id: "pol-export", key: "analytics.export.min_cohort", resource: "analytics", action: "export", version: 1, status: "draft", owner: "Admin Utama",
      desc: "Ekspor hanya agregat, kohort < 10 disamarkan; jam kerja WIB.", updated: "2026-10-31" }
  ];

  const assignments = [
    { id: "as-1", unitId: "u-cab-ut", user: "Budi Santoso", role: "unit_admin", scopeType: "unit", scope: "Cabang Utara", from: "2026-01-02", until: null, approvedBy: "Sari Wulandari", status: "active" },
    { id: "as-2", unitId: "u-pemasaran", user: "Rina Lestari", role: "editor", scopeType: "unit", scope: "Divisi Pemasaran", from: "2026-02-10", until: null, approvedBy: "Sari Wulandari", status: "active" },
    { id: "as-3", unitId: "u-root", user: "Dewi Anggraini", role: "approver", scopeType: "descendant", scope: "AhliWeb (semua turunan)", from: "2026-01-02", until: "2026-12-31", approvedBy: "Andi Pratama", status: "active" },
    { id: "as-4", unitId: "u-layanan", user: "Hendra Gunawan", role: "analyst", scopeType: "unit", scope: "Divisi Layanan Pelanggan", from: "2026-10-01", until: "2026-11-30", approvedBy: "Sari Wulandari", status: "active" },
    { id: "as-5", unitId: "u-cab-ut", user: "Fajar Hidayat", role: "editor", scopeType: "unit", scope: "Cabang Utara", from: "2026-11-01", until: null, approvedBy: "Budi Santoso", status: "scheduled" },
    { id: "as-6", unitId: "u-teknologi", user: "Agus Salim", role: "unit_admin", scopeType: "unit", scope: "Divisi Teknologi", from: "2025-01-01", until: "2026-06-01", approvedBy: "Sari Wulandari", status: "revoked" },
    { id: "as-7", unitId: "u-layanan", user: "Yoga Saputra", role: "org_admin", scopeType: "global", scope: "Global", from: "2026-11-01", until: "2026-11-07", approvedBy: null, status: "pending" }
  ];

  /* 30-day analytics series (deterministic pseudo-random, fictitious) */
  function series(seed, base, amp) {
    const out = [];
    let s = seed;
    for (let i = 29; i >= 0; i--) {
      s = (s * 9301 + 49297) % 233280;
      const r = s / 233280;
      const d = new Date(Date.UTC(2026, 9, 31 - i));
      const weekday = d.getUTCDay();
      const weekend = weekday === 0 || weekday === 6 ? 0.55 : 1;
      const valid = Math.round((base + amp * r) * weekend);
      const bots = Math.round(valid * (0.06 + 0.1 * ((r * 7) % 1)));
      out.push({ date: d.toISOString().slice(0, 10), valid, bots });
    }
    return out;
  }
  const analytics = {
    overall: series(7, 380, 260),
    byLink: { "lnk-promo62": series(11, 120, 90), "lnk-kampanye": series(23, 80, 70), "lnk-survei": series(5, 30, 30) },
    channels: [
      { code: "poster-qr", label: "Poster / QR cetak", valid: 6120 },
      { code: "whatsapp", label: "WhatsApp", valid: 3874 },
      { code: "website", label: "Website AhliWeb", valid: 2290 },
      { code: "instagram", label: "Instagram", valid: 1410 },
      { code: "radio", label: "Radio (diucapkan)", valid: 7 }  /* < 10 → suppressed */
    ],
    asOf: "2026-10-31T10:00:00+07:00"
  };

  const system = {
    build: { version: "0.0.0-prototype", sha: "— (belum ada rilis)", builtAt: "—", artifactSha256: "—" },
    checks: [
      { key: "php", label: "PHP ≥ 8.3 + pdo_pgsql", status: "unknown", note: "HOST-01 belum diaudit (#1)" },
      { key: "pg", label: "PostgreSQL versi & TLS", status: "unknown", note: "Versi PostgreSQL 17/18 belum dipastikan" },
      { key: "rls", label: "RLS ENABLE/FORCE pada tabel privat", status: "unknown", note: "Diverifikasi via pg_class.relrowsecurity (#38)" },
      { key: "role", label: "Peran runtime non-owner, tanpa BYPASSRLS", status: "unknown", note: "Introspeksi pg_roles (#38)" },
      { key: "route", label: "Rute akar domain & prefix Livewire", status: "unknown", note: "HOST-02 (#22)" },
      { key: "cron", label: "Cron / scheduler", status: "unavailable", note: "Fitur P1 bergantung cron dinonaktifkan (#32)" },
      { key: "backup", label: "Backup & restore teruji", status: "unknown", note: "Gladi restore wajib (#43)" }
    ]
  };

  global.MOCK = { units, roles, permissionGroups, grantTable, personas, users, links, reviews, audit, policies, assignments, analytics, system, ORIGIN };
})(window);
