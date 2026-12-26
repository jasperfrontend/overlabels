## OL-2612-045 - docs(claims): name the earlier claims the designer's instant changes supersede

Remedies OL-2612-044 audit F1.

**Shipped:** 2026-12-26
**Commit:** `git log --grep=OL-2612-045`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-044/remedy.md` - new file

### Claims
- **C1** [code] In `resources/js/pages/products/design.vue`, `applyPreset()` and `applySaved()` call `expectInFrame()` through `veilBundle()` before their POST is sent (restates OL-2612-044 C9; supersedes "only after the write's promise resolved" in OL-2609-120 C6 for a preset, audit F1).
- **C2** [code] `writeControl()` still calls `expectInFrame()` after the awaited POST and after `remember()`, inside the `try` (the part of OL-2609-120 C6 that still holds, audit F1).
- **C3** [code] `adoptValues()` sets the knobs and rewrites the history entry once, and does not call `expectInFrame()` (supersedes "calls `expectInFrame()`" in OL-2609-121 C15, audit F1).
- **C4** [code] `veilBundle()` takes its keys from the bundle the page already holds, not from the returned one, and keeps only those for which `controls[key]` exists (supersedes "the keys of the returned bundle" in OL-2609-120 C7).
- **C5** [code] `OverlayControlController::setValue()` broadcasts through `broadcastUpdate()`, which passes `$now` as true, so a designer knob's write reaches the preview without the queue (supersedes "one write still reaches the preview through the queue" in the OL-2611-014 Unchanged section, audit Notes).

### Unchanged
- `design.vue`, `OverlayControlController.php` and `ControlValueUpdated.php` are described here and are not in the diff.
