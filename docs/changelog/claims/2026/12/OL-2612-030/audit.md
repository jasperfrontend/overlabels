## Audit of OL-2612-030 - perf(overlay): skip a template render when nothing it read changed

**Audited:** 2026-12-21
**Commit:** 5f3ed81e611ea3cdfab1230f3177c47f12ad5350
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/utils/templateMemo.ts:99 @5f3ed81e` - returns `last.result` when `last.source === source && last.cacheKey === cacheKey && !readsChanged(...)`, without calling `render`; HEAD is 5f3ed81e |
| C2 | CONFIRMED | `templateMemo.ts:51-53,59-67 @5f3ed81e` - `get`/`has` with a string `prop` call `key(prop)`, which stores `{ present: k in raw, value: raw[k] }` on first read |
| C3 | CONFIRMED | `templateMemo.ts:54-55,59-75 @5f3ed81e` - non-string `get`/`has`, `ownKeys` and `getOwnPropertyDescriptor` call `keySet()`, which stores `Object.keys(raw)` |
| C4 | CONFIRMED | `templateMemo.ts:32-45 @5f3ed81e` - true on `key in raw !== before.present` or `raw[key] !== before.value`, or when `Object.keys(raw)` differs from the recorded set in length or at any index |
| C5 | CONFIRMED | `resources/js/components/OverlayRenderer.vue:681-682 @5f3ed81e` - `const locale = userLocale.value` inside `parseSource()`, cache key `` `${locale}|${encode}` `` |
| C6 | CONFIRMED | `OverlayRenderer.vue:682-684 @5f3ed81e` - memo is called with `toRaw(data.value)`; `processTemplate` and `replaceTagsWithFormatting` receive `current`, the recorder's proxy (`templateMemo.ts:103-104`) |
| C7 | CONFIRMED | `git show 5f3ed81e:` of `useConditionalTemplates.ts`, `tagParser.ts`, `formatters.ts` grepped for `Date.now`, `new Date`, `Math.random`, `performance.now`: only `formatters.ts:242,246` `new Date(seconds * 1000)` / `new Date(trimmed)`, both built from the value, not the clock |
| C8 | CONFIRMED | `OverlayRenderer.template.dom.test.ts:96-106 @5f3ed81e` - 60 `control('clock', ...)` calls, then `expect(templatePasses).toBe(before)`, where a pass is a `replaceTagsWithFormatting` call on the marked template (lines 15-24); passed |
| C9 | CONFIRMED | same file `:108-114 @5f3ed81e` - `control('title', 'Strike lane')`, waits for `.title` text `Strike lane`; passed |
| C10 | CONFIRMED | `templateMemo.test.ts:133-151 @5f3ed81e` - 500 iterations of seeded LCG writes or removals (15%), each `expect(t.html()).toBe(render(TEMPLATE, t.data))`; passed |
| C11 | CONFIRMED | `templateMemo.test.ts:93-100 @5f3ed81e` - `chat.count` deleted, `chat.1.*` written, expects `grace: hi`; passed |
| C12 | CONFIRMED | `templateMemo.test.ts @5f3ed81e` - condition-only key `:77-82`, outer key in loop `:84-89`, item in loop `:102-107`, removed key `:109-116`, `?? default` key `:118-123`, locale cache key `:125-129`; all passed |
| C13 | UNVERIFIABLE | tagged [unverified] (fail-first run against a prior tree) |
| C14 | UNVERIFIABLE | tagged [unverified] (mutation runs) |
| C15 | UNVERIFIABLE | tagged [unverified] (browser measurement) |
| C16 | UNVERIFIABLE | tagged [unverified] (browser measurement) |

Tests run: `npm test -- resources/js/utils/templateMemo.test.ts resources/js/components/OverlayRenderer.template.dom.test.ts` - 2 files, 13 tests, all passed.

### Surface
Complete.

### Findings
None.

### Notes
- HEAD is the shipped commit (5f3ed81e), so no drift to report.
- All four Unchanged lines hold: `renderTemplate.ts` is not in the diff; `compiledCss` returns `cssCompiledStatic` on the fast path (`OverlayRenderer.vue:705-707 @5f3ed81e`); `compiledAlertHtml` calls the two passes directly (`:1360-1388`); the pre-pass and morphdom `watchEffect` are outside the diff hunks.
- The memo, like OL-2612-029, assumes `data.value` is replaced, never edited in place. That is stated at `templateMemo.ts:92 @5f3ed81e`, not in the claim. Every `data.value` write in `OverlayRenderer.vue` and `useExpressionEngine.ts @5f3ed81e` replaces the object.
