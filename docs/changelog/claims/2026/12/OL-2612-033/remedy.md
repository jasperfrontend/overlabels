## Remedy of OL-2612-033 - refactor(overlay): alerts move out of the renderer into useOverlayAlerts; two alert fixes

**Remedied:** 2026-12-22
**Claim:** OL-2612-034

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `OverlayRenderer.alerts.dom.test.ts` "holds a voice ... plays it its delay after the alert shows" now asserts the voice plays at least 150 ms after the second alert shows; failed (gap -1 ms) with `markTtsShown()` scheduling at 0, then passed with the code restored |
