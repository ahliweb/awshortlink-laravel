# Operational Runbook — AW Shortlink

**Status:** active runbook for the current release. Automated synthetic probe: `bash scripts/post-deploy-verify.sh`; backup/restore rehearsal: `bash scripts/rehearse-backup-restore.sh`; CLI health & audit verification: `php artisan rls:verify` and `php artisan audit:verify`.

## Ownership and service categories
- Product owner / authorized publisher: TBD.
- Technical operator / hosting provider: TBD.
- Information security and privacy point of contact: TBD.
- Service users: citizens scanning QR and authorized editors.
- Public redirect incident is higher priority than inability to view a report.

## Observability (minimal hosting-compatible)
Monitor external synthetic probes: /buka/ homepage, one **synthetic** active test slug, expired slug, revoked slug, static asset, admin login status (not credentials), parent website homepage and key existing paths. Monitor app errors, DB connectivity, average & p95 redirect latency, click write errors, suspicious slug enumeration, failed logins, outbox/queue if enabled, storage usage and last successful backup.

Do not log full destination query, IP if unnecessary, Authorization/Cookie headers, secrets, personal records or request body. Logs redact URLs and use minimal request correlation ID.

## Incident playbooks
### Suspected phishing / unauthorized target
1. Authorized incident handler suspends link immediately and records reason, actor and time.
2. From independent network check URL no longer redirects; invalidate any approved cache paths; publish public warning only if necessary.
3. Preserve redacted evidence: affected slug, approved target/version hash, approval chain and audit correlation.
4. Investigate compromised account / destination; rotate tokens and suspend sessions where indicated.
5. Notify institutional security and privacy owner under applicable incident policy, document restoration authorization and postmortem.

### 5xx / DB unavailable
Check hosting incident status and DB credentials/limits without exposing config. Resolver returns 503 rather than redirecting to stale unsafe destination. Restore DB or previous verified release. Validate key URLs and parent site after remediation.

### Wrong destination / QR printed
Suspend or revert to previously approved destination through new versioned approval transaction. Printed slug remains reserved. Never reassign slug or use permanent redirect; notify communications owners and record issue.

### Analytics/cron failed
Prioritize safe redirect; dashboard displays data freshness and partial count. Repair cron/queue with bounded retry and integrity tests. Do not backfill guessed clicks.

### Broken parent website routing
Roll back only /buka delegation and isolate public app; restore backed-up parent configuration via hosting operator; compare before/after HTTP checks.

## Routine operations
Daily: synthetic tests, error/suspension/abuse alerts and backup success. Weekly: review active links/expired URLs, report privacy counts and dependency advisories, cron health. Monthly: audit privileged access and revoked tokens, backup restore rehearsal sample, uptime/SLO report, broken-link checks if approved. Quarterly: security test, vendor/license review, retention validation, disaster recovery exercise and permission recertification.

## Backup, restore and business continuity
Document DB consistent snapshot method, private secrets protected separately, QR asset reproducibility, backup encryption, target recovery owner, RPO/RTO validated. Restore test must include accounts, links, tombstones, audit integrity, approved target pointer and /buka route. Never publicly assert RPO 15m/RTO 4h until measurement and owner approval. Backups must not be web-accessible. A complete backup needs an identity that is not subject to `FORCE ROW LEVEL SECURITY`: the approved backup role with dedicated roles, or **HestiaCP Backups / the provider's database backup on single-user shared hosting**. `pg_dump` as the application user either fails or, with `--enable-row-security`, produces an incomplete dump that looks successful; never use it as the pre-patch backup. Details: [deployment-no-ssh.md](deployment-no-ssh.md) ("Database backup before a patch or upgrade").

## Upgrade to v1.4.0: creator-level RLS patch (`RLS-030`)
Operator procedure; full steps in [deployment-no-ssh.md](deployment-no-ssh.md) (section "Upgrade v1.3.x to v1.4.0") and design in [postgresql-rls-design.md](postgresql-rls-design.md).
1. **Before deploying the v1.4.0 code**, apply `database/sql/patches/20261106_link_creator_rls_v1.4.0.sql` as the migrator/owner over a direct connection: `psql -v ON_ERROR_STOP=1 -h HOST -U USER -d DB -f database/sql/patches/20261106_link_creator_rls_v1.4.0.sql`. It is idempotent (safe to run twice) and changes no data.
2. Verify with the posture check after the deploy: `php artisan rls:verify` or the authenticated `GET /buka/api/v1/ops/health` must report `link_scope_policies: 6`, `link_scope_enforced: true`, `healthy: true`. Add this to the daily "RLS policy drift" check.
3. Symptom "health `503` / `healthy: false` right after a v1.4.0 deploy with `link_scope_enforced: false`" means the patch was not applied (or a policy was dropped): redirects and the application-layer ownership rule still work, so this is not a redirect incident; apply the patch and re-check. Staff who suddenly cannot see an approval-queue or abuse-report item they should review point to a code path missing the explicit all-links opt-out, not to a data problem; escalate to engineering.
4. Rollback of the DB layer only (incident manager approval, record the exception): `DROP POLICY rls_030_*_creator_scope` on `links`, `link_destinations`, `link_approvals`, `link_daily_stats`, `link_qr_assets`, `abuse_reports`. Re-apply the patch to restore. Backups taken with the backup role (dedicated roles) or with HestiaCP (single-user hosting) include the policies; the restore rehearsal must verify that the six `rls_030_*` policies exist after restore.

## Upgrade to v1.5.0: admin full scope and SoD patch
Operator procedure; full steps in [deployment-no-ssh.md](deployment-no-ssh.md) (section "Upgrade v1.4.x to v1.5.0") and design in [ADR-0010](adr/0010-admin-full-link-scope-and-sod-exemption.md).
1. **Before deploying the v1.5.0 code**, apply `database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql` as the migrator/owner over a direct connection, with `author_id` and `approver_id` set to two different active admins (owner account or `org_admin`): `psql -v ON_ERROR_STOP=1 -1 -v author_id=<uuid> -v approver_id=<uuid> -h HOST -U USER -d DB -f database/sql/patches/20261205_admin_full_scope_sod_v1.5.0.sql`. It is idempotent and changes no link data.
2. Verify with the posture check after the deploy: `php artisan rls:verify` or the authenticated `GET /buka/api/v1/ops/health` must report `link_scope_policies: 6`, `sod_trigger_present: true`, `healthy: true`.
3. Symptom "health `503` / `healthy: false` with `sod_trigger_present: false` or `link_scope_policies` below 6": the patch was not applied (or a policy or trigger was dropped). Redirects keep working; apply the patch and re-check. Symptom "an approver or `org_admin` cannot see a link" after the patch: check that the account has an active, unrevoked, in-window assignment; a revoked assignment fails closed by design.
4. Rollback of the DB layer only (incident-manager approval, record the exception): see the rollback steps in deployment-no-ssh.md, section "Upgrade v1.4.x to v1.5.0".

## Upgrade of a running production install (`scripts/upgrade-ssh.sh`)
Operator procedure after a signed Gate 15; full steps in [deployment-no-ssh.md](deployment-no-ssh.md) (section "Upgrade with `scripts/upgrade-ssh.sh`"). Run `bash scripts/upgrade-ssh.sh vX.Y.Z GO` from a clean checkout of the tag; it stops with exit `3` if a DB patch under `database/sql/patches/` is pending (apply it as owner/migrator first, then set `PATCHES_APPLIED=1`). It backs up `buka/` including `.env` first and keeps `.env` and `APP_KEY` untouched. Never use `scripts/deploy-ssh.sh` or `RESET_SCHEMA=1` on production.
Before running it: (1) the script builds an upgrade package without import SQL (`WITH_IMPORT_SQL=0`), so it does not need the local `postgres-test` container; up to tag `v1.5.1` it did (symptom: step [a] stopped with `invalid container name or ID: value is empty`, nothing changed on the server; run `bash scripts/ci.sh` first when upgrading with such a tag). A first install with `scripts/deploy-ssh.sh` still needs the container; `scripts/generate-shared-hosting-sql.sh` now says so instead of failing cryptically. (2) On single-user hosting apply the DB patch with `psql` on the server against `localhost`, taking the connection values from the application's `.env` on the server, so the database password never leaves the server.
After extraction the script lists top-level entries in `buka/` that the package does not ship ("sisa unggahan lama"). Treat each as suspect: check what it is, then move it out of the web root (`D=~/buka-stale-$(date +%Y%m%d%H%M%S); mkdir -m 700 $D; mv <entry> $D/`) and record the move in the PR or release notes; restore by moving it back. Never place maintenance or seed scripts in `buka/`; run them from outside the web root and remove them afterwards. On 2026-12-05 a stale `VERSION` and four maintenance scripts under `buka/scripts/` were moved to `~/buka-stale-20261205170209/` (`THR-025`); the remaining stale Markdown files (`CHANGELOG.md`, `README.md`, `decision-log.md`) were already denied over HTTP and are reported by the next upgrade.
Rollback of the files: `ssh <host> "cd 'web/s.ahliweb.com/public_html' && tar -xzf ~/buka-backup-v<old>-<timestamp>.tar.gz"` (the script prints it with the real backup name). A DB patch rollback, if any, follows the runbook section of that patch.

## Publishing the guide documents and video
Operator routine after a release that changes the public guide files (details and the `curl` checks in [deployment-no-ssh.md](deployment-no-ssh.md), section "Publishing the guide documents and video"): upload `docs/panduan-sistem-lengkap-vX.Y.Z.pdf|html`, `docs/sop-pengelolaan-tautan-vX.Y.Z.pdf|html` (plus copies under the unversioned names) and `docs/video-operasional.html` into `buka/storage/docs/`, and the versioned `video-panduan-operasional-vX.Y.Z.mp4` and `.vtt` from the GitHub release asset of the same tag into `buka/assets/video/` (static, so Cloudflare can serve HTTP Range; the MP4 is not in git). Expect `200` for the public files, `206` with `Content-Length: 1024` for `curl -r 0-1023` on the MP4, and `403`/`404` (never `200`) for an internal document such as `/buka/docs/threat-model-privacy.md`.

## Privacy & compliance
Maintain records retention schedule, data incident protocol, privacy notice and request handling. Conditional click event capture must be explicitly approved; default aggregate-only. Service design aligns to ISO 27001/27002/27005, 22301 and 20000-1 as guidance not certification. See compliance-standards.md.


## PostgreSQL and IAM operational controls
Daily verify PostgreSQL connectivity, RLS policy drift, privileged grant events and account suspension alerts; weekly inspect expired time-bound roles and approved ABAC policy changes; monthly recertify role assignments, admin MFA and access to analytics. Backups executed via the authorized PostgreSQL backup role (dedicated roles) or HestiaCP/provider backup (single-user hosting) must contain RLS-restricted records and restore grants/policies. Verify runtime SQL identity cannot BYPASSRLS and public resolver cannot list accounts. During credential compromise revoke sessions, role assignments and tokens, validate deny without delay, record responsible actor and reason. Never rely on web route for DB migrations. Refer to postgresql-rls-design.md and identity-rbac-abac.md.
