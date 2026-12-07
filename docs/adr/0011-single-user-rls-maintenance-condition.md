# ADR-0011: Maintenance Condition for Owner Stand-in Policies on Single-User Hosting

- **Status:** Accepted (owner decision of the product owner on 2026-12-06; this document records it and signs nothing on anyone's behalf)
- **Date:** 2026-12-06
- **Deciders:** Product owner (owner decision 2026-12-06, "syarat mode pemeliharaan"), Engineering
- **Release:** software `v1.5.6` (security fix; requires the database patch `database/sql/patches/20261206_rls_single_user_maintenance.sql` on running single-user installs, **after all other patches**)
- **Records:** `DEC-030` in [decision-log.md](../decision-log.md); threat `THR-027` in [threat-model-privacy.md](../threat-model-privacy.md); issue #99
- **Amends:** [ADR-0005](0005-postgresql-only-and-mandatory-rls.md) topology notes for single-user hosting (the PostgreSQL-only and mandatory-RLS rules are unchanged)

## Context
Single-user shared hosting (`scripts/deploy-ssh.sh`; the production topology) has no `awshortlink_*` roles. The import rewrote every `TO awshortlink_<role>` policy into `TO PUBLIC`. That also hit the 29 policies `rls_owner_migrator_<table>` of `database/sql/rls/0020_enable_rls_and_policies.sql`, which were `FOR ALL ... USING (true) WITH CHECK (true)` and meant for the NOLOGIN owner role only. Permissive policies are ORed, so the result was 29 permissive `TO PUBLIC USING (true)` policies and RLS stopped filtering rows for the runtime role (only the restrictive `rls_030_*` policies still held). The posture check did not notice. Side effect: `link_audit_events` (no UPDATE/DELETE policy) became changeable by any session of that user.

Those stand-in policies were doing real work in single-user mode: the connection user owns the tables and `FORCE ROW LEVEL SECURITY` applies to it, so the `SECURITY DEFINER` functions (owner = runtime user there), operator scripts (`Migrator::seedCatalog`, `seed-example-units.php`, `delete-test-links.php`) and patches only worked through them.

## Decision
1. In single-user mode the owner/migrator stand-in policies stay `TO PUBLIC` but their predicate (`USING` and `WITH CHECK`) becomes `(SELECT shortlink.ctx_maintenance())`, true only when the setting `app.rls_maintenance` is `on`. The prefix `app.` matches the other context GUCs (`app.actor_id`, `app.scope`, ...).
   - New installs: the single-user transform in `scripts/deploy-ssh.sh` rewrites any `CREATE POLICY ... TO awshortlink_(owner|migrator|backup)` carrying `(true)` before the generic `TO PUBLIC` rewrite.
   - Running installs: `20261206_rls_single_user_maintenance.sql` (`ALTER POLICY` on exactly the `rls_owner_migrator_*` policies that are `TO PUBLIC` and `true`; re-runnable; no data change).
   - Role-separated topology (CI, `awshortlink_app`): unchanged, the owner policies stay `TO awshortlink_owner USING (true)`.
2. Who turns the setting on:
   - **SECURITY DEFINER functions**, only while they run: each is a wrapper that saves the previous value, runs `set_config('app.rls_maintenance', 'on', true)`, calls its `<name>_impl()` (SECURITY INVOKER, the former body), restores the previous value and returns (single exit).
   - **Operator sessions** running a patch or maintenance script: `PGOPTIONS='-c app.rls_maintenance=on'` or `SET app.rls_maintenance = 'on'`; the PHP operator scripts set it with `set_config(..., true)` inside their own transaction.
   - The web application never sets it. The posture check fails when it is `on` in a runtime session.
3. Posture: `PostgreSql::introspectSecurityPosture`/`postureChecks` are UNHEALTHY when a permissive policy with predicate `true` applies to `PUBLIC` or a role of the connection, or when `app.rls_maintenance` is `on` in the runtime session. The append-only INSERT policies on `link_access_logs` (`WITH CHECK (true)`, in both topologies) are the only accepted exception. Labels are Indonesian and appear in Pengaturan > Kesehatan (UI-017).

### Why not a `SET app.rls_maintenance = 'on'` clause on the functions
That was the first design (a clause scopes the value to the call without code). PostgreSQL 18 rejects it: `CREATE FUNCTION ... SET app.x = 'on'` (and the same for `ALTER FUNCTION`) fails with `permission denied to set parameter "app.rls_maintenance"` for any role that is not a superuser (or granted `SET ON PARAMETER`), even when the session already created the placeholder. Single-user hosting has no superuser, and the owner/migrator of the role-separated topology is not one either, so the clause cannot be created anywhere that matters. The save-and-restore wrapper keeps the intent (scoped to the call, nothing leaks) and keeps the name `app.*`. `SET application_name` as a carrier was rejected: it has other meanings and can be overwritten by clients or poolers.

### Rule for every SECURITY DEFINER function in schema `shortlink` (present and future)
- It MUST be a wrapper of the form above (`DECLARE v_maint_prev text := coalesce(current_setting('app.rls_maintenance', true), '')`, set `on` with `set_config(..., true)`, call the invoker-rights `<name>_impl()`, restore with `set_config('app.rls_maintenance', v_maint_prev, true)`, one `RETURN`). The logic lives in `<name>_impl()`, `REVOKE ALL ... FROM PUBLIC`.
- Setting it without restoring it leaks the maintenance state into the caller's transaction and is forbidden. An error aborts the statement, so the caller's rollback or savepoint restores the value (tested).
- `tests/01` and `tests/27` fail when a `pg_proc.prosecdef` function of the schema lacks the pattern, and the patch aborts (one transaction, nothing changed) when it finds one.
- Older patches (`20261104`, `20261106`, `20261205`, `20261206_iam_unit_scope`) re-create definer functions without the pattern: **apply the #99 patch after all others**.

## Threat model that applies
On single-user hosting the runtime user owns the tables and could run `ALTER TABLE ... NO FORCE ROW LEVEL SECURITY`; RLS context already comes from GUCs the application sets (`app.scope = 'global'`, `ctx_is_global`). So RLS there protects against application logic bugs (a query without a filter), not against a connection an attacker already controls. `app.rls_maintenance` is exactly as strong as the existing context GUCs. GRANT-based append-only protection does not apply to the owner: only the absence of UPDATE/DELETE policies keeps `link_audit_events` append-only. Full text: [postgresql-rls-design.md](../postgresql-rls-design.md) and `THR-027`.

## Alternatives considered (11 criteria, short)
| Option | Verdict |
|---|---|
| **Maintenance predicate + save/restore wrapper (chosen)** | Security: closes the leak; same strength as existing GUCs. Performance: negligible (initplan per statement). Maintenance: a documented pattern with a guard test. Operations: one idempotent patch. Compatibility: no change in the role-separated topology. Complexity: 7 wrappers. Accessibility, SEO, UI/UX: not relevant. |
| Drop the stand-in policies in single-user mode | Breaks definer functions, seeding and patches (FORCE RLS applies to the owner). Rejected. |
| `NO FORCE ROW LEVEL SECURITY` for the owner | Removes RLS for the runtime user altogether. Rejected. |
| `SET` clause on the functions | Not possible for non-superusers (see above). |
| `application_name` as carrier | Dual meaning, overwritable. Rejected. |

## Consequences
- Operators must turn the setting on explicitly for sessions that write data outside RLS context (patches that touch rows, ad-hoc repairs). See the runbook subsection "Patch #99 untuk hosting satu pengguna".
- Tests: `TST-RLS-SU-001` (`tests/27_single_user_hosting_rls_smoke.php`).
