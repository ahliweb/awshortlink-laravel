# Security Policy

## Reporting a vulnerability

Use GitHub's **private vulnerability reporting** (*Security* tab → *Report a vulnerability*) on this repository.
Please do not open public issues or pull requests for undisclosed vulnerabilities. Include affected version/commit,
reproduction steps and impact. We aim to acknowledge within 5 working days.

## Supported versions

Only the latest release of the default branch (currently `v1.5.9`) receives security fixes.

## Security model in one page

- **Fail closed.** Missing/invalid configuration (APP_KEY, APP_URL in production, DB credentials) stops the feature
  instead of falling back to a built-in secret. There are **no default passwords, keys or accounts** in this repository.
- **Database.** PostgreSQL only; `ENABLE` + `FORCE` row-level security everywhere; runtime roles are non-owner,
  `NOBYPASSRLS`; the anonymous resolver role is limited to one view and one function; backups use a dedicated read-only role.
- **Identity.** Protected baseline accounts are seeded `invited` with no credentials and activated by an operator with
  `php artisan admin:bootstrap`. TOTP MFA, server-side sessions, brute-force limiter keyed by IP **and** e-mail.
  Demo credentials exist only for the automated tests, behind `SHORTLINK_DEMO_SEED=1`, are random per run, and are
  refused when `APP_ENV=production`.
- **Client IP.** Forwarding headers are honoured **only** when the immediate peer is in `TRUSTED_PROXIES`; otherwise
  `REMOTE_ADDR` is used. Misconfiguring this lets clients spoof their IP and weaken the rate limiter.
- **Redirects.** Destinations are canonicalised and must satisfy the destination policy; the resolver never appends
  incoming query strings and never performs outbound requests on the redirect path.
- **Test-only actor header.** The `X-Actor-Id` header is accepted only when `APP_ENV` is exactly `testing`; under any
  other value (including unset) it is ignored, so a missing `APP_ENV=production` fails closed.
- **Single-user hosting.** Hosts without `CREATE ROLE` run with one database user. The owner stand-in RLS policies carry a
  maintenance-mode condition (ADR-0011) instead of `TO PUBLIC USING (true)`; `php artisan rls:verify` and the
  Settings > Health screen report a permissive policy as unhealthy.
- **Static files.** Only files inside `public/assets/` with an allowlisted extension are served; the router rejects dot
  segments, backslashes, NULs and percent-encoding. Source, `.env` and config are never served by the application. The
  documentation route serves only an exact-name allowlist of public documents; everything else answers an identical `404`
  (THR-023). The release `.htaccess` also denies source, `VERSION`, `.env*`, scripts and archives over HTTP.
- **Privacy.** Aggregate analytics by default. Optional per-visitor telemetry stores a truncated IP, the Referer origin
  only, and is purged after `ANALYTICS_ACCESS_LOG_RETENTION_DAYS`. URLs carrying NIK, medical-record or token-like data are rejected.
- **API keys.** Per-key rate limits are counted in the database (so they hold across PHP workers) and keys can be revoked immediately.
- **Supply chain.** `composer.lock` is committed; the SBOM is generated from it; production artifacts contain only
  production dependencies.

## Operator checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, strong `APP_KEY`, https `APP_URL`.
- [ ] Unique, generated passwords for every DB role; `.env` mode 600 and outside the web root where possible.
- [ ] `TRUSTED_PROXIES` set only to proxies you operate (or empty).
- [ ] `SHORTLINK_ALLOWLIST_HOSTS` limited to hosts you control.
- [ ] Protected accounts activated with `admin:bootstrap`; MFA enrolled; the placeholder `*.example.invalid` addresses replaced.
- [ ] `php artisan rls:verify` and `php artisan audit:verify` pass; schedule `php artisan schedule:run` (cron) for retention and session expiry.
- [ ] After install, remove `database_import.sql` and `configure-env.sh` from the server.
- [ ] Probe `…/assets/../.env` and `…/.env` (expect 404/403) after every deployment.
