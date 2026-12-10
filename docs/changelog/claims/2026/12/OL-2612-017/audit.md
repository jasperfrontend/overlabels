## Audit of OL-2612-017 - feat(lists): craft a list command's replies, and refuse a broken if block on save

**Audited:** 2026-12-11
**Commit:** 0090d1fe2d94e614ba5d36db4bf4254dc34ec610 (HEAD at audit time, so @0090d1fe and @HEAD are the same tree)
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/ListAppenderController.php:133-135 @0090d1fe` - `value_template`, `args_empty_reply`, `success_reply` each carry `self::blocksRule()` inside `validatePayload()` (line 116) |
| C2 | CONFIRMED | `app/Http/Controllers/ListAppenderController.php:149-162 @0090d1fe` - closure calls `$fail(Conditionals::describeProblem($problem))` when `Conditionals::structuralProblem($value)` is not null |
| C3 | CONFIRMED | `tests/Feature/ListAppenderTest.php:345-358 @0090d1fe` - dataset over the three fields, `assertStatus(422)`, `assertJsonPath("errors.{$field}.0", <sentence>)`, `ListAppender` count 0. `php artisan test --filter=ListAppenderTest`: 3 cases passed |
| C4 | CONFIRMED | `tests/Feature/ListAppenderTest.php:360-369 @0090d1fe` - `putJson` to the update route, 422 + `assertJsonValidationErrors('success_reply')` for `ok[[[endif]]]` and the foreach input; both passed |
| C5 | CONFIRMED | `tests/Feature/ListAppenderTest.php:371-380 @0090d1fe` - `assertCreated()`; passed |
| C6 | UNVERIFIABLE | tagged [unverified] (fail-first run) |
| C7 | CONFIRMED | `app/Http/Controllers/Settings/BotCommandsController.php:166-174 @0090d1fe` - `problem` is `null` or `Conditionals::describeProblem($problem)`; the `resolved` and `length` lines are context, not changed lines, in the diff |
| C8 | CONFIRMED | `tests/Feature/ListAppenderTest.php:382-394 @0090d1fe` - posts to `route('settings.bot.commands.preview')`, asserts the sentence for an unclosed if and `problem` null for a closed one; passed |
| C9 | CONFIRMED | `app/Http/Controllers/ListController.php:108-117 @0090d1fe` - `OverlayControl::where('user_id')->get()->map(tagIdentifier())->unique()->sort()->values()`; `OptionSet::where('user_id')->orderBy('slug')->pluck('slug')` |
| C10 | CONFIRMED | `tests/Feature/ListAppenderTest.php:396-407 @0090d1fe` - `component('dashboard/lists/show')`, `where('replyTags.lists', ['apple','queue'])`, `where('replyTags.controls', [])`; passed |
| C11 | CONFIRMED | `resources/js/utils/tagCompletions.ts @0090d1fe` - BOT_TAGS pushed with `section: 'Chat command'` when `data.chat` (306-310); `data.chat ? CHAT_LIST_SUFFIXES : LIST_SUFFIXES` (313); `data.chat ? null : FOREACH_CONTEXT.exec` (403); `data.chat ? [] : foreachScopes()` (411); `keyword.label.includes('foreach')` skipped (416), which drops `foreach:` and `endforeach` from BLOCK_KEYWORDS (114-115) |
| C12 | CONFIRMED | `resources/js/utils/tagCompletions.ts:650 @0090d1fe` - `if (getData().chat) return null;` first line of `bangSource` |
| C13 | CONFIRMED | `resources/js/utils/tagCompletions.test.ts:258-284 @0090d1fe` - asserts bot tags present in chat and absent in `data`, `:mine`/`:sum` present and bare/`:json` absent, `if:`/`endif` present and `foreach:`/`endforeach` absent, and `[[[foreach:` not `iterable`. `npx vitest run` on both files: 54 passed |
| C14 | CONFIRMED | `resources/js/utils/replyTags.ts:300-316 @0090d1fe` - `closerOfTagAt()` (270-288) finds the closer for the cursor inside or right after a tag, returns null otherwise; non-fallback pipe inserted at `tagStart + fallback` when ` ??` is present |
| C15 | CONFIRMED | `resources/js/utils/replyTags.ts:310-311 @0090d1fe` - `name` is ` ??` or the pipe up to its first `:`; `body.includes(name)` returns `{ from: to, to, insert: '' }` |
| C16 | CONFIRMED | `resources/js/utils/replyTags.ts:326-342 @0090d1fe` - `COUNT_THEN_WORD` matches `c:list:<slug>:(count\|mine\|sum)` then whitespace then `[A-Za-z]+s`; `word.length > 2 && !NOT_PLURALS.has(...)` |
| C17 | CONTRADICTED (C16 part) | `resources/js/utils/replyTags.test.ts @0090d1fe` - C14 (115-130, 139-142) and C15 (132-137) are pinned, and so is the live `!apple` reply (157-162); all passed. C16 is not fully pinned: no input uses `:sum`, and the one excluded short word, `is` (line 153), is both in `NOT_PLURALS` and two letters long, so removing either exclusion alone leaves the test green |
| C18 | CONFIRMED | `resources/js/components/bot/ReplyCrafterDialog.vue:258 @0090d1fe` - `<ul v-if="accordionValue.includes(group.key)">` |
| C19 | UNVERIFIABLE | tagged [unverified] (Firefox measurement) |
| C20 | CONFIRMED | `resources/js/components/bot/ReplyCrafterDialog.vue @0090d1fe` - the only `update:modelValue` emit is in `useText()` (214); Cancel (353) and the Dialog's `@update:open` (220) emit `update:open` only |
| C21 | CONFIRMED | `resources/js/components/bot/ReplyCrafterDialog.vue:178-200 @0090d1fe` - `axios.post(route('settings.bot.commands.preview'))`, and `if (seq !== previewSeq) return;` in both the success and error branches |
| C22 | CONFIRMED | `resources/js/components/lists/AppenderCommandDialog.vue:335 @0090d1fe` - the one `<textarea>`, rendered by `v-for="field in fields"` for the three fields, carries `flex-none` |
| C23 | UNVERIFIABLE | tagged [unverified]. Its premise is in the tree: `.input-border` applies `flex-1` at `resources/css/overlabels-buttons.css:147 @0090d1fe` |
| C24 | CONFIRMED | `resources/js/components/lists/AppenderCommandDialog.vue:67, 78-81 @0090d1fe` - new form sets `success_reply: successExample(props.listSlug)`, which emits `[[[if:<count> = 1]]]entry[[[else]]]entries[[[endif]]]` |
| C25 | CONFIRMED | `resources/js/components/lists/AppenderCommandDialog.vue:142-148 @0090d1fe` - 0, 60, 300, 3600, 86400; `app/Http/Controllers/ListAppenderController.php:132 @0090d1fe` - `max:86400` |

### Surface
Complete.

### Findings
- **F1** CONTRADICTED - C17 says `replyTags.test.ts` pins C16, but the `unguardedPlurals` tests (`resources/js/utils/replyTags.test.ts:145-162 @0090d1fe`) never use a `:sum` tag and never separate the two-letter rule from `NOT_PLURALS` (the one excluded word, `is`, hits both). Add a `:sum` case and a case for a short word not in `NOT_PLURALS` (e.g. `as`) plus a case for a longer `NOT_PLURALS` word (e.g. `this`), or restate C17.
- **F2** scope - `resources/js/components/lists/AppenderCommandDialog.vue @0090d1fe` now shows server validation errors under the three template fields (line 337, `errors[field.key]`) and under cooldown (`errors.cooldown_seconds`). @0090d1fe^, only `errors.command` was rendered (line 153), so a 422 on any other field showed nothing. This is the change that makes C1's 422 visible in the dialog, and no claim or Surface line mentions it. Record it in a new claim.

### Notes
- C13 pins exactly what it lists. It does not assert the "Chat command" section name or that `foreachScopes()` aliases are withheld in chat mode, both of which C11 states.
- C10 asserts `replyTags.controls` only as `[]` for an account with no controls, so the `tagIdentifier()` mapping, dedupe and sort in C9 are code-checked only.
- The dialog's size also changed (`max-h-[85dvh]` to `90dvh`, `sm:max-w-[960px]` to `1000px`, `AppenderCommandDialog.vue @0090d1fe`), cosmetic and not in Surface's description.
- Tests run: `php artisan test --filter=ListAppenderTest` 25 passed; `npx vitest run resources/js/utils/replyTags.test.ts resources/js/utils/tagCompletions.test.ts` 54 passed.
