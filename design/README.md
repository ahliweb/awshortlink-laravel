# Design Artefacts — AW Shortlink

**Status:** draft design for review. **Not implemented, not user-validated.** Gate 9 ([#9](https://github.com/ahliweb/awshortlink-laravel/issues/9)) is NO-GO. Nothing in this folder is production code.

This folder holds the UI/UX and system-design outputs of workflow steps 1, 4, 5–8 (SPEC-04 [#4](https://github.com/ahliweb/awshortlink-laravel/issues/4) and related specs). Requirements, threats, ADRs and API contracts remain in [`../docs/`](../docs/README.md) and are the source of truth.

| Path | Deliverable | Workflow step | Issues |
| --- | --- | --- | --- |
| [system-design.md](system-design.md) | Detailed system design: C4 L1–L3, modules, request flows, state machines, PostgreSQL DDL/RLS sketch, ABAC rule DSL, API mapping and contract gaps, security controls, issue #1–#43 mapping, open decisions DES-001..015 | 1, 5–8 | #1–#43 |
| [ui-ux-design-system.md](ui-ux-design-system.md) | Design tokens with measured contrast, component inventory, screen ↔ API ↔ permission map for UI-001..018, interaction patterns, microcopy guide, WCAG 2.2 AA checklist, Filament 5 mapping | 4 | #4 |
| [visual/](visual/README.md) | PNG screenshots of all 54 prototype screens at 1440 px and 360 px (regenerate with `visual/capture-screens.js`) | 4 | #4 |
| [prototype/](prototype/README.md) | Offline clickable HTML prototype of UI-001..018 and public `/buka/` pages (fictitious data, no backend) | 4 | #4, #20 |
| [mock-server/](mock-server/README.md) | Contract-driven OpenAPI 3.1 mock server (`server.mjs`) and Gate 9 contract verifier (`verify-contract.mjs`) | 8, 9 | #8, #9 |

## Open the prototype
No build or network needed:

```bash
python3 -m http.server --directory design/prototype 8080
```

or open `design/prototype/index.html` directly in a browser.

## Related
- Specification index: [../docs/README.md](../docs/README.md)
- UX scope and validation protocol: [../docs/ui-ux.md](../docs/ui-ux.md), [../docs/user-research-plan.md](../docs/user-research-plan.md)
- Change history: [../CHANGELOG.md](../CHANGELOG.md)
