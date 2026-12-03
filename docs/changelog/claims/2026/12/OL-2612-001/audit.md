## Audit of OL-2612-001 - feat(snow): opacity slider, and flakes take their color only from the designer

**Audited:** 2026-12-03
**Commit:** 72496fcda6a6650e9ad345f4ccfcfd91f46a78b2 (the only commit with the trailer; `git diff 72496fcd HEAD -- resources database tests` is empty, so every line cited @72496fcd reads the same @HEAD)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/snow/snowPhysics.ts:85-86 @72496fcd` - `color: 'transparent'`, `color2: 'transparent'`; same @HEAD |
| C2 | CONFIRMED | `resources/js/snow/snowPhysics.ts:150-162 @72496fcd` - `#rrggbb` regex returns channels /255 with alpha 1; `rgba?\(...\)` comma regex with optional 4th channel, channels clamped /255, alpha clamped 0..1 (default 1); `return null` at 162; same @HEAD |
| C3 | CONFIRMED | `resources/js/snow/snowScene.ts:182-195 @72496fcd` - `none = Vector4(0,0,0,0)` returned for `value.trim() === ''` (184); value assigned over `#000000` (188-190) then `#ffffff` (191-192), `none` when the read-backs differ (193); same @HEAD |
| C4 | CONFIRMED | `resources/js/snow/snowScene.ts:137-138 @72496fcd` - `uniform vec4 uColor; uniform vec4 uColor2;`; `:165,167` `ca = mix(uColor.a, uColor2.a, t)`, `alpha = a * vAlpha * ca`; same @HEAD |
| C5 | CONFIRMED | `resources/js/snow/snowScene.ts:166 @72496fcd` - `ca > 0.0 ? mix(uColor.rgb * uColor.a, uColor2.rgb * uColor2.a, t) / ca : vec3(0.0)`; same @HEAD |
| C6 | CONFIRMED | `grep setStyle resources/js/snow/snowScene.ts` @72496fcd - no match; `srgb()` and its `'#ffffff'` fallbacks removed in the diff. Remaining `#ffffff` literals are the atlas fill/stroke (`:61-62`) and the parse sentinel (`:191`) |
| C7 | CONFIRMED | `resources/recipes/snow-overlay/snow.md:88 @72496fcd` - `c:opacity` number, default `100`; `:105` `min=0, max=100, step=1, reset_value=100` |
| C8 | CONFIRMED | `resources/recipes/snow-overlay/snow.md:70 @72496fcd` - `opacity: [[[c:opacity]]]%;` inside the `.ol-snow` rule |
| C9 | CONFIRMED | `resources/recipes/snow-overlay/snow.md:85-86 @72496fcd` - Default cells empty for `c:flake_color` and `c:flake_color_2` |
| C10 | CONFIRMED | `resources/recipes/snow-overlay/manifest.json:129 @72496fcd` - `opacity` follows `gradient_angle`; presets gentle, crystals, blizzard, pixel, night set `"opacity": "100"` at 151, 168, 185, 202, 219 |
| C11 | CONFIRMED | `tests/Feature/ProductSnowOverlayTest.php:67 @72496fcd` asserts count `10`; `:101-103` assert `flake_color` and `flake_color_2` `''` and `opacity` `'100'`. `php artisan test --filter=ProductSnowOverlayTest`: 11 passed |
| C12 | CONFIRMED | `tests/Feature/ProductSnowOverlayTest.php:88 @72496fcd` - `'opacity: [[[c:opacity]]]%'` in the `toContain` binding loop; passed in the same run |
| C13 | CONFIRMED | `resources/js/snow/snow.test.ts:53-57 @72496fcd` - `readSnowSettings(props({}))` color and color2 toBe `'transparent'`. `npm test -- resources/js/snow/snow.test.ts`: 19 passed |
| C14 | CONFIRMED | `resources/js/snow/snow.test.ts:66 @72496fcd` - `parseCanvasColor('rgba(255, 255, 255, 0.25)')` toEqual `[1, 1, 1, 0.25]`; passed in the same run |
| C15 | CONFIRMED | `database/migrations/2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php:151-152 @72496fcd` returns `'css edited'` unless the sha256 equals `OLD_CSS_SHA256`; `:108-121` collects every non-`'upgraded'`, non-`'done'` outcome and logs `Snow opacity migration skipped an install` with `recipe_instance_id` and `reason` |
| C16 | CONFIRMED | same migration `:155-161 @72496fcd` - returns `'already has an opacity control of its own'` when a control keyed `opacity` exists on the overlay |
| C17 | CONFIRMED | same migration `:164-194 @72496fcd` - css set to `CSS` (170), `c:opacity` merged into `template_tags` (164-165, 171), `sort_order >= SORT_ORDER` incremented (175-178), `opacity` inserted at `SORT_ORDER` 5 (43) with value `'100'` (50, 187) |
| C18 | CONFIRMED | same migration `@72496fcd` - the only `overlay_controls` writes are the increment (175-178) and the `opacity` insert (180-194); `flake_color` appears only inside the `CSS` heredoc (77-78) |
| C19 | CONFIRMED | `tests/Feature/SnowOpacityMigrationTest.php` "it freezes the stylesheet..." `@72496fcd` - `$constants['CSS']` toBe `$fresh->css`. `php artisan test --filter=SnowOpacityMigrationTest`: 4 passed |
| C20 | CONFIRMED | same test - `hash('sha256', snowOpacityMakeOld($fresh)->css)` toBe `OLD_CSS_SHA256`; `snowOpacityMakeOld()` strips `SNOW_OPACITY_LINES` (the comment and the opacity line); passed |
| C21 | CONFIRMED | `SnowOpacityMigrationTest` "it gives an unedited install..." `@72496fcd` - `flake_color` set to `#a5d8ff80` before `up()`, asserted `#a5d8ff80` after; passed |
| C22 | CONFIRMED | same test - ordered keys after `up()` toBe `$freshOrder` from a fresh install; passed |
| C23 | CONFIRMED | `SnowOpacityMigrationTest` "it leaves an install with an edited stylesheet alone" `@72496fcd` - css toBe the pre-run css and no `opacity` control exists; passed |
| C24 | CONFIRMED | `SnowOpacityMigrationTest` "it runs twice..." `@72496fcd` - `up()` twice, `opacity` count 1, total count 10; passed |
| C25 | UNVERIFIABLE | tagged [unverified]; headless-browser observation |
| C26 | UNVERIFIABLE | tagged [unverified]; a run against a local database |

### Surface
Complete.

### Findings
None.

### Notes
- C15 wording: an install already on the new `CSS` returns `'done'` (migration `:147-148 @72496fcd`) and is not logged (`:108`); sensible, and OL-2612-002 C1-C2 restate it.
- `applyLook()` used to fall an unparseable `--snow-color-2` back to `--snow-color` (`srgb(settings.color2, settings.color)` @72496fcd^); it now goes transparent, which C3 covers. The empty-value fallback in `readSnowSettings()` (`snowPhysics.ts:138`) is untouched, as Unchanged says.
- Unchanged lines checked: `snowPhysics.ts:138`, `createFlake()` and `ColorPicker.vue` are not in the diff; only the `readSnowSettings()` docblock changed.
- OL-2611-043 C13/C14 ("nine controls") no longer describe the tree; a count, not a rule, and not cited inline here.
- This file replaces the earlier audit of OL-2612-001 committed in aff97c9e (verdict FINDINGS on C15's wording).
