## OL-2612-034 - fix(overlay): the held-voice alert test asserts the voice waits its delay

Remedies OL-2612-033 audit F1.

**Shipped:** 2026-12-22
**Commit:** `git log --grep=OL-2612-034`

### Surface
- `resources/js/components/OverlayRenderer.alerts.dom.test.ts` - "holds a voice that arrives while its alert waits, and plays it its delay after the alert shows" now gives the second alert its own name, records when it shows, and asserts the gap to the voice playing
- `docs/changelog/claims/2026/12/OL-2612-033/remedy.md` - new file

### Claims
- **C1** [test] `OverlayRenderer.alerts.dom.test.ts` "holds a voice that arrives while its alert waits, and plays it its delay after the alert shows" asserts that the voice of an alert with `tts_delay_ms: 200` plays at least 150 ms after that alert is seen on screen (corrects OL-2612-033 C7, audit F1).
- **C2** [unverified] With `markTtsShown()` in `useOverlayAlerts.ts` changed to call `scheduleTts(entry.audioUrl, 0)`, that test failed on the C1 assertion (gap -1 ms) and the other nine in the file passed; with the line restored, all ten passed in three runs.

### Unchanged
- `useOverlayAlerts.ts`, where `markTtsShown()` and `scheduleTts()` apply `tts_delay_ms`, is not in the diff; the C2 break was reverted before commit.
