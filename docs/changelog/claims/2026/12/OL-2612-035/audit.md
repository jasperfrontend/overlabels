## Audit of OL-2612-035 - refactor(overlay): timer and random controls move into useTickingControls

**Audited:** 2026-12-22
**Commit:** fd752dff
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/components/OverlayRenderer.vue:455-556 @fd752dff~1` vs `resources/js/composables/useTickingControls.ts:10-111 @fd752dff` with two leading spaces stripped: `diff` reports no difference. Same at @HEAD (HEAD is fd752dff) |
| C2 | CONFIRMED | `useTickingControls.ts:114-121 @fd752dff` - loops `Object.keys(timerIntervals)` calling `stopTimerTick`, then `Object.keys(randomIntervals)` calling `stopRandomTick`; these match the two loops removed from `onUnmounted` (`OverlayRenderer.vue:1301-1306 @fd752dff~1`), replaced by `ticking.destroy()` at `OverlayRenderer.vue:1203 @fd752dff` |
| C3 | CONFIRMED | `useTickingControls.ts:129` `hasTimer: (key) => key in timerStates.value`, `:131` `isRandom: (key) => Boolean(randomIntervals[key])` @fd752dff; they replace `randomIntervals[event.key]` (now `OverlayRenderer.vue:1336`) and `countdownKey in timerStates.value` (now `:1567`) @fd752dff |
| C4 | CONFIRMED | `OverlayRenderer.vue:133 @fd752dff` `const data = shallowRef<...>()`, `:457` `useTickingControls(data)`. Call sites at `:1094, 1101, 1328, 1332, 1337, 1569, 1578 @fd752dff` match `:1192, 1199, 1431, 1435, 1440, 1672, 1681 @fd752dff~1` and are not in the diff hunks. No remaining reference to `timerStates`/`timerIntervals`/`randomIntervals` in the renderer @fd752dff |
| C5 | CONFIRMED | `OverlayRenderer.ticking.dom.test.ts:65` fakes `setInterval`, `clearInterval`, `Date`; tests at `:110` (count-up 15 then 17, running `1`), `:121` (countdown 3, 1, 0), `:132` (offset 42, running `0`, no 250 ms `setInterval` call), `:146` (count-to 0, `getTimerCount()` one fewer), `:160` (broadcast start, advance, pause), `:179` (List countdown 4, 3, blank on `expires_at: null`). `npm test -- resources/js/components/OverlayRenderer.ticking.dom.test.ts`: 10 passed |
| C6 | CONFIRMED | Same file: `:204` (value in 1-6 at load, 3 `Math.random` calls in 1500 ms at interval 500), `:216` (`min: 6, max: 1`, random 0 renders `1`), `:224` (broadcast `random_state` rolls 20, plain `value: '7'` stops `Math.random` calls), `:241` (no `Math.random` call after `app.unmount()`). Passed in the same run |
| C7 | UNVERIFIABLE | tagged [unverified]; fail-first runs against a tree no longer present |
| C8 | UNVERIFIABLE | tagged [unverified]; deliberate-break runs |
| C9 | UNVERIFIABLE | tagged [unverified]; manual check in a browser |

### Surface
Complete.

### Findings
None.

### Notes
- The test at `OverlayRenderer.ticking.dom.test.ts:241 @fd752dff` is titled "stops every timer and random interval" but asserts only that `Math.random` is not called after unmount. Removing `destroy()`'s timer loop would not fail it. C6 and C8 claim only the random half, so this is not a finding. The prose changelog's "everything stopping on unmount" says more than the test does.
- C1's "two spaces of indentation" does not apply to blank lines, which stay unindented in the new file. The diff shows no difference either way.
- Both Unchanged lines hold @fd752dff: `stopTimerTick` (`useTickingControls.ts:103-111`) never deletes from `timerStates`, and it writes `c:<key>:running` `'0'`, which `destroy()` reaches on unmount.
- No later commit touches these paths: `git diff --stat fd752dff HEAD` is empty.
