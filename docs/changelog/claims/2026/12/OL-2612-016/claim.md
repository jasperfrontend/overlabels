## OL-2612-016 - fix(lists): pin :mine matching the login alone, and record the BMAC scrubber change against the earlier claims

Remedies OL-2612-015 audit F1, F2.

**Shipped:** 2026-12-10
**Commit:** `git log --grep=OL-2612-016`

### Surface
- `tests/Feature/BotListTagsTest.php` - new test: `:mine` with a display name and login that differ
- `docs/changelog/claims/2026/12/OL-2612-015/remedy.md` - new: the outcome of each finding in that ID's audit

### Claims
- **C1** [test] `BotListTagsTest` "counts :mine entries matching the login alone when the display name differs" resolves `[[[c:list:apple:mine]]]` over the items `jasper`, `Jasper`, `ジャスパー`, `Alice` with `from_user` `ジャスパー` and `from_user_login` `jasper` to `3`, so two of the counted entries match only the login (corrects OL-2612-015 C4, audit F1).
- **C2** [unverified] With the `from_user_login` line removed from `$invoker` in `BotCommandResolver::loadLists()`, the test in C1 failed with `'1'` where `'3'` was expected, and it passed with the line restored.
- **C3** [code] `BMACServiceDriver::normalizeEvent()` unsets only `data.total_amount_charged` by hand and then runs the stored payload through `PayloadScrubber::scrub()`; it no longer unsets `supporter_email`, `shipping_address` or `commission.shipping_address` itself. This supersedes the OL-2609-097 Unchanged line that kept the explicit `unset()` calls, and the four-unset description in OL-2609-102 C4 (audit F2).
- **C4** [code] `PayloadScrubber::DENIED_KEYS` contains `supporter_email` and `shipping_address`, and `scrub()` drops a denied key by case-insensitive name at any depth, so both keys are still removed from a BMAC payload at `data` and at `data.commission` (audit F2).
- **C5** [test] `BMACWebhookTest` "commission_order.created strips shipping_address from stored raw_payload" asserts the stored `raw_payload.data` has no `supporter_email` or `total_amount_charged` and `raw_payload.data.commission` has no `shipping_address` (audit F2).

### Unchanged
- `app/Services/Bot/BotCommandResolver.php`, the code C1 exercises, is not in this diff: the finding was that the test did not hold the login half of `$invoker`, not that the resolver was wrong.
- `app/Services/External/Drivers/BMACServiceDriver.php` and `PayloadScrubber.php`, the subjects of C3 and C4, are not in this diff. The finding asked for the record to name what OL-2612-015 superseded, not for the unsets to return.
