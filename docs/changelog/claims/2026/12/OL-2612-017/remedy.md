## Remedy of OL-2612-017 - feat(lists): craft a list command's replies, and refuse a broken if block on save

**Remedied:** 2026-12-11
**Claim:** OL-2612-018

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `resources/js/utils/replyTags.test.ts` gains "flags a plural after a list sum too" and "skips a short word and a listed non-plural, each on its own rule"; each failed against a mutated `replyTags.ts` (no `sum`, no length check, no `NOT_PLURALS` check) and passed against the real one |
| F2 | RECORD | OL-2612-018 C4 records the field and cooldown errors `AppenderCommandDialog.vue` now renders |
