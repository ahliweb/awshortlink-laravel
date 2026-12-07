# ADR-0012: Base Path from `APP_URL`, Domain Root by Default

- **Status:** Accepted (owner decision of the product owner on 2026-12-08, "ubah url default dari https://s.ahliweb.com/buka/ menjadi https://s.ahliweb.com/"; this document records it and signs nothing on anyone's behalf)
- **Date:** 2026-12-08
- **Deciders:** Product owner, Engineering
- **Release:** software `v1.5.9` (no database patch)
- **Records:** `DEC-036` in [decision-log.md](../decision-log.md); tests `TST-BASEPATH-001` (`tests/34_base_path_smoke.php`) and `tests/21_webroot_guard_smoke.php`
- **Amends:** [ADR-0001](0001-laravel-no-ssh-and-path-prefix.md) and the coexistence notes that assumed a fixed `/buka` prefix. A subdirectory install under an existing website stays supported; it is now one configuration of the base path, not the only one.

## Context
Until v1.5.8 the application owned exactly `/buka/*`: the prefix was hardcoded about 1,300 times in the kernel, templates, scripts, tests and contracts. That fitted one deployment (a short-link service beside an existing website on shared hosting). The public default identity, `s.ahliweb.com`, is a dedicated short-link host, so `/buka` only makes every short link longer (`s.ahliweb.com/buka/promo` instead of `s.ahliweb.com/promo`).

## Decision
1. **One source of truth.** The base path is the path component of `APP_URL`, read by `App\Support\Branding::basePath()`. `https://s.ahliweb.com` (with or without a trailing slash) gives `""` (domain root); `https://example.org/buka` gives `/buka`. There is no separate environment variable. An unsafe value (query, fragment, credentials, dot segments, percent-encoding, spaces, non-http(s) scheme) fails closed.
2. **Default is the root.** `APP_URL` defaults to `https://s.ahliweb.com`; the release package is built with `BASE_URL` (default root), which sets `RewriteBase` in the generated `.htaccess`.
3. **Everywhere the app builds a URL it uses the base path:** router boundary, hrefs and form actions (`@@BASE_PATH@@` token resolved at the response boundary), `Location` headers, JSON bodies, problem+json `type`, cookie `Path`, Livewire endpoints, API base (`<base>/api/v1`), QR targets.
4. **Namespace boundary.** With a non-empty base path, requests outside it still get the coexistence 404 (problem code `OUTSIDE_BUKA_PREFIX`, kept for contract stability). At the root the application owns the whole host.
5. **Reserved slugs.** At the root, slugs share the first path segment with application routes, so every top-level route segment and every directory denied by the webroot guard is a reserved slug (`config/shortlink.php` `reserved_slugs`, enforced in code). Suite 34 derives the segments from the router, so a new route that is not reserved fails the build.

## Consequences
- **Security:** no change to RLS, roles, RBAC/ABAC, SoD or the audit chain. The reserved-slug rule closes the new shadowing risk at the root. The webroot guard is base-independent and tested for `/` and `/buka/`.
- **Performance:** none measurable; the base path is computed once per `APP_URL` value.
- **Compatibility:** an existing subdirectory install keeps working by keeping its `APP_URL` path and building with the same `BASE_URL`. Moving it to the root needs a new `APP_URL`, a document-root change on the host and a rebuilt package; old `/buka/<slug>` links then need a redirect rule at the web server if they must keep working.
- **Operations:** `scripts/deploy-ssh.sh` requires `BASE_URL` and passes it as `APP_URL`. Unused variables (`SESSION_PATH`, `FILAMENT_PATH`, `LIVEWIRE_*`) were removed.
- **Long term:** the base path is configuration, so other deployments can choose a root host or a subdirectory without code changes.

## Alternatives considered
- **Keep `/buka` fixed:** rejected; it contradicts the owner decision and lengthens every link on a dedicated host.
- **A separate `APP_BASE_PATH` variable:** rejected; two settings that must agree (`APP_URL` and the base path) can drift and produce broken QR codes.
- **Rewrite `/` to `/buka` at the web server only:** rejected; generated links, QR codes and redirects would still carry `/buka`.
