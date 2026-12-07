# AW Shortlink

[![CI](https://github.com/ahliweb/awshortlink-laravel/actions/workflows/ci.yml/badge.svg)](https://github.com/ahliweb/awshortlink-laravel/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

Security-first, self-hosted **short URL + dynamic QR + privacy-preserving analytics** for organisations that must
publish trustworthy links: approval workflows, immutable slugs, strict destination policy, managed RBAC + ABAC and
PostgreSQL **mandatory row-level security**. Reference deployment identity: **AhliWeb** (`https://s.ahliweb.com/`);
every deploying organisation sets its own identity through environment variables.

**Status:** latest release `v1.5.9` (see [VERSION](VERSION) and [CHANGELOG.md](CHANGELOG.md)). A release tag is not proof of
what runs in a given deployment. Upgrading an existing database needs the SQL patches listed in the CHANGELOG "Upgrade steps"
applied **before** the code (v1.5.9 has no database patch; from v1.5.4 or older to v1.5.8/v1.5.9: the IAM unit-scope patch, the
API-key rate-limit patch and, last, the single-user RLS patch; do not use the `v1.5.7` copy of that patch). Fresh installs need no patch.

**Contributing / AI agents:** [CONTRIBUTING.md](CONTRIBUTING.md), [AGENTS.md](AGENTS.md) · **Security:** [SECURITY.md](SECURITY.md)

> **Implementation status.** The runtime is a dependency-light **PHP >= 8.3** application with a Laravel-style layout
> (`app/`, `config/`, `artisan`, `database/`). `composer.json` requires only a QR library; it does **not** (yet) depend on
> `laravel/framework` or Filament, even though the ADRs and design documents describe Laravel 13 / Filament 5 as the target
> architecture. Treat the documents as the design intent and the code and tests as the truth.

## Highlights

- **PostgreSQL only** (ADR-0005). Row-level security is `ENABLE`d and `FORCE`d on every table; runtime roles are
  non-owner, `NOBYPASSRLS`; the public resolver role can only read one view and call one function.
- **Approved destinations and immutable slugs** (ADR-0002): canonicalisation, HTTPS-only, credentials and unsafe schemes
  denied, sensitive query keys rejected, public shorteners denied, SoD (self-approval blocked) for riskier destinations.
- **Managed RBAC + ABAC** with unit scopes, time-bound grants, versioned policies, independent approval and an access inspector.
- **Tamper-evident audit** (SHA-256 hash chain, verifiable with `php artisan audit:verify`).
- **Aggregate-only analytics by default**; per-visitor telemetry is opt-in, truncated and time-limited (ADR-0003).
- **Admin MFA (TOTP)**, brute-force limiter, self-hosted accessible CAPTCHA and honeypot on public forms.
- **No SSH required on production**: build a package on a trusted machine, upload by SFTP or the host panel
  ([docs/deployment-no-ssh.md](docs/deployment-no-ssh.md)).

## Architecture decisions (ADRs in [docs/adr/](docs/adr/))

- **Laravel 13.x** / PHP >= 8.3 and **Filament 5.x** are the target architecture; the code today is the dependency-light runtime above.
- **PostgreSQL exclusively** in local, test, staging and production, with mandatory RLS on private unit-scoped and
  access-management tables. No MySQL, MariaDB or SQLite fallback. If the host lacks PostgreSQL, deployment is NO-GO.
- **Managed RBAC + ABAC** for admin and authenticated users (roles, permissions, organisational scope, grants, versioned
  ABAC policies, access inspector); application policies AND PostgreSQL RLS. See [identity/RBAC/ABAC](docs/identity-rbac-abac.md)
  and [PostgreSQL RLS](docs/postgresql-rls-design.md).
- Single modular monolith; direct GET redirect path without blocking external calls. No mandatory Redis, Node server,
  Supervisor, Docker or SSH on **production**.
- Never put `.env`, application source, vendor or storage in the public webroot.
- The base path (`/` by default; a subdirectory such as `/buka` when installed beside an existing website) must co-exist with the parent website; reverse proxy, document root, rewrite and Livewire
  update paths are **host prerequisites**, not assumptions.

## Quick start (development / evaluation)

Requirements: Docker with Compose, `openssl`, `node` >= 20 and `python3` with PyYAML (contract check only).

```bash
docker build -t awshortlink-php:local docker/php   # PHP 8.3 CLI with pdo_pgsql, gd, intl
bash scripts/ci.sh                                 # PostgreSQL + roles, lint, contract, all suites, artifact, backup/restore
```

`scripts/ci.sh` creates **throw-away random credentials** for the test database; nothing secret or guessable is stored in
the repository.

## Deploy

1. Provision PostgreSQL 14+ (18 recommended). With a role-capable host run `database/sql/rls/0001_roles.sql` supplying
   **your own** passwords via `psql -v` (see the header of that file); on single-user shared hosting use the single-user import.
2. Build the release package (`bash scripts/build-release-zip.sh` or `scripts/build-artifact.sh`) on a trusted machine,
   upload it, run `./configure-env.sh` (writes `.env` with mode 600), import the generated `database_import.sql`, then
   delete both files. Host-specific deployment helpers: `scripts/deploy-ssh.sh`.
3. `php artisan admin:bootstrap <email>` activates the protected owner (password + TOTP secret, shown once).
4. Verify: slug -> 302, unknown slug -> 404, `/.env` -> 403/404, `/assets/../.env` -> 404.

Configuration is entirely environment-driven; see [.env.example](.env.example). Key switches:

| Variable | Purpose | Default |
| --- | --- | --- |
| `APP_URL` | Public base URL; its path is the base path the app serves under (`https://s.ahliweb.com` = domain root, `https://example.org/buka` = subdirectory). Must be https in production | `https://s.ahliweb.com` (example) |
| `BRAND_ORG_NAME`, `BRAND_ORG_SHORT` | Organisation name shown in the UI, QR and documents | `AhliWeb` |
| `BRAND_ROOT_UNIT_CODE` | Code of the root organisational unit | `AHLIWEB` |
| `BRAND_LOGO_PATH`, `BRAND_LOGO_URL` | Logo file and its public URL | the AhliWeb logo |
| `SHORTLINK_ALLOWLIST_HOSTS` | Hosts you trust as low-risk destinations | **empty** |
| `TRUSTED_PROXIES` | Proxies whose forwarding headers are believed | **none** |
| `ANALYTICS_RAW_EVENTS_ENABLED` | Per-visitor telemetry | **off** |

The base path comes from the path of `APP_URL`. `https://s.ahliweb.com` serves the app at the domain root (the default: `/`, `/<slug>`, `/admin`, `/api/v1/...`). A subdirectory install, for example `https://example.org/buka`, sets `APP_URL` with that path, and the app then serves all its routes under that prefix (`/buka/`, `/buka/<slug>`, `/buka/admin`). Top-level route names are reserved slugs at root. See ADR-0001 for the subdirectory topology.

## Governance: 18 steps, two mandatory gates

(1) blueprint -> (2) user research/PRD -> (3) threat/privacy -> (4) UX prototype validated -> (5) ERD/data dictionary ->
(6) RBAC/ABAC/data isolation -> (7) algorithm spec -> (8) OpenAPI/AsyncAPI + mocks -> **(9) cross-spec Definition of Ready
(human approval)** -> (10) atomic issues -> (11.1) frontend against mock -> (11.2) backend -> (11.3) integration ->
(12) PR/review/CI -> (13) staging -> (14) UAT -> **(15) release Go/No-Go (human approval)** -> (16) production ->
(17) validation -> (18) monitoring/review. See [docs/workflow-gates.md](docs/workflow-gates.md). New contract-changing
scope repeats the cross-spec review before implementation; a production release requires steps 14-15 and documented human
approval by the deploying organisation.

## Example use cases

These slugs are **illustrative only**:

- `/promo` -> service promotion landing page.
- `/survei` -> customer survey form.
- `/katalog` -> public product catalogue.
- `/materi-pelatihan` -> public training material.

## System boundaries

No publicly available link creation; only authenticated, authorised staff. No private or personal-data URLs, and no
token-bearing destinations. An external target does not inherit the deploying organisation's domain trust. Each redirect
destination is tracked and disclosed.

## Documentation

Start with [docs/README.md](docs/README.md), then [docs/master-blueprint.md](docs/master-blueprint.md),
[docs/threat-model-privacy.md](docs/threat-model-privacy.md), [docs/postgresql-rls-design.md](docs/postgresql-rls-design.md)
and the [ADRs](docs/adr/README.md). Read [AGENTS.md](AGENTS.md) and [CONTRIBUTING.md](CONTRIBUTING.md) before contributing.
The SOP and the user guide under `docs/` are **templates (DRAF)**: the deploying organisation fills in document numbers,
effective dates, officials and signatures by hand.

## References

[Laravel 13 releases](https://laravel.com/docs/13.x/releases) · [Filament 5](https://filamentphp.com/docs/5.x/introduction/installation) ·
[OWASP Unvalidated Redirects](https://cheatsheetseries.owasp.org/cheatsheets/Unvalidated_Redirects_and_Forwards_Cheat_Sheet.html)

## Security

Please report vulnerabilities privately; see [SECURITY.md](SECURITY.md). Do not open public issues for them.

## License

MIT; see [LICENSE](LICENSE). Verify third-party licences (`build/sbom.cdx.json` is generated from `composer.lock`).
