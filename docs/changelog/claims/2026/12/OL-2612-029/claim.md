## OL-2612-029 - perf(expressions): re-run an expression only when a key it read changes

**Shipped:** 2026-12-21
**Commit:** `git log --grep=OL-2612-029`

### Surface
- `resources/js/composables/useExpressionEngine.ts` - read tracking (`ReadSet`, `entriesUnder()`, `readsChanged()`, `createReadRecorder()`); the data-dependent `watchEffect` in `registerExpression()` skips a write that changed nothing the expression read
- `resources/js/composables/useExpressionEngine.test.ts` - new file

### Claims
- **C1** [code] The data-dependent `watchEffect` in `useExpressionEngine().registerExpression()` returns without calling `evaluate()` when `readsChanged(reads, raw)` is false.
- **C2** [code] That watcher passes `evaluate()` the context `buildContext(raw)` from `@/lib/expression-engine/engine.mjs`, wrapped by `createReadRecorder(raw).context()`.
- **C3** [code] `createReadRecorder()` records a property read on the `c` or `t` namespace as its data key (`c:x`, `c:ns:y`) together with the raw value at that key.
- **C4** [code] A first-level name that reads as `undefined` also records the prefix `<key>:`.
- **C5** [code] `ownKeys` or a symbol-keyed `get` on a namespace proxy records that namespace's whole prefix.
- **C6** [code] `ownKeys` on the root context proxy sets `everything`, and `readsChanged()` returns true for a read set with `everything` set.
- **C7** [code] After every evaluation, including one that throws, the expression's own output key is recorded at the value it holds in `data`.
- **C8** [test] `useExpressionEngine.test.ts` "re-runs nothing when only keys no expression names change" asserts `evaluate` is not called when only `chat.*` keys change.
- **C9** [test] "picks up a namespaced control that did not exist when it first ran" asserts `c.kofi.donations_received >= 3` turns `1` once `c:kofi:donations_received` arrives.
- **C10** [test] "follows a key chosen at runtime to the new key" asserts `c[c.pick]` follows `c:pick` to `c:b` and then picks up a change to `c:b`.
- **C11** [test] "notices a key being removed" asserts the result becomes `''` when `c:score` is deleted.
- **C12** [test] "puts its result back when something overwrites it" asserts an overwritten `c:doubled` is restored to `6`.
- **C13** [test] "updates an expression that reads another expression" asserts `c.total * 10` follows a change to an input of `c.total`.
- **C14** [code] `now` and `now_ms` are the only functions in `engine.mjs` that read `Date.now()`, `Math.random()` or `performance.now()`, and `containsNowCall()` routes expressions calling them to `tickFrame()` rather than to the watcher.
- **C15** [unverified] C8 failed against the pre-change tree, with 2 evaluations.
- **C16** [unverified] Each of three mutants (no prefix for an absent first-level name, watched keys frozen after the first run, own output key not recorded) failed exactly one test in `useExpressionEngine.test.ts`.
- **C17** [unverified] Measured in Chrome on the local dev build's demo frames, cost of one `data` write: Follower Bowling 2.4 ms before, 0.49 ms after; Follower Bowling with a 50-message chat window added 19.5 ms before, 1.55 ms after; Chat Tower with 50 blocks 4.4 ms before, 1.6 ms after.
- **C18** [unverified] On the same build, Follower Bowling with a 50-message chat window idled at 38 fps before and 60 fps after.
- **C19** [unverified] After five rounds of writes to every numeric control, every data-dependent expression in the Chat Tower demo (6) and the Follower Bowling demo (19) equalled a fresh `evaluate()` over `buildContext()` of the same data.

### Unchanged
- Time-dependent expressions are still evaluated by `tickFrame()` on every animation frame through `buildContext(data.value)`, which still walks every key; `tickFrame()` is not in the diff.
- `engine.mjs` (`buildContext`, `evaluate`), which the Node sidecar also imports, is not in the diff.
- `OverlayRenderer.vue`, which owns the `data` ref and every other writer to it, including the template recompile and morphdom on each write, is not in the diff.

### Risk
An expression now refreshes only when a key it read changes. A result that depended on anything
else would stop refreshing on unrelated writes; C14 is the claim that no such function exists.
