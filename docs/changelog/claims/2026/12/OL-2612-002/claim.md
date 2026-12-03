## OL-2612-002 - docs(claims): restate which snow installs the opacity migration logs

Remedies OL-2612-001 audit F1.

**Shipped:** 2026-12-03
**Commit:** `git log --grep=OL-2612-002`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-001/remedy.md` - new file, the remedy of the OL-2612-001 audit

### Claims
- **C1** [code] In `2026_12_03_120000_give_installed_snow_overlays_an_opacity_control.php`, `upgrade()` returns `'done'` for an install whose stylesheet already equals `CSS`, before the `OLD_CSS_SHA256` comparison, and `up()` neither counts a `'done'` install as upgraded nor adds it to `$skipped`, so it is logged neither in the summary counts nor as "Snow opacity migration skipped an install" (corrects OL-2612-001 C15, audit F1).
- **C2** [code] Every other install that is not upgraded (no overlay in the install, overlay gone, a stylesheet whose sha256 is not `OLD_CSS_SHA256`, an existing `opacity` control) is logged as "Snow opacity migration skipped an install" with its `recipe_instance_id` and `reason` (corrects OL-2612-001 C15, audit F1).

### Unchanged
- The migration itself, which OL-2612-001 C15 describes, is not in the diff; only the record of which installs it logs is restated.
