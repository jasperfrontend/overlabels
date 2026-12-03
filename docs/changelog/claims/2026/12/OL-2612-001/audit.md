## Audit of OL-2612-001 - feat(snow): opacity slider, and flakes take their color only from the designer

**Audited:** 2026-12-03
**Commit:** 72496fcda6a6650e9ad345f4ccfcfd91f46a78b2 (HEAD at audit time; no later commits, so @72496fcd and @HEAD are the same tree)
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/snow/snowPhysics.ts:85-86 @72496fcd` - `color: 'transparent'`, `color2: 'transparent'` |
| C2 | CONFIRMED | `resources/js/snow/snowPhysics.ts:150-162 @72496fcd` - `#rrggbb` regex returns alpha 1 (line 152-154), `rgba?(...)` comma regex with optional 4th channel (156-160), `return null` otherwise (162); all values divided/clamped to 0..1 |
| C3 | CONFIRMED | `resources/js/snow/snowScene.ts:182-195 @72496fcd` - zero `Vector4` when `value.trim() === ''` (184); assigned over `#000000` then `#ffffff` (188-192), `none` returned when the read-backs differ (193) |
| C4 | CONFIRMED | `resources/js/snow/snowScene.ts:137-138 @72496fcd` - `uniform vec4 uColor; uniform vec4 uColor2;`; line 165-167 `ca = mix(uColor.a, uColor2.a, t)`, `alpha = a * vAlpha * ca` |
| C5 | CONFIRMED | `resources/js/snow/snowScene.ts:166 @72496fcd` - `ca > 0.0 ? mix(uColor.rgb * uColor.a, uColor2.rgb * uColor2.a, t) / ca : vec3(0.0)` |
| C6 | CONFIRMED | `grep setStyle resources/js/snow/snowScene.ts @72496fcd` - no match; `srgb()` removed in the diff. Remaining `#ffffff` literals are the atlas fill/stroke (lines 61-62) and the parse sentinel (191), not a fallback colour |
| C7 | CONFIRMED | `resources/recipes/snow-overlay/snow.md:88 @72496fcd` - `c:opacity` number, default `100`; line 105 `min=0, max=100, step=1, reset_value=100` |
| C8 | CONFIRMED | `resources/recipes/snow-overlay/snow.md:70 @72496fcd` - `opacity: [[[c:opacity]]]%;` inside `.ol-snow` |
| C9 | CONFIRMED | `resources/recipes/snow-overlay/snow.md:85-86 @72496fcd` - Default cells empty for `flake_color`, `flake_color_2` |
| C10 | CONFIRMED | `resources/recipes/snow-overlay/manifest.json:129 @72496fcd` - `opacity` after `gradient_angle`; the five presets (gentle, crystals, blizzard, pixel, night) set `"opacity": "100"` at lines 151, 168, 185, 202, 219 |
| C11 | CONFIRMED | `tests/Feature/ProductSnowOverlayTest.php:67 @72496fcd` asserts count `10`; lines 101-103 assert `flake_color` and `flake_color_2` `''` and `opacity` `'100'`. `php artisan test --filter=ProductSnowOverlayTest`: 11 passed |
| C12 | CONFIRMED | `tests/Feature/ProductSnowOverlayTest.php:88 @72496fcd` - `'opacity: [[[c:opacity]]]%'` in the `toContain` binding loop; passed (same run) |
| C13 | CONFIRMED | `resources/js/snow/snow.test.ts:53-57 @72496fcd`; `npm test -- resources/js/snow/snow.test.ts`: 19 passed |
| C14 | CONFIRMED | `resources/js/snow/snow.test.ts:66 @72496fcd` - `toEqual([1, 1, 1, 0.25])`; passed (same run) |
| C15 | CONTRADICTED (second half) | First half CONFIRMED: `database/migrations/2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php:151-153 @72496fcd` returns `'css edited'` unless the hash equals `OLD_CSS_SHA256`. Second half false for one case: an install whose css already equals `CSS` returns `'done'` (147-149), and line 108 excludes `'done'` from `$skipped`, so it is not logged |
| C16 | CONFIRMED | same migration `:155-162 @72496fcd` - returns `'already has an opacity control of its own'` when an `opacity` row exists |
| C17 | CONFIRMED | same migration `:169-194 @72496fcd` - css set to `CSS`, `c:opacity` merged into `template_tags`, `sort_order >= 5` incremented, `opacity` inserted at `SORT_ORDER` 5 with value `'100'` |
| C18 | CONFIRMED | same migration `@72496fcd` - the only `overlay_controls` writes are the `sort_order` increment (175-178) and the `opacity` insert (180-194); no write by key `flake_color*` |
| C19 | CONFIRMED | `tests/Feature/SnowOpacityMigrationTest.php` test 1 `@72496fcd` - `$constants['CSS']` toBe `$fresh->css`. `php artisan test --filter=SnowOpacityMigrationTest`: 4 passed |
| C20 | CONFIRMED | same test - `hash('sha256', snowOpacityMakeOld($fresh)->css)` toBe `OLD_CSS_SHA256`, where `snowOpacityMakeOld()` strips `SNOW_OPACITY_LINES`; passed |
| C21 | CONFIRMED | `SnowOpacityMigrationTest` test 2 `@72496fcd` - `flake_color` value toBe `#a5d8ff80` after `up()`; passed |
| C22 | CONFIRMED | `SnowOpacityMigrationTest` test 2 `@72496fcd` - ordered keys toBe `$freshOrder`; passed |
| C23 | CONFIRMED | `SnowOpacityMigrationTest` test 3 `@72496fcd` - css unchanged and no `opacity` control; passed |
| C24 | CONFIRMED | `SnowOpacityMigrationTest` test 4 `@72496fcd` - `up()` twice, `opacity` count 1, total count 10; passed |
| C25 | UNVERIFIABLE | tagged [unverified]; headless-browser observation |
| C26 | UNVERIFIABLE | tagged [unverified]; a run against a local database |

### Surface
Complete.

### Findings
- **F1** claim overstates - C15 says every install not matching `OLD_CSS_SHA256` is logged with its id and reason, but an install whose css already equals `CSS` returns `'done'` at `database/migrations/2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php:147-149 @72496fcd` and is excluded from the log at line 108; a follow-up claim should restate C15 to except installs already on the new stylesheet.

### Notes
- Unchanged lines checked: `readSnowSettings()` colour-2 fallback (`snowPhysics.ts:138 @72496fcd`), `createFlake()` (`:170-186`) and `ColorPicker.vue` are not in the diff; only the `readSnowSettings()` docblock changed.
- OL-2611-043 C13 and C14 ("nine controls") no longer describe the tree; this claim does not cite OL-2611-043 inline. A count, not a rule, so not a finding.
- `applyLook()` used to fall an unparseable `--snow-color-2` back to `--snow-color` (`srgb(settings.color2, settings.color)` @72496fcd^); it now goes transparent. Covered by C3's "a value the canvas does not accept".
