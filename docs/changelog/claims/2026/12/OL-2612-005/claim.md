## OL-2612-005 - docs(claims): disclose app/Models/Recipe.php in OL-2612-004's surface

Remedies OL-2612-004 audit F1.

**Shipped:** 2026-12-04
**Commit:** `git log --grep=OL-2612-005`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-004/remedy.md` - remedy of the OL-2612-004 audit

### Claims
- **C1** [code] `app/Models/Recipe.php` is part of OL-2612-004's diff (commit 8e2e868e): its `$casts` gains `'changelog' => 'array'` (corrects OL-2612-004 Surface, audit F1).
- **C2** [code] The same commit retypes `Recipe`'s `@property $changelog` docblock from `string|null` to a nullable list of entries with `version`, `date`, `summary` and optional `new`, `changed`, `fixed` (corrects OL-2612-004 Surface, audit F1).
