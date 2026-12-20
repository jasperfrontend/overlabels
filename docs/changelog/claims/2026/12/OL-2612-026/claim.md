## OL-2612-026 - feat(products): Fireworks Overlay v2, eight sound controls and no background hiss

**Shipped:** 2026-12-20
**Commit:** `git log --grep=OL-2612-026`

### Surface
- `resources/js/fireworks/fireworksSettings.ts` - eight sound settings read, clamped and passed to the engine; `BOOM_STYLES`, `MAX_AMBIENCE`
- `resources/recipes/fireworks-overlay/fireworks.md` - eight controls, their CSS bindings and detail lines; counts 17 to 25
- `resources/recipes/fireworks-overlay/manifest.json` - `version` 2, a changelog entry, the eight keys in the Sound group and in every preset
- `resources/js/fireworks/fireworks.test.ts` - the new settings, their ranges, the engine option names and the no-hiss fallback
- `tests/Feature/ProductFireworksOverlayTest.php` - 25 controls, the eight bindings, the hiss default and the boom choices

### Claims
- **C1** [code] `readFireworksSettings()` reads `--fw-ambience` (0-100, times `MAX_AMBIENCE` 0.12), `--fw-stereo`, `--fw-whistles` (0-100 percent), `--fw-boom-style` (one of `BOOM_STYLES`), `--fw-boom-variation` (0-50 percent), `--fw-near-booms` (20-1000 percent), `--fw-finale-rhythm` and `--fw-max-sounds` (4-96, rounded).
- **C2** [code] `engineOptions()` passes them as `sound.ambience`, `stereo`, `whistleChance`, `boomStyle`, `boomVariation`, `nearBoomMultiplier`, `finaleRhythm` and `maxVoices`, beside `enabled` and `volume`.
- **C3** [code] `DEFAULT_SETTINGS.ambience` is 0, so an overlay whose CSS sets no `--fw-ambience` (version 1) sends ambience 0 instead of leaving the engine's own default of 0.005. The other seven defaults equal the engine's.
- **C4** [code] `fireworks.md` declares the eight controls, each with `enabled_if=["c:sound = 1"]`; `c:ambience` defaults to 0 and `c:boom_style` carries six choices.
- **C5** [code] The manifest is `version` 2 with a version 2 changelog entry first; the Sound group lists the eight keys after `sound` and `volume`, and every preset sets them to the defaults.
- **C6** [test] `fireworks.test.ts` asserts the reading of every new property, the clamping of four of them, the `engineOptions().sound` block for the defaults, and ambience 0 for a version 1 overlay.
- **C7** [test] `ProductFireworksOverlayTest` asserts 25 controls on install, `ambience` at `0` with its `enabled_if`, the six boom choices, and the eight CSS bindings.
- **C8** [unverified] The engine re-applies the ambience level at every sound it plays (`_audio()` calls `_syncAmbience()`), so a change reaches a running show at its next sound, and level 0 stops the noise source.
- **C9** [unverified] Nothing was listened to: no setting has been heard in OBS or a browser.

### Unchanged
- `fireworksShow.ts` is not in the diff: `applySettings()` already passes the whole `engineOptions()` result to `setOptions()` on any change.
