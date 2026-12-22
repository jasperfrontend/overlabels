## OL-2612-035 - refactor(overlay): timer and random controls move into useTickingControls

**Shipped:** 2026-12-22
**Commit:** `git log --grep=OL-2612-035`

### Surface
- `resources/js/composables/useTickingControls.ts` - new file: `useTickingControls(data)`, holding `timerStates`, `timerIntervals`, `randomConfigs`, `randomIntervals`, `randomInt`, `startRandomTick`, `stopRandomTick`, `computeTimerSeconds`, `startTimerTick`, `stopTimerTick` moved from the renderer, plus new `destroy`, `hasTimer`, `isRandom`
- `resources/js/components/OverlayRenderer.vue` - the same 102 lines removed and replaced by `const ticking = useTickingControls(data)` and a destructure of the four start/stop functions; the two `onUnmounted` stop loops replaced by `ticking.destroy()`; `randomIntervals[event.key]` in `handleControlUpdated` replaced by `ticking.isRandom(event.key)`; `countdownKey in timerStates.value` in `handleListUpdated` replaced by `ticking.hasTimer(countdownKey)`; the import
- `resources/js/components/OverlayRenderer.ticking.dom.test.ts` - new file

### Claims
- **C1** [code] The ten moved declarations in `useTickingControls.ts` are the renderer's former lines 455-556 unchanged except for two spaces of indentation.
- **C2** [code] `destroy()` runs `stopTimerTick` on every key of `timerIntervals` and then `stopRandomTick` on every key of `randomIntervals`, the two loops it replaces in `onUnmounted`.
- **C3** [code] `isRandom(key)` returns `Boolean(randomIntervals[key])` and `hasTimer(key)` returns `key in timerStates.value`, the two expressions they replace.
- **C4** [code] The renderer calls `useTickingControls(data)` with its `data` shallowRef, and every other call site of `startTimerTick`, `stopTimerTick`, `startRandomTick` and `stopRandomTick` is unchanged.
- **C5** [test] `OverlayRenderer.ticking.dom.test.ts` mounts the real renderer with `setInterval`, `clearInterval` and `Date` faked and asserts: a running count-up from its start and offset, marked running, advancing with the clock; a countdown reaching 0 and staying there; a paused timer at its offset, marked not running, with no 250 ms interval started; a count-to reaching 0 with one interval fewer afterwards; a timer started, advanced and paused from `.control.updated`; a List countdown from `.list.updated` counting down and blanking when `expires_at` is null.
- **C6** [test] The same file asserts a random control rolls in its range at load and calls `Math.random` once per interval, rolls inside a range given as `min > max`, starts from a `.control.updated` `random_state` and stops rolling when a plain value replaces it, and that no random roll happens after unmount.
- **C7** [unverified] Against the renderer before this change all ten tests passed, and eight deliberate breaks (count-to never clearing its interval, a countdown below 0, a paused timer ticking, the range swap removed, a plain value not stopping the roll, unmount not stopping random controls, the List countdown not blanked, a broadcast timer ignored) each failed exactly one test.
- **C8** [unverified] Against the final code, breaks of `isRandom`, of `destroy()`'s random loop and of the count-to interval clear each failed one test.
- **C9** [unverified] On the local dev build, in the Follower Bowling demo frame, a count-up, a count-to and a random control started through `ticking` counted, reached 0 and rolled all six values of 1-6; `stopRandomTick` stopped the roll and `stopTimerTick` set `:running` to `0`.

### Unchanged
- `timerStates` keeps a key after `stopTimerTick`, so `hasTimer` stays true for it; this was already so for `countdownKey in timerStates.value`.
- `stopTimerTick` still writes `:running` `0` into the data on unmount.
