## OL-2612-031 - perf(overlay): keep the overlay data a shallowRef

**Shipped:** 2026-12-21
**Commit:** `git log --grep=OL-2612-031`

### Surface
- `resources/js/components/OverlayRenderer.vue` - `data` is declared `shallowRef<Record<string, any>>()` instead of `ref<Record<string, any> | undefined>(undefined)`, with a comment stating that a change reaches the screen only by replacing the whole object; `shallowRef` added to the `vue` import
- `resources/js/components/OverlayRenderer.template.dom.test.ts` - one new test, `isReactive` added to the `vue` import

### Claims
- **C1** [code] `OverlayRenderer.vue` declares `const data = shallowRef<Record<string, any>>();`.
- **C2** [code] No code in `OverlayRenderer.vue` or `resources/js/composables/*.ts` assigns to a key of `data.value`, deletes one, or calls `Object.assign(data.value, ...)`.
- **C3** [code] The `watch(data, ...)` that calls `cssApplier.applyAll()` passes no `deep` option.
- **C4** [code] The one `{ deep: true }` watcher in `OverlayRenderer.vue` watches `eventStore.tags`, not `data`.
- **C5** [test] `OverlayRenderer.template.dom.test.ts` "keeps the overlay data a plain object, not a deep reactive proxy" asserts `isReactive()` is false for the mounted renderer's `data` after a `control.updated` broadcast.
- **C6** [test] The same file's "renders the new value when a control the template shows changes" asserts a `control.updated` for `c:title` still reaches the rendered `.title` element.
- **C7** [unverified] C5 failed against the deep `ref` before the change (`expected true to be false`).
- **C8** [unverified] Measured in Chrome on the local dev build's demo frames, cost of one `data` write: Follower Bowling 0.094 ms before, 0.028 ms after; Follower Bowling with a 50-message chat window added 0.73 ms before, 0.023 ms after; Chat Tower with 50 blocks 0.63 ms before, 0.040 ms after.
- **C9** [unverified] On the same build, `compiledHtml` equalled a fresh pass in 196 checks on Follower Bowling and 133 on Chat Tower, and the product page demo of Follower Bowling played four throws.

### Unchanged
- Every writer of `data` in `OverlayRenderer.vue` and `useExpressionEngine.ts` is not in the diff.
- `utils/templateMemo.ts` and `composables/useExpressionEngine.ts` are not in the diff.

### Risk
Vue no longer sees a change made inside `data` without replacing it. C2 is the claim that no such
change exists today; a future one would not reach the screen.
