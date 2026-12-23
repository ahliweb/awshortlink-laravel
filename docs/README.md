# Dokumentasi AW Shortlink

## Metadata

- Version: `v1.5.9`
- Last updated: `2026-12-08`
- Changeset: `Rilis publik ahliweb.com: dokumentasi digeneralisasi untuk organisasi mana pun yang men-deploy AW Shortlink (AhliWeb sebagai identitas contoh).`

**Status:** Implementasi dirilis sampai `v1.5.9` (berkas `VERSION`; lihat [CHANGELOG](../CHANGELOG.md)). v1.5.9 tidak membawa patch database. Upgrade database yang ada dari versi lebih lama ke v1.5.8/v1.5.9 wajib menerapkan patch SQL `20261206_iam_unit_scope.sql`, `20261207_api_key_rate_limit.sql`, lalu `20261206_rls_single_user_maintenance.sql` (paling akhir) sebelum kode, ke v1.5.0 wajib menerapkan patch SQL v1.5.0 lebih dulu (dan patch v1.4.0 bila database lebih lama dari v1.4.0). Gerbang 9 dan 15 adalah keputusan manusia pada organisasi pemilik deployment ([workflow-gates.md](workflow-gates.md)); dokumen ini tidak menyatakan versi mana yang berjalan di produksi, itu dibuktikan oleh catatan operator deployment Anda.

| Path | Deliverable | Workflow |
| --- | --- | --- |
| master-blueprint.md | Vision, boundary, architecture, NFR, C4 and hosting decision | 1 |
| [../design/system-design.md](../design/system-design.md) | Detailed system design: C4 L1-L3 modules, request flows, state machines, PostgreSQL DDL/RLS sketch, ABAC DSL, API mapping and gaps, security, issue #1-#43 mapping, open decisions DES-* | 1,5-8 |
| prd.md | Personas, JTBD, feature requirements and acceptance criteria | 2 |
| threat-model-privacy.md | STRIDE, DPIA questions, privacy and retention | 3 |
| ui-ux.md | Information architecture, wireframe states, usability protocol | 4 |
| [../design/ui-ux-design-system.md](../design/ui-ux-design-system.md) | Design tokens, components, screen↔API↔permission map, a11y checklist, Filament mapping | 4 |
| [../design/prototype/](../design/prototype/README.md) | Offline clickable HTML prototype of UI-001..018 + public pages (not validated, not production code) | 4 |
| data-model.md | PostgreSQL-only schema, RLS and access management entities | 5 |
| postgresql-rls-design.md | PostgreSQL-only, mandatory RLS, roles, pooling, no-SSH migration | 5,6,13 |
| identity-rbac-abac.md | Admin/user management, role/permission matrix, ABAC rule workflow | 4,6,8 |
| access-control.md | RBAC/ABAC/tenant scoping and test matrix | 6 |
| redirect-algorithm.md | Redirect policy, lifecycle invariants, status table | 7 |
| api/openapi.yaml | Contract-first REST API (`API-001..058`, RFC 9457, `x-permission`, `x-ui-screens`) | 8 |
| api/asyncapi.yaml | Domain & security events (`EVT-001..006`, producer/consumers/version) | 8 |
| [../design/mock-server/](../design/mock-server/README.md) | Contract-generated OpenAPI mock server & Gate 9 verifier (`verify-contract.mjs`) | 8, 9 |
| workflow-gates.md | DoR and release Go/No-Go checklists | 9,15 |
| deployment-no-ssh.md | Host audit, packaging, install, migration, rollback | 13-17 |
| ai-quality-adoption.md | AI output quality checks and licence boundaries of external concept sources (reference, proposed) | 11-17 |
| input-validation-and-sanitization.md | Input validation and sanitization standard: server-side allow-list validation, output encoding, safe sinks, negative tests, PR and Gate 9 checklist (reference, internal standard) | 3,8,9,11 |
| testing-quality.md | Test pyramid, security, performance, acceptance | 11-17 |
| operations-runbook.md | Monitor, security response, backup & restore | 18 |
| sop-pengelolaan-tautan.md | Templat Standar Operasional Prosedur (SOP) untuk organisasi pemilik deployment, mengacu UU PDP dan UU ITE; DRAF templat, nomor, tanggal efektif, tanda tangan dan stempel diisi manual oleh pemilik; PDF/HTML berversi `sop-pengelolaan-tautan-vX.Y.Z`; dibangun `bash scripts/generate-dokumen-formal.sh` | 18 |
| panduan-sistem-lengkap.md | Panduan Pengguna untuk awam (bab tugas langkah demi langkah); sumber kanonik, PDF/HTML berversi `panduan-sistem-lengkap-vX.Y.Z`; berstatus DRAF; dibangun `bash scripts/generate-dokumen-formal.sh` | 18 |
| lembar-isian-pengesahan-dokumen-formal.md | Lembar isian untuk pejabat (nomor urut, tanggal efektif, tempat dan tanggal penetapan, alamat dan kontak, dasar hukum yang perlu diisi, tanda tangan dan stempel); dibangun `scripts/generate-lembar-pengesahan.py`; SOP dan Panduan tetap DRAF sampai disahkan manusia | 18 |
| compliance-standards.md | Indonesian regulation, ISO guidance, source URLs | 3,15 |
| decision-log.md | Open architecture and institutional decisions | all |
| [../CONTRIBUTING.md](../CONTRIBUTING.md) | Environment, checks (`scripts/ci.sh`, smoke suites), branch/commit conventions, PR and merge gate, versioning and tag flow, Definition of Done | 10-18 |
| adr/ | Architecture decisions | all |
| issue-roadmap.md | Actual GitHub issue numbers, priorities and execution DAG | 10-18 |
| traceability.md | REQ → UI/API/model/policy → issue → test | 9,15 |

## Scope taxonomy
**P0** usable safely on verified host: secure short link, custom slug, edit destination with versioning, expiration, Filament authentication/authorization, basic QR, aggregate clicks, audit, simple directory, error pages, deployment/backup.
**P1** approvals, campaigns, UTM, CSV, health checks (when cron), analytics breakdown, API tokens, scheduled reporting.
**P2** branded templates, link-in-bio, multiple managed domains, advanced contextual rules and webhooks.

## Quality policy
Requirement IDs REQ-*, threats THR-*, PII-*, UI-*, table names, API operation IDs, tests TST-* and issue links must trace both ways. Unreviewed mockups and hosting assumptions are blockers at Gate 9. Track UI acceptance by **actual** stakeholders of the deploying organisation; do not substitute AI-generated illustrations for validation.

## Architecture decisions
See [ADR index](adr/README.md). ADR-0004 is superseded by ADR-0005. Binding changes need a new ADR, not silent edits.

## Primary references
- Laravel: https://laravel.com/docs/13.x
- Filament: https://filamentphp.com/docs/5.x
- OWASP ASVS: https://owasp.org/www-project-application-security-verification-standard/
- WCAG 2.2: https://www.w3.org/TR/WCAG22/

## Changelog

### 2026-12-08 - v1.5.9

- URL bawaan di akar domain (`https://s.ahliweb.com/`); base path diambil dari path `APP_URL` ([ADR-0012](adr/0012-base-path-from-app-url-root-default.md)); instalasi subdirektori tetap didukung.

### 2026-12-07 - v1.5.8

- Rilis publik ahliweb.com: seluruh dokumentasi digeneralisasi (identitas AhliWeb sebagai contoh, tanpa rujukan organisasi tertentu).

### 2026-11-03 - v1.1.0

- Pembaruan dokumen indeks dan implementasi minor release v1.1.0 (pelaporan penyalahgunaan, triase admin, toggle visibilitas publik/tersembunyi, analitik telemetri per link, grafik tren kunjungan SVG).

### 2026-10-31 - v1.0.0

- Baseline awal indeks dokumentasi master blueprint dan deliverable AW Shortlink.
