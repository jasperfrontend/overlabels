## OL-2612-046 - feat(checkin): zoom the globe out so more names fit on screen

**Shipped:** 2026-12-26
**Commit:** `git log --grep=OL-2612-046` finds this record; the work is in `4010fdd4`, `7373a167` and `34c5a921`

### Surface
- `resources/js/globe/checkinGlobe.ts` - `--globe-zoom`, `applyZoom()`, names through `nameAlpha()`
- `resources/js/globe/facing.ts` - `nameAlpha()`
- `resources/js/globe/facing.test.ts` - three tests for `nameAlpha()`
- `resources/js/pages/products/design.vue` - the text above the personal group
- `resources/recipes/chat-checkin/globe.md` - the `zoom` control and its CSS
- `resources/recipes/chat-checkin/manifest.json` - version 2, its changelog entry, `zoom` in the designer, the FAQ
- `tests/Feature/ChatCheckinDesignerBackfillTest.php` - compares against the CSS without the zoom lines
- `tests/Feature/ChatCheckinLandTonesUpgradeTest.php` - the same
- `tests/Feature/ProductInstallTest.php` - `zoom` in the expected controls

### Claims
- **C1** [code] `checkinGlobe.ts` reads `--globe-zoom` with a default of 100 and sets `camera.zoom` to that value, clamped to 25 to 200, divided by 100, at mount and when the value changes.
- **C2** [code] `globe.md` declares a number control `zoom` with value 100, min 50, max 150 and step 5, and its CSS passes it to `--globe-zoom`.
- **C3** [code] The manifest is version 2, and `zoom` is in the personal designer group and in no preset.
- **C4** [code] At a zoom of 100 or more `nameAlpha()` depends only on `turn`, fading from 0.4 to 0.6 as before.
- **C5** [code] At a zoom of 70 or less `nameAlpha()` returns 1 for a pin whose cosine to the line of sight is 0.2 or more, whatever its `turn`.
- **C6** [code] `design.vue` starts the personal group's text with the zoom sentence only when the overlay has a `zoom` control.
- **C7** [test] `facing.test.ts` `describe('nameAlpha')` passes.
- **C8** [test] `ProductInstallTest` `it creates the globe overlay with its designer controls on install` lists `zoom`.
- **C9** [test] `ChatCheckinLandTonesUpgradeTest` and `ChatCheckinDesignerBackfillTest` compare the migrations' output with a fresh install's CSS minus the two zoom lines.
- **C10** [unverified] Locally in Chrome a version 1 install was updated from the product page and kept its settings, and at zoom 70 with 25 sample pins the visible pins had names.

### Unchanged
- `ProductUpgrade` is what moves an existing install to version 2. It is not in the diff.
- `face()` in `checkinGlobe.ts` turns and tips the same globe the zoom resizes; it is not in the diff.
- The migrations that upgraded older globes, compared against in C9, are not in the diff.

### Risk
On deploy `recipes:sync` meets version 2 for the first time and dispatches `AnnounceProductVersion`, which
notifies the streamers who use Chat Checkin. A zoomed-out globe shows more names, so names of pins that
are close together overlap more.
