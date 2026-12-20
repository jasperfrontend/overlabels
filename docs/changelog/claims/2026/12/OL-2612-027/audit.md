## Audit of OL-2612-027 - feat(products): Fireworks Overlay v3, a clock counting down to midnight

**Audited:** 2026-12-20
**Commit:** 26d51fdff60af3e58dbd5d02245a7babf6e5d4d2 (the only commit with the trailer; HEAD at audit time, so @26d51fd and @HEAD are the same tree)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/fireworks/fireworksSettings.ts:255-266 @26d51fd` - null for null; `total = Math.ceil(ms/1000)`, null when `total <= COUNTDOWN_FROM`; `H:MM:SS` when hours > 0, `M:SS` when minutes > 0, else bare seconds; same @HEAD |
| C2 | CONFIRMED | `fireworksSettings.ts:240-243 @26d51fd` - `if (when === 'always') return false; return clock === 'on' \|\| (clock === 'midnight' && when === 'midnight')`; same @HEAD |
| C3 | CONFIRMED | `fireworksSettings.ts:152 @26d51fd` - `clock: pick(prop('--fw-clock'), CLOCKS, DEFAULT_SETTINGS.clock)`; `:64` `CLOCKS = ['midnight','on','off']`; `:93` `clock: 'off'`; `pick()` (`:106`) returns the fallback for an empty or unknown value; same @HEAD |
| C4 | CONFIRMED | `resources/js/fireworks/fireworksShow.ts:108-117 @26d51fd` - `.ol-fireworks-sky` and `.ol-fireworks-clock` (holding `.ol-fireworks-clock-label` and `.ol-fireworks-clock-time`) appended to `el`; `:120` `container: sky`; `:238-239` `sky.remove(); clockEl.remove();` in `destroy()`; same @HEAD |
| C5 | CONFIRMED | `fireworksShow.ts:188-193 @26d51fd` - time written only when non-null and different, label from `el.closest('[data-clock-label]')` written only when different, `toggleAttribute('data-visible', text !== null)`; called from `tickClock()`, run by `setInterval(..., CLOCK_INTERVAL_MS)` at `:219-221`; same @HEAD |
| C6 | CONFIRMED | `fireworksSettings.ts:272,280 @26d51fd` - `REHEARSAL_SECONDS = 20`, `rehearsalOffset(realNow, secondsBefore = REHEARSAL_SECONDS)`; `resources/js/welcome/overlayDemo.ts:39 @26d51fd` - `FIREWORKS_COUNTDOWN_MS = 34000`; same @HEAD |
| C7 | CONFIRMED | `resources/recipes/fireworks-overlay/fireworks.md:34 @26d51fd` - stage carries `clock-at-[[[c:clock_position]]]`; `:134-144` ten `.clock-at-<value> .ol-fireworks-clock` rules, custom uses `[[[c:clock_x]]]%` / `[[[c:clock_y]]]%`; `:100` `.ol-fireworks-sky { opacity: [[[c:opacity]]]%; }` and the `.ol-fireworks` block (`:85-97`) no longer has `opacity`; same @HEAD |
| C8 | CONFIRMED | `fireworks.md:176-184 @26d51fd` - defaults `midnight`, empty, `top-center`, 50, 50, 48, 96, `Albert Sans`, `#ffffff`; `:242,244` X/Y `min=0, max=100`, `enabled_if` includes `c:clock_position = custom`; `:250` `webfont=true`; every one of the nine detail lines (`:236-252`) includes `c:when != always`; same @HEAD |
| C9 | CONFIRMED | `resources/recipes/fireworks-overlay/manifest.json:5,13 @26d51fd` - `version` 3, `changelog[0].version` 3; groups order `Fireworks,Show,Sound,New Year,Clock,Background`; a node check found all 5 presets (`new_year`, `midnight`, `golden`, `classic`, `night`) set the nine keys to the C8 defaults; same @HEAD |
| C10 | CONFIRMED | `resources/js/fireworks/fireworks.test.ts` "the clock to midnight" (four tests) and the rehearsal test at 20_000 ms; `npm test -- resources/js/fireworks/fireworks.test.ts`: 23 passed |
| C11 | CONTRADICTED | `tests/Feature/ProductFireworksOverlayTest.php:83 @26d51fd` asserts only one clock default, `$controls['clock']->value` is `midnight`. No test in the file asserts the default value of `clock_label`, `clock_position`, `clock_x`, `clock_y`, `clock_margin`, `clock_size`, `clock_font` or `clock_color`. The other parts hold: 34 controls (`:68`), ten position choices (`:84-87`), X and Y min/max 0/100 (`:88-89`), a CSS rule per position (`:103-108`), opacity on `.ol-fireworks-sky` (`:111`). `php artisan test --filter=ProductFireworksOverlayTest`: 11 passed |
| C12 | UNVERIFIABLE | tagged [unverified] (Chrome observation) |
| C13 | UNVERIFIABLE | tagged [unverified] (states what was not seen) |

### Surface
Complete.

### Findings
- **F1** test narrower than claim - C11 says `ProductFireworksOverlayTest` asserts "the clock's defaults" (Surface: "the clock controls' defaults"), but `tests/Feature/ProductFireworksOverlayTest.php:83 @26d51fd` asserts only the `clock` control's default `midnight`. The defaults of the other eight clock controls (C8) are not pinned by any test. Either add assertions for the eight values or restate C11 as "the `clock` control's default".

### Notes
- Unchanged line confirmed: no migration or `app/` file in the diff touches already-installed fireworks overlays, and their CSS has no `--fw-clock`, so `pick()` falls back to `off`.
- This commit supersedes OL-2612-024 C4 (`container: el`, now `container: sky`) and OL-2612-024 C11 (rehearsal at 12 s, now 20 s). This claim's C4 and C6 disclose the new values but do not cite OL-2612-024 inline. They are facts, not recorded rules, so this is not a finding.
- The PHP test's added `'--fw-clock: [[[c:clock]]]'` binding check (`:143`) is not mentioned in that test's Surface line. The path is listed, so this is not a finding.
