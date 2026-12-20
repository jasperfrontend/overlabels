## OL-2612-027 - feat(products): Fireworks Overlay v3, a clock counting down to midnight

**Shipped:** 2026-12-20
**Commit:** `git log --grep=OL-2612-027`

### Surface
- `resources/js/fireworks/fireworksSettings.ts` - `FireworksClock`, `CLOCKS`, the `clock` setting read from `--fw-clock`, `clockShows()`, `clockText()`, `REHEARSAL_SECONDS`
- `resources/js/fireworks/fireworksShow.ts` - the `.ol-fireworks-sky` and `.ol-fireworks-clock` layers, `drawClock()` on every clock tick
- `resources/js/welcome/overlayDemo.ts` - `FIREWORKS_COUNTDOWN_MS` 26000 to 34000
- `resources/recipes/fireworks-overlay/fireworks.md` - the stage's clock class and label attribute, the clock's CSS, opacity moved to the sky layer, nine controls; counts 25 to 34
- `resources/recipes/fireworks-overlay/manifest.json` - `version` 3, a changelog entry, a Clock group, the nine keys in every preset
- `resources/js/fireworks/fireworks.test.ts` - the clock text, its visibility rule, the fallback for older overlays, rehearsal at 20 s
- `tests/Feature/ProductFireworksOverlayTest.php` - 34 controls, the clock controls' defaults and limits, a style for every position, the opacity rule on the sky layer

### Claims
- **C1** [code] `clockText()` returns null for null and for 10 s or less to midnight; otherwise the seconds rounded up, as `H:MM:SS` from one hour, `M:SS` from one minute, and plain seconds below.
- **C2** [code] `clockShows()` is false for `when` `always`; true for clock `on`, and for clock `midnight` only when `when` is `midnight`.
- **C3** [code] `readFireworksSettings()` reads `--fw-clock` as one of `CLOCKS`, falling back to `DEFAULT_SETTINGS.clock`, which is `off`.
- **C4** [code] `mountFireworksShow()` appends `.ol-fireworks-sky` (the engine's `container`) and `.ol-fireworks-clock` (a label and a time div) to the placeholder, and removes both on `destroy()`.
- **C5** [code] `drawClock()` runs from `tickClock()` every `CLOCK_INTERVAL_MS`, writes the time and the label (from the nearest `data-clock-label`) only when they change, and toggles `data-visible` on the clock.
- **C6** [code] `rehearsalOffset()` defaults to `REHEARSAL_SECONDS` (20) before midnight, and `FIREWORKS_COUNTDOWN_MS` is 34000.
- **C7** [code] `fireworks.md` places the clock through `clock-at-[[[c:clock_position]]]` on the stage, with one CSS rule per position value (nine spots and `custom`, which reads `clock_x` and `clock_y` as percent), and binds `opacity` to `.ol-fireworks-sky` instead of `.ol-fireworks`.
- **C8** [code] The nine clock controls are `clock` (default `midnight`), `clock_label` (empty), `clock_position` (`top-center`), `clock_x` and `clock_y` (0-100, default 50, enabled only for `custom`), `clock_margin`, `clock_size`, `clock_font` (`webfont`) and `clock_color`, all disabled when `when` is `always`.
- **C9** [code] The manifest is `version` 3, with a version 3 changelog entry first, a Clock group after New Year, and every preset setting the nine keys to their defaults.
- **C10** [test] `fireworks.test.ts` asserts each step of the clock format, the handover at 10 s, `clockShows()` for each mode, `off` for an overlay without `--fw-clock`, and rehearsal at 20 s.
- **C11** [test] `ProductFireworksOverlayTest` asserts 34 controls on install, the clock's defaults, its ten positions, X and Y limited to 0-100, a CSS rule for every position value, and opacity on `.ol-fireworks-sky`.
- **C12** [unverified] In Chrome, the local demo frame switched to `midnight` and rehearsed showed the clock with its label counting from 18 to 11, then hidden while the fireworks counted 10 to 1; the bottom-right, top-left, center and custom spots sat 48 px from the edges or centered.
- **C13** [unverified] Not seen: the designer page, and a real New Year's Eve in OBS.

### Unchanged
- An overlay installed before version 3 keeps its opacity on `.ol-fireworks`, which still fades the engine inside the new sky layer, and never shows the clock (C3).

### Risk
- The product and homepage demo loop is 8 seconds longer per cycle.
