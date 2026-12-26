## OL-2612-047 - docs(claims): name the earlier claims the globe's zoom narrows

Remedies OL-2612-046 audit F1.

**Shipped:** 2026-12-26
**Commit:** `git log --grep=OL-2612-047`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-046/remedy.md` - new file

### Claims
- **C1** [code] `placeLabels()` in `resources/js/globe/checkinGlobe.ts` sets a name's opacity to `nameAlpha(turn, toward, zoom)` from `resources/js/globe/facing.ts`, where `toward` is `worldPos.z / worldPos.length()` and `zoom` is `--globe-zoom` (supersedes the bare `smoothstep(turn, NAME_FADE_FROM, NAME_FADE_TO)` in OL-2611-047 C14; corrects OL-2612-046, which does not cite it, audit F1).
- **C2** [code] At a zoom of 100 or more `nameAlpha()` equals `smoothstep(turn, NAME_FADE_FROM, NAME_FADE_TO)`, so OL-2611-047 C14, "latitude does not enter it" included, still holds there (audit F1).
- **C3** [code] Below a zoom of 100 `nameAlpha()` is the larger of that value and a `smoothstep()` over `toward`, so a pin's latitude can enter its name's opacity (narrows OL-2611-047 C14, audit F1).
- **C4** [code] `placeLabels()` toggles `is-hidden` when the result of `nameAlpha()` is 0, so the class follows `turn` alone only at a zoom of 100 or more, and `turn` and `toward` below it (narrows OL-2611-048 C3, audit F1).

### Unchanged
- `checkinGlobe.ts` and `facing.ts` are described here and are not in the diff.
