## Audit of OL-2612-031 - perf(overlay): keep the overlay data a shallowRef

**Audited:** 2026-12-21
**Commit:** 3f433e67779cd3eb3ccfc9ccbd62bcaf3b557c9a (HEAD is this commit)

**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/components/OverlayRenderer.vue:161 @3f433e67` - `const data = shallowRef<Record<string, any>>();`; `shallowRef` imported at `:34 @3f433e67` |
| C2 | CONFIRMED | Grep of `OverlayRenderer.vue @3f433e67` for `data.value[...] =`, `data.value.x =`, `delete data`, `Object.assign(` finds only whole-object assignments (e.g. `:525`, `:1605`, `:1621`, `:1798`); the deletes at `:1388`, `:2226`, `:2271` act on copies (`dataForEncodedPass`, `next = { ...data.value }`). `resources/js/composables/useExpressionEngine.ts:203,251,279 @3f433e67` replace the object; it is the only non-test composable that touches `data.value`. The `with*Slots` helpers in `utils/` build a fresh `next` object and do not mutate their input |
| C3 | CONFIRMED | `OverlayRenderer.vue:725-731 @3f433e67` - `watch(data, ..., { flush: 'post' })` calling `cssApplier.applyAll(newData)`; no `deep` |
| C4 | CONFIRMED | `OverlayRenderer.vue:1624 @3f433e67` is the file's only `deep:` option, on the watcher whose source is `() => ({ ...eventStore.tags })` (`:1609-1610`) |
| C5 | CONFIRMED | `OverlayRenderer.template.dom.test.ts:111-118 @3f433e67` - mounts, sends `control('title', 'Strike lane')`, asserts `isReactive(state.data)` is `false`. `npm test -- resources/js/components/OverlayRenderer.template.dom.test.ts`: 3 passed |
| C6 | CONFIRMED | `OverlayRenderer.template.dom.test.ts:121-126 @3f433e67` - waits for `.title` text to be `Strike lane` after a `control.updated` for `title`; passed in the same run |
| C7 | UNVERIFIABLE | tagged [unverified] (fail-first run against a prior tree) |
| C8 | UNVERIFIABLE | tagged [unverified] (Chrome measurement) |
| C9 | UNVERIFIABLE | tagged [unverified] (Chrome observation) |

### Surface
Complete.

### Findings
None.

### Notes
- C6's test predates this commit; only C5's test is new, which matches Surface ("one new test").
- Unchanged lines confirmed: `useExpressionEngine.ts` and `utils/templateMemo.ts` are not in `git show --stat 3f433e67`, and the `OverlayRenderer.vue` hunks touch only the `vue` import and the `data` declaration.
