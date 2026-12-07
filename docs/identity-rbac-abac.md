# Identity, Admin/User Access Management, RBAC + ABAC
Version: v1.1.0-draft | Date: 2026-10-31 | Status: planned product module, NOT implemented.

## Binding requirement
The Laravel + Filament application itself MUST manage accounts, roles, permissions, organizational scope assignments, policy versions and effective authorization for **administrators and authenticated users**. These are first-class P0 features with management screens, REST contracts, audits and tests—not only hard-coded role strings or hidden navigation. Anonymous citizens using QR remain separate: they may resolve approved public links only, with no administration access. Do not imply live implementation until code and tests have shipped.

## Personas and boundaries
| Account level | Example | Entitlement |
| --- | --- | --- |
| Platform/system owner | trusted security administrator | provision protected global roles, policy approvals under dual-control; never DB superuser |
| Central admin | central organisation IT | user/unit management and all-link administration within explicit mandate |
| Unit admin | unit or division owner | maintain own unit members/links, scoped grants not exceeding delegation |
| Authenticated user | editor, approver, analyst, auditor | privileges and workspaces defined by effective role+attributes |
| Public anonymous | QR scanner | public redirect only, no user records |

One user identity table unless a documented reason for multiple auth guards. User may hold multiple roles assigned for specific units/time windows. Distinguish protected/system roles from ordinary custom roles and prevent deletion of the last valid owner.

## P0 admin and user management screens
- UI-011 User Management: invite, activate, suspend, revoke sessions, MFA status, user search/filter, unit membership and audit (no plaintext passwords).
- UI-012 Role Management: immutable key, label, protected default roles, clone/version, active/inactive, reviewed change; protected superadmin not self-assigned.
- UI-013 Permission Matrix: source-controlled resource.action catalog; view role-to-permission differences; grant/revoke within grantor ceiling; no arbitrary application permission string creation that lacks enforcement.
- UI-014 ABAC Policy Manager: safe rule builder using predefined operators/attributes, no executable PHP/SQL; simulate, compare, submit, independent approve, activate, rollback and audit immutable policy version.
- UI-015 User Role Assignment: grant/revoke role on global/unit/descendant/owned-resource scope with valid_from/valid_until, reason and approver.
- UI-016 Effective Access Inspector: explain allow/deny by actor, role, unit, resource, action, current policy version without leaking restricted data.
- UI-017 Unit Hierarchy & Membership: structure, assignments, delegation windows, controlled transfers and revocation.
- UI-018 User Workspace/Profile: view own grants, update MFA/session, create and track own authorized links, no privilege editing.

All screens require 360px-friendly layout, WCAG 2.2 AA keyboard states, validation/empty/conflict/denied/loading, direct URL/API bypass tests and UI mock-based validation at Gate 4.

## Roles and permission catalog
Default roles: platform_owner, org_admin, unit_admin, editor, approver, analyst, auditor, authenticated_user. Public guest is not a privileged role. Permissions use resource.action syntax, e.g. users.read/users.invite/users.disable, roles.read/roles.create/roles.permissions.update, user_roles.assign/user_roles.revoke, policies.read/policies.create/policies.simulate/policies.publish, access.inspect, links.create_draft/links.approve/links.suspend, analytics.view, audit.view. Catalog declared in version-controlled code with migration/seeder consistency; administrators manage allowed assignments and approved policy versions.

**Self-only base role (issue #95, `DEC-032`).** `authenticated_user` keeps the permissions of the matrix (marked S: the holder only), but its assignment never contributes to the scope over other users: `IamScope::actor()` removes every unit and any global reach that comes only from self-only roles (`App\Domain\AccessControl\SelfOnlyRoles`, the same list the access inspector uses for its peer scope). Holders of only that role get an empty IAM scope and an empty unit list in the RLS context (the own account stays reachable: `PERMITTED_SELF` and, for the audit row of the own-account action only, a context with the holder's own units that the handler cannot use for any other target); holders of a managing role as well keep exactly the scope of that role (own memberships included), and `org_admin` keeps its global mandate. Verified by `TST-IAM-SELF-001`.

## ABAC attributes and decision algorithm
Actor: identity, account state, verified MFA, active unit memberships, approved delegated scope. Resource: owner/unit, sensitivity, destination risk, lifecycle/status, author. Action: read/create/edit/approve/export/revoke/publish. Environment: verified current time, trusted session and institutional emergency state. No authorization from user-controlled role claims, forwarded headers or arbitrary client-supplied unit IDs.
**ALLOW only when:** active authenticated actor, a matching RBAC permission, valid ABAC constraints, Laravel Policy/Gate, and PostgreSQL RLS row scope all permit. DENY by default; API bearer scopes can narrow but cannot elevate rights. Public redirect follows separate explicit published-only access.

ABAC policy version lifecycle: draft -> simulate -> submit -> independently review -> approved -> active -> superseded/revoked; optimistic version checks, test vectors, revert to previously approved version and transactional append-only audit. No arbitrarily executable policy scripts. Never permit user editing their own permissions or approving their own high-risk access grant.

## At least five example scenarios
1. Editor in unit A creates a draft only within A; B is denied, including guessed resource IDs.
2. Unit administrator invites a user for their unit but cannot grant org_admin role or policies.publish.
3. Central admin can disable a compromised user and revoke their sessions; change audited with reason and review.
4. Approver may approve a low-risk published target within assigned scope; cannot self-approve a high-risk target authored by them.
5. Analyst can read aggregate click reports for assigned units, not raw audit events or user records.
6. Auditor can inspect approved immutable audit events only; cannot modify a link, role or ABAC version.
7. Time-bound role stops working after validity expiry even if the browser session is still active.
8. Security owner simulates a policy change and obtains independent approval before publication.

## Canonical new tables (PostgreSQL only)
users (existing Laravel auth table adapted), units, user_unit_memberships, roles, permissions, role_permissions, user_role_assignments, abac_policy_definitions, abac_policy_versions (JSONB rules validated by schema), abac_policy_approvals, access_change_requests, access_decision_audit. Restrict FKs and privilege deletion, unique role/permission keys, explicit indexes, assignment validity checks and audit version hashes. Sensitive IAM tables have RLS SELECT/INSERT/UPDATE/DELETE with scoped policies; runtime never BYPASSRLS. Access decisions cannot be based on UI visibility alone.

## Security/integrity guarantees
- Nontechnical roles may assign only grantable permissions within their own delegated ceiling; global privilege changes require protected approval and MFA.
- No privilege escalation, self-approval, excessive delegation, implicit role inheritance or silent permission expansion.
- Apply change+audit in transaction; optimistic version and 409 on stale write; revoke tokens/sessions when access is withdrawn.
- Explain decision without exposing another unit's personal data. All privileged writes audited with actor, target, change, reason, policy version, approver, timestamp; no passwords or secrets logged.
- Tested against PostgreSQL actual RLS context; app users are not PostgreSQL users. Enforce in Filament, HTTP API, exports, jobs, resources and SQL.

## Contract and acceptance
OpenAPI adds role/user/permission/policy/assignment management and policy simulation with x-permission per endpoint, refusal/409 conflict examples. TST-015 user/role assignment and privilege ceilings; TST-016 ABAC version/simulation+approval; TST-017 RLS cross-unit and SQL access; TST-018 pooling context leakage; TST-019 privileged revoke/break-glass audit. Hosting, institutional security owner and product owner must approve role semantics at Gate 9.

## Locked IAM & Session Baseline ([ADR-0007](adr/0007-resolved-design-decisions-des-001-015.md))
- **DES-002 (Unit Hierarchy):** Closure table `shortlink.unit_closure(ancestor_id, descendant_id, depth)` (`TBL-002`, `RLS-002`).
- **DES-004 (Editor Analytics):** Editors hold `analytics.view` (`PERM-017`) restricted to links they authored/own within their active unit scope.
- **DES-006 (MFA Policy):** TOTP (RFC 6238) mandatory for all staff accounts upon invitation acceptance; WebAuthn optional. Step-up MFA check enforced by `POL-PRIV-MFA` for `users.disable`, `user_roles.assign`, `roles.permissions.update`, `policies.publish`, and `links.suspend`.
- **DES-009 (P0 Link Publication Approval):** Role-based `links.approve` (`PERM-006`) combined with mandatory ABAC policy `POL-LINK-SOD` (`actor.id != resource.creator_id` when `resource.risk_class IN ('medium', 'high')`).
  - Amended in software `v1.5.0` (ADR-0010, `DEC-026`): owner accounts and `org_admin` carry the ABAC attribute `actor.sod_exempt = true` and may approve their own medium- or high-risk proposals (enforced in `POL-LINK-SOD`, `LinkLifecycleService::approveAndPublish` and trigger `trg_link_destinations_sod`). `approver` and all other roles remain under SoD.
- **DES-012 (Session Lifetimes):** 30 minutes idle timeout, 8 hours absolute session expiry, cookie scoped to `/buka` (`Secure; HttpOnly; SameSite=Lax`), rotated on login and privilege change.

## IAM unit scope (software `v1.5.5`, `DEC-029`, `TST-IAM-UNIT-001`)
`POL-UNIT-SCOPE` only covers resource `links`, so the IAM screens enforce unit scope in `App\Domain\Identity\IamScope` (the pipeline's `expanded_unit_ids` and `is_global_scope` are its input). Per action: (1) the actor holds every permission the action changes (`users.update`; plus `users.suspend`/`users.disable` for a status change, `user_roles.assign` and `user_roles.revoke` for a role change, `units.memberships.manage` for a unit change, `users.revoke_sessions` for credential, MFA or session changes; `users.invite` and `user_roles.assign` for a new account); (2) a global actor may act on any user (global means a `global` assignment OR an active `org_admin` assignment of any `scope_type`, `IamScope::GLOBAL_MANDATE_ROLES`, matrix AD = G, ADR-0010 precedent; such an actor reads and writes in a global RLS context because the policies only see the units of the assignment), any other actor only on a user whose active membership or assignment lies inside the actor's expanded unit scope, never on a protected owner or an account holding a global assignment, and a new user or a unit change must target a unit inside that scope; (3) the write runs in the pipeline's real `rls_context`, never `systemGlobal()`; (4) a non-global actor grants only roles whose permissions are all in its `grantable` list, `platform_owner` only by a `platform_owner`; (5) the audit event carries the target's own unit. `RlsContext::ROOT_UNIT_ID` remains only where the root unit is the right answer: a global actor creating a user without choosing a unit, the default parent of a new unit (`units.create` is a global action), the platform-level API key in Pengaturan (`api_keys.manage_scoped`), and the link-creation unit of global-scope accounts (`LinkCreationUnit`).

## Sensitive role grants through the Pengguna screen (issue #96, ADR-0006, `TST-IAM-DUAL-001`)
Role grants from `users/edit` and `users/create` use one decision rule with the service path: `RbacAbacService::requiresDualControl()` (role `sensitivity` of `sensitive` or `protected`, or global scope) selects a pending `access_change_request` (`grantRoleOrRequestInTransaction`, audit `user_roles.request_created`) instead of an assignment, for every actor, global accounts included. The `IamScope` checks (permissions, target unit scope, `grantable` ceiling) run first and are unchanged; the service ceiling is not applied a second time. Approval stays `decideAccessChangeRequest` (`user_roles.approve_request`, `decided_by <> requested_by`, independent party). Existing role changes of a normal role keep their replace semantics (the previous assignments are revoked and the new one inserted); a pending sensitive request revokes nothing and adds the role next to the current ones once approved. The approval queue on the Peran screen calls `decideAccessChangeRequest` (now evaluated through `IamScope` and refusing a decision the actor's RLS context cannot update): permission `user_roles.approve_request`, requester and target cannot decide, reason required to deny, double decisions refused.

## Creator-ownership scope (ACL-OWN-001..006)
Software `v1.3.0` ([ADR-0009](adr/0009-link-creator-ownership-scope.md), `DEC-023`; owner-approved 2026-11-06). The ABAC resource attribute `resource.creator_id` is now also enforced as a fixed, non-configurable application rule (not an editable ABAC policy): for existing links, only the creator or an **owner account** may list, open, edit, archive/restore, toggle visibility, propose/roll back destinations, submit, render QR, or read per-link analytics; aggregate analytics and CSV export cover only the actor's own links unless owner. It narrows RBAC/ABAC results and never grants a permission the role lacks.

- **Owner account:** `users.is_protected_owner = true`, or an active, unrevoked, in-validity-window assignment of role `platform_owner` ("Pemilik Platform") on a user with status `active`. Time-bound assignments therefore stop conferring owner visibility on expiry, revocation or user suspension.
- **Approval-queue exception (ACL-OWN-006):** holders of `links.approve` (roles `approver`, `org_admin`) and owners see the full review queue and keep `approve`/`reject`/`suspend`/`reinstate` on others' links (still subject to RBAC, ABAC and `POL-LINK-SOD`), but do not gain list/edit/QR/analytics access to them. Users without `links.approve` see only their own queue items. Reason: SoD forbids self-approval, so own-links-only for approvers would block publication.
- Out-of-scope links are reported as "not found" (API: `404 LINK_NOT_FOUND`; admin mutations: banner "Tautan tidak ditemukan atau bukan milik akun Anda"), without existence disclosure.
- Enforcement points: `app/Domain/Links/LinkOwnership.php` used by `app/Http/Kernel.php` (list, edit, delete, restore, toggle-visibility, QR, analytics, dashboard), `LinkLifecycleService`, `RenderQr`, `AnalyticsService` and `BulkCsvProcessor`. No schema change; `links.creator_id` is set on creation.
- **Amended in software `v1.5.0` (ADR-0010, `DEC-025`):** full link scope (list, edit, visibility, QR, analytics and export for every link, still subject to RBAC per action) applies to owner accounts, `org_admin` and `approver`. `approver` also gains `links.update_draft` and `destinations.propose`, but not `links.archive` or `links.create_draft`. The approval-queue exception above is therefore superseded for these two roles; it still applies to nobody else.
- Database layer: since software `v1.4.0` the rule is also enforced by PostgreSQL (`RLS-030`, restrictive creator-scope policies keyed on `app.link_scope`; owner accounts via `shortlink.ctx_actor_is_owner_account()`; reviewer/triage exception via the explicit `RlsContext::withAllLinks()`). See [postgresql-rls-design.md](postgresql-rls-design.md). Test: `TST-RLS-OWN-001`. Before `v1.4.0` (that is, in `v1.3.x`) the rule was application-layer plus SQL predicates only.
- This amends example scenario 1 and `DES-004`: an editor now sees only links they created (within unit scope), which is stricter than "within assigned unit". Test: `TST-OWN-001`.

References:
- https://laravel.com/docs/13.x/authorization
- https://csrc.nist.gov/pubs/sp/800/162/upd2/final
- https://www.postgresql.org/docs/current/ddl-rowsecurity.html
