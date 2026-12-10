## Remedy of OL-2612-015 - feat(lists): countall, a per-chatter count in replies, a queue rule, one command namespace, and the help docs read against the code

**Remedied:** 2026-12-10
**Claim:** OL-2612-016

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `tests/Feature/BotListTagsTest.php` "counts :mine entries matching the login alone when the display name differs" failed then passed (red with the `from_user_login` line removed from `BotCommandResolver.php:249`, green with it restored; the resolver is unchanged) |
| F2 | RECORD | OL-2612-016 C3 records that the BMAC driver now relies on `PayloadScrubber::scrub()`, superseding the OL-2609-097 Unchanged line and OL-2609-102 C4; C4 and C5 state why the keys are still dropped |
