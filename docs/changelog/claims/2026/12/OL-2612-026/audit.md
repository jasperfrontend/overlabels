## Audit of OL-2612-026 - feat(products): Fireworks Overlay v2, eight sound controls and no background hiss

**Audited:** 2026-12-20
**Commit:** 26cd8cd6a2a348ce167103f2aea4ea82a17a6097 (the only commit carrying the trailer; it is HEAD, so @26cd8cd and @HEAD are the same tree)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/fireworks/fireworksSettings.ts:129-136 @26cd8cd` - ambience `num(...,0,0,100)/100 * MAX_AMBIENCE` (`MAX_AMBIENCE = 0.12` at :57), stereo and finale rhythm via `flag()`, whistles 0-100 /100, boom style `pick(..., BOOM_STYLES, ...)` (:54), variation 0-50 /100, near booms 20-1000 /100, max sounds `Math.round(num(..., 4, 96))`; same @HEAD |
| C2 | CONFIRMED | `resources/js/fireworks/fireworksSettings.ts:167-178 @26cd8cd` - `sound` block carries `enabled`, `volume` and the eight option names listed; same @HEAD |
| C3 | CONFIRMED | `fireworksSettings.ts:71-78 @26cd8cd` - `ambience: 0`, stereo true, whistleChance 0.03, boomStyle `mixed`, boomVariation 0.25, nearBoomMultiplier 1, finaleRhythm true, maxVoices 36; missing `--fw-ambience` falls back to 0 at :129. Engine defaults read from `node_modules/grand-fireworks-js/GrandFireworks.js:472-483` (package pinned `1.11.1` in `package.json:66`): ambience `0.005`, the other seven identical |
| C4 | CONFIRMED | `resources/recipes/fireworks-overlay/fireworks.md:157-172 @26cd8cd` - eight detail entries, each with `enabled_if=["c:sound = 1"]`; `c:ambience` `reset_value=0` and table default `0`; `c:boom_style` has six `choices`; same @HEAD |
| C5 | CONFIRMED | `resources/recipes/fireworks-overlay/manifest.json:5,13,156 @26cd8cd` - `version` 2, changelog `[2,1]`, Sound group `sound, volume` then the eight keys; all 5 presets (new_year, midnight, golden, classic, night) set `0,1,3,mixed,25,100,1,36` (checked with node) |
| C6 | CONFIRMED | `resources/js/fireworks/fireworks.test.ts:43-50,65-72 @26cd8cd` reads all eight; `:94` clamps ambience, boomVariation, nearBoomMultiplier, maxVoices; `:109` asserts the default `engineOptions().sound`; `:99` asserts ambience 0 with no `--fw-ambience`. `npm test -- resources/js/fireworks/fireworks.test.ts`: 19 passed |
| C7 | CONFIRMED | `tests/Feature/ProductFireworksOverlayTest.php:68` count 25, `:78-79` ambience `'0'` and its `enabled_if`, `:80-81` the six boom values, `:102-109` the eight bindings @26cd8cd. `php artisan test --filter=ProductFireworksOverlayTest`: 10 passed (69 assertions) |
| C8 | UNVERIFIABLE | tagged [unverified] |
| C9 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Unchanged line holds: `resources/js/fireworks/fireworksShow.ts` is not in the diff (last touched 04ce1da4); `applySettings()` calls `engine.setOptions(engineOptions(next))` at `fireworksShow.ts:140 @26cd8cd`.
- C8 is third-party engine behaviour and was left as tagged. For the record it is true of the installed 1.11.1: `_audio()` calls `_syncAmbience()` (`GrandFireworks.js:2839`), and a level of 0 stops and drops the noise source (`:2778-2786`).
