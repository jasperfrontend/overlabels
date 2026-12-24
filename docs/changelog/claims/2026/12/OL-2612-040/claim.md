## OL-2612-040 - feat(chat-art): let viewers add more than one shape per stack

**Shipped:** 2026-12-24
**Commit:** `git log --grep=OL-2612-040`

### Surface
- `app/Services/ChatArt/ChatArtService.php` - two new settings, `perChatterLimit()`, the limit in `addShape()`
- `app/Http/Controllers/Settings/ChatArtSettingsController.php` - the two settings on the page props and in `saveRules()`
- `app/Http/Controllers/Api/Internal/BotChatArtController.php` - docblock only
- `resources/js/pages/settings/integrations/chat-makes-art.vue` - the switch, the number field, the intro sentence
- `resources/help/pages/chat-makes-art.md` - describes the new setting
- `tests/Feature/ChatArtRoundTest.php` - four tests
- `tests/Feature/ChatArtSettingsTest.php` - one test, two more page prop assertions

### Claims
- **C1** [code] `ChatArtService::DEFAULTS` holds `multi_shape` as `false` and `max_per_chatter` as `ChatArtService::PER_CHATTER_MIN`, which is 2.
- **C2** [code] `ChatArtService::perChatterLimit()` returns 1 while `multi_shape` is false.
- **C3** [code] While `multi_shape` is true, `perChatterLimit()` returns `max_per_chatter` capped at `max_stack - 1`, and never less than 1.
- **C4** [code] `ChatArtService::addShape()` refuses a shape from a chatter who already has `perChatterLimit()` shapes in the stack, unless Test mode is on and the stream is not confidently live.
- **C5** [code] With `multi_shape` posted as true, `ChatArtSettingsController::saveRules()` requires `max_per_chatter` to be an integer of at least 2 and lower than `max_stack`.
- **C6** [code] With `multi_shape` posted as false or left out, `saveRules()` excludes `max_per_chatter` from the validated data, so the stored number stays.
- **C7** [code] A `saveRules()` post without `multi_shape` passes validation.
- **C8** [code] `chat-makes-art.vue` shows the Shapes per viewer field only while the Allow more than 1 shape per stack switch is on.
- **C9** [test] `ChatArtRoundTest` asserts a chatter stops at their own limit while another chatter still adds, that the count starts again in the next stack, that a stored limit at or above the stack size cannot let one chatter fill the stack, and that a stored limit is unused while the switch is off.
- **C10** [test] `ChatArtSettingsTest` `it saves more shapes per viewer, lower than the shapes per round` asserts the save, both refusal sentences and that switching off keeps the number.

### Unchanged
- The bot relays the same request for a shape: `BotChatArtController::store()` changed in its docblock only.
- The overlay draws from the round's `rules`, built in `ChatArtService::overlayRound()`; the two new settings are not added to it.
- The product page copy in `resources/recipes/chat-makes-art/manifest.json` says one shape per viewer, which is the default. It is not in the diff.

### Risk
The rules are read from the settings on every shape, so switching this on or off applies to the stack
chat is building. The sentence on the settings page and the help page that says changes apply from
the next round was there before this change and is not corrected by it.
