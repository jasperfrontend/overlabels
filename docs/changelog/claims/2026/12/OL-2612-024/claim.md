## OL-2612-024 - feat(products): Fireworks Overlay for OBS, with a New Year countdown

**Shipped:** 2026-12-20
**Commit:** `git log --grep=OL-2612-024`

### Surface
- `package.json`, `package-lock.json` - `grand-fireworks-js` added, pinned exact at `1.11.1`
- `resources/js/fireworks/fireworksTag.ts` - new file, the `[[[fireworks_show]]]` tag and its placeholder
- `resources/js/fireworks/fireworksSettings.ts` - new file, settings reader, engine options, New Year clock and cues
- `resources/js/fireworks/fireworksShow.ts` - new file, mounts the engine, applies settings, runs the clock
- `resources/js/fireworks/fireworks.test.ts` - new file
- `resources/js/components/OverlayRenderer.vue` - fireworks pre-pass, morphdom guard, lazy chunk, scene step, teardown
- `resources/js/utils/previewScene.ts` - `fireworks.countdown` scene event and `fireworks` step
- `resources/js/welcome/overlayDemo.ts` - a countdown scene plays for `FIREWORKS_COUNTDOWN_MS`
- `resources/recipes/recipe-manifest.schema.json` - `fireworks.countdown` added to the scene event enum and its description
- `resources/recipes/fireworks-overlay/manifest.json` - new file, the product
- `resources/recipes/fireworks-overlay/fireworks.md` - new file, the overlay and its 17 controls
- `app/Services/TemplateDataMapperService.php` - `fireworks_show` in `COMPUTED_TAGS` and rendered as `''`
- `resources/js/components/product-icons/FireworksOverlay.vue` - new file, the product icon
- `resources/js/components/product-icons/registry.ts` - `fireworks-overlay` registered
- `resources/views/welcome/demos/fireworks.blade.php` - new file, includes `_overlay-demo`
- `resources/views/products/page.blade.php`, `resources/views/products/pitch.blade.php`, `resources/views/welcome/products.blade.php` - `fireworks-overlay => fireworks` in each `$demos` map
- `public/products/fireworks-overlay-hero.jpg` - new file, the hero
- `public/llms.txt` - a row in the products table
- `tests/Feature/ProductFireworksOverlayTest.php` - new file
- `tests/Feature/ProductCategoryTest.php`, `tests/Feature/ProductInstallTest.php`, `tests/Feature/ProductBowlingTest.php`, `tests/Feature/ProductTwitchChatTest.php` - product counts and list positions shifted by one
- `tests/Feature/ProductSlugRenameTest.php` - `fireworks-overlay` added to `$bornHyphenated`
- `tests/Feature/ProductDemoTest.php` - the homepage now carries four click-to-start demos

### Claims
- **C1** [code] `replaceFireworksTags()` swaps the literal `[[[fireworks_show]]]` for `<div class="ol-fireworks" data-fireworks-show></div>`, and `OverlayRenderer.vue` runs it only when `sourceUsesFireworks()` is true.
- **C2** [code] `OverlayRenderer.vue` skips child updates of an element with `data-fireworks-show` in `onBeforeElChildrenUpdated`, and `destroyFireworks()` runs in `onUnmounted`.
- **C3** [code] `syncFireworks()` mounts with `{ silent: Boolean(props.demo) }`, and `mountFireworksShow()` forces `sound: false` in the settings it reads when `silent` is set.
- **C4** [code] `mountFireworksShow()` constructs `GrandFireworks` with `container: el`, `mode: 'fullscreen'`, `background: false` and `performance.respectReducedMotion: false`.
- **C5** [code] `readFireworksSettings()` reads `--fw-look`, `--fw-theme`, `--fw-color-1..3`, `--fw-intensity`, `--fw-size`, `--fw-speed`, `--fw-quality`, `--fw-sound`, `--fw-volume`, `--fw-when` and `--fw-after-minutes`, clamps the numbers and falls back to `DEFAULT_SETTINGS` for unknown choices.
- **C6** [code] The look and colors are re-read every `LOOK_INTERVAL_MS` (500) and applied with `setStyle()` on a look change, `setOptions(engineOptions())`, and `applyPalette()` (`setColorTheme()`, or `show.palettes` for a custom pool) after a look, theme or color change.
- **C7** [code] `newYearClock()` returns a value only on December 31st and January 1st, local time, with `year` the year that begins at that midnight.
- **C8** [code] `newYearCues()` returns nothing for `always`; otherwise numbers 10 to 1 at `-n * 1000 - textLead` ms, the message at `-textLead`, the finale at 0. `TEXT_LEAD_MS` is 1800, the delay grand-fireworks-js puts between `launchText()` and the text's burst.
- **C9** [code] `tickClock()` runs every 100 ms, fires a cue only when the clock crosses it and it is under `STALE_CUE_MS` (1500) late, and starts or stops the engine by `shouldRun()`, which for `midnight` is true only from just before the first number until `afterMinutes` after midnight.
- **C10** [code] The midnight message comes from the `data-midnight-text` attribute on the stage (`el.closest()`), with `{year}` replaced by `midnightMessage()`.
- **C11** [code] The `fireworks.countdown` scene event expands to a `fireworks` step, which calls `rehearse()`; `rehearse()` sets a clock offset from `rehearsalOffset()` so the clock reads 12 s before the coming New Year's midnight.
- **C12** [code] `ENGINE_NOTICE` carries the engine's copyright line as a string and is written to the engine root as `data-credit`, because the production build strips comments.
- **C13** [test] `fireworks.test.ts` covers the tag swap, settings parsing and clamping, palettes, the clock on and off New Year, the rehearsal offset, the cue times and `shouldRun()`, and the scene expansion.
- **C14** [test] `ProductFireworksOverlayTest` asserts the install (one overlay, 17 controls, no other rows), every CSS binding the module reads, the designer and Midnight scene, the tag catalog entry, the wires, the hero without c2pa, the pitch page credit, the notice in the built chunk (skipped without a build), and the live demo on the product page and homepage.
- **C15** [unverified] In Chrome the show ran, the rehearsal put each number in the sky on its second, and HAPPY 2027 appeared with the finale.
- **C16** [unverified] OBS plays the browser source's audio without a click. Sound and frame rate in OBS were not measured.

### Unchanged
- The production build still strips every license comment, for every bundled library; only this engine's notice is kept, by C12. `vite.config.mts` is not in the diff.

### Risk
- `grand-fireworks-js` is a young library (version 1.11.1); the exact pin means an update reaches the overlay only by a deliberate bump.
