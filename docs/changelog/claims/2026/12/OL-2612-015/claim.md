## OL-2612-015 - feat(lists): countall, a per-chatter count in replies, a queue rule, one command namespace, and the help docs read against the code

**Shipped:** 2026-12-10
**Commit:** `git log --grep=OL-2612-015`

### Surface
- `app/Services/Lists/ListActionService.php` - `countall` action, its default tier and help strings
- `app/Services/Bot/BotCommandResolver.php` - `loadLists()` takes the bot context and adds `<slug>:mine`
- `app/Models/ListAppender.php` - `DEDUP_ONCE_IN_LIST` added to `DEDUP_POLICIES`
- `app/Services/Lists/ListAppendService.php` - `passesDedup()` handles `once_in_list` against the current items
- `app/Support/CommandNames.php` - new; `owner()` and `refusal()`
- `app/Services/Bot/BotCommandValidator.php` - name check through `CommandNames`
- `app/Services/Bot/BotAliasValidator.php` - name check through `CommandNames`
- `app/Http/Controllers/ListAppenderController.php` - name check through `CommandNames`
- `app/Http/Controllers/ListActionWebController.php` - `saveMeta()` name check through `CommandNames`
- `app/Http/Controllers/Api/GpsSessionMapController.php` - `currentPosition()` drops `accuracy` and `altitude`
- `app/Services/TwitchScopeService.php` - `channel:moderate` removed from `REQUIRED_SCOPES`
- `app/Services/External/Drivers/BMACServiceDriver.php` - stored payload goes through `PayloadScrubber::scrub()`
- `app/Services/TemplateDataMapperService.php` - goal tag paths `target_amount` / `current_amount`
- `database/migrations/2026_12_10_120000_move_installed_bowl_appenders_to_once_in_list.php` - new
- `resources/recipes/follower-bowling/manifest.json` - `!bowl` dedup `once_in_list`
- `resources/recipes/recipe-manifest.schema.json` - `once_in_list` in the dedup enum
- `resources/js/types/lists.ts` - `once_in_list` in the `dedup_policy` union
- `resources/js/components/lists/AppenderCommandDialog.vue` - `once_in_list` option; success reply hint names `:mine`
- `resources/js/components/lists/AppendCommandsCard.vue` - `once_in_list` label
- `resources/js/pages/dashboard/lists/show.vue` - `countall` button in the Inspect group
- `resources/js/pages/settings/Account.vue` - currency preview uses `EUR`; `getDefaultCurrency` import removed
- `CLAUDE.md` - BMAC scrubber line corrected; `CommandNames` note under Bot Commands
- `resources/help/pages/ai.md` - statements corrected to match the code
- `resources/help/pages/blocks.md` - statements corrected to match the code
- `resources/help/pages/bot/aliases.md` - statements corrected to match the code
- `resources/help/pages/bot/commands.md` - statements corrected to match the code
- `resources/help/pages/bot/index.md` - statements corrected to match the code
- `resources/help/pages/bot/random-and-counters.md` - statements corrected to match the code
- `resources/help/pages/chat-emote-bubbles.md` - statements corrected to match the code
- `resources/help/pages/chat-plinko.md` - statements corrected to match the code
- `resources/help/pages/chat-tower.md` - statements corrected to match the code
- `resources/help/pages/conditionals.md` - statements corrected to match the code
- `resources/help/pages/controls.md` - statements corrected to match the code
- `resources/help/pages/deep-dives/follower-bowling-lane.md` - statements corrected to match the code
- `resources/help/pages/deep-dives/math-engine-showcase.md` - statements corrected to match the code
- `resources/help/pages/editor.md` - statements corrected to match the code
- `resources/help/pages/expressions.md` - statements corrected to match the code
- `resources/help/pages/follower-bowling.md` - statements corrected to match the code
- `resources/help/pages/for-creators.md` - statements corrected to match the code
- `resources/help/pages/for-designers.md` - statements corrected to match the code
- `resources/help/pages/formatting.md` - statements corrected to match the code
- `resources/help/pages/help-reference-index-json.md` - statements corrected to match the code
- `resources/help/pages/history-and-updates.md` - statements corrected to match the code
- `resources/help/pages/how-overlabels-works.md` - statements corrected to match the code
- `resources/help/pages/index.md` - statements corrected to match the code
- `resources/help/pages/lists-realtime.md` - statements corrected to match the code
- `resources/help/pages/lists.md` - statements corrected to match the code
- `resources/help/pages/living-title.md` - statements corrected to match the code
- `resources/help/pages/markdown-endpoints.md` - statements corrected to match the code
- `resources/help/pages/overlays-vs-alerts.md` - statements corrected to match the code
- `resources/help/pages/rendering.md` - statements corrected to match the code
- `resources/help/pages/snow-overlay.md` - statements corrected to match the code
- `resources/help/pages/tags-parse-once.md` - statements corrected to match the code
- `resources/help/pages/tutorials/latest-follower.md` - statements corrected to match the code
- `resources/help/pages/tutorials/show-chat-on-screen.md` - statements corrected to match the code
- `resources/help/pages/under-the-hood.md` - statements corrected to match the code
- `resources/help/pages/viewers.md` - statements corrected to match the code
- `resources/help/pages/why-overlabels.md` - statements corrected to match the code
- `resources/help/pages/your-data.md` - statements corrected to match the code
- `resources/help/reference/eventsub-events/prediction-progress.md` - statements corrected to match the code
- `resources/help/reference/foreach-loops/chat.md` - statements corrected to match the code
- `resources/help/reference/template-tags/user_email.md` - statements corrected to match the code
- `resources/help/reference/template-tags/user_type.md` - statements corrected to match the code
- `resources/help/reference/template-tags/user_view_count.md` - statements corrected to match the code
- `tests/Feature/CommandNamesTest.php` - new file
- `tests/Feature/GpsPublicPositionTest.php` - new file
- `tests/Feature/ListActionTest.php` - countall tests
- `tests/Feature/BotListTagsTest.php` - `:mine` tests
- `tests/Feature/ListAppenderTest.php` - `once_in_list` tests
- `tests/Feature/BMACWebhookTest.php` - scrubber test
- `tests/Feature/TemplateTagCatalogTest.php` - goal paths test
- `tests/Feature/ProductBowlingTest.php` - install asserts `once_in_list`

### Claims
- **C1** [code] `ListActionService::ACTIONS` contains `countall`, `ACTION_DEFAULTS['countall']` is `moderator`, and `actionCountAll()` counts the items whose value contains the keyword under `stripos()`, the same match `searchall` uses.
- **C2** [code] `actionCountAll()` replies `'<keyword>' matches <n> entry|entries in '<slug>'.` and with no keyword replies how to use it.
- **C3** [code] `BotCommandResolver::loadLists()` sets `<slug>:mine` to the count of items whose lowercased value equals the lowercased `from_user` or `from_user_login` of the bot context, and to `''` when the context names no invoker.
- **C4** [test] `BotListTagsTest` asserts `:mine` matches display name or login ignoring case, counts whole entries only, is empty with no invoker, does not re-scan a tag-shaped invoker name, and reads the post-append count in an appender success reply.
- **C5** [code] `ListAppendService::passesDedup()` refuses `once_in_list` while any current item equals the resolved value ignoring case, without reading `ListAppendHistory`.
- **C6** [test] `ListAppenderTest` asserts a waiting viewer is refused, is accepted again once the list no longer holds their name, and that a lowercased stored name still refuses.
- **C7** [code] The Follower Bowling manifest installs `!bowl` with `dedup_policy` `once_in_list`; the migration moves each install's `primitive_map.list_appenders.bowl` row from `per_chatter` to `once_in_list`, scoped to the install's user, and `down()` moves it back.
- **C8** [code] `CommandNames::owner()` checks, in order, `BotBuiltin::DEFAULTS` plus the user's `bot_builtins`, `BotCommand`, `BotAlias`, `RecipeChatTrigger`, `ListAppender` and `ListMetaCommand`, ignoring the row being edited, and returns null for a free name.
- **C9** [code] `BotCommandValidator`, `BotAliasValidator`, `ListAppenderController::validatePayload()` and `ListActionWebController::saveMeta()` all refuse a taken name with `CommandNames::refusal()`.
- **C10** [test] `CommandNamesTest` covers a Bot Command against an appender, the meta-command and an alias; an alias against an appender; an appender against an alias; the meta-command against an alias; and editing a command under its own name.
- **C11** [unverified] The six collision tests in C10 failed against the four save paths as they were before this change.
- **C12** [code] `GpsSessionMapController::currentPosition()` returns `lat`, `lng`, `speed`, `bearing`, `timestamp` and no `accuracy` or `altitude`; `GpsPublicPositionTest` asserts it.
- **C13** [code] `TwitchScopeService::REQUIRED_SCOPES` no longer contains `channel:moderate`; `LEGACY_SCOPES` still does.
- **C14** [code] `BMACServiceDriver` unsets `data.total_amount_charged` and then runs the payload through `PayloadScrubber::scrub()`; `BMACWebhookTest` asserts a phone, a billing address and a nested contact email are dropped while the supporter name stays.
- **C15** [code] `TemplateDataMapperService::TAG_CATALOG` maps `goals_latest_target` to `goals.data.0.target_amount` and `goals_latest_current` to `goals.data.0.current_amount`; `TemplateTagCatalogTest` asserts both against a Helix-shaped payload.
- **C16** [code] The Account page currency preview formats 42.5 as `EUR` in the chosen locale and is labelled `Currency with |currency:EUR`.

### Unchanged
- `formatCurrency()` in `formatters.ts` and PHP `PipeFormatter` are not in the diff; a bare `|currency` still prints two decimals, and the help page now says so.
- Existing command-name collisions in the database are not touched; the check runs at save time only.

### Risk
- Every account still holding `channel:moderate` keeps it; a login made after this deploy simply stops asking for it. `ScopeUpdateBanner.vue` still labels it, harmlessly.
