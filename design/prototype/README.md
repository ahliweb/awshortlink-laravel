# AW Shortlink — Clickable UI/UX Prototype (SPEC-04)

> **Prototype only.** Fictitious data, no backend, not production code, **not yet validated by organisation users**. Gate 9 ([#9](https://github.com/ahliweb/awshortlink-laravel/issues/9)) is NO-GO; nothing here may be copied into the Laravel app before approval.

## Purpose
Workflow step 4 deliverable for [#4](https://github.com/ahliweb/awshortlink-laravel/issues/4): an interactive prototype of all screens **UI-001 … UI-018** plus public/error pages, used to run usability tasks **UXT-001 … UXT-014** ([user-research-plan.md](../../docs/user-research-plan.md)) and to freeze the screen ↔ API ↔ permission mapping ([ui-ux-design-system.md §4](../ui-ux-design-system.md)).

## Run
No build, no server, no network. Open `prototype/index.html` in a current browser (Chrome/Edge/Firefox/Safari), or serve the folder statically:

```bash
python3 -m http.server --directory prototype 8080
```

Start at the **Peta Layar** page (`#/`). Use the **Mode peran (prototipe)** selector in the top bar to switch persona; navigation, data scope (RLS simulation), disabled actions and direct-URL denials change accordingly.

## Files
| File | Content |
| --- | --- |
| `index.html` | Shell, strict CSP (`connect-src 'none'`), live regions |
| `assets/styles.css` | Design tokens + components (see design/ui-ux-design-system.md §2–3) |
| `assets/mock-data.js` | Fictitious units, users, roles, permission grants, links, reviews, audit, ABAC policies, analytics |
| `assets/url-policy.js` | Client-side **preview** of slug & destination policy (server is authoritative, system-design §11.1) |
| `assets/app.js` | Hash router, views, simulated authorization, dialogs, toasts |

## Useful routes
`#/dashboard` · `#/links` (`?state=loading|empty|error`) · `#/links/new` · `#/links/lnk-promo62` · `#/qr/lnk-promo62` · `#/analytics` · `#/review` · `#/audit` · `#/units` · `#/system` · `#/users` · `#/roles` · `#/permissions` · `#/policies/pol-approve` · `#/assignments` · `#/inspector` · `#/me` · `#/states` · `#/login` · `#/p/landing` · `#/p/404` · `#/p/410` · `#/p/503` · `#/p/redirect/promo62`

## Limitations
QR image is an illustrative, non-scannable pattern; authorization/audit/conflicts are browser simulations; persona switching does not exist in the real product. See design/ui-ux-design-system.md §10.
