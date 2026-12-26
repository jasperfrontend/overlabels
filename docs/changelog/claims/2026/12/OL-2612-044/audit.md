## Audit of OL-2612-044 - feat(designer): changes show the moment you make them, and your location shows on the globe

**Audited:** 2026-12-26
**Commit:** 6073c558, e95ea5be, 5358c68c, 89141515 (audited as one diff, `a27e81ae..89141515`; 89141515 carries the trailer, the claim's Commit line names the other three). HEAD is 89141515, so every line below reads the same at both.
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Events/ControlValueUpdated.php:80,82,100 @89141515` - `bool $now = false`, assigned to `$this->now`, returned by `shouldBroadcastNow()` |
| C2 | CONFIRMED | `app/Events/ControlValueUpdated.php:17 @89141515` - `implements ShouldBroadcast, ShouldRescue` |
| C3 | CONFIRMED | `OverlayControlController.php:588-600`, `ProductController.php:506-518`, `SavedChatPresetController.php:73-85 @89141515` pass `true` as the eleventh argument; every other `ControlValueUpdated::dispatch(` in `app/` passes ten arguments or fewer |
| C4 | CONFIRMED | `php artisan test --filter=ControlBroadcastNowTest`: passed. `tests/Feature/ControlBroadcastNowTest.php:41 @89141515` asserts the dispatched event's `shouldBroadcastNow()` is true |
| C5 | CONFIRMED | Same run, passed. `ControlBroadcastNowTest.php:44-50 @89141515` dispatches without `$now` and asserts one queued job |
| C6 | CONFIRMED | Same run, passed. `ControlBroadcastNowTest.php:52-73 @89141515` - the default broadcaster throws `BroadcastException`; asserts 200 and the stored value `bye` |
| C7 | CONFIRMED | `config/deploy.yml:115 @89141515` - `--queue=alerts,default ... --sleep=0.1`; the installed `Worker::sleep()` handles a value under 1 with `usleep()` |
| C8 | CONFIRMED | `resources/js/pages/products/design.vue:750-755 @89141515` - keeps only keys whose `appliedCount` equals the count read before the write |
| C9 | CONFIRMED | `design.vue:290,296,384,390 @89141515` - `veilBundle()` before each POST, `unveil()` in each `catch` |
| C10 | CONFIRMED | `design.vue:655,672,687 @89141515` - the watch exists only when `showsHome`; the only request is a GET to `/api/checkin/resolve`, which stores no checkin |
| C11 | CONFIRMED | `design.vue:662-685,1067 @89141515` - exact text matches; the 404 answer's `reply` is shown on a miss (`CheckinResolveController.php @89141515`) |
| C12 | CONFIRMED | `resources/js/components/OverlayRenderer.vue:931-934,1526 @89141515` |
| C13 | CONFIRMED | `OverlayRenderer.vue:595-603,1525-1546 @89141515` - `previewHome` is appended to the array passed to `instance.update()`; `handleCheckinHome()` does not assign `data.value` |
| C14 | CONFIRMED | `resources/js/globe/checkinGlobe.ts:99,101,466-474,503-506 @89141515`; shortest way from `spinToFace()` in `facing.ts` |
| C15 | CONFIRMED | `npm test -- resources/js/globe/facing.test.ts`: 7 passed. Asserts x is 0, z is positive and the turn is at most pi, for seven longitudes and five starting spins |
| C16 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** [record] reverses an earlier claim without citing it - C9 moves the veil of a preset or saved look to before the request (`resources/js/pages/products/design.vue:290,384 @89141515`), and `adoptValues()` no longer calls `expectInFrame()`. OL-2609-120 C6 records "`expectInFrame()` is called only after the write's promise resolved: inside the `try` of `writeControl()` after `remember()`, and inside the `try` of `applyPreset()`", and OL-2609-121 C15 records that `adoptValues()` "calls `expectInFrame()`". Restate C9 in a new claim that cites both; no code has to change.

### Notes
- OL-2611-014's Unchanged line "one write still reaches the preview through the queue" is superseded by C1 and C3 here.
- `face()` always starts its tilt from the CSS value (`checkinGlobe.ts:470 @89141515`), so a second location saved while the globe is still tipped to the first makes the tilt jump back to the CSS value before it turns. Designer preview only.
- `ShouldRescue` also applies to queued dispatches, but there `BroadcastManager::queue()` rescues only the push onto the queue; the worker's retries are unaffected.
- Also run, all passing: `WorkerRestartTest` (1), `--filter=CheckinResolve` (12), the full `npm test` (1059), `npm run typecheck`.
