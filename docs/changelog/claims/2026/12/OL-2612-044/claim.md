## OL-2612-044 - feat(designer): changes show the moment you make them, and your location shows on the globe

**Shipped:** 2026-12-26
**Commit:** `git log --grep=OL-2612-044` finds this record, which also carries the test's `DatabaseTransactions` line; the rest of the work is in `6073c558`, `e95ea5be` and `5358c68c`

### Surface
- `app/Events/ControlValueUpdated.php` - `$now`, `shouldBroadcastNow()`, `ShouldRescue`
- `app/Http/Controllers/OverlayControlController.php` - `broadcastUpdate()` passes `$now`
- `app/Http/Controllers/ProductController.php` - `applyPreset()` passes `$now`
- `app/Http/Controllers/SavedChatPresetController.php` - `apply()` passes `$now`
- `config/deploy.yml` - queue role `--sleep=0.1`
- `resources/js/components/OverlayRenderer.vue` - `handleCheckinHome()`, `previewHome`, the globe slot's update
- `resources/js/globe/checkinGlobe.ts` - `face()`, the larger home pin
- `resources/js/globe/facing.ts` - new file, `spinToFace()`
- `resources/js/globe/facing.test.ts` - new file
- `resources/js/pages/products/design.vue` - veil counting and bundle veil; the location lookup and its note
- `resources/js/utils/checkinSlots.ts` - `CheckinPin.home`
- `tests/Feature/ControlBroadcastNowTest.php` - new file, three tests

### Claims
- **C1** [code] `ControlValueUpdated::shouldBroadcastNow()` returns the constructor argument `$now`, which defaults to false.
- **C2** [code] `ControlValueUpdated` implements `ShouldRescue`.
- **C3** [code] `OverlayControlController::broadcastUpdate()`, `ProductController::applyPreset()` and `SavedChatPresetController::apply()` pass `$now` as true, and no other dispatch of the event does.
- **C4** [test] `ControlBroadcastNowTest` `broadcasts a hand-made change without waiting for the queue` passes.
- **C5** [test] `ControlBroadcastNowTest` `queues every other change` passes.
- **C6** [test] `ControlBroadcastNowTest` `keeps the save when the live connection is down` asserts a 200 and the stored value with a broadcaster that throws.
- **C7** [code] The `queue:work --queue=alerts,default` command in `config/deploy.yml` has `--sleep=0.1`.
- **C8** [code] In `design.vue`, `expectInFrame()` veils only the keys the frame has not reported since the write was sent.
- **C9** [code] `applyPreset()` and `applySaved()` veil the bundle's keys before the request and unveil them when it fails.
- **C10** [code] `design.vue` looks the saved `hometown` value up through `/api/checkin/resolve` only when the page's extras include `sample_checkins` and the product has a `hometown` control, and makes no check-in.
- **C11** [code] Under that field `design.vue` shows `Found <label>. This pin is only shown in the preview. To show it on your stream, !checkin yourself in your chat!`, or the endpoint's `reply` when nothing is found.
- **C12** [code] `OverlayRenderer.vue` listens for `handleCheckinHome` only when `props.sample` is set, and it ignores a message whose source is not `window.parent`.
- **C13** [code] The home pin is added to the pins handed to the globe only; the overlay's `checkins.*` data is not written.
- **C14** [code] `face()` turns the shortest way to the longitude, tips to the latitude minus 18 degrees, holds for 5 seconds and returns to the CSS tilt.
- **C15** [test] `facing.test.ts` asserts that `spinToFace()` brings a longitude to the front with at most half a turn.
- **C16** [unverified] Locally in Chrome a preset's veil was up for about 1.4 seconds, and Rotterdam and Auckland came to the front of the preview globe. Nothing was timed on prod.

### Unchanged
- `OverlayControlController::store()` and `update()` dispatch the same event themselves for a saved formula. Neither passes `$now`.
- The Twitch event lanes in `config/deploy.yml` are workers like the one in C7; their `--sleep=1` is not in the diff.
- The lookup in C10 uses `/api/checkin/resolve`, the resolver's public endpoint. It and `BotCheckinController` are not in the diff.

### Risk
A broadcast of a control that is still waiting in the queue can arrive after a later hand-made change
of the same control, and the overlay then shows the older value until the next change. If Reverb hangs
rather than refuses, a save waits until the HTTP client gives up. Applying a look sends all of its
broadcasts inside one request.
