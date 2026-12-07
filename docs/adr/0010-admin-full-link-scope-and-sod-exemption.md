# ADR-0010: Admin Full Link Scope and Separation-of-Duties Exemption for Admins

- **Status:** Accepted (owner-approved by the product owner on 2026-12-05)
- **Date:** 2026-12-05
- **Deciders:** Product owner (owner decisions 2026-12-05), Engineering
- **Release:** software `v1.5.0` (minor, behaviour change, requires the database patch `database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql` applied **before** the code is deployed)
- **Amends:** [ADR-0009](0009-link-creator-ownership-scope.md) (`ACL-OWN-001..006`, `RLS-030` visibility for admin roles) and the separation-of-duties (SoD) part of `POL-LINK-SOD` ([ADR-0007](0007-resolved-design-decisions-des-001-015.md), `DES-009`)
- **Records:** `DEC-025` (full link scope for admin roles), `DEC-026` (SoD exemption for admin roles), both in [decision-log.md](../decision-log.md)

## Context
ADR-0009 limited every non-owner staff account to the links it created, and kept approvers on the review queue only. In operation the organisation administrators (`org_admin`, "Admin Utama") and the link approvers (`approver`, "Penyetuju Tautan") need to see and correct every link in their scope, not only the links they created. Under ADR-0009 an approver could approve a link from the queue but could not open it in the link list, edit it, render its QR code or read its analytics.

The owner also decided that administrators may approve a medium- or high-risk destination that they proposed themselves. Under `POL-LINK-SOD` and the database `CHECK (approved_by IS NULL OR risk_class = 'low' OR approved_by <> proposed_by)` this was impossible for every role, including owners.

Owner decisions (2026-12-05, through the standard choice dialog):

1. **DEC-025, full link scope.** Owner accounts, `org_admin` and `approver` see and edit every link. `unit_admin` and below keep the ADR-0009 creator-only scope.
2. **DEC-026, SoD exemption for admins.** Owner accounts and `org_admin` may approve a medium- or high-risk destination they proposed themselves. `approver` and all other roles remain under SoD. The owner was told that this removes the second-person check against phishing or wrong destinations and chose to accept that risk (see Consequences).

## Decision

### DEC-025: full link scope
- **Full-scope actors:** owner accounts (`users.is_protected_owner = true`, or an active, unrevoked, in-window `platform_owner` assignment on an `active` user), `org_admin` and `approver`. Full scope is an active, unrevoked, in-window role assignment of `org_admin` or `approver` on an `active` user.
- **Visibility and editing:** full-scope actors see and edit every link (list, edit, visibility, QR, per-link analytics and export). RBAC, ABAC and the unit scope still apply to each action.
- **Creator-only actors:** `unit_admin`, `editor`, `analyst`, `auditor` and `authenticated_user` keep the ADR-0009 rule unchanged.
- **Approver permissions:** the `approver` role gains `links.update_draft` and `destinations.propose`. It does **not** gain `links.archive` or `links.create_draft`.
- **Application layer:** `App\Domain\Links\LinkOwnership::hasFullLinkScope()` (and `resolveFullLinkScope()`) replaces the owner-only check at every visibility point. `isOwnerAccount()` remains for owner-only decisions.
- **Database layer:** the six `RLS-030` restrictive policies use `shortlink.ctx_actor_has_full_link_scope()` (`SECURITY DEFINER`, fixed `search_path`, runtime role only) instead of `shortlink.ctx_actor_is_owner_account()`. The old function stays in place and is no longer referenced by the policies.

### DEC-026: SoD exemption for admins
Three enforcement layers, all of which must agree:

1. **ABAC.** `POL-LINK-SOD` gets the condition `actor.sod_exempt = false`. `actor.sod_exempt` is a new allowed ABAC attribute, computed by `AuthorizationPipeline` from the active roles and the protected-owner flag (true for owner accounts and `org_admin`).
2. **Application.** `LinkLifecycleService::approveAndPublish` skips its own SoD check for exempt actors. All other checks (RBAC, ABAC, MFA, the high-risk expiry rule) still run.
3. **Database.** The `CHECK` on `link_destinations` is replaced by the trigger `trg_link_destinations_sod` (function `shortlink.enforce_destination_sod()`, helper `shortlink.user_is_sod_exempt(uuid)`). The rule is the same as the old `CHECK` except for exempt approvers. The trigger re-checks only when the approver, the proposer or the risk class changes, so a later lifecycle update of an exempt approver's status is accepted.

Unchanged by this decision:
- The **high-risk expiry rule** (`DEC-024`) applies to everyone.
- **MFA** (`POL-PRIV-MFA`) is still required for approval.
- Medium- and high-risk links still go through the **approval queue**. Nobody publishes a medium- or high-risk destination directly at creation.
- **Access-change (IAM) dual control** is unchanged. Admins still cannot grant their own roles alone.
- The queue shows the approve button to SoD-exempt admins for their own medium- and high-risk items. Other reviewers never see it for their own items.

### Enforcement in the database posture check
`GET /buka/api/v1/ops/health` and `php artisan rls:verify` report:
- `link_scope_policies`: the number of `RLS-030` policies that use the new predicate (expected `6`).
- `sod_trigger_present`: `true` when `trg_link_destinations_sod` exists.

`healthy` requires both. Code deployed without the patch therefore reports `healthy: false`.

## Options considered
| Option | Description | Verdict |
| --- | --- | --- |
| A | Keep ADR-0009 unchanged; admins use a separate reviewer account | Not chosen. Admins would still be unable to correct links they did not create from their own account. |
| B | Full scope for admins in the application only, with no database change | Not chosen. Leaves `RLS-030` contradicting the application, so the database would not enforce the visibility rule the application applies. |
| C | Full scope for admins plus SoD exemption for owner accounts and `org_admin` only, at all three layers (chosen) | **Chosen** by the owner (DEC-025 and DEC-026). The exemption is narrow (admin roles only, not `approver`), applied at every layer that enforces SoD, and bounded by MFA, expiry and the audit chain. |
| D | Full SoD removal for every role with approval rights | Not chosen. `approver` and all other roles stay under SoD. |

## Consequences
- **Behaviour change:** `approver`, `org_admin` and owner accounts now see and can edit all links. `approver` can now edit, hide and update drafts, but cannot archive or create. Operators must tell the approvers and admins about the new visibility.
- **Behaviour change:** owner accounts and `org_admin` can approve a medium- or high-risk destination they proposed. `link_approvals` still records the approval with `approved_by = proposed_by`, so the act is visible in the audit record.
- **Accepted risk (owner decision, 2026-12-05):** the second-person check against phishing or wrong destinations is removed for owner accounts and `org_admin`. A single compromised admin account can publish a harmful medium- or high-risk destination on its own. Recorded as `THR-024` in [threat-model-privacy.md](../threat-model-privacy.md).
- **Compensating controls that remain:** MFA required for approval; hash-chained audit events (`links.approved_and_published`); `link_approvals` rows with `approved_by = proposed_by`; mandatory expiry for high-risk links; emergency suspend; `approver` stays under SoD.
- **Upgrade order is mandatory.** Code deployed without the patch keeps redirects working. Admins other than owner accounts still see only their own links at the database layer, and admin self-approval stays refused (fail closed) because the old `CHECK` is still present. The posture check reports `healthy: false` until the patch is applied.

## Enforcement layers (summary)
| Layer | Mechanism | Who is affected |
| --- | --- | --- |
| Application | `LinkOwnership::hasFullLinkScope()`, `AuthorizationPipeline` (`actor.sod_exempt`), `approveAndPublish` SoD skip for exempt actors | Visibility and SoD in handlers and services |
| ABAC | `POL-LINK-SOD` new version with `actor.sod_exempt = false` | Every approval decision |
| Database (RLS) | `rls_030_*_creator_scope` on `shortlink.ctx_actor_has_full_link_scope()` | Row visibility for `own` transactions |
| Database (SoD) | Trigger `trg_link_destinations_sod`, replacing the `CHECK` | Every `link_destinations` approval write |
| Posture | `link_scope_policies`, `sod_trigger_present` in `PostgreSql::introspectSecurityPosture()` | Health and `rls:verify` |

## Upgrade
Full steps in [deployment-no-ssh.md](../deployment-no-ssh.md), section "Upgrade v1.4.x to v1.5.0". In short:
1. Back up the database.
2. Apply `database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql` as the owner/migrator, over a direct connection, in one transaction, **before** deploying the `v1.5.0` code. Two **different** active admins (owner account or `org_admin`) are required: `author_id` writes the new `POL-LINK-SOD` version and `approver_id` approves it (dual control, recorded in `abac_policy_versions` and `abac_policy_approvals`). The patch also grants the two `approver` permissions with `granted_by = approver_id`. Missing, equal or non-admin IDs abort with nothing applied. A re-run changes nothing.
3. Deploy the `v1.5.0` code.
4. Verify the posture check (`link_scope_policies: 6`, `sod_trigger_present: true`, `healthy: true`).

## Rollback
Database layer only, with incident-manager approval recorded as an exception:
1. Re-create the six `RLS-030` policies with `shortlink.ctx_actor_is_owner_account()` (definitions in `database/sql/rls/0020_enable_rls_and_policies.sql` as of `v1.4.1`).
2. `DROP TRIGGER trg_link_destinations_sod ON shortlink.link_destinations;` and re-add the `CHECK (approved_by IS NULL OR risk_class = 'low' OR approved_by <> proposed_by)`. The `CHECK` cannot be re-added while rows approved by an exempt admin exist (`approved_by = proposed_by`); those rows must be resolved by the owner first.
3. Re-activate the previous `POL-LINK-SOD` version and delete the two `approver` `role_permissions` rows added by the patch.

Rolling the code back to `v1.4.1` needs no database change beyond the steps above; the `v1.4.1` code keeps the owner-only visibility rule and never sets the new predicate.

## Tests
- `tests/19_admin_full_scope_sod_smoke.php` = `TST-ACL-ADM-001` (71 assertions): predicates; list, edit and QR visibility per role; raw SQL as the runtime role against the six `RLS-030` policies; a revoked assignment fails closed; the ABAC exemption; the approval queue and approval flow, including the high-risk expiry rule; the `trg_link_destinations_sod` trigger, including the lifecycle update after an exemption is revoked; the posture fields; the audit hash chain.
- Suites 03, 10, 11 and 13 were updated for the new rules (owner self-approval now allowed; `approver` sees and edits all links; `approver` may edit and hide but not archive).
- The patch was tested on a `v1.4.1` database: negative cases roll back, and a re-run is idempotent.

## Relation to earlier decisions
- [ADR-0009](0009-link-creator-ownership-scope.md): `ACL-OWN-001..005` and `RLS-030` now give full scope to `org_admin`, `approver` and owner accounts (this ADR). `ACL-OWN-006` (approval queue) is superseded for these roles, because they now also see the full link scope. Creator-only scope for other staff is unchanged.
- `DES-009` / `POL-LINK-SOD`: SoD still applies to every role except the exempt admins (this ADR).
- `DEC-024`: the high-risk expiry rule is unchanged and applies to everyone.
