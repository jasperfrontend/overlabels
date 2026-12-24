## Audit of OL-2612-040 - feat(chat-art): let viewers add more than one shape per stack

**Audited:** 2026-12-24
**Commit:** a5ab0fc41f91d0324c9a9f7215412c47da458627 (HEAD at the time of the audit, so @a5ab0fc4 and @HEAD are the same tree)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/ChatArt/ChatArtService.php:83-84 @a5ab0fc4` - `'multi_shape' => false`, `'max_per_chatter' => self::PER_CHATTER_MIN`; `:65` sets the constant to 2 |
| C2 | CONFIRMED | `app/Services/ChatArt/ChatArtService.php:457 @a5ab0fc4` - the ternary returns 1 when `multi_shape` is false |
| C3 | CONFIRMED | `app/Services/ChatArt/ChatArtService.php:457 @a5ab0fc4` - `max(1, min($settings['max_per_chatter'], $settings['max_stack'] - 1))` |
| C4 | CONFIRMED | `app/Services/ChatArt/ChatArtService.php:141 @a5ab0fc4` - a shape needs `$alone` or `$mine < self::perChatterLimit($settings)`; `:127` sets `$alone` to Test mode and not `isConfidentlyLive()` |
| C5 | CONFIRMED | `app/Http/Controllers/Settings/ChatArtSettingsController.php:103 @a5ab0fc4` - `required`, `integer`, `min:` `PER_CHATTER_MIN`, `lt:max_stack` |
| C6 | CONFIRMED | `app/Http/Controllers/Settings/ChatArtSettingsController.php:103 @a5ab0fc4` - `['exclude']` when `$multi` is false; `ChatArtService::saveSettings()` (`:496`) merges the validated keys over the stored ones |
| C7 | CONFIRMED | `app/Http/Controllers/Settings/ChatArtSettingsController.php:102 @a5ab0fc4` - `['sometimes', 'boolean']`; `ChatArtSettingsTest` `it saves the game rules and refuses a budget out of range` passes |
| C8 | CONFIRMED | `resources/js/pages/settings/integrations/chat-makes-art.vue:243 @a5ab0fc4` - `v-if="rulesForm.multi_shape"` on the field's wrapper; the switch at `:237` is bound to the same value |
| C9 | CONFIRMED | `tests/Feature/ChatArtRoundTest.php:129, 141, 154, 164 @a5ab0fc4` - one test per part of the claim, all four pass |
| C10 | CONFIRMED | `tests/Feature/ChatArtSettingsTest.php:106 @a5ab0fc4` - asserts the save, both sentences in full and the kept number; passes |

### Surface
Complete.

### Findings
None.

### Notes
- Ran `php artisan test tests/Feature/ChatArtRoundTest.php tests/Feature/ChatArtSettingsTest.php`: 49 passed, 263 assertions.
- C9: the test at `ChatArtRoundTest.php:154 @a5ab0fc4` stores a limit above the stack size (9 for a stack of 3). A limit equal to the stack size has no case of its own; it takes the same `min()`.
- `chat-makes-art.vue:306 @HEAD` tells streamers "The round chat is building keeps its rules", which is not so for this setting: `addShape()` reads the settings on every shape. The claim's Risk section discloses this.
- `CLAUDE.md:1057-1061 @HEAD` still describes a second shape as always refused and one shape per chatter as the live rule. That is now the default only.
