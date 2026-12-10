## Audit of OL-2612-015 - feat(lists): countall, a per-chatter count in replies, a queue rule, one command namespace, and the help docs read against the code

**Audited:** 2026-12-10
**Commit:** 816617187900355d8a1c415f2039ff5d1480df73 (single commit carrying the trailer; it is HEAD, so @81661718 and @HEAD are the same tree)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/Lists/ListActionService.php:44 @81661718` - `ACTIONS` ends `'searchall', 'countall'`; `:67` `'countall' => 'moderator'` in `ACTION_DEFAULTS`; `actionCountAll()` `:446` counts with `stripos((string) $item, $keyword) !== false`, the same test `actionSearchAll()` uses at `:404`. `ListActionTest` "countall counts the same entries searchall lists" (`:270`) passes |
| C2 | CONFIRMED | `ListActionService.php:449 @81661718` - no tokens returns `countall needs a keyword: !list <slug> countall <keyword>`; the count reply is `'$keyword' matches $count entry/entries in '$list->slug'.`. `ListActionTest:281-297` assert both forms and pass |
| C3 | CONFIRMED | `app/Services/Bot/BotCommandResolver.php:239-266 @81661718` - `$invoker` is the `mb_strtolower` of `from_user` and `from_user_login` with empties filtered; `:263` sets `:mine` to `''` when `$invoker === []`, else the count of values whose lowercase is `in_array(..., $invoker, true)` |
| C4 | CONTRADICTED (one part) | `tests/Feature/BotListTagsTest.php:194-244 @81661718`, all passing. Substring (`:214`), no invoker (`:226`), tag-shaped name (`:233`) and post-append success reply (`:244`) are asserted. Matching by login is not asserted separately: in the test at `:194`, `from_user` `JasperDiscovers` and `from_user_login` `jasperdiscovers` (`:206`) are the same once lowercased, so the expected `3` still holds if either name is removed from `$invoker`. Ignoring case is asserted |
| C5 | CONFIRMED | `app/Services/Lists/ListAppendService.php:223-232 @81661718` - the `DEDUP_ONCE_IN_LIST` branch compares `mb_strtolower` of each `ListItems::values($currentItems)` to the resolved value and returns before the `ListAppendHistory::where` query at `:238`; `$currentItems` is `$list->items` (`:118`) |
| C6 | CONFIRMED | `tests/Feature/ListAppenderTest.php:128` (refused with `already_in_list`, accepted after the list is emptied) and `:149` (stored `alice` refuses), passing |
| C7 | CONFIRMED | `resources/recipes/follower-bowling/manifest.json:209 @81661718` `"dedup_policy": "once_in_list"` on `!bowl`; migration `2026_12_10_120000_...php:47` reads `primitive_map.list_appenders.bowl` (the key `RecipeInstaller.php:261` writes), `:55` scopes to `$instance->user_id`, `up()` `:21` per_chatter to once_in_list, `down()` `:26` back. `ProductBowlingTest` passes |
| C8 | CONFIRMED | `app/Support/CommandNames.php:54-87 @81661718` - DEFAULTS or user `BotBuiltin` row, then `BotCommand` `:60`, `BotAlias` `:64`, `RecipeChatTrigger` `:68`, `ListAppender` `:72`, `ListMetaCommand` `:83`, `return null` `:87`; the ignore id applies to the COMMAND/ALIAS/APPENDER kinds and META skips the meta check. Same order as `BotCommandMapController.php:85-160 @81661718` |
| C9 | CONFIRMED | `BotCommandValidator.php:78-81`, `BotAliasValidator.php:56-59`, `ListAppenderController.php:124-126`, `ListActionWebController.php:206-208`, all @81661718, call `CommandNames::owner()` then `CommandNames::refusal()` |
| C10 | CONFIRMED | `tests/Feature/CommandNamesTest.php:74,83,92,104,113,128 @81661718` cover the six collisions and the own-name edit (`:92`); 7 tests pass |
| C11 | UNVERIFIABLE | tagged [unverified] |
| C12 | CONFIRMED | `app/Http/Controllers/Api/GpsSessionMapController.php:151-155 @81661718` returns lat, lng, speed, bearing, timestamp, with no accuracy or altitude key; `tests/Feature/GpsPublicPositionTest.php:45-46` asserts both absent and passes |
| C13 | CONFIRMED | `app/Services/TwitchScopeService.php:24-54 @81661718` `REQUIRED_SCOPES` has no `channel:moderate`; `LEGACY_SCOPES` `:103` still lists it |
| C14 | CONFIRMED | `app/Services/External/Drivers/BMACServiceDriver.php:91` unsets `data.total_amount_charged`, `:93` runs `PayloadScrubber::scrub()` @81661718; `tests/Feature/BMACWebhookTest.php:284-305` asserts `phone`, `commission.billing_address` and `commission.buyer.contact_email` dropped and `supporter_name` `John` kept, and passes |
| C15 | CONFIRMED | `app/Services/TemplateDataMapperService.php:223-224 @81661718` paths `goals.data.0.target_amount` / `goals.data.0.current_amount`; `tests/Feature/TemplateTagCatalogTest.php:358-374` passes |
| C16 | CONFIRMED | `resources/js/pages/settings/Account.vue:127 @81661718` `Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }).format(42.5)`; `:214` label `Currency with |currency:EUR:` |

### Surface
Complete.

### Findings
- **F1** test narrower than claim - C4 says `BotListTagsTest` asserts `:mine` matches display name OR login. The test at `tests/Feature/BotListTagsTest.php:194 @81661718` uses a display name and login that are the same once lowercased, so dropping the `from_user_login` match from `BotCommandResolver.php:249` would not fail it. Add a case where the display name and login differ, with an entry that matches only the login.
- **F2** contradicts the record - the BMAC change undoes a decision an earlier claim recorded, and the claim does not cite it. `docs/changelog/claims/2026/09/OL-2609-097/claim.md:72` (Unchanged) says: "`BMACServiceDriver`'s explicit `unset()` of `supporter_email`, `shipping_address`, `total_amount_charged` and `commission.shipping_address` stays as it was ... removing it in favour of the shared scrubber would be a refactor of working code inside a security change". OL-2609-102 C4 (`claim.md:15`) restates those unsets. This commit removes three of the four in favour of `PayloadScrubber::scrub()` (`BMACServiceDriver.php:91-93 @81661718`). The keys are still dropped, because `PayloadScrubber::DENIED_KEYS` lists `supporter_email` and `shipping_address`, and the existing commission test passes. A later claim should record that this supersedes OL-2609-097's Unchanged line and OL-2609-102 C4.

### Notes
- Tests run: `php artisan test` on BotListTagsTest, ListAppenderTest, CommandNamesTest, GpsPublicPositionTest, BMACWebhookTest, TemplateTagCatalogTest, ListActionTest and ProductBowlingTest, all passing. Run alone, two older ProductBowlingTest cases fail on an undefined `installProduct()`, a helper defined in other test files, and they pass alongside `ProductUninstallTest.php`. They are not touched by this diff. `--filter=Help` passes (79).
- C12, C14 and C15 are tagged [code] but each also states a test assertion. Both halves of each are true.
- C11: the removed lines in the diff show that none of the six collision pairs was checked by the old save path it targets. This is consistent with the claim, but no test was run against the parent tree.
- Unchanged line 1: the "two decimals" for a bare `|currency` holds for the ten locales the Account picker offers (`LOCALE_CURRENCY_MAP` symbols are rejected by Intl/ICU). An unmapped locale would get a real USD format (`PipeFormatter.php:135`, `formatters.ts:217`).
