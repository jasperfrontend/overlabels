## Audit of OL-2612-051 - fix(obs): the strip on the Design page adds the size of the layout on screen

**Audited:** 2026-12-29
**Commit:** fef76b320f6432a660e7360fac756de02c136149
**Verdict:** CLEAN

HEAD was 77e30681 during this audit; `design.vue` and `design.dom.test.ts` are identical at both revisions.

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/pages/products/design.vue:565-567 @fef76b32` - `size: obsSize.value` when `props.nav?.obs?.template.id === props.overlay.id`, else `props.nav`; line 919 hands `liveNav` to the strip, line 1168 gives the page's own button `obsSize`; same at @HEAD |
| C2 | CONFIRMED | `resources/js/pages/products/design.dom.test.ts @fef76b32` - `sizes()` equals `['500x800', '500x800']` at load and `['1920x80', '1920x80']` after `pickLayout('ticker')`; passed |
| C3 | CONFIRMED | `resources/js/pages/products/design.dom.test.ts @fef76b32` - strip overlay id 8, designed overlay id 7: `['500x800', '1920x80']` after `pickLayout('ticker')`; passed |
| C4 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Tests run: `npm test -- resources/js/pages/products/design.dom.test.ts` (2 passed, with happy-dom's "Iframe page loading is disabled" printed as noise); `npm run typecheck` reported no errors. Both ran on the tree at 77e30681. Nothing was checked in a browser.
- The test replaces `AddToObsButton.vue` with a stub that prints the `size` it is given, so it covers what reaches both buttons, not the dragged link itself.
