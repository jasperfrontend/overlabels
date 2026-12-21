## OL-2612-030 - perf(overlay): skip a template render when nothing it read changed

**Shipped:** 2026-12-21
**Commit:** `git log --grep=OL-2612-030`

### Surface
- `resources/js/utils/templateMemo.ts` - new file: `createTemplateMemo()`, a one-slot memo that records what a render read of the data through a proxy and returns the last result while none of it changed
- `resources/js/utils/templateMemo.test.ts` - new file
- `resources/js/components/OverlayRenderer.vue` - `parseSource()` runs its pass through `htmlPass` (encode true) or `cssPass` (encode false), two `createTemplateMemo()` instances, over `toRaw(data.value)`
- `resources/js/components/OverlayRenderer.template.dom.test.ts` - new file

### Claims
- **C1** [code] `createTemplateMemo()` returns the previous result without calling `render` when the source and cache key equal the previous call's and `readsChanged()` is false.
- **C2** [code] A string `get` or `has` on the recording proxy records that key's presence (`key in raw`) and raw value.
- **C3** [code] `ownKeys`, `getOwnPropertyDescriptor`, and a symbol `get` or `has` on the recording proxy record `Object.keys(raw)` as the key set.
- **C4** [code] `readsChanged()` returns true when a recorded key's presence or value differs, or when a recorded key set differs from `Object.keys(raw)` in length or in any position.
- **C5** [code] `OverlayRenderer.vue` `parseSource()` passes the cache key `` `${locale}|${encode}` ``, with `locale` read from `userLocale.value` on every call.
- **C6** [code] `parseSource()` hands the block engine and the tag pass the memo's recording proxy over `toRaw(data.value)` instead of `data.value`.
- **C7** [code] `processTemplate()` in `useConditionalTemplates.ts`, `replaceTagsWithFormatting()` in `tagParser.ts` and `applyFormatter()` in `formatters.ts` contain no `Date.now`, `new Date()`, `Math.random` or `performance.now`.
- **C8** [test] `OverlayRenderer.template.dom.test.ts` "does not render the template again for a control the template never reads" asserts 60 `control.updated` broadcasts for a key the template does not name cause no tag pass over the template.
- **C9** [test] The same file asserts a `control.updated` for `c:title` puts the new value in the rendered `.title` element.
- **C10** [test] `templateMemo.test.ts` asserts that after each of 500 seeded random writes and removals, the memo returns exactly what a fresh pass over the same data returns.
- **C11** [test] `templateMemo.test.ts` "re-renders when a loop gains an item, with no count key to tell it" asserts a new `chat.1.*` item appears in a foreach when no `chat.count` key exists.
- **C12** [test] `templateMemo.test.ts` asserts a re-render on a change to a condition-only key, an outer key read inside a loop, an item already in a loop, a removed key, a key behind `?? default`, and the cache key (locale).
- **C13** [unverified] C8 failed against the tree before the `parseSource()` change, with 61 passes where 1 was expected.
- **C14** [unverified] With the key-set recording removed from both `ownKeys` and `getOwnPropertyDescriptor`, C10 and C11 failed; with string `get` not recorded, three tests failed.
- **C15** [unverified] Measured in Chrome on the local dev build's demo frames, cost of one `data` write: Follower Bowling 0.40 ms before, 0.094 ms after; Follower Bowling with a 50-message chat window added 1.43 ms before, 0.77 ms after; Chat Tower with 50 blocks 1.6 ms before, 0.63 ms after.
- **C16** [unverified] On the same build, `compiledHtml` equalled a fresh pass in 196 checks on Follower Bowling (four rounds of writes to every numeric control) and 133 checks on Chat Tower (stacks, topples and control writes), with no mismatch.

### Unchanged
- `utils/renderTemplate.ts` `renderTemplateSource()`, the preview's copy of the same two-step pass, is not in the diff and does not use the memo.
- `compiledCss` on the fast path returns `cssCompiledStatic` without calling `parseSource()`; `compileCssBindings()` and `useCssCustomProperties` are not in the diff.
- The alert render `compiledAlertHtml` calls `processTemplate()` and `replaceTagsWithFormatting()` directly and is not in the diff.
- The widget tag pre-pass and the morphdom `watchEffect` in `OverlayRenderer.vue` are not in the diff.

### Risk
A render now repeats only when a key it read changed, or the key set changed after it enumerated.
A template whose output depended on anything else would stop refreshing on unrelated writes; C7 is
the claim that the pass has no such input.
