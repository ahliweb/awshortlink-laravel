# AW Shortlink — AI / Engineering Working Contract

Source of truth priority: this repo's current code/tests/ADRs/status > current official Laravel/Filament docs > earlier plans. Do not assert unimplemented modules exist. Product spec ≠ deployed state. Read docs/README.md, docs/decision-log.md and ADRs before tasks; contribution flow is in [CONTRIBUTING.md](CONTRIBUTING.md) and the execution rules for human and AI contributors are in [Execution guideline](#execution-guideline-human-and-ai-contributors) below.

## Mandatory lifecycle
Apply the product workflow of 18 steps with human gates 9 and 15 ([docs/workflow-gates.md](docs/workflow-gates.md)). The repo contains an implemented release (see CHANGELOG.md and VERSION); current code, tests and CHANGELOG are the source of truth for what exists. **New scope that changes a contract (PRD, ERD, API, ADR) needs cross-document traceability evidence and human approval before implementation**. No production deployment without a signed Gate 15 Go/No-Go by the deploying organisation.

Per vertical slice: prototype UX validated → model and API contract → mock → frontend/mock test → backend/DB/security → E2E → PR review → staging UAT. Fail-closed authorization at app + query boundaries; never only hide menu items.

## Runtime / hosting
Laravel 13.x and compatible Filament 5.x, PHP >=8.3 on verified host, PostgreSQL ONLY; compulsory RLS for scoped private/IAM data, PostgreSQL non-owner/no-BYPASSRLS runtime roles. No SSH access assumed; Composer, Node/Vite and test tools run on trusted build machine, not production. Build immutable artifact; package vendor and compiled assets; secrets NEVER in Git/package. No internet-dependent setup on server; no web-exposed installer, artisan route or migration endpoint.

Public route /{slug} at the base path belongs to Laravel. In a subdirectory install (base path e.g. /buka, set by the path of APP_URL) this is only after proving the existing parent website's router and web server can delegate /buka/* safely. Never overwrite parent .htaccess or break website. Livewire asset/update endpoints must stay in the tested base path. Prefer direct GET lookup/redirect path with no synchronous DNS fetch, QR render, geo lookup, or analytics network I/O.

## Security
Threat model first: open redirect/phishing, SSRF, credential compromise, bot manipulation, tampering, brute force, privacy leakage, hosting and backup risks. Strict URL canonicalization and HTTPS destination policy; deny credentials in URL and unsafe schemes, enforce the organisation's allowlist or approval, prohibit URLs that carry personal identifiers (NIK, patient or medical-record data), tokens or e-mail addresses. Catch DNS rebinding/redirect chains for any server-side target check. Every write authorized, audited, replay-protected where needed. Every PII field has classification and retention; statistics can be aggregate-only if safe event capture is impossible.

## Versioning, quality & change discipline
Semantic versioning, CHANGELOG, atomic commits, no undocumented upgrades, composer.lock tracked, SBOM, audit of dependencies. Prefer Laravel feature tests, PHP static analysis, security lint, Filament authorization tests, browser E2E on staging, accessibility WCAG 2.2 AA. Test only PostgreSQL against production-equivalent engine/versions, enabled RLS, separate runtime/migrator roles and connection-context isolation. Do not use SQLite, MySQL or MariaDB for any application environment. Migrations reversible when feasible; destructive changes require documented expand/contract and backup restore test.

## Documentation
English canonical documents / Indonesian mirrors only where maintained; otherwise one clearly marked Indonesian canonical set is fine for this product. Update PRD, UI, ERD, API, ADR, tests and runbook together when contract changes; stale docs are defects. Docs contain no production secrets or real personal data. Stop if hosting and host ownership assumptions remain unverified; escalate factual uncertainties.


## Managed RBAC+ABAC P0
Filament must manage admin and authenticated user identities, roles, permission matrices, unit scopes, time-bound grants, ABAC policy versions/simulation/independent approval and access inspector. Deny by default at Laravel Policy/Gate+ABAC and PostgreSQL RLS layers, no arbitrary policy scripts, no public privileged enrollment. User-facing requirements do not imply these features are implemented. Docs: docs/identity-rbac-abac.md and docs/postgresql-rls-design.md.

## Execution guideline (human and AI contributors)

This applies to **every** change to this repo, by any contributor or AI model or tool. Where a rule here is stricter than a tool's default, this repo wins.

**Roles, not model names.** The strongest available model (or the maintainer) orchestrates; lighter or stronger executors take work by complexity and risk. Model names, effort and prices change: do not copy them into this repo.

Rules:

1. **Pick the executor per task** by complexity, dependencies, risk, depth of reasoning and impact. A small task that is cheaper to do directly is not split up.
2. **Escalate, do not guess.** A task that turns out complex, ambiguous, risky or architectural goes back to the orchestrator for reassessment.
3. **Parallel only when isolated.** Parallel work must not overlap scope, change interdependent files or modules at the same time, overwrite each other's results, carry incompatible decisions or trigger merge conflicts. Map dependencies **before** execution; dependent tasks run sequentially. Use one git worktree per parallel contributor, created from the up-to-date `main`.
4. **Executors stay in scope:** no architecture redefinition and nothing outside the task without the orchestrator's permission.
5. **Verification stays with the orchestrator.** Diffs, tests, numbers and checks are verified directly; an agent report is not evidence.
6. **Every issue and PR is an atomic unit of work** (one branch, one purpose, atomic commits) that can be verified on its own.
7. **Report progress concisely** (done, running, next/blocked) while the scope is open. Never invent results that have not arrived.
8. **Assess architecture decisions and trade-offs before implementing:** pros and cons, security, performance, maintainability, scalability, accessibility, UI/UX, compatibility, operational complexity and long-term implications, recommendation first. A binding decision is recorded as an ADR in `docs/adr/` and in `docs/decision-log.md`. Decisions that belong to the owner (Gates 9/15, institutional policy, destination allowlist, DPIA) wait for the owner.
9. **Documentation must match the real repo state after implementation**, not plans or old behaviour. Update PRD, UI, ERD/data model, API, ADR, tests and runbook together when a contract changes.
10. **Strict merge gate.** A PR merges only when (a) `bash scripts/ci.sh` passed on the PR head (run from the main checkout, not from a worktree) and (b) every check in `gh pr checks <PR>` is `SUCCESS`, verified from the exit status or JSON state. Merge with `gh pr merge <PR> --merge`. **An AI agent asks the human before merging, tagging, pushing or releasing**; human approvals (Gate 9, Gate 15, production deployment) are never skipped, never given on a human's behalf and never inferred from a previous approval.
11. **Final cleanup.** Commit with clear conventional messages (`fix:`, `feat:`, `chore:`, `docs:`, `test:`, scope in parentheses); open a PR; after merge delete the merged branch and temporary worktrees. Versioning follows SemVer with `VERSION` plus `CHANGELOG.md`. A release is an annotated tag `vX.Y.Z` on the merge commit, pushed after human confirmation. A changelog entry or a tag is not proof of deployment.
12. **These rules apply to every agent:** the 18-step workflow and gates 9/15, the security guardrails, PostgreSQL-only with mandatory RLS, the no-SSH/no-installer hosting contract and the commit conventions.

### AI rules specific to this repo

- No secrets, personal data, NIK, medical records or real credentials in tracked files, prompts, chat, issues, PRs or memory. Name variables and counts, not values. A secret already committed: stop and tell the human.
- PostgreSQL only (ADR-0005). Never run tests or migrations against SQLite, MySQL or MariaDB, nor against a development, staging or production database; use isolated PostgreSQL test databases.
- Formal documents (user-guide PDF, SOP PDF, operational video under `docs/`): **AI never signs, never assigns official document numbers and never fills effective dates.** Officials, numbers and effective dates are set by the human document owner; the shipped SOP and guide are templates (DRAF).
- Do not run production deploy, DNS, environment or database-provisioning actions; the deployment path is operator-assisted per [docs/deployment-no-ssh.md](docs/deployment-no-ssh.md) after a signed Gate 15.
- Deployment identity (organisation name, logo, root unit code) comes from environment variables (`BRAND_ORG_NAME`, `BRAND_ORG_SHORT`, `BRAND_ROOT_UNIT_CODE`, `BRAND_LOGO_PATH`, `BRAND_LOGO_URL`); never embed a specific organisation in code or docs.
- **Input validation and sanitization (internal cross-portfolio standard, DL-190).** Every piece of untrusted input (forms, JSON, query strings, headers, file names, uploads) MUST be validated at the server-side trust boundary with an allow-list schema that rejects unknown keys; client-side validation is convenience only. Values are stored in their original form and encoded for the output context (HTML, attribute, URL, JavaScript, CSS, log, CSV); SQL MUST be parameterized and OS commands shell-free. `set:html`, `innerHTML`, `dangerouslySetInnerHTML`, and unparameterized raw SQL MUST NOT be used with user input without written justification in the PR. Every new field MUST have negative tests. Full rules and the review checklist: `docs/input-validation-and-sanitization.md` (the local copy of that standard).

## Bahasa Kode (Inggris AS)

> Standar lintas-portofolio internal pemilik (DL-165, EKS-27; penegakan DL-185).

- **EKS-27 Bahasa kode Inggris AS (DL-165).** Kode, skrip, komentar, dan teks lain di dalam kode (identifier, log, pesan galat teknis, keluaran CLI, nama uji, nama job CI) yang baru ditulis atau diubah WAJIB berbahasa Inggris ejaan Amerika Serikat, **walaupun perintah memakai bahasa lain**. Cakupannya mencakup juga nama berkas dan skrip, subperintah dan flag CLI, nama variabel lingkungan dan berkas state, serta kata kerja protokol; meniru gaya skrip lama berbahasa Indonesia bukan pengecualian. Agent menjawab dan melapor dalam bahasa prompt pengguna. Teks pengguna akhir produk mengikuti i18n produk, dan dokumen di luar kode, pesan commit, PR, serta issue tidak diatur butir ini. Identifier lama TIDAK BOLEH diganti nama di PR yang tujuannya lain, dan kontrak publik (skema basis data, API, event, variabel lingkungan, flag CLI) hanya diganti lewat migrasi kompatibel dan ADR/DL repo ini. Bila repo ini punya aturan bahasa kode lokal yang bertentangan, agent berhenti dan melapor.
