# Access Control Matrix — v1.1.0-draft (Workflow 6 / SPEC-06)

**Approach:** managed user/admin RBAC and ABAC modules, Laravel Auth/Policies/Gates, scoped unit membership (`shortlink.unit_closure`, `DES-002`) and mandatory PostgreSQL RLS (`RLS-001..022`) for private/IAM data. Deny by default. SQL database roles (`awshortlink_owner`, `awshortlink_migrator`, `awshortlink_app`, `awshortlink_resolver`, `awshortlink_backup`) are distinct from product roles; transaction-local context is derived from authenticated server identity.

## Roles
- **SA (`platform_owner`)**: System/Platform Owner (protected role, dual-control required, cannot delete last active owner).
- **AD (`org_admin`)**: Central Admin (global mandate for link, unit, and user operations within delegation ceiling).
- **IAM scope of AD:** since `v1.5.5` (`DEC-029`) `org_admin` has a global IAM mandate (matrix AD = **G**) whatever the `scope_type` of its assignment (the UI invitation stores `unit` on the root unit; same role-key precedent as ADR-0010), implemented by `IamScope::GLOBAL_MANDATE_ROLES`.
- **UA (`unit_admin`)**: Unit Admin (unit/division owner; scoped to `unit_descendants`). Since `v1.5.5` (`DEC-029`, issue #85; the permission matrix is unchanged) every IAM menu this role can open is limited to that scope: **Pengguna** lists and changes only users with an active membership or assignment in the unit subtree (invite, edit, suspend, MFA, credential reset and session revocation; a target in another unit, an owner account or an account holding a global assignment is refused and nothing is written), role grants only inside the role's `grantable` ceiling and only in subtree units; **Log Audit** shows only events of the subtree; **Unit Organisasi** shows only the subtree (no `units.create`/`units.move`); **Peran & Izin** is a read-only catalogue; Pengaturan and Kebijakan Akses stay closed. The creator-only rule (ADR-0009/0010) applies to links, statistics and QR only, not to these menus.
- **ED (`editor`)**: Program/Unit Editor (creates/updates drafts, views own link analytics per `DES-004`).
- **AP (`approver`)**: Link Approver (reviews/approves/suspends destinations in scope, subject to `POL-LINK-SOD` per `DES-009`). Since `v1.5.0` (ADR-0010) sees and edits every link (full link scope, `DEC-025`) and holds `links.update_draft` and `destinations.propose`; still subject to SoD.
- **AN (`analyst`)**: Campaign/Program Analyst (reads/exports aggregate metrics with $k=10$ suppression per `DES-005`).
- **AU (`auditor`)**: Internal/Security Auditor (read-only access to hash-chained audit logs and effective access inspector). Inspector scope (issue #84, PERM-052): peer reach is computed only from active assignments of roles that hold `access.inspect` and are not self-only (`authenticated_user` = US = S, itself only, whatever its assignment scope). A non-global inspector may inspect only themselves or a subject with an active unit membership or unit-scoped assignment inside that peer scope; assignments of other roles (for example an `editor` elsewhere) never widen it. A `org_admin` assignment with any scope type gives global peer reach (PERM-052 AD = G; role-key precedent of ADR-0010); `auditor` (AU = G/U) follows its assignment scope. Without peer scope only the inspector can be inspected; `unit_id` for another subject must lie in the peer scope, for oneself in the units of the inspector's `access.inspect` roles. `ACCESS_INSPECT_OUTSIDE_UNIT_SCOPE` (403) otherwise.
- **US (`authenticated_user`)**: Baseline authenticated staff workspace (`UI-018` profile, MFA, own sessions). Every permission this role holds that the matrix marks **S** (`users.read`, `users.update`, `users.revoke_sessions`, `roles.read`, `permissions.read`, `access.inspect`) applies to the holder's own account only. The permissions stay in the matrix (owner decision #95, option a, `DEC-032`); the code enforces the "S": an assignment of `authenticated_user` (any scope type, any unit) never adds a unit or global reach to the IAM scope, to the units of the actor's RLS context or to the Pengguna, Peran, Unit Organisasi and Log Audit lists. A staff member who holds only this role therefore cannot edit, suspend, reset the password of, change MFA of or revoke sessions of a colleague of the same unit, and sees only their own account; the colleague's row is also unreachable at the database layer (an UPDATE in that actor's context touches 0 rows). Combined roles keep the reach of the managing role (a role counts as managing only if it holds every permission being evaluated; `authenticated_user` + `editor` manages nobody) (`authenticated_user` + `unit_admin` in unit A keeps unit A; `org_admin` stays global). One shared list (`App\Domain\AccessControl\SelfOnlyRoles`) feeds `IamScope` and the access inspector.
- **PB (`public_anonymous`)**: Anonymous citizen/QR scanner (`GET|HEAD /buka/{slug}` only).

## Complete Permission Catalog & Role Matrix (`PERM-001..062`)
Source-controlled in `config/permissions.php` and seeded into `TBL-007 permissions`. Legend: **G** = Global; **U** = Unit / `unit_descendants`; **O** = Own resource in unit; **S** = Self only; **D** = Delegated only; **N** = Denied.

| PERM ID | Permission Key (`resource.action`) | Risk | SA | AD | UA | ED | AP | AN | AU | US | PB |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| **PERM-001** | `links.read_public` | low | G | G | G | G | G | G | G | G | Public |
| **PERM-002** | `links.list_internal` | low | G | G | U | U | U | U | G/U | O | N |
| **PERM-003** | `links.create_draft` | low | G | G | U | U | N | N | N | N | N |
| **PERM-004** | `links.update_draft` | low | G | G | U | O | N | N | N | N | N |
| **PERM-005** | `links.submit` | low | G | G | U | O | N | N | N | N | N |
| **PERM-006** | `links.approve` | high | G | G | D (P1) | N | U | N | N | N | N |
| **PERM-007** | `links.reject` | medium | G | G | D (P1) | N | U | N | N | N | N |
| **PERM-008** | `links.suspend` | high | G | G | D | N | U | N | N | N | N |
| **PERM-009** | `links.reinstate` | high | G | G | N | N | U | N | N | N | N |
| **PERM-010** | `links.archive` | medium | G | G | U | N | N | N | N | N | N |
| **PERM-011** | `links.export` | medium | G | G | U | N | N | U | G/U | N | N |
| **PERM-012** | `destinations.propose` | medium | G | G | U | O | N | N | N | N | N |
| **PERM-013** | `destinations.view_history` | low | G | G | U | O | U | N | G/U | N | N |
| **PERM-014** | `destinations.rollback` | high | G | G | N | N | U | N | N | N | N |
| **PERM-015** | `qr.generate_public` | low | G | G | U | N | U | U | N | N | Published |
| **PERM-016** | `qr.generate_draft` | low | G | G | U | O* | U | N | N | N | N |
| **PERM-017** | `analytics.view` | low | G | G | U | O (`DES-004`) | U | G/U | G/U | N | N |
| **PERM-018** | `analytics.export` | medium | G | G | U | N | N | G/U | N | N | N |
| **PERM-019** | `campaigns.read` | low | G | G | U | U | U | G/U | G/U | N | N |
| **PERM-020** | `campaigns.create` | low | G | G | U | N | N | U | N | N | N |
| **PERM-021** | `campaigns.update` | low | G | G | U | N | N | U | N | N | N |
| **PERM-022** | `campaigns.archive` | medium | G | G | U | N | N | N | N | N | N |
| **PERM-023** | `audit.view` | medium | G | G | U | N | U | N | G/U | N | N |
| **PERM-024** | `audit.verify_chain` | medium | G | G | N | N | N | N | G | N | N |
| **PERM-025** | `audit.export` | high | G | N | N | N | N | N | G | N | N |
| **PERM-026** | `users.read` | medium | G | G | U | N | N | N | G/U | S | N |
| **PERM-027** | `users.invite` | medium | G | G | U | N | N | N | N | N | N |
| **PERM-028** | `users.update` | medium | G | G | U | N | N | N | N | S (profile) | N |
| **PERM-029** | `users.suspend` | high | G | G | U | N | N | N | N | N | N |
| **PERM-030** | `users.disable` | critical | G | G | N | N | N | N | N | N | N |
| **PERM-031** | `users.revoke_sessions` | high | G | G | U | N | N | N | N | S | N |
| **PERM-032** | `units.read` | low | G | G | U | U | U | G/U | G/U | S | N |
| **PERM-033** | `units.create` | high | G | G | N | N | N | N | N | N | N |
| **PERM-034** | `units.update` | medium | G | G | U (own) | N | N | N | N | N | N |
| **PERM-035** | `units.move` | critical | G | G | N | N | N | N | N | N | N |
| **PERM-036** | `units.memberships.manage` | high | G | G | U | N | N | N | N | N | N |
| **PERM-037** | `roles.read` | low | G | G | U | N | N | N | G | S | N |
| **PERM-038** | `roles.create` | critical | G | N | N | N | N | N | N | N | N |
| **PERM-039** | `roles.update` | critical | G | N | N | N | N | N | N | N | N |
| **PERM-040** | `roles.archive` | critical | G | N | N | N | N | N | N | N | N |
| **PERM-041** | `roles.permissions.update` | critical | G | N | N | N | N | N | N | N | N |
| **PERM-042** | `permissions.read` | low | G | G | U | N | N | N | G | S | N |
| **PERM-043** | `user_roles.assign` | high | G | G (ceiling) | U (normal) | N | N | N | N | N | N |
| **PERM-044** | `user_roles.revoke` | high | G | G (ceiling) | U (normal) | N | N | N | N | N | N |
| **PERM-045** | `user_roles.approve_request` | critical | G | G (non-self) | N | N | N | N | N | N | N |
| **PERM-046** | `policies.read` | medium | G | G | N | N | N | N | G | N | N |
| **PERM-047** | `policies.create` | high | G | G | N | N | N | N | N | N | N |
| **PERM-048** | `policies.simulate` | medium | G | G | N | N | N | N | G | N | N |
| **PERM-049** | `policies.submit` | high | G | G | N | N | N | N | N | N | N |
| **PERM-050** | `policies.publish` | critical | G (non-author) | N | N | N | N | N | N | N | N |
| **PERM-051** | `policies.rollback` | critical | G | N | N | N | N | N | N | N | N |
| **PERM-052** | `access.inspect` | medium | G | G | U | N | N | N | G/U | S | N |
| **PERM-053** | `api_keys.manage_own` | medium | S | S | S | N | N | S | N | S | N |
| **PERM-054** | `api_keys.manage_scoped` | high | G | G | N | N | N | N | N | N | N |
| **PERM-055** | `settings.security` | critical | G | N | N | N | N | N | N | N | N |
| **PERM-056** | `settings.domain_rules.manage` | high | G | G (`DES-014`) | N | N | N | N | N | N | N |
| **PERM-057** | `ops.health.view` | medium | G | G | N | N | N | N | G | N | N |
| **PERM-058** | `csv.import` (P1 `#29`) | medium | G | G | U | N | N | N | N | N | N |
| **PERM-059** | `csv.export` (P1 `#29`) | medium | G | G | U | N | N | U | N | N | N |
| **PERM-060** | `health_checks.run` (P1 `#31`) | medium | G | G | N | N | N | N | N | N | N |
| **PERM-061** | `abuse_reports.triage` (P1 `#34`) | high | G | G | N | N | U | N | G | N | N |
| **PERM-062** | `workspace.self.manage` | low | S | S | S | S | S | S | S | S | N |

*\* Draft QR (`qr.generate_draft`) is watermarked (`DRAF — BELUM AKTIF`) and prohibited from public publication.*
*\*\* Editor analytics access (`PERM-017` / `DES-004`) is locked to own links within assigned unit in [ADR-0007](adr/0007-resolved-design-decisions-des-001-015.md).*

*API key revocation (issue #109): the owner of a key revokes it with `api_keys.manage_own` (PERM-053, S); revoking another owner's key needs `api_keys.manage_scoped` (PERM-054, G) for the key's unit. The matrix is unchanged. The lookup and the UPDATE run in the actor's own RLS context (`rls_022_apikeys_*`), so a key outside the actor's scope is reported as not found. The Pengaturan > Kunci API list uses the same context: global accounts see all keys, every other holder of `ops.health.view` only their own.*

## ABAC attributes
Required: actor.id, role, active session/MFA status, scope.unit_ids, resource.unit_id, resource.status, resource.creator_id, target.risk_level, action, pending_approval.actor_id, credential.scopes. For high-risk target approval: approver != creator unless emergency multi-approval exception recorded.

## Authorization rules
- Deny by default; evaluate action + ownership + status + risk + scope in controller AND service; scoping on every nested resource and export.
- Laravel Filament Resource query must scope records, but **also enforce Policies** on route actions, bulk operations, relation managers, metrics and downloads. Never rely on hidden sidebar.
- API credentials: hash at rest, one-time display, scope-per-operation, expiry, rotation/revoke, optional IP policy when appropriate, bounded rate limit; unauthorized actions return consistent 403/404 without existence leakage.
- Public routes may access only published safe fields; never return private target history, audit notes, approver, account, secrets.
- All mutations: actor, authorization verdict, version match, append-only audit in same transaction, return 409 on stale version.

## Mandatory negative tests
1. ED unit A reads/modifies/deletes link unit B by ID/slug.
2. AU reads approved audit only, attempts create/edit/approve and API mutations.
3. AP attempts self-approval on new external destination with high risk.
4. UA exports campaign stats from another unit or scopes a bulk op to all rows.
5. Revoked API token accesses endpoints; session expires; MFA-required operation without MFA.
6. PB hits Filament admin or unpublished QR routes.
7. Inactive account, altered unit membership or soft-deleted link remains blocked.

## Compatibility
PostgreSQL is the ONLY database. RLS must be enabled and enforced on scoped private and IAM tables with USING/WITH CHECK and deny-default; trusted transaction-local context and non-owner/no BYPASSRLS runtime identity. Policies/Gates+ABAC remain essential. Validate direct SQL, API, Filament, jobs and exports against unit A/B and no-context. Security owner signs matrix at Gate 9.


## Managed administration for admin and user levels
Filament protected screens UI-011..018: Users (invite/disable/revoke sessions), Roles, Permission Matrix, Role Assignment (unit/descendant/global/owned scopes with expiry), ABAC Policy Builder (restricted declarative JSON and operator allowlist, version/simulation/dual-approval), Effective Access Inspector and Unit Hierarchy. No arbitrary SQL/PHP scripting or manual privileges beyond grantor ceiling. Global application admin is NEVER PostgreSQL BYPASSRLS. Sensitive role grants and rules require independent approval and append-only audit. Effective decision = active identity AND RBAC grant AND ABAC predicate AND Laravel Policy AND PostgreSQL RLS. See identity-rbac-abac.md.

## Sensitive role grants from the Pengguna screen (issue #96, ADR-0006, `TST-IAM-DUAL-001`)
A role whose `sensitivity` is `sensitive` or `protected` (`org_admin`, `approver`, `auditor`, `platform_owner`), or any grant with a global scope, is never an immediate assignment, for every actor including `org_admin` and owner accounts. `users/edit` and `users/create` create a pending `access_change_request` through the same rule as the service path `RbacAbacService::assignRoleOrRequest` (`requiresDualControl`, `grantRoleOrRequestInTransaction`); the role stays inactive until a different account that holds `user_roles.approve_request` approves it (`decideAccessChangeRequest`). The requester cannot approve (`SOD_SELF_APPROVAL_FORBIDDEN`; the ADR-0010 SoD exemption of `org_admin` and owner accounts covers link approval only and is not extended to access change requests), the target cannot approve its own grant, and an account cannot request a sensitive role for itself. A pending request does not revoke the target's current roles; resubmitting while a request is pending, or for a role the target already holds, creates no second request. Normal roles are granted at once as before, and the grantable ceiling of unit-scoped actors still applies first. `users/create` registers the account with no active role (no automatic `authenticated_user`) until approved. Decision: the Peran screen (`/buka/admin/roles`, `POST /buka/admin/roles/requests/decide`) lists pending requests for holders of `user_roles.approve_request` and approves or denies through `decideAccessChangeRequest` (denial needs a reason, a decided request cannot be decided again, every decision is audited `user_roles.request_approved|denied`). The decision runs in the approver's IAM scope (`IamScope`, so `org_admin` has the global mandate whatever its assignment scope_type). API-042/043 (`/access/change-requests` in OpenAPI) remain contract-only: the screen is the only HTTP path.

## Creator-ownership scope (ACL-OWN-001..006)

**Amended in software `v1.5.0` ([ADR-0010](adr/0010-admin-full-link-scope-and-sod-exemption.md), `DEC-025`, `DEC-026`; owner-approved 2026-12-05).** Full link scope (see and edit every link, still subject to RBAC per action) now also applies to `org_admin` and `approver`, in addition to owner accounts. `unit_admin`, `editor`, `analyst`, `auditor` and `authenticated_user` keep the creator-only rule. `ACL-OWN-001`, `ACL-OWN-004`, `ACL-OWN-005` and the `RLS-030` predicate use this full-scope test; `ACL-OWN-006` no longer restricts `approver` and `org_admin` from opening a link from the queue. SoD (`POL-LINK-SOD`, `actor.sod_exempt = false`) is waived only for owner accounts and `org_admin` when they approve their own medium- or high-risk proposal; `approver` and all other roles remain under SoD. The high-risk expiry rule, MFA and IAM dual control are unchanged.

Added in software `v1.3.0` ([ADR-0009](adr/0009-link-creator-ownership-scope.md), `DEC-023`, owner-approved 2026-11-06). It is an application-layer and SQL-predicate rule **on top of** the RBAC/ABAC/unit-scope decision above: it can only narrow, never grant a permission the role lacks. Effective decision for an existing link = active identity AND RBAC grant AND ABAC predicate AND Laravel Policy AND (creator OR owner) [AND PostgreSQL RLS unit scope] [AND PostgreSQL RLS creator scope `RLS-030`, software `v1.4.0`].

**Owner account:** `users.is_protected_owner = true`, or an active, unrevoked, in-validity-window assignment of role `platform_owner` (label "Pemilik Platform"), on a user whose status is `active`.

Screen IDs below use this document set's spec numbering (`docs/ui-ux.md`); the implementation numbering in `app/Filament/PanelRegistry.php` differs and is mapped in ADR-0009.

| Rule | Surface | Behaviour for a non-owner who is not the creator |
| --- | --- | --- |
| ACL-OWN-001 | Link list `GET /buka/admin/links` (`UI-002`) | Rows are filtered by SQL predicate `creator_id = actor`; owner sees all. |
| ACL-OWN-002 | `POST /buka/admin/links/edit`, `/delete` (archive), `/restore` (`/reinstate`), `/toggle-visibility` | Refused with banner "Tautan tidak ditemukan atau bukan milik akun Anda"; no change, no mutation audit event. |
| ACL-OWN-003 | QR `GET /buka/admin/links/{id}/qr` (`UI-005`), `GET /buka/api/v1/links/{id}/qr.{svg\|png}` (`downloadLinkQr`) | `404 LINK_NOT_FOUND`. |
| ACL-OWN-004 | Per-link analytics `GET /buka/admin/links/{id}/analytics` (+ CSV export; `UI-006`, `getLinkAnalytics`) | `404`. Aggregate analytics `GET /buka/admin/analytics`, dashboard top-links and traffic/device/OS charts, and `GET /buka/api/v1/analytics/daily` cover only the actor's own links unless owner. Public directory on `/buka/` is unchanged. |
| ACL-OWN-005 | Domain services (also used by the REST API): `updateLinkMetadata` (`PATCH /buka/api/v1/links/{id}`, `updateLinkDraft`), `proposeDestination`, `submitForApproval`, `archiveLink`, `rollbackDestination`; CSV export (`csv.export`, `exportScopedCsv`) | Creator-or-owner required in addition to the permission; CSV contains own links only unless owner. |
| ACL-OWN-006 | Approval queue `GET /buka/admin/approvals` (`UI-007`, `listPendingReviews`) and its POST actions | Holders of `links.approve` (roles `approver`, `org_admin`) and owners see the full queue and may approve/reject/suspend/reinstate others' links there (RBAC + ABAC + `POL-LINK-SOD` still apply; review actions are not creator-restricted) but cannot open those links in the list, edit, QR or analytics. Users without `links.approve` see only their own queue items. |

Notes
- A link that is out of scope is reported as "not found" everywhere (no existence leak, no enumeration oracle).
- Exception rationale (ACL-OWN-006): `POL-LINK-SOD` forbids approving your own link, so limiting approvers to their own links would make the approval workflow unusable.
- Links keep their recorded `creator_id`; system/migrator-seeded links belong to their seeded creator (typically the platform owner).
- Database layer (software `v1.4.0`, `RLS-030`): the same rule is also enforced by PostgreSQL through restrictive policies on `links` and five child tables, keyed on the transaction-local `app.link_scope` (`own` for real users, `all` only through the explicit `RlsContext::withAllLinks()` opt-out used for the ACL-OWN-006 review/triage exception). See [postgresql-rls-design.md](postgresql-rls-design.md) and ADR-0009 Amendment. Existing databases need the `20261106_link_creator_rls_v1.4.0.sql` patch before the `v1.4.0` code is deployed.
- Additional mandatory negative tests (`TST-OWN-001`): (8) staff B lists, opens, edits, archives, restores, toggles visibility, QR-renders or reads analytics of staff A's link by ID/slug and gets not-found/refusal with no state change; (9) an approver sees staff A's pending link in the review queue but cannot open it in the link list; (10) `TST-RLS-OWN-001` (software `v1.4.0`): with raw SQL as the runtime role, staff B cannot read or change staff A's link, destinations, approvals, daily stats, QR assets or abuse reports, and owner accounts and explicit `all` contexts can.

### Admin handler permission checks
The admin POST handlers in the admin panel (`app/Http/Kernel.php`, helper `guardAdminLinkMutation`) used to check only that an actor was logged in plus the creator-or-owner rule above. They now also run the full `AuthorizationPipeline::evaluate` decision (active identity AND RBAC grant AND ABAC predicate) before the mutation transaction opens (`resourceType` `links`, resource attributes = the link row `id, unit_id, creator_id, status, visibility, version`; for create `unit_id` = the unit the new link will belong to, see "Unit of a new link" below). The creator-or-owner assertion is kept inside the mutation transaction (TOCTOU).

**Unit of a new link (software `v1.5.4`, `TST-FIX-154-001`).** The create handler no longer hard-codes the root unit, which made `POL-UNIT-SCOPE` refuse (`ABAC_DENY_OUTSIDE_UNIT_SCOPE`) every account whose role assignment sits in another unit. The new link, its first destination and its audit event belong to the creator's own unit (`App\Domain\Links\LinkCreationUnit`): (1) an account holding an active `global`-scope assignment that grants `links.create_draft` (owner accounts, `org_admin`, `approver`) creates in the root unit exactly as before and a submitted `unit_id` is ignored; (2) every other account creates only in the units of its own active `unit` / `unit_descendants` assignments whose role grants `links.create_draft`; with one such unit it is implied, with several the create form shows a "Unit Pemilik Tautan" selector and, when no unit is submitted, the lexicographically smallest unit id is used; a submitted unit outside those assignments is refused (`err_forbidden`) and nothing is written; (3) an account without such an assignment resolves to the root unit and is refused by the authorization pipeline as before. The unit never widens access: the ABAC unit-scope check, the creator-ownership scope and PostgreSQL RLS still decide, and a staff account of another unit still gets 404 and empty lists for the link.

| Route | Required permission(s) | Refusal redirect (error banner key) |
| --- | --- | --- |
| `POST /buka/admin/links/create` (and `POST /buka/admin/links`) | `links.create_draft` | `/buka/admin/links?msg=err_forbidden` (the create screen needs the same permission, so the refusal goes to the link list, which the actor can open) |
| `POST /buka/admin/links/edit` | `links.update_draft`; plus `destinations.propose` when `destination_url` is non-empty and differs from the current destination | `err_update` |
| `POST /buka/admin/links/toggle-visibility` | `links.update_draft` | `err_update` |
| `POST /buka/admin/links/delete` (archive) | `links.archive` | `err_delete` |
| `POST /buka/admin/links/restore`, `/reinstate` | `links.reinstate` | `err_restore` |

Evaluation order (no existence disclosure): (1) unknown, malformed or foreign link (not creator, not owner) gives the existing "Tautan tidak ditemukan atau bukan milik akun Anda" refusal, never a permission verdict; (2) a missing permission gives `Akses ditolak: akun Anda tidak memiliki izin <permission> (<reason_code>).`, nothing changes and no mutation audit event is written (the pipeline's own access-decision audit may record the denial); (3) any exception while deciding fails closed with the same banner (`AUTHZ_ERROR`).

Consequences worth knowing: `editor` cannot archive or restore, `unit_admin` can archive but not restore, `approver` can restore (`links.reinstate`) but not edit, hide, archive or create, and `authenticated_user` cannot mutate links at all.

**Archived is terminal.** ABAC `POL-ARCHIVED-RO` (`ABAC_DENY_ARCHIVED_IMMUTABLE`) and the permanent slug tombstone (ADR-0002) make an `archived` link immutable for every role, including owners. Every admin mutation of an archived link (edit, hide, archive, restore) is refused before any permission is evaluated, with the banner "Tautan yang diarsipkan bersifat permanen dan tidak dapat dipulihkan." (restore) or "... tidak dapat diubah." (other actions); the refusal is only shown to the creator or an owner, so nothing is disclosed. On the link list an archived row shows a neutral "Diarsipkan permanen" badge and no action buttons. "Pulihkan" is shown only on `suspended` rows and only to actors holding `links.reinstate`; the server stays authoritative. A `suspended` link can be reinstated by holders of `links.reinstate`. Archiving a never-published draft is refused with "Draf yang belum pernah terbit tidak dapat diarsipkan." (both the delete handler and the edit form; the `links` check constraint requires `published_at` for `archived`). Status `submitted` is labelled "Menunggu Persetujuan" on the list.
Evidence: `tests/11_admin_link_handlers_rbac_smoke.php` (`TST-RBAC-ADM-001`).

#### Edit form: status and destination rules
`POST /buka/admin/links/edit` can no longer self-publish a link or self-approve a destination (it used to default a missing `status` to `active` and make a new destination `current` with `approved_by = actor`).

| Input | Rule |
| --- | --- |
| `status` missing, unknown or equal to the current status | The current status is kept. It is never defaulted to `active`. |
| `status = suspended` | Only from `active`, and only with `links.suspend` (checked in addition to `links.update_draft`). |
| `status = archived` | Needs `links.archive`. A never-published draft cannot be archived through the form (the `links` check constraint requires `published_at` for `archived`). |
| `status = active` from `draft`, `submitted`, `suspended` or `archived` | Refused ("aktivasi harus melalui antrean persetujuan"); activation is done by a reviewer through the approval queue (`links.approve`) or `links.reinstate`. |
| `published_at` | Only ever set when the resulting status is `active`. |
| `destination_url` changed, risk `low`, link currently `active` (and staying active) | New destination goes `current` directly (matches the check constraint `approved_by IS NULL OR risk_class = 'low' OR approved_by <> proposed_by` and the publish-on-create policy for low risk). Needs `destinations.propose`. |
| `destination_url` changed, risk `medium`/`high`, or link not active | New destination is inserted as `pending_review` (`proposed_by` = actor, `approved_by` NULL, version = max + 1); `current_destination_id` is not changed; a `link_approvals` row with action `submit` and the audit event `destinations.proposed` are written; redirect `?msg=updated_pending` with a banner that the new destination awaits independent review. It appears in the approval queue (pending tab) and is approved or rejected by someone other than the proposer (`POL-LINK-SOD`). |

The status `<select>` on the link list offers the current status first (selected) and `active` only to links that are already active; the server-side rules above are authoritative. Evidence: `tests/12_edit_form_no_self_activation_smoke.php` (`TST-EDIT-001`).
