## OL-2612-001 - feat(snow): opacity slider, and flakes take their color only from the designer

**Shipped:** 2026-12-03
**Commit:** `git log --grep=OL-2612-001`

### Surface
- `resources/js/snow/snowPhysics.ts` - `DEFAULT_SETTINGS.color` / `color2` are `transparent`; new `parseCanvasColor()`
- `resources/js/snow/snowScene.ts` - colors parsed through a 2D canvas into `vec4` uniforms; shader mixes them premultiplied and multiplies their alpha in; `srgb()` removed
- `resources/js/snow/snow.test.ts` - tests for transparent defaults and `parseCanvasColor()`
- `resources/recipes/snow-overlay/snow.md` - `opacity` number control, `opacity: [[[c:opacity]]]%` on `.ol-snow`, flake color defaults empty, copy for ten controls
- `resources/recipes/snow-overlay/manifest.json` - `opacity` in the Flakes designer group and in all five presets; `ready_message` and the Gentle blurb reworded
- `database/migrations/2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php` - new file, upgrades unedited existing installs
- `tests/Feature/ProductSnowOverlayTest.php` - ten controls, opacity binding, empty color defaults
- `tests/Feature/SnowOpacityMigrationTest.php` - new file

### Claims
- **C1** [code] `DEFAULT_SETTINGS.color` and `DEFAULT_SETTINGS.color2` in `snowPhysics.ts` are the string `transparent`.
- **C2** [code] `parseCanvasColor()` returns `[r, g, b, a]` in 0..1 for `#rrggbb` (alpha 1) and for `rgb(...)` / `rgba(...)` with comma-separated channels, and `null` for anything else.
- **C3** [code] `rgba()` in `snowScene.ts` returns a zero `Vector4` (fully transparent) for an empty value, and for a value the canvas does not accept (detected by assigning it over two different sentinel colours and comparing the read-backs).
- **C4** [code] The `uColor` and `uColor2` uniforms of the fragment shader are `vec4`; the fragment alpha is `a * vAlpha * mix(uColor.a, uColor2.a, t)`.
- **C5** [code] The fragment rgb is the premultiplied mix of the two colours divided by the mixed alpha, and `vec3(0.0)` when that alpha is 0.
- **C6** [code] `snowScene.ts` no longer calls `THREE.Color.setStyle` and has no `#ffffff` fallback colour.
- **C7** [code] `snow.md` declares `c:opacity` as a number control with default `100`, `min=0`, `max=100`, `step=1`, `reset_value=100`.
- **C8** [code] The `.ol-snow` rule in `snow.md` contains `opacity: [[[c:opacity]]]%;`.
- **C9** [code] `c:flake_color` and `c:flake_color_2` have an empty Default cell in the `snow.md` controls table.
- **C10** [code] The manifest's `Flakes` designer group lists `opacity` after `gradient_angle`, and every preset's `values` sets `opacity` to `"100"`.
- **C11** [test] `ProductSnowOverlayTest` asserts a fresh install creates 10 controls, with `flake_color` and `flake_color_2` empty and `opacity` at `100`.
- **C12** [test] `ProductSnowOverlayTest` asserts the stylesheet contains `opacity: [[[c:opacity]]]%`.
- **C13** [test] `snow.test.ts` asserts `readSnowSettings()` with no properties set returns `transparent` for both colours.
- **C14** [test] `snow.test.ts` asserts `parseCanvasColor('rgba(255, 255, 255, 0.25)')` keeps alpha `0.25`.
- **C15** [code] The migration upgrades an install only when the sha256 of its stylesheet equals `OLD_CSS_SHA256`; otherwise it logs the install id with the reason and changes nothing.
- **C16** [code] The migration skips an install whose overlay already has a control keyed `opacity`.
- **C17** [code] An upgraded install gets `CSS`, `c:opacity` added to `template_tags`, its controls at `sort_order >= 5` moved down one, and an `opacity` number control at `sort_order` 5, value `100`.
- **C18** [code] The migration never writes `flake_color` or `flake_color_2`.
- **C19** [test] `SnowOpacityMigrationTest` asserts the migration's `CSS` constant equals the stylesheet a fresh install stores.
- **C20** [test] `SnowOpacityMigrationTest` asserts `OLD_CSS_SHA256` is the hash of that stylesheet without the two opacity lines.
- **C21** [test] `SnowOpacityMigrationTest` asserts an upgraded install keeps a `flake_color` of `#a5d8ff80` unchanged.
- **C22** [test] `SnowOpacityMigrationTest` asserts an upgraded install ends with its controls in the same key order as a fresh install.
- **C23** [test] `SnowOpacityMigrationTest` asserts an install with an edited stylesheet keeps its css and gets no `opacity` control.
- **C24** [test] `SnowOpacityMigrationTest` asserts running the migration twice leaves one `opacity` control and ten controls in all.
- **C25** [unverified] In headless Firefox against the dev server, an unset colour drew no flakes, `#ffffff40` drew faint flakes, and `#ff0000` to `#0000ff00` faded to nothing with no dark edge.
- **C26** [unverified] Run locally, the migration upgraded the one existing snow install (`upgraded: 1, skipped: 0`).

### Unchanged
- `readSnowSettings()` still falls `--snow-color-2` back to `--snow-color` when only the first is set; that line in `snowPhysics.ts` is not in the diff.
- The per-flake depth fade (`Flake.alpha`, 0.5 to 1 by depth) still multiplies into the fragment alpha alongside the colour alpha; `createFlake()` is not in the diff.
- The shared `ColorPicker.vue`, which produces the `#rrggbbaa` / `rgba()` / `hsla()` values the renderer now reads, is not in the diff.

### Risk
New installs show no snow until a look or a flake color is picked in the designer. Existing installs
whose stylesheet was hand-edited get no opacity slider; each is logged as "Snow opacity migration
skipped an install" with its `recipe_instance_id`, and its owner reinstalls to get it. Existing
installs that picked a colour with transparency used to see opaque flakes (white for an 8-digit
hex); they now see the transparency they picked.
