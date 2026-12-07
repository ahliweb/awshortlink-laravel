# Architecture Decision Records

ADRs are versioned architecture decisions. **ADR-0001..0003 and ADR-0005..0007 were accepted at Gate 9 on 2026-11-01** (`ADR-0004` is superseded by `ADR-0005`).

- [ADR-0001 Laravel + Filament, no-SSH artifact and /buka/ prefix](0001-laravel-no-ssh-and-path-prefix.md)
- [ADR-0002 Approved destination, permanent slug reservation and 302](0002-approved-destination-and-immutable-slug.md)
- [ADR-0003 Aggregate-only analytics, privacy-first](0003-privacy-first-aggregate-analytics.md)
- [ADR-0004 DB engine portability and production-equivalent tests](0004-db-driver-portability.md)

- [ADR-0005 PostgreSQL exclusively + mandatory RLS](0005-postgresql-only-and-mandatory-rls.md) — replaces historical ADR-0004.
- [ADR-0006 Managed RBAC + ABAC for administrators and authenticated users](0006-managed-rbac-abac-and-rls.md).
- [ADR-0007 Baseline resolution of design decisions DES-001..015 and local/CI target environment](0007-resolved-design-decisions-des-001-015.md).
- [ADR-0008 P2 feasibility — multi-domain branding, public program directory & non-profiling contextual rules](0008-p2-multidomain-directory-contextual-feasibility.md).
- [ADR-0009 Link creator-ownership scope (ACL-OWN-001..006) — Accepted 2026-11-06 by the product owner](0009-link-creator-ownership-scope.md).

- [ADR-0011 Maintenance condition for owner stand-in policies on single-user hosting — Accepted 2026-12-06 by the product owner](0011-single-user-rls-maintenance-condition.md).
- [ADR-0012 Base path from `APP_URL`, domain root by default — Accepted 2026-12-08 by the product owner](0012-base-path-from-app-url-root-default.md).

Process: proposed -> reviewed -> accepted/rejected/superseded. Material changes require new ADR, cross-spec review and traceability recheck, not silent text replacement.
