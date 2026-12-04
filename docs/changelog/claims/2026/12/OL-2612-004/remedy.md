## Remedy of OL-2612-004 - feat(versions): overlay history, restore, and product updates

**Remedied:** 2026-12-04
**Claim:** OL-2612-005

| Finding | Outcome | What |
|---------|---------|------|
| F1 | RECORD | OL-2612-005 C1 and C2 disclose `app/Models/Recipe.php` (8e2e868e): the `'changelog' => 'array'` cast at `:57` and the retyped `@property` at `:23` |
