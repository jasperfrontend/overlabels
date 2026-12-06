## OL-2612-011 - docs(claims): restate what OL-2612-010 C13 covers

Remedies OL-2612-010 audit F1.

**Shipped:** 2026-12-06
**Commit:** `git log --grep=OL-2612-011`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-010/remedy.md` - new: remedy of the OL-2612-010 audit

### Claims
- **C1** [test] `ProductSetupNoticesTest` "reminds once, a day after the install, to mod the bot when the globe is already in OBS" runs `runSetupNotices()` twice and asserts exactly one `unfinished_setup` notification with the one-step body word for word (corrects OL-2612-010 C13, audit F1).
- **C2** [test] `ProductSetupNoticesTest` "reminds about OBS when the bot is a moderator but the globe never loaded" runs `runSetupNotices()` once and asserts exactly one `unfinished_setup` notification with the one-step body word for word; it does not assert anything about a second run (corrects OL-2612-010 C13, audit F1).

### Unchanged
- `tests/Feature/ProductSetupNoticesTest.php` is not in the diff: the record is restated to match the test, and no assertion was added to it.
