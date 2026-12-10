## OL-2612-018 - fix(lists): pin the plural warning's sum and short-word rules, and record the dialog's field errors

Remedies OL-2612-017 audit F1, F2.

**Shipped:** 2026-12-11
**Commit:** `git log --grep=OL-2612-018`

### Surface
- `resources/js/utils/replyTags.test.ts` - two `unguardedPlurals` tests: a `:sum` count, and a short word and a listed non-plural kept apart
- `docs/changelog/claims/2026/12/OL-2612-017/remedy.md` - remedy of the OL-2612-017 audit

### Claims
- **C1** [test] `replyTags.test.ts` "flags a plural after a list sum too" asserts `unguardedPlurals('[[[c:list:queue:sum]]] points')` is `['points']` (corrects OL-2612-017 C17, audit F1).
- **C2** [test] `replyTags.test.ts` "skips a short word and a listed non-plural, each on its own rule" asserts `[]` for `as` after a `:mine` tag (two letters, not in `NOT_PLURALS`) and for `times` after a `:count` tag (in `NOT_PLURALS`, five letters) (corrects OL-2612-017 C17, audit F1).
- **C3** [unverified] With `sum` removed from `COUNT_THEN_WORD`, C1's test failed; with the `word.length > 2` check removed, and separately with the `NOT_PLURALS` check removed, C2's test failed. `replyTags.ts` was restored after each run and is not in the diff.
- **C4** [code] `AppenderCommandDialog.vue` renders `errors[field.key]` under each of the three template fields and `errors.cooldown_seconds` under the cooldown; before OL-2612-017 it rendered only `errors.command`, so a 422 on any other field showed nothing in the dialog. OL-2612-017 made that change without a claim or Surface line (corrects OL-2612-017 Surface, audit F2).

### Unchanged
- `unguardedPlurals()`, `NOT_PLURALS` and `COUNT_THEN_WORD` in `resources/js/utils/replyTags.ts`, the code the new tests pin, are not in the diff.
