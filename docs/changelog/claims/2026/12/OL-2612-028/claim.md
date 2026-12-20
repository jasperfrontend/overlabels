## OL-2612-028 - docs(claims): restate what ProductFireworksOverlayTest asserts about the clock

Remedies OL-2612-027 audit F1.

**Shipped:** 2026-12-20
**Commit:** `git log --grep=OL-2612-028`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-027/remedy.md` - remedy of the OL-2612-027 audit

### Claims
- **C1** [test] `ProductFireworksOverlayTest` "installs the fireworks overlay with its thirty-four controls and no other rows" asserts one clock default, the `clock` control's value `midnight`, plus the ten `clock_position` choices, `clock_x` and `clock_y` min 0 and max 100, `clock_x` `enabled_if` containing `c:clock_position = custom`, and `clock_font` `webfont` true (corrects OL-2612-027 C11, audit F1).
- **C2** [code] No test in `tests/Feature/ProductFireworksOverlayTest.php` asserts the default value of `clock_label`, `clock_position`, `clock_x`, `clock_y`, `clock_margin`, `clock_size`, `clock_font` or `clock_color`; those defaults stand on OL-2612-027 C8 [code] only (corrects OL-2612-027 C11, audit F1).

### Unchanged
- `tests/Feature/ProductFireworksOverlayTest.php` and `resources/recipes/fireworks-overlay/fireworks.md`, the test C11 described and the document holding the clock defaults, are not in the diff.
