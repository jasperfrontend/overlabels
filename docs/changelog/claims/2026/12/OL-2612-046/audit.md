## Audit of OL-2612-046 - feat(checkin): zoom the globe out so more names fit on screen

**Audited:** 2026-12-26
**Commit:** `4010fdd4`, `7373a167`, `34c5a921` (named on the Commit line) and `1e260536` (carries the trailer), audited as one diff
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/globe/checkinGlobe.ts:151 @34c5a921` reads `--globe-zoom` with fallback 100; `:187` sets `camera.zoom` to the value clamped to 25-200, divided by 100; called at mount (`:190`) and on change (`:344`); same at @HEAD |
| C2 | CONFIRMED | `resources/recipes/chat-checkin/globe.md:122 @34c5a921` declares `zoom`, number, `100`; `:149` min=50, max=150, step=5; `:77` and `:100` pass it through `--zoom` to `--globe-zoom`; same at @HEAD |
| C3 | CONFIRMED | `resources/recipes/chat-checkin/manifest.json:6 @34c5a921` is version 2; `:174-175` has `zoom` in the `personal` group; that is the only `"zoom"` in the file, so no preset sets it; same at @HEAD |
| C4 | CONFIRMED | `resources/js/globe/facing.ts:37-40 @34c5a921` - from zoom 100 up `edge` is 1, so the `toward` term is 0 and `smoothstep(turn, 0.4, 0.6)` is left; same at @HEAD |
| C5 | CONFIRMED | `resources/js/globe/facing.ts:37-40 @34c5a921` - at zoom 70 or less `edge` is 0.05 and the fade ends at 0.2; computed for zoom 50 and 70 with `turn` -1, 0 and 1 at `toward` 0.2: 1 each time; same at @HEAD |
| C6 | CONFIRMED | `resources/js/pages/products/design.vue:1053 @34c5a921` - `'zoom' in controls` picks the zoom sentence, otherwise the old one; same at @HEAD |
| C7 | CONFIRMED | `npm test -- resources/js/globe/facing.test.ts` @HEAD: 10 passed, the three `nameAlpha` tests among them |
| C8 | CONFIRMED | `tests/Feature/ProductInstallTest.php:138 @34c5a921` lists `zoom`; `php artisan test --filter=ProductInstallTest` @HEAD: 21 passed |
| C9 | CONFIRMED | `tests/Feature/ChatCheckinLandTonesUpgradeTest.php:55` and `tests/Feature/ChatCheckinDesignerBackfillTest.php:89 @34c5a921` strip the `--zoom` and `--globe-zoom` lines from the fresh CSS before comparing; both files run @HEAD: 5 passed and 5 passed |
| C10 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** [record] contradiction with the record - below zoom 100 a name's opacity and its `is-hidden` class also depend on the pin's cosine to the line of sight (`resources/js/globe/facing.ts:40` and `resources/js/globe/checkinGlobe.ts:427-429 @34c5a921`), which narrows OL-2611-047 C14 ("sets a name's opacity to `smoothstep(turn, NAME_FADE_FROM, NAME_FADE_TO)` ... so latitude does not enter it") and OL-2611-048 C3 (`is-hidden` "tracks the name fade (`smoothstep(turn, NAME_FADE_FROM, NAME_FADE_TO)`"), and the claim cites neither; a new claim should say both hold only at zoom 100 and above, citing them.

### Notes
- The three work commits carry no `Changelog:` trailer; only `1e260536` does, and it holds just the claim and the prose entry. The Commit line says so.
- `checkinGlobe.ts:414 @34c5a921` also multiplies the home pin's name lift by `camera.zoom`; no claim line mentions it.
- At zoom 70 and below, names between cosine 0.05 and 0.2 (pins near the rim) are partly faded, not fully shown.
- Also run @HEAD, all passing: `RecipeDesignerBlockTest` (22), `ProductUpgrade` (31), `NotificationSendersTest` (11), `Checkin` (73).
