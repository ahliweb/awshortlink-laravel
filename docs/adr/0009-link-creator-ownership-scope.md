# ADR-0009: Link Creator-Ownership Scope (ACL-OWN-001..006)

- **Status:** Accepted (2026-11-06)
- **Amended by:** [ADR-0010](0010-admin-full-link-scope-and-sod-exemption.md) (2026-12-05, software `v1.5.0`): `org_admin` and `approver` get full link scope (`DEC-025`), and owner accounts and `org_admin` are exempt from SoD for their own medium/high-risk proposals (`DEC-026`). The creator-only rule for all other staff, and the rules below for them, are unchanged.
- **Date:** 2026-11-06
- **Deciders:** Product owner (owner approval 2026-11-06), Engineering
- **Release:** software `v1.3.0` (minor, behaviour change); database-level enforcement (limitation 1) added in `v1.4.0` (`RLS-030`, see Amendment below)
- **Extends:** [ADR-0006](0006-managed-rbac-abac-and-rls.md) (RBAC + ABAC + RLS), [ADR-0007](0007-resolved-design-decisions-des-001-015.md) (`DES-004` editor own-link analytics, `DES-009` SoD)

## Context
Owner requirement (Indonesian, paraphrased): in the admin panel an existing short link may only be accessed, viewed and edited by the account that created it and by an owner account; every other staff account only views and edits links it created itself.

State before this change (`v1.2.0`): authorization of the admin handlers was RBAC + ABAC + unit scope only, and the admin panel executes its queries inside `RlsContext::systemGlobal` transactions. There was **no creator filter**, so every authenticated admin user could list, open, edit, archive, export, QR-render and read analytics of every link, including links created by other staff. `links.creator_id` already exists and is set on creation (no schema change needed).

## Decision
Add an application-layer **creator-ownership scope** (`app/Domain/Links/LinkOwnership.php`) layered on top of, never replacing, RBAC/ABAC/SoD. Ownership never grants a permission the role lacks.

**Owner account** = a user with `users.is_protected_owner = true` **or** an active, unrevoked, in-validity-window assignment of role `platform_owner` (label "Pemilik Platform"), on a user whose status is `active`.

**Rules.** Screen IDs: "impl" = `app/Filament/PanelRegistry.php`; "spec" = `docs/ui-ux.md` / `docs/traceability.md` (the two numberings differ, see limitation 3). API operations are cited by route and, where one exists in `docs/api/openapi.yaml`, by `operationId`.

| ID | Rule |
| --- | --- |
| ACL-OWN-001 | Link list `GET /buka/admin/links` (impl `UI-003`, spec `UI-002`): a non-owner sees only rows with `creator_id = actor`; an owner sees all. Implemented as a SQL predicate in the query (query boundary), not by hiding rows in the UI. |
| ACL-OWN-002 | Admin mutations `POST /buka/admin/links/edit`, `/delete` (archive), `/restore` (`/reinstate`), `/toggle-visibility` are allowed only for the creator or an owner. Otherwise the action is refused with the error banner "Tautan tidak ditemukan atau bukan milik akun Anda", nothing changes and no mutation audit event is written. |
| ACL-OWN-003 | QR preview/download `GET /buka/admin/links/{id}/qr` (impl `UI-007`, spec `UI-005`) and REST `GET /buka/api/v1/links/{id}/qr.{svg\|png}` (`downloadLinkQr`): creator or owner, otherwise `404 LINK_NOT_FOUND`. |
| ACL-OWN-004 | Per-link analytics `GET /buka/admin/links/{id}/analytics` (impl `UI-010-DETAIL`; spec `UI-006`, `getLinkAnalytics`) and its CSV export: creator or owner, otherwise 404. Aggregate analytics `GET /buka/admin/analytics` (impl `UI-010`, spec `UI-006`), the dashboard `GET /buka/admin` (impl `UI-002`, spec `UI-001`) top-links ranking and traffic/device/OS charts, and REST `GET /buka/api/v1/analytics/daily` (implementation route; not in `openapi.yaml`) are limited to the actor's own links unless owner. The public directory section of the dashboard (already public at `/buka/`) is unchanged. |
| ACL-OWN-005 | Domain services (shared with the REST API) `updateLinkMetadata` (`PATCH /buka/api/v1/links/{id}`, `updateLinkDraft`), `proposeDestination`, `submitForApproval`, `archiveLink`, `rollbackDestination` require creator-or-owner **in addition to** the existing RBAC/ABAC permission. CSV export (`csv.export`, `BulkCsvProcessor::exportScopedCsv`) exports only own links unless owner. |
| ACL-OWN-006 | Approval queue `GET /buka/admin/approvals` (impl `UI-006`, spec `UI-007`, `listPendingReviews`) and its POST actions: holders of `links.approve` (roles `approver` and `org_admin`, label "Admin Utama") and owner accounts still see the full queue and can approve/reject/suspend/reinstate links created by others there, but cannot open them in the link list, edit, QR or analytics. Users without `links.approve` see only their own items. Review actions (`approveAndPublish`, `suspendLink`, `reinstateLink`) keep RBAC + ABAC + SoD and are **not** creator-restricted. The admin approve handler `POST /buka/admin/approvals/approve` has **no direct-write fallback**: every approval goes through `LinkLifecycleService::approveAndPublish` (RBAC + ABAC `POL-LINK-SOD` + application SoD check + DB `CHECK` + `link_approvals` + hash-chained audit), so a proposer cannot publish their own medium/high-risk destination, the high-risk expiry rule cannot be skipped and every approval is recorded. (The `v1.3.0` interim, which restricted the old fallback to owner accounts and `links.approve` holders, is superseded; the fallback bypassed separation of duties.) Failures redirect to UI-006 with `msg=err_mfa_required`, `err_sod`, `err_expiry_required`, `err_expiry_invalid`, `err_forbidden` (no permission, including unknown ids for non-reviewers) or `err_approve`; the pending tab shows the approve button only to reviewers and never to the proposer of a medium/high-risk item. `suspend` and `reinstate` also call the service only. Since `DEC-024`, the approve action may also set the expiry of a high-risk link that has none (optional `expires_on`, end of day 23:59:59 WIB), inside `approveAndPublish` and still under RBAC + ABAC + SoD; this is not an edit right over the link. Test evidence: `tests/13_approve_sod_smoke.php` (`TST-APR-001`); expiry path `tests/17_link_expiry_create_approve_smoke.php` (`TST-EXP-001`). |

A foreign link is always reported as "not found" (no existence disclosure, no enumeration oracle), consistent with the 404-concealment rule already used for cross-unit access.

Consequence for existing data: links keep their recorded `creator_id`. Links seeded by the system/migrator belong to whatever `creator_id` they were seeded with (typically the platform owner), so ordinary users no longer see them.

## Options considered
| Option | Description | Verdict |
| --- | --- | --- |
| A | Application-layer rule + SQL predicate in every list/aggregate query and creator-or-owner check in every handler and domain service | **Chosen.** Smallest change that enforces the requirement at both the app boundary and the query boundary; no schema migration; testable with the existing smoke-test harness. |
| B | Creator-level PostgreSQL RLS policy on `shortlink.links` with a per-actor RLS context (`app.actor_id` + ownership/owner predicate) | Rejected for `v1.3.0`. The admin panel runs `systemGlobal` transactions that also read unit-scoped tables; per-actor context would need a broad refactor of every admin handler, and the approval-queue exception (ACL-OWN-006) needs a second, reviewer-scoped policy path. Recorded as follow-up; **implemented in `v1.4.0` as `RLS-030`** (see Amendment), layered on top of option A, which stays in place. |
| C | Strict: approvers/owners also limited to their own links everywhere, including the approval queue | Rejected. `POL-LINK-SOD` forbids approving your own link, so the approval workflow would become unusable. Hence ACL-OWN-006. |

## Consequences
- Horizontal privilege escalation and information leakage between staff members (including unit colleagues) are closed at the application and query boundaries.
- Approvers keep a working SoD-compliant queue, but see other people's pending items only in that queue.
- Behaviour change for all non-owner staff; shipped as minor `v1.3.0` with a CHANGELOG note. Operators who relied on shared editing must grant the owner role deliberately (dual-control per ADR-0006) or ask the creator.
- Test evidence: `tests/10_link_ownership_scope_smoke.php` (`TST-OWN-001`).

## Known limitations / follow-ups
1. ~~**Defense-in-depth gap:**~~ **Resolved in `v1.4.0` by `RLS-030` (see Amendment 2026-11-06 below).** Original text, kept for history: RLS policy `RLS-014` on `shortlink.links` stays unit-scoped and the admin panel still opens `RlsContext::systemGlobal` transactions. A creator-level RLS policy is **not implemented**; the ownership rule is enforced only by application code and query predicates. A new admin handler that forgets the predicate would not be stopped by the database. Follow-up: option B, once admin transactions carry a per-actor context. *(Done: the per-actor context and the reviewer path now exist, see Amendment.)*
2. Ownership is by `creator_id` only; there is no co-owner, transfer-of-ownership or delegated-edit feature. Reassigning a link to another creator requires an owner account and a documented, audited procedure that is not yet implemented.
3. Spec-ID drift: the implementation screen numbering in `app/Filament/PanelRegistry.php` (for example `UI-003` link list, `UI-006` approval queue, `UI-007` QR, `UI-010` analytics) differs from `docs/ui-ux.md` and `docs/traceability.md` (`UI-002` link list, `UI-007` review queue, `UI-005` QR, `UI-006` analytics), and several API numbers in code comments differ from `docs/api/openapi.yaml`. This ADR therefore names routes and `operationId`s explicitly. Reconciling the numbering is a separate documentation task.
4. The Indonesian user guides (`sop-pengelolaan-tautan.md`, `panduan-sistem-lengkap.md`) were updated in Markdown only; their PDF/HTML renditions must be regenerated in a later release.

## Amendment 2026-11-06 (software `v1.4.0`): creator-level RLS, `RLS-030`
Resolves limitation 1. The decisions above (owner definition, `ACL-OWN-001..006`, approval-queue exception, "not found" concealment, option A) are unchanged; this amendment adds the database layer that option B described.

- **Mechanism.** Six `RESTRICTIVE ... FOR ALL TO awshortlink_app` policies `rls_030_*_creator_scope` on `links` and on `link_destinations`, `link_approvals`, `link_daily_stats`, `link_qr_assets`, `abuse_reports`. They are AND-ed with the existing permissive policies (unit scope `RLS-014` still applies) and only bite when the transaction-local GUC `app.link_scope` is `own`. Child rows are visible when their parent link is (`EXISTS` on `links`, which inherits the links policies). Not applied to `link_audit_events` and `link_access_logs`.
- **Owner accounts** pass through the `SECURITY DEFINER` function `shortlink.ctx_actor_is_owner_account()` (same semantics as `LinkOwnership::isOwnerAccount()`; executable by the runtime role only).
- **Context model.** `RlsContext` defaults every real-user actor to `own` and the system actor to `all`. The reviewer exception (`ACL-OWN-006`) is an explicit, greppable `RlsContext::withAllLinks()` with a justification comment at every call site: approval queue and `approveAndPublish`, suspend/reinstate reads, abuse-report triage and counts, and the permissions in `AuthorizationPipeline::LINK_REVIEW_PERMISSIONS`. An unset GUC means unrestricted (public resolver, migrator, scheduler).
- **Abuse reports** with `link_id IS NULL` are visible only to owners and `all` contexts, consistent with `THR-022a`.
- **Posture.** `PostgreSql::introspectSecurityPosture()` reports `link_scope_policies` and `link_scope_enforced`, and `healthy` now requires them.
- **Upgrade.** Existing databases need `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql` applied as the owner/migrator **before** deploying the `v1.4.0` code (idempotent; rollback = `DROP POLICY rls_030_*` on the six tables). Details: [postgresql-rls-design.md](../postgresql-rls-design.md), [deployment-no-ssh.md](../deployment-no-ssh.md).
- **Residual risks.** (a) A new handler that wrongly calls `withAllLinks()` bypasses only the `RLS-030` layer; application predicates, RBAC, ABAC and SoD still apply, and the grep-and-comment rule is the review control. (b) The GUC is set by server-side code, so it is exactly as trustworthy as `app.actor_id`; RLS does not defend against arbitrary SQL execution. (c) On single-user hosting the `SECURITY DEFINER` function may be unable to read the IAM tables, in which case owners are treated as ordinary creators in the database (fail closed).
- **Test evidence:** `tests/15_rls_link_creator_scope_smoke.php` (`TST-RLS-OWN-001`).

## Evidence
`docs/access-control.md` and `docs/identity-rbac-abac.md` (section "Creator-ownership scope"), `docs/postgresql-rls-design.md` (section `RLS-030`), `docs/traceability.md` (`REQ-026`, `THR-022`), `docs/threat-model-privacy.md` (`THR-022`), `docs/testing-quality.md` (`TST-OWN-001`, `TST-RLS-OWN-001`), `docs/decision-log.md` (`DEC-023`), `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql`.
