## OL-2612-017 - feat(lists): craft a list command's replies, and refuse a broken if block on save

**Shipped:** 2026-12-11
**Commit:** `git log --grep=OL-2612-017`

### Surface
- `app/Http/Controllers/ListAppenderController.php` - `blocksRule()` added to `value_template`, `success_reply` and `args_empty_reply` validation
- `app/Http/Controllers/Settings/BotCommandsController.php` - `preview()` returns a `problem` key
- `app/Http/Controllers/ListController.php` - `show()` passes a `replyTags` prop (control tag identifiers, list slugs)
- `resources/js/components/bot/ReplyCrafterDialog.vue` - new file: the crafter dialog
- `resources/js/components/lists/AppenderCommandDialog.vue` - Craft buttons, relabelled fields, examples, cooldown presets, `flex-none` textareas
- `resources/js/components/lists/AppendCommandsCard.vue` - passes `replyTags` through to the dialog
- `resources/js/pages/dashboard/lists/show.vue` - accepts `replyTags` and passes it to the card
- `resources/js/utils/replyTags.ts` - new file: menu groups, search, insert edits, plural detection
- `resources/js/utils/replyTags.test.ts` - new file
- `resources/js/utils/plural.ts` - new file: `plural()`
- `resources/js/utils/tagCompletions.ts` - `chat` mode on `CompletionData`, `BOT_TAGS`, `CHAT_LIST_SUFFIXES`
- `resources/js/utils/tagCompletions.test.ts` - chat mode tests
- `tests/Feature/ListAppenderTest.php` - save gate, preview `problem` and `replyTags` tests

### Claims
- **C1** [code] `ListAppenderController::validatePayload()` applies `self::blocksRule()` to `value_template`, `args_empty_reply` and `success_reply`.
- **C2** [code] `ListAppenderController::blocksRule()` fails with `Conditionals::describeProblem()` of `Conditionals::structuralProblem()` when that problem is not null.
- **C3** [test] `ListAppenderTest` "refuses a list command whose template has an unclosed if" asserts a 422 with the describeProblem sentence for each of the three fields, and that no `ListAppender` row is created.
- **C4** [test] `ListAppenderTest` "refuses a stray endif and a foreach on update too" asserts a 422 on `success_reply` through the update route for both inputs.
- **C5** [test] `ListAppenderTest` "saves a list command whose reply has a well-formed if block" asserts a 201.
- **C6** [unverified] C3 and C4 were run against the pre-change `ListAppenderController.php` and all five cases failed.
- **C7** [code] `BotCommandsController::preview()` returns `problem` as the describeProblem sentence, or null when `Conditionals::structuralProblem()` finds nothing. `resolved` and `length` are unchanged.
- **C8** [test] `ListAppenderTest` "reports a broken block from the reply preview, and null when the reply is fine" asserts both cases through `settings.bot.commands.preview`.
- **C9** [code] `ListController::show()` passes `replyTags.controls` as the account's `OverlayControl::tagIdentifier()` values, unique and sorted, and `replyTags.lists` as its `OptionSet` slugs ordered by slug.
- **C10** [test] `ListAppenderTest` "hands the list page the control keys and list slugs the reply crafter offers" asserts `replyTags.lists` and `replyTags.controls` on the `dashboard/lists/show` Inertia page.
- **C11** [code] With `CompletionData.chat` true, `suggest()` offers `BOT_TAGS` in a "Chat command" section, uses `CHAT_LIST_SUFFIXES` for Lists, skips the foreach context, `foreachScopes()` and the `foreach:` / `endforeach` keywords.
- **C12** [code] With `chat` true, the bang completion source in `overlabelsCompletion()` returns null.
- **C13** [test] `tagCompletions.test.ts` "chat mode" pins C11: bot tags offered only in chat mode, `:mine` and `:sum` offered and bare/`:json` not, `if:`/`endif` kept and `foreach:` dropped.
- **C14** [code] `editFor()` inserts a `pipe` item before the closing `]]]` of the tag the cursor is in or directly after, before any ` ??` fallback, and returns null when the cursor is in no tag.
- **C15** [code] `editFor()` returns an empty edit when the tag already contains that formatter, or a fallback when the item is a fallback.
- **C16** [code] `unguardedPlurals()` returns words ending in s that directly follow a `c:list:<slug>:count|mine|sum` tag, excluding `NOT_PLURALS` and words of two letters or fewer.
- **C17** [test] `replyTags.test.ts` pins C14, C15 and C16, including that the live `!apple` reply ending in `apple[[[if:c:list:apple:mine != 1]]]s[[[endif]]]` yields no plural warning.
- **C18** [code] `ReplyCrafterDialog.vue` renders a group's `<ul>` only when `accordionValue` includes the group's key.
- **C19** [unverified] In Firefox against local data with 419 controls, C18 cut the crafter's menu from 2810 DOM nodes to 229 and the time to first frame from about 430 ms to about 200 ms.
- **C20** [code] `ReplyCrafterDialog.vue` emits `update:modelValue` only from `useText()`; Cancel and closing emit nothing but `update:open`.
- **C21** [code] `ReplyCrafterDialog.vue` previews through `route('settings.bot.commands.preview')`, discarding a response whose sequence number is not the latest.
- **C22** [code] The three textareas in `AppenderCommandDialog.vue` carry `flex-none`.
- **C23** [unverified] In Firefox, a textarea given `height: 200px` measured 200px with `flex-none` and 58px with only the `.input-border` class's `flex-1`.
- **C24** [code] A new command in `AppenderCommandDialog.vue` starts with `success_reply` set to `successExample(listSlug)`, which pluralizes `entry` / `entries` with an if block.
- **C25** [code] `COOLDOWN_PRESETS` in `AppenderCommandDialog.vue` is 0, 60, 300, 3600 and 86400 seconds; 86400 is the `max:86400` the controller validates.

### Unchanged
- The cooldown behaviour: `ListAppendService` still checks `BotChatGate::isOffCooldown($appender->last_fired_at, ...)`, one window per command for the whole channel. Only the dialog's wording describes it; the service is not in the diff.
- `OverlayTemplateController::messageBlocksRule()` and `BotCommandValidator::assertBlocksAreWellFormed()`, the two existing callers of the same check, are not in the diff; the list controller has its own copy of the closure.
- The overlay editor's completion: with `chat` absent, `suggest()` and the bang source take the same paths as before, and `TemplateCodeEditor.vue` is not in the diff.

### Risk
An existing List command whose template already holds a broken block keeps working as before, but
cannot be saved again until the block is fixed.
