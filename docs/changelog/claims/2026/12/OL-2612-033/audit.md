## Audit of OL-2612-033 - refactor(overlay): alerts move out of the renderer into useOverlayAlerts; two alert fixes

**Audited:** 2026-12-22
**Commit:** 4356135cfecff26ee7982e33488baedd24e6fcb1 (the only commit carrying the trailer; it is HEAD, so @4356135 and @HEAD are the same tree)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | I diffed the renderer's removed lines against `useOverlayAlerts.ts @4356135`, both with whitespace stripped. Only the eight listed renames differ (`:124,128,139` `locale.value`; `:170` `container.value`; `:178` `getNodeKey`; `:203` `onDismiss()`; `:261` `token: token`; `:308,499` `includes(slug)`; `:324-325` `emotes.load()`/`emotes.parse(`), plus C5 (`:193-194`, `:210`) and C6 (`:553-564`). Everything else is added wiring: imports, `OverlayAlertsOptions`, the `useConditionalTemplates()` call at `:86`, `loadPayload` and the return object. `QueuedAlert`, `HTML_SAFE_ALERT_FIELDS`, `escapeRegex`, `PendingTtsEntry` and `PENDING_TTS_MAX_AGE_MS` moved to module scope unchanged |
| C2 | CONFIRMED | `OverlayRenderer.vue:832-841 @4356135` passes exactly those eight options |
| C3 | CONFIRMED | `useOverlayAlerts.ts:567-577 @4356135` holds the five lines that were at `OverlayRenderer.vue:1282-1286 @4356135^`. `OverlayRenderer.vue:1052 @4356135` calls `alerts.loadPayload(json)` in that same place, between `compiledCssRaw.value = ...` and `data.value = json.data` |
| C4 | CONFIRMED | `OverlayRenderer.vue:1329` `.alert.triggered` -> `alerts.handleAlertTriggered`, `:1347` `.tts.ready` -> `alerts.handleTtsAudioReady`, `:842` `const currentAlert = alerts.currentAlert` (read by the template at `:28-29`), all @4356135 |
| C5 | CONFIRMED | `useOverlayAlerts.ts:194 @4356135` calls `injectAlertStyle(alertData.css)` unconditionally, and `:208-210` removes `#alert-style`, then `if (!styleString) return;`. Before the change the call sat behind `if (alertData.css)` (`OverlayRenderer.vue:1138 @4356135^`) |
| C6 | CONFIRMED | `useOverlayAlerts.ts:553-564 @4356135` `destroy()` clears the queue, `pendingTts` and `ttsPendingTimer`, and pauses and nulls both players. `OverlayRenderer.vue:1281 @4356135` calls `alerts.destroy()`. Before the change `onUnmounted` called only `alertQueue.clear()` (`OverlayRenderer.vue:1515 @4356135^`) |
| C7 | CONTRADICTED | `OverlayRenderer.alerts.dom.test.ts @4356135`: `npm test -- resources/js/components/OverlayRenderer.alerts.dom.test.ts` gave 10/10 passed. Every listed case is asserted except one. "Played after `tts_delay_ms`" is not checked: the test at `:198-208` asserts only that `played` is empty when the first alert shows (`:205`) and that the voice plays within 2500 ms (`:207`). `played[].at` is recorded (`:49`) but never read. The cases that are asserted: rendered alert, compiled style before own style, head link (`:140-151`); encoding (`:153-165`); alert targeting (`:167-175`); taking turns (`:177-185`); sound on show (`:187-196`); held voice (`:198-205`); voice targeting (`:210-216`); `source_omitted` fetch with slug, token and compiled CSS (`:218-235`) |
| C8 | CONFIRMED | `:239-248` asserts `#alert-style` is null after an alert with no CSS follows one with CSS. `:252-268` asserts no unpaused `FakeAudio` after unmount, and that the delayed `loud.mp3` voice never plays. Both passed in the same run |
| C9 | UNVERIFIABLE | tagged [unverified] (fail-first runs against trees that no longer exist) |
| C10 | UNVERIFIABLE | tagged [unverified] |
| C11 | UNVERIFIABLE | tagged [unverified] (dev-build observation) |

### Surface
Complete.

### Findings
- **F1** test narrower than claim - C7 says `OverlayRenderer.alerts.dom.test.ts` asserts a held voice is "played after `tts_delay_ms`", and the test is named "plays it its delay after the alert shows". But `:198-208 @4356135` only waits up to 2500 ms for the voice to appear in `played` and never compares `played[].at` with the moment the second alert showed. A `scheduleTts()` delay dropped to 0 would still pass. Either assert the gap (`at` minus the second alert's show time >= 200 ms) or restate C7 without the delay.

### Notes
- Unchanged lines hold: `utils/alertQueue.ts` and `utils/alertSources.ts` are not in `git show --stat`. `scheduleTts()` and `injectAlertCompiledStyle()` are byte-identical to the removed renderer code once indentation is ignored.
- The composable calls `useConditionalTemplates()` a second time (`useOverlayAlerts.ts:86`). That function has no state of its own (module-level constants are regexes only), so no behaviour changes.
- `CLAUDE.md:748` still says `OverlayRenderer.vue` early-exits in `handleAlertTriggered()`, and OL-2609-057 C10, OL-2611-011 C1/C8/C9 and OL-2611-012 C3 place these functions in the renderer. The functions now live in `useOverlayAlerts.ts` with the same behaviour. The location is stale, but no rule changed.
- The test run prints happy-dom `NotSupportedError` stack traces for the fake `https://fonts.example/a.css` head link. They are noise and fail nothing.
