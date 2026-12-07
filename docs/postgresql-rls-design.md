# PostgreSQL-Only Database Architecture and Mandatory RLS
Version: v1.1.0-draft | Date: 2026-10-31 | Status: proposed implementation, product direction confirmed; Gate 9 approval and hosting validation pending.

## Binding decision
**PostgreSQL is the sole supported database in local development, automated tests, staging and production.** MySQL, MariaDB, SQLite and mixed-driver fallback are explicitly out of scope. All database migrations, fixtures, CI integration, backup scripts and production deployments must target PostgreSQL. Laravel 13 uses the pgsql driver with PHP pdo_pgsql/pgsql. Prefer maintained, security-patched PostgreSQL 18 or 17 depending on approved provider; actual version must be pinned and recorded after hosting audit. Never assume production PostgreSQL is available just because a hosting panel exists.

### Mandatory host gate
- PostgreSQL service version, DB ownership, supported extensions, pdo_pgsql/pgsql, database reachability, TLS certificate verification for remote connections, privileges for migration policy DDL, runtime connection limit, backup/restore, and operator intervention without developer SSH.
- If PostgreSQL cannot be provisioned, **NO-GO** until an authorized PostgreSQL/hosting change; do not silently downgrade.
- Separate database credentials: schema owner/migration role (operator-only, not used for requests), runtime role (LOGIN, no superuser, no BYPASSRLS, no table ownership or schema DDL), optional separate read-only public resolver role and backup role. Do not use Laravel's DB superuser credentials to serve requests.
- Use a direct DB connection for migration, backup and DDL, even if runtime has a transaction pooler. Laravel 13 supports pooled and direct PostgreSQL connections; validate deployment's exact compatibility.

## Data controls
Private unit-scoped tables: links, destinations, units and memberships, campaigns, approvals, QR metadata, analytics, audit, user role assignments, role/permission management tables, ABAC policies, policy approvals and user identity fields must have explicit table-level RLS or stronger equivalent isolations proven in the review matrix.
- ENABLE ROW LEVEL SECURITY; FORCE ROW LEVEL SECURITY where applicable so owner-level accidental access is also constrained. Runtime is never table owner or BYPASSRLS.
- Define SELECT/INSERT/UPDATE/DELETE policies separately and implement USING for existing rows, WITH CHECK for inserted/new row values; keep default-deny behavior when no actor context is present. GRANT SQL permissions separately; an RLS policy never confers SQL privileges by itself.
- Roles in PostgreSQL are **not** app-level RBAC roles. App global admin is a validated permission/scope, never a database superuser or BYPASSRLS shortcut. Guard wide-scope access via signed-off policy design.
- Public resolver cannot impersonate an admin. Provide narrowly scoped read-only PostgreSQL access to sanitized current approved public redirect data through a least-privilege role / invoker view and policy. Do not allow a public database identity access to private audit, user, draft and unapproved destination records.
- App authorization remains mandatory through Laravel Auth, Policies/Gates, RBAC + ABAC; RLS is a second independent DB-level boundary.

## Transaction-local request context
An authenticated request resolves actor identity and unit membership **server-side**, then begins a database transaction, establishes a validated transaction-local context, performs all protected queries inside that transaction, commits/rolls back and closes context. Public resolution uses a separate narrow public policy. Never use a persistent session SET across pooled/reused connections. Example only (not a complete migration):
~~~sql
BEGIN;
SELECT set_config('app.actor_id', :trusted_actor_id, true);
SELECT set_config('app.unit_id', :verified_unit_id, true);
SELECT id, slug_normalized FROM links WHERE unit_id = :verified_unit_id;
COMMIT;
~~~
Read policy context with current_setting('app.unit_id', true); missing or invalid context MUST DENY, not fall back to all units. Parameterize SQL and cast carefully. Test PgBouncer transaction pooling and context reset on failure. A compromised SQL execution context can still forge claims; prevent injection, require least privilege and never pretend RLS alone solves arbitrary SQL execution.

### Illustrative RLS policy (locked ID types & helper functions per ADR-0007)
Primary keys use `uuid` (UUIDv7) for domain/IAM tables and `bigint` for audit tables (`DES-001`); organizational hierarchy uses `shortlink.unit_closure` (`DES-002`), expanded once per transaction into `app.unit_ids`:
~~~sql
ALTER TABLE shortlink.links ENABLE ROW LEVEL SECURITY;
ALTER TABLE shortlink.links FORCE ROW LEVEL SECURITY;

CREATE POLICY rls_014_links_select ON shortlink.links FOR SELECT TO awshortlink_app
  USING (unit_id = ANY (shortlink.ctx_unit_ids()) OR shortlink.ctx_is_global());

CREATE POLICY rls_014_links_insert ON shortlink.links FOR INSERT TO awshortlink_app
  WITH CHECK ((unit_id = ANY (shortlink.ctx_unit_ids()) OR shortlink.ctx_is_global())
              AND creator_id = shortlink.ctx_actor());

CREATE POLICY rls_014_links_update ON shortlink.links FOR UPDATE TO awshortlink_app
  USING (unit_id = ANY (shortlink.ctx_unit_ids()) OR shortlink.ctx_is_global())
  WITH CHECK (unit_id = ANY (shortlink.ctx_unit_ids()) OR shortlink.ctx_is_global());

CREATE POLICY rls_014_links_resolver ON shortlink.links FOR SELECT TO awshortlink_resolver
  USING (published_at IS NOT NULL);
~~~
Superadmin (`platform_owner` / `org_admin`) is **never** a database superuser or `BYPASSRLS` role; `shortlink.ctx_is_global()` evaluates `current_setting('app.scope', true) = 'global' AND NULLIF(current_setting('app.actor_id', true), '') IS NOT NULL`, which the application sets transaction-locally only after verifying an active global RBAC+ABAC grant. Avoid recursive policy queries or `SECURITY DEFINER` helpers with unsafe `search_path`. The only `SECURITY DEFINER` function is `shortlink.record_click(uuid, smallint)` (`SET search_path = shortlink, pg_temp`, owned by `awshortlink_owner`) to allow `awshortlink_resolver` to increment `link_daily_stats` without direct table write privileges (`DES-011`).

## Canonical RLS Policy Catalog (`RLS-001..022`, `RLS-030`)
| Policy ID | Target Table (`TBL-*`) | `awshortlink_app` SELECT (`USING`) | `awshortlink_app` INSERT (`WITH CHECK`) | `awshortlink_app` UPDATE (`USING` / `WITH CHECK`) | `awshortlink_app` DELETE | `awshortlink_resolver` |
| --- | --- | --- | --- | --- | --- | --- |
| **RLS-001** | `TBL-001 units` | `id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `ctx_is_global()` | `ctx_is_global()` | Denied | Denied |
| **RLS-002** | `TBL-002 unit_closure` | `ancestor_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `ctx_is_global()` | Denied | `ctx_is_global()` (move unit) | Denied |
| **RLS-003** | `TBL-003 users` | `id = ctx_actor() OR ctx_is_global() OR EXISTS (membership in ctx_unit_ids())` | `ctx_is_global() OR ctx_unit_ids() <> '{}'` | `id = ctx_actor() OR ctx_is_global() OR unit_admin scope` | Denied | Denied |
| **RLS-004** | `TBL-004 sessions` | `user_id = ctx_actor() OR ctx_is_global()` | `user_id = ctx_actor()` | `user_id = ctx_actor()` | `user_id = ctx_actor() OR ctx_is_global()` | Denied |
| **RLS-005** | `TBL-005 user_unit_memberships` | `user_id = ctx_actor() OR unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()) AND created_by = ctx_actor() AND user_id <> ctx_actor()` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | Denied | Denied |
| **RLS-006** | `TBL-006 roles` | `ctx_actor() IS NOT NULL` | `ctx_is_global()` | `ctx_is_global() AND NOT is_protected` | Denied | Denied |
| **RLS-007** | `TBL-007 permissions` | `ctx_actor() IS NOT NULL` | Migrator only | Migrator only | Denied | Denied |
| **RLS-008** | `TBL-008 role_permissions` | `ctx_actor() IS NOT NULL` | `ctx_is_global() AND granted_by = ctx_actor()` | Denied | `ctx_is_global()` | Denied |
| **RLS-009** | `TBL-009 user_role_assignments` | `user_id = ctx_actor() OR unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()) AND granted_by = ctx_actor() AND user_id <> ctx_actor()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global())` (revocation cols) | Denied | Denied |
| **RLS-010** | `TBL-010 abac_policy_definitions` | `ctx_actor() IS NOT NULL` | `ctx_is_global()` | `ctx_is_global()` | Denied | Denied |
| **RLS-011** | `TBL-011 abac_policy_versions` | `ctx_actor() IS NOT NULL` | `ctx_is_global() AND authored_by = ctx_actor()` | `ctx_is_global()` (status transitions only) | Denied | Denied |
| **RLS-012** | `TBL-012 abac_policy_approvals` | `ctx_is_global()` | `ctx_is_global() AND actor_id = ctx_actor()` (append-only) | Denied | Denied | Denied |
| **RLS-013** | `TBL-013 access_change_requests` | `requested_by = ctx_actor() OR target_user_id = ctx_actor() OR unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()) AND requested_by = ctx_actor()` | `ctx_is_global()` (approval decision cols) | Denied | Denied |
| **RLS-014** | `TBL-014 links` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()) AND creator_id = ctx_actor()` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | Denied | `SELECT WHERE published_at IS NOT NULL` |
| **RLS-015** | `TBL-015 link_destinations` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()) AND proposed_by = ctx_actor()` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | Denied | Via `public_resolvable_links` view (`status = 'current'`) |
| **RLS-016** | `TBL-016 reserved_slugs` | `ctx_actor() IS NOT NULL` | `ctx_actor() IS NOT NULL` | Denied | `reason = 'draft'` only | Denied |
| **RLS-017** | `TBL-017 destination_domain_rules` | `ctx_actor() IS NOT NULL` | `ctx_is_global()` | `ctx_is_global()` | Denied | Denied |
| **RLS-018** | `TBL-018 link_approvals` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `(unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()) AND actor_id = ctx_actor()` | Denied | Denied | Denied |
| **RLS-019** | `TBL-019 link_audit_events` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | `ctx_actor() IS NOT NULL` (append-only) | Denied | Denied | Denied |
| **RLS-020** | `TBL-020 access_decision_audit` | `ctx_is_global()` | `ctx_actor() IS NOT NULL` (append-only) | Denied | Denied | Denied |
| **RLS-021** | `TBL-021 link_daily_stats` | `unit_id = ANY(ctx_unit_ids()) OR ctx_is_global()` | Via `shortlink.record_click()` only | Via `shortlink.record_click()` only | Denied | `EXECUTE ON FUNCTION shortlink.record_click` |
| **RLS-022** | `TBL-022 link_qr_assets`, `campaigns`, `api_credentials`, `app_settings`, `ops_heartbeats`, `abuse_reports` | Scoped by `unit_id = ANY(ctx_unit_ids())` (`qr`, `campaigns`), `owner_id = ctx_actor()` (`api_credentials`), or `ctx_is_global()` (`app_settings`, `ops_heartbeats`, `abuse_reports`) | Matching scope | Matching scope (`qr` immutable) | `api_credentials` revoke only (`revoked_at`); the rate-limit counter columns `rate_window_start` and `rate_window_hits` (`v1.5.7`, #109) sit under the same `rls_022_apikeys_*` policies and table grants, no new table, policy or SECURITY DEFINER function; the UI list and revoke run in the actor's context, only the Bearer-token authentication lookup runs in the system context | `abuse_reports` INSERT via rate-limited public form role |
| **RLS-030** | `TBL-014 links`, `TBL-015 link_destinations`, `TBL-018 link_approvals`, `TBL-021 link_daily_stats`, `TBL-022 link_qr_assets` and `abuse_reports` | `RESTRICTIVE FOR ALL`, AND-ed with the policy above; see the RLS-030 section below | Same (`WITH CHECK` = `USING`) | Same | Same (no DELETE grant on `links`) | Not applicable (resolver is not subject to it) |

## RLS-030: creator-ownership scope (v1.4.0, [ADR-0009](adr/0009-link-creator-ownership-scope.md))
Resolves the v1.3.0 limitation "creator-ownership scope is not enforced by RLS". The rule of `ACL-OWN-001..006` (a non-owner sees and changes only links they created; owner accounts see all; see [access-control.md](access-control.md)) is now **also** enforced by PostgreSQL, as a second independent boundary under the application checks and SQL predicates. It can only narrow what `RLS-014..022` and RBAC/ABAC allow, never widen it.

### Design
- **Restrictive, not permissive.** Six `AS RESTRICTIVE ... FOR ALL TO awshortlink_app` policies are AND-ed with every existing permissive policy, so unit scope (`RLS-014`) still applies on top and no existing policy had to change. `USING` and `WITH CHECK` are identical, so a non-owner can neither read nor change a foreign row, and cannot insert a row for another creator or for a foreign link.
- **Switch: transaction-local GUC `app.link_scope`**, written by `RlsContext::applyLocalSettings` with `set_config(..., true)` next to `app.actor_id`, `app.scope` and `app.unit_ids`, so it cannot leak across pooled connections. Read by `shortlink.ctx_link_scope_is_own()` (`LANGUAGE sql STABLE`, `SET search_path = pg_catalog`).
- **Owner accounts** pass through `shortlink.ctx_actor_is_owner_account()`: `SECURITY DEFINER`, fixed `search_path = pg_catalog`, `REVOKE ALL FROM PUBLIC`, `EXECUTE` granted to the runtime role only (the resolver role cannot call it). Same semantics as `App\Domain\Links\LinkOwnership::isOwnerAccount()`: the context actor is an `active` user that is `is_protected_owner`, or holds an active, unrevoked, in-validity-window assignment of the active role `platform_owner`. SECURITY DEFINER keeps the answer independent of what the caller may read in `users`, `user_role_assignments` and `roles`. Expired, revoked and suspended owners are therefore ordinary creators in the database as well.
- **Fail-closed default.** `RlsContext` resolves `own` for every real user; only the system actor defaults to `all`. Contexts that never set the GUC are unrestricted by this policy (see GUC semantics below).

### Policy table
| Policy | Table | Predicate (`USING` = `WITH CHECK`) when `app.link_scope = 'own'` |
| --- | --- | --- |
| `rls_030_links_creator_scope` | `links` (`TBL-014`) | `creator_id = ctx_actor() OR ctx_actor_is_owner_account()` |
| `rls_030_link_destinations_creator_scope` | `link_destinations` (`TBL-015`) | owner account, or `EXISTS (SELECT 1 FROM links l WHERE l.id = link_destinations.link_id)` |
| `rls_030_link_approvals_creator_scope` | `link_approvals` (`TBL-018`) | same `EXISTS` form on `link_id` |
| `rls_030_link_daily_stats_creator_scope` | `link_daily_stats` (`TBL-021`) | same `EXISTS` form on `link_id` |
| `rls_030_link_qr_assets_creator_scope` | `link_qr_assets` (`TBL-022`) | same `EXISTS` form on `link_id` |
| `rls_030_abuse_reports_creator_scope` | `abuse_reports` (`TBL-022`) | same `EXISTS` form on `link_id` |

Every predicate starts with `NOT ctx_link_scope_is_own() OR ...`, so the whole policy is a no-op unless the scope is `own`. In the child policies the `EXISTS` subquery on `links` is itself filtered by the `links` policies (own creator-scope plus unit scope), so a child row is visible exactly when its parent link is. Function calls are wrapped as `(SELECT ...)` so the planner evaluates them once per statement.

Deliberately **not** covered: `link_audit_events` (auditors and `audit.view` holders must read the chain; its rows are already unit-scoped by `RLS-019` and append-only) and `link_access_logs` (its `SELECT` already cascades through `links`, so it inherits the creator scope). `awshortlink_resolver`, `awshortlink_owner` and `awshortlink_backup` are never subject to these policies (they target `awshortlink_app`; owner and backup bypass RLS by design, see Mandatory host gate).

`abuse_reports.link_id` is nullable. `EXISTS` over a `NULL` `link_id` is false, so a report without a resolvable link is visible only to owner accounts and to `all` contexts (reviewers/triagers), never to a creator (matches `THR-022a`).

### GUC semantics (`app.link_scope`)
| Value | Who sets it | Effect |
| --- | --- | --- |
| `own` | `RlsContext` default for every real-user actor (anything except the system actor `00000000-0000-7000-8000-000000000001`), including `systemGlobal($realActor)` and `forActor(...)` | Restrictive policies bite: creator or owner account only. |
| `all` | `RlsContext::withAllLinks()`; default for the system actor; `AuthorizationPipeline` for `LINK_REVIEW_PERMISSIONS` | Policies are a no-op. Unit scope (`RLS-014`) still applies. |
| unset, empty or any other value | Public resolver, migrator, scheduler/CLI and any connection that never opens an `RlsContext` | Not restricted by `RLS-030`. These callers are already default-deny under the permissive policies when no actor is set, or run as roles that bypass RLS. |

Anything other than the exact string `own` is treated as unrestricted, so the restriction must always be set explicitly; the application never sends a value other than `own` or `all` (`RlsContext` throws `RLS_CONTEXT_INVALID_LINK_SCOPE` for anything else). The GUC is set only by server-side code, the same trust boundary as `app.actor_id` and `app.scope`; a SQL injection that can run `set_config` could also forge the actor, which RLS alone never defends against (see Transaction-local request context).

A nested `RlsContext::run()` (a service that already holds a transaction and calls `AuthorizationPipeline::evaluate`) restores the outer `app.link_scope` in a `finally` block, so an inner `own` cannot narrow an outer reviewer (`all`) context and an inner `all` cannot widen an outer `own` one.

### Opt-out rule (`withAllLinks()`)
`RlsContext::withAllLinks()` returns an immutable copy with `app.link_scope = 'all'`. It is the only sanctioned opt-out and is greppable on purpose:
- Every call site MUST carry a `// RLS link scope: all because <reason>` comment (ADR-0009 `ACL-OWN-006` exception).
- Allowed reasons: the review/approval queue and `approveAndPublish` (the approver is by definition not the creator, `POL-LINK-SOD`), suspend/reinstate reads for review, abuse-report triage and counts for owners and `abuse_reports.triage` holders, and audit permissions. `AuthorizationPipeline::LINK_REVIEW_PERMISSIONS` (`links.approve`, `links.reject`, `links.suspend`, `links.reinstate`, `abuse_reports.triage`, `audit.view`, `audit.verify_chain`, `audit.export`) returns an `all` context on a permit; every other permit returns an `own` context.
- Never use it to serve a plain "my links" screen, list, export, QR or analytics. Owner accounts never need it (the SQL owner predicate already lets them through).
- Review: `grep -rn "withAllLinks" app/` must show each use with its justification comment. Opting out only removes `RLS-030`; RBAC, ABAC, SoD and the application ownership predicates still apply.

### Topologies
- **Dedicated roles (target):** policies are `TO awshortlink_app`; the helper functions are owned by `awshortlink_owner` so the SECURITY DEFINER function runs with owner privileges; the resolver, owner and backup roles are unaffected.
- **Single-user shared hosting:** the patch detects that `awshortlink_app` does not exist and creates the policies `TO PUBLIC`, with objects owned by the running user. The SECURITY DEFINER function then runs as that user and must be able to read `users`, `user_role_assignments` and `roles` under the policies that exist there. If it cannot, owner accounts are treated as ordinary creators at the database layer (**fail closed**, a narrower scope, never a wider one); the application-layer owner check is unchanged. Because the single user also resolves public redirects, the resolver path is not affected: it never sets `app.link_scope`.

### Posture check
`PostgreSql::introspectSecurityPosture()` (`php artisan rls:verify`, authenticated `GET /buka/api/v1/ops/health`, which returns `503` when unhealthy) now also reports:
- `link_scope_policies`: count of `RESTRICTIVE` policies in schema `shortlink` named `rls_030_%_creator_scope` (expected `6`, `PostgreSql::LINK_SCOPE_POLICIES_EXPECTED`);
- `link_scope_enforced`: `true` only when at least six such policies exist **and** both `ctx_link_scope_is_own` and `ctx_actor_is_owner_account` exist.

`healthy` now requires `link_scope_enforced`. Deploying v1.4.0 code on a database without the patch therefore reports unhealthy (`503`, `rls:verify` exits `1`) while redirects and the application-layer ownership rule keep working. Apply the patch first (see [deployment-no-ssh.md](deployment-no-ssh.md)).

### Install, upgrade and rollback
- **Fresh install:** the helper functions are in `database/sql/rls/0010_schema_and_tables.sql`, the six policies and the `GRANT EXECUTE` in `database/sql/rls/0020_enable_rls_and_policies.sql`.
- **Existing database (v1.3.x to v1.4.0):** `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql`, idempotent (`CREATE OR REPLACE`, `DROP POLICY IF EXISTS` then `CREATE POLICY`), run as the table owner/migrator **before** deploying the v1.4.0 code.
- **Rollback:** `DROP POLICY rls_030_links_creator_scope ON shortlink.links;` and the same for `rls_030_link_destinations_creator_scope`, `rls_030_link_approvals_creator_scope`, `rls_030_link_daily_stats_creator_scope`, `rls_030_link_qr_assets_creator_scope`, `rls_030_abuse_reports_creator_scope` on their tables. The helper functions may stay. The v1.4.0 code keeps enforcing ADR-0009 at the application and query boundaries, but the posture check reports `link_scope_enforced = false` (unhealthy) until the policies are restored, so record the exception in the incident log. No data is changed in either direction.
- **Tests:** `TST-RLS-OWN-001` (`tests/15_rls_link_creator_scope_smoke.php`, see [testing-quality.md](testing-quality.md)) exercises the policies with raw SQL as `awshortlink_app`.

## RLS-030 amendment (software v1.5.0, [ADR-0010](adr/0010-admin-full-link-scope-and-sod-exemption.md))
- **Predicate.** The six `rls_030_*_creator_scope` policies now test `shortlink.ctx_actor_has_full_link_scope()` instead of `shortlink.ctx_actor_is_owner_account()`. The new function (`LANGUAGE sql STABLE SECURITY DEFINER`, fixed `search_path = pg_catalog`, `EXECUTE` for the runtime role only) is true for an `active` protected owner, or for an active, unrevoked, in-window assignment of `platform_owner`, `org_admin` or `approver`. The old function is kept and no policy references it. Same semantics as `LinkOwnership::hasFullLinkScope()`.
- **Policies are unchanged otherwise.** Restrictive, `FOR ALL`, `USING` = `WITH CHECK`, no-op unless `app.link_scope = 'own'`, and the child-table `EXISTS` form on `links` are all as described above.
- **SoD trigger replaces the CHECK.** On `link_destinations` the `CHECK (approved_by IS NULL OR risk_class = 'low' OR approved_by <> proposed_by)` is dropped and replaced by the `BEFORE INSERT OR UPDATE` trigger `trg_link_destinations_sod` (function `shortlink.enforce_destination_sod()`, helper `shortlink.user_is_sod_exempt(uuid)`). The rule is the same, except that an approver who is SoD-exempt (owner account or `org_admin`, the same test as the ABAC attribute `actor.sod_exempt`) may approve their own proposal. The trigger re-checks only when the approver, the proposer or the risk class changes.
- **Posture.** `PostgreSql::introspectSecurityPosture()` adds `sod_trigger_present` (true when `trg_link_destinations_sod` exists). `healthy` requires `link_scope_enforced` and `sod_trigger_present`. `link_scope_policies` counts the policies that use the new predicate (expected `6`).
- **Upgrade.** `database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql`, run as the owner/migrator over a direct connection, in one transaction, **before** the v1.5.0 code is deployed. It needs two distinct active admins (`author_id`, `approver_id`) who write and approve the new `POL-LINK-SOD` version, and it grants `approver` `links.update_draft` and `destinations.propose`. It is re-runnable and changes no link data. Procedure: [deployment-no-ssh.md](deployment-no-ssh.md), section "Upgrade v1.4.x to v1.5.0".
- **Rollback** (DB layer): re-create the six policies on `ctx_actor_is_owner_account()`, drop the trigger, re-add the `CHECK`, re-activate the previous `POL-LINK-SOD` version and remove the two `approver` `role_permissions` rows.
- **Tests:** `TST-ACL-ADM-001` (`tests/19_admin_full_scope_sod_smoke.php`).

## IAM unit scope amendment (software v1.5.5, `DEC-029`)
- **`rls_003_users_select/update`** now also accept a user that holds an active role assignment whose `unit_id` is in `app.unit_ids` (before: membership only), so an assignment-only user is visible to that unit's admin.
- **`shortlink.revoke_user_sessions(uuid)`** (`SECURITY DEFINER`, `search_path = shortlink, pg_catalog`, `EXECUTE` for `awshortlink_app` only) revokes the sessions of one user when the caller is that user, is global, or the target has an active membership or assignment in the caller's units; it never returns session ids. Reason: `sessions.id` is the bearer token, so `rls_004` keeps SELECT to the session owner and global actors, and an `UPDATE ... WHERE user_id` also needs SELECT visibility, which made "cabut sesi" a silent no-op for an Admin Unit.
- Runtime roles stay non-owner without BYPASSRLS. **Upgrade:** `database/sql/patches/20261206_iam_unit_scope.sql` (no variables, one transaction, re-runnable), **before** the v1.5.5 code; procedure in [deployment-no-ssh.md](deployment-no-ssh.md), "Upgrade v1.5.x to v1.5.5". **Tests:** `TST-IAM-UNIT-001` (`tests/24_iam_unit_scope_smoke.php`).

## Single-user hosting and the maintenance condition (software v1.5.6, `DEC-030`, [ADR-0011](adr/0011-single-user-rls-maintenance-condition.md), issue #99)
- **Topology.** Shared hosting without `CREATE ROLE` (installed by `scripts/deploy-ssh.sh`) has no `awshortlink_*` roles. The import rewrites every `TO awshortlink_<role>` policy to `TO PUBLIC`; the one connection user owns the tables, and `FORCE ROW LEVEL SECURITY` applies to it. This is the production topology.
- **Owner stand-in policies.** The 29 `rls_owner_migrator_<table>` policies (role-separated: `TO awshortlink_owner USING (true) WITH CHECK (true)`, NOLOGIN owner only) become `TO PUBLIC USING ((SELECT shortlink.ctx_maintenance())) WITH CHECK ((SELECT shortlink.ctx_maintenance()))`. `shortlink.ctx_maintenance()` is true only when the setting `app.rls_maintenance` is `on`. Before v1.5.6 they were permissive `TO PUBLIC USING (true)`, which disabled row filtering for the runtime role (permissive policies are ORed).
- **Who turns it on.** (a) The 7 `SECURITY DEFINER` functions, only while they run: each is a wrapper that saves the previous value, sets `on` with `set_config(..., true)`, calls `<name>_impl()` (SECURITY INVOKER, the former body), restores the value and returns. (A `SET` clause on the function definition is rejected by PostgreSQL for non-superusers.) (b) Operator sessions running patches or maintenance scripts (`PGOPTIONS='-c app.rls_maintenance=on'`, `SET app.rls_maintenance = 'on'`; `Migrator::seedCatalog`, `seed-example-units.php` and `delete-test-links.php` set it inside their transaction). Never the web application.
- **Rule for every SECURITY DEFINER function:** wrapper pattern, logic in `<name>_impl()`; checked by `tests/01` and `tests/27` against `pg_proc.prosecdef`.
- **Posture.** `healthy` and `postureChecks` also require: no permissive policy with predicate `true` applies to `PUBLIC` or a role of the connection (except the append-only INSERT policies on `link_access_logs`), and `app.rls_maintenance` is not `on` in the runtime session. Both show in Pengaturan > Kesehatan.
- **Threat model.** In this topology the runtime user owns the tables (it could `ALTER TABLE ... NO FORCE ROW LEVEL SECURITY`) and the RLS context is set by the application through GUCs (`app.actor_id`, `app.scope`, `ctx_is_global`). RLS therefore protects against application logic bugs (a query without a filter), not against a connection the attacker already controls; `app.rls_maintenance` is exactly as strong as the context GUCs. `THR-027`.
- **Append-only in this topology.** GRANTs do not bind the owner (the `permission denied` on UPDATE of `link_audit_events` seen in the role-separated tests does not occur). The audit trail stays append-only only because no UPDATE/DELETE policy exists; a maintenance session can change it.
- **Upgrade.** `database/sql/patches/20261206_rls_single_user_maintenance.sql`, after all other patches; runbook in [deployment-no-ssh.md](deployment-no-ssh.md). **Tests:** `TST-RLS-SU-001` (`tests/27_single_user_hosting_rls_smoke.php`).

## PostgreSQL schema expectations
Normalized slug UNIQUE(namespace, slug); permanent reservation of published slug; foreign keys, check constraints and indexes; UUID/JSONB optional where beneficial and reviewed; UTC timestamp storage; soft delete, optimistic version, transactional audit for privilege changes. See data-model.md and identity-rbac-abac.md. Migrator enforces RLS and policy definitions; CI validates pg_policies, relrowsecurity/relforcerowsecurity and pg_roles by introspection. Application connection does not permit DISABLE ROW LEVEL SECURITY.

## RLS/security test matrix (MUST pass)
1. Missing actor context selects zero private rows and rejects writes.
2. Unit A cannot SELECT, INSERT, UPDATE or DELETE Unit B's links, memberships, roles or policy versions; WITH CHECK denies changing unit_id.
3. Admin scope evaluated only by approved Laravel+ABAC and explicit RLS path; runtime DB role has no BYPASSRLS and is not owner.
4. Public resolver sees only published active sanitized target, no draft/private/user/approval or role tables.
5. Connection pooled between User A and User B does not reuse context; exception/rollback removes scope.
6. API, Filament lists/relation managers, background jobs, exports and raw Query Builder all get correct transaction-local scope.
7. Backup user can dump **all** authorized data (RLS must not silently omit rows), restore recovers grants and policies; verify row counts/tombstones/audit and restore tests.
8. Benchmark indexed lookup and RLS predicates under realistic institutional data and shared-host capacity.

## No-SSH PostgreSQL deployment
Prebuild Composer+assets elsewhere. Operator must provide approved PostgreSQL administration (pgAdmin/psql/managed DB console, or controlled PHP CLI migration mechanism) and enforce DDL and GRANT; phpMyAdmin is for MySQL, not PostgreSQL. Never expose artisan/migrate route on the public web. For backups use approved pg_dump/pg_restore or PostgreSQL provider backups with a separate management identity; restore rehearsal is mandatory. Check DB SSL and firewall between PHP hosting and DB. Hosting without PostgreSQL or RLS provisioning capability means deployment cannot proceed.

References:
- https://www.postgresql.org/docs/current/ddl-rowsecurity.html
- https://www.postgresql.org/docs/current/sql-createpolicy.html
- https://laravel.com/docs/13.x/database
