## Audit of OL-2612-052 - fix(obs): the Overview page asks for the size again after browser Back

**Audited:** 2026-12-29
**Commit:** 77e30681334fe17b29fbf331f76cce4c49b66c2e
**Verdict:** CLEAN

HEAD was 77e30681 during this audit, so every line quoted `@77e30681` is also `@HEAD`.

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/pages/products/show.vue:499-501 @77e30681` - inside `onMounted`, `router.on('navigate', ...)` calls `router.reload({ only: ['installed', 'nav'] })` when `event.detail.type === 'history'` |
| C2 | CONFIRMED | `resources/js/pages/products/show.dom.test.ts @77e30681` - `toHaveBeenCalledTimes(1)` and `toHaveBeenCalledWith({ only: ['installed', 'nav'] })` after a `history` event; passed |
| C3 | CONFIRMED | `resources/js/pages/products/show.dom.test.ts @77e30681` - `reload` not called after `initial` and `visit`; passed |
| C4 | CONFIRMED | `resources/js/pages/products/show.dom.test.ts @77e30681` - `navigate` listener count is 1 while mounted, 0 after `app.unmount()`; passed. The page stops it at `show.vue:511 @77e30681` |
| C5 | UNVERIFIABLE | tagged [unverified] |
| C6 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Tests run: `npm test -- resources/js/pages/products/show.dom.test.ts` (3 passed). `npm run typecheck` and ESLint on the two changed files reported no errors.
- The tests replace Inertia's router with a fake. That the real one sends `type: "history"` on Back, after the page is swapped in, was read in the installed `@inertiajs/core` 3.11.0 (`dist/index.js:1981` and `:2065`), not run in a browser.
- The claim's opening line points at an item left as still broken by the `remedy.md` run of OL-2612-050. That file lists only F1, as FIXED; the browser Back item is not written down in it.
