## Audit of OL-2612-029 - perf(expressions): re-run an expression only when a key it read changes

**Audited:** 2026-12-21
**Commit:** c89395b1867a94a91ed4ebd1ffe8690075797ae3 (HEAD at audit time is the same commit, so @c89395b1 and @HEAD are one tree)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/composables/useExpressionEngine.ts:270 @c89395b1` - `if (reads !== null && !readsChanged(reads, raw)) return;` precedes the `evaluate()` call at :274; same at @HEAD |
| C2 | CONFIRMED | `useExpressionEngine.ts:274 @c89395b1` - `evaluate(ast, recorder.context(buildContext(raw)))`; `buildContext` imported from `@/lib/expression-engine/engine.mjs` at :24; same at @HEAD |
| C3 | CONFIRMED | `useExpressionEngine.ts:98-100 @c89395b1` - `read()` builds `${ns}${prop}` and calls `exact(key)`, which stores `raw[key]` (:90); ns is `c:`/`t:` from the root proxy (:140-141) and `c:<name>:` at depth 2 (:105); same at @HEAD |
| C4 | CONFIRMED | `useExpressionEngine.ts:103-104 @c89395b1` - at depth 1, `if (value === undefined) prefix(\`${key}:\`)`; same at @HEAD |
| C5 | CONFIRMED | `useExpressionEngine.ts:113-115 @c89395b1` - a non-string `get` prop calls `prefix(ns)`; `ownKeys` calls `prefix(ns)` at :129-131; same at @HEAD |
| C6 | CONFIRMED | `useExpressionEngine.ts:145-147 @c89395b1` - root `ownKeys` sets `reads.everything = true`; `readsChanged()` returns true on `reads.everything` at :69; same at @HEAD |
| C7 | CONFIRMED | `useExpressionEngine.ts:282-289 @c89395b1` - in `finally`, `reads.exact.set(dataKey, toRaw(data.value)?.[dataKey])`; same at @HEAD |
| C8 | CONFIRMED | `useExpressionEngine.test.ts:80-87 @c89395b1` - writes only `chat.*` keys, `expect(evaluations).not.toHaveBeenCalled()`; ran `npx vitest run resources/js/composables/useExpressionEngine.test.ts`: 8 passed |
| C9 | CONFIRMED | `useExpressionEngine.test.ts:112-120 @c89395b1` - `c:goal` is `'0'`, then `'1'` after `c:kofi:donations_received: '4'`; passed |
| C10 | CONFIRMED | `useExpressionEngine.test.ts:122-132 @c89395b1` - `c[c.pick]` gives `'1'`, `'2'` after `c:pick: 'b'`, `'7'` after `c:b: '7'`; passed |
| C11 | CONFIRMED | `useExpressionEngine.test.ts:134-145 @c89395b1` - deletes `c:score`, expects `c:shown` `''`; passed |
| C12 | CONFIRMED | `useExpressionEngine.test.ts:147-155 @c89395b1` - writes `c:doubled: '99'`, expects `'6'`; passed |
| C13 | CONFIRMED | `useExpressionEngine.test.ts:166-176 @c89395b1` - `c:bonus` 2 -> 4 moves `c:total` to `'7'` and `c:shown` to `'70'`; passed |
| C14 | CONFIRMED | `resources/js/lib/expression-engine/engine.mjs:259-260 @c89395b1` - grep for `Date.now`, `Math.random`, `performance.now`, `new Date(` in that file hits only `now` and `now_ms`; `containsNowCall()` (:342) checks `TIME_FUNCTIONS = {now, now_ms}` (:335), and `registerExpression()` sends a true result to the tickFrame branch with no watcher (`useExpressionEngine.ts:232-241`); same at @HEAD |
| C15 | UNVERIFIABLE | tagged [unverified] (fail-first run against the pre-change tree) |
| C16 | UNVERIFIABLE | tagged [unverified] (mutant runs) |
| C17 | UNVERIFIABLE | tagged [unverified] (Chrome measurement) |
| C18 | UNVERIFIABLE | tagged [unverified] (Chrome measurement) |
| C19 | UNVERIFIABLE | tagged [unverified] (run in a browser on demo frames) |

### Surface
Complete. `git show --stat` lists two paths beyond the claim file and `changelog-2026-12.md`, and Surface lists both.

Unchanged: `tickFrame()` (`useExpressionEngine.ts:182-207 @c89395b1`) is outside both diff hunks and still calls `buildContext(data.value)`. `engine.mjs` and `OverlayRenderer.vue` are not in the diff.

### Findings
None.

### Notes
- The watcher now tracks only the `data` ref and reads through `toRaw()`, so a write that edits `data.value` in place would no longer re-run a data-dependent expression. That assumption is recorded in the code comment at `useExpressionEngine.ts:259 @c89395b1`, not in the claim. Every `data.value` write in `OverlayRenderer.vue @c89395b1` replaces the object (the slot helpers build a new `next`), so nothing breaks today.
- Edge case, found by reading the code and not run: when a first-level key holds `null` (`c:x: null`), C4 records no `c:x:` prefix. A `c:x:y` that arrives later changes `c.x.y` under `buildContext()`, but the expression is skipped. C4 says "undefined" and is accurate. Control values are strings in practice.
- C14's routing is done by `registerExpression()` acting on the result of `containsNowCall()`, not by `containsNowCall()` itself. This is a wording point only.
