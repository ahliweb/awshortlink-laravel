# AI output quality and external concept adoption

## Scope and status

A self-hosted, PostgreSQL-only (mandatory RLS) trusted shortlink and QR platform. Documentation proposal only; follow [AGENTS.md](../AGENTS.md) and [CONTRIBUTING.md](../CONTRIBUTING.md). Use the applicable procedures in those two files; this note is not a skill registry or a permission grant.

## Applicable procedure

Use the approved stack and keep determinism in the redirect core. Review the existing admin UI and real links and QR states (the runtime is a Laravel-style PHP application; Laravel 13 / Filament 5 is the design target and not yet a dependency, see the README Implementation status). Verify security, accessibility, privacy and truthful claims. Safe deep links: no implementation reference exists (the cited repository is empty); any deep-link feature needs its own threat-model entry (THR-*) before design. No vendor imports or upstream changes.

1. Define the task, acceptance criteria, approved stack and authority. For UI require design direction and real controls; check keyboard, accessibility, responsive layout, loading, empty, error and permission states, and truthful claims. For comments preserve rationale, legal notices and invariants; no executable edits in comment-only review.
2. For API and cloud tasks use current contracts, input validation, authorization, isolation, retries and timeouts, secret handling and negative tests. Do not apply visual style rules to backend, data, infrastructure or test-only work.
3. Learning, media and knowledge tasks: N/A for the redirect core.
4. Record PASS / FAIL / NOT RUN / N/A per applicable check with evidence, environment, severity and remediation; justify N/A. A required FAIL or NOT RUN blocks readiness. Run native checks without weakening them. Future implementation remains subject to this repository's Gate 9 and Gate 15 ([workflow-gates.md](workflow-gates.md)) and required checks; no production or runtime change.

## Sources and licensing

Concept-only adoption: nothing is imported. No code, skill, file or text from these sources is copied; repositories without a licence file are all-rights-reserved and are not reused.

- [Anti-Slop](https://github.com/miqdadbadjuber/anti-slop): MIT (Miqdad Badjuber, 2026); seven skills reviewed as concepts only.
- [3D Engineering Video](https://github.com/davidalfasunarna/3d-engineering-video-claude-skills): GPL-3.0; the repository was reviewed as concepts only.
- [`davidalfasunarna/social-media`](https://github.com/davidalfasunarna/social-media) (MIT) is cited only as a concept reference; [`davidalfasunarna/http-deep-linking`](https://github.com/davidalfasunarna/http-deep-linking) is empty (0 bytes) and offers no implementation evidence.
- [WCAG 2.2](https://www.w3.org/TR/WCAG22/) and [OWASP ASVS](https://owasp.org/www-project-application-security-verification-standard/) as criteria references. ISO/IEC 25010 (software product quality) is named only as a quality vocabulary reference, not a certification claim. Audit and pin future vendor imports, retain notices and record provenance.
