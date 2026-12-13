## OL-2612-022 - feat(conditions): a pipe on the left of a condition formats the value before comparing

**Shipped:** 2026-12-13
**Commit:** `git log --grep=OL-2612-022`

### Surface
- `app/Support/Dsl.php` - `conditionBodyPattern()` gains an optional pipe group; new `conditionBarePattern()`; shared private `conditionSubject()`
- `resources/js/utils/dsl.ts` - same change to `conditionPattern()`; new `conditionBarePattern()`
- `app/Support/Conditionals.php` - `render()` takes a `locale`; `evaluate()` reads through new `read()`; new `unknownPipe()` and the `unknown_pipe` problem; `conditionKey()` strips the pipe
- `resources/js/composables/useConditionalTemplates.ts` - `ParsedCondition.pipe`; `parseCondition()` and `evaluateCondition()` apply it
- `app/Services/Bot/BotCommandResolver.php` - passes the user's locale to `Conditionals::render()`
- `app/Services/Messages/AlertMessageRenderer.php` - passes the user's locale to `Conditionals::render()`
- `app/Support/ControlConditions.php` - `split()` reads the renumbered capture groups
- `app/Services/OverlayShareService.php` - `referencedKeys()` strips a pipe from a bare condition's key
- `resources/help/pages/conditionals.md` - new section "Format the value before comparing"
- `resources/help/pages/bot/commands.md` - one paragraph on the left-side pipe
- `tests/Feature/BotCommandConditionalsTest.php` - eight new tests
- `tests/Unit/DslTest.php` - expectations moved to four groups; pipe datasets; bare-pattern test
- `resources/js/composables/useConditionalTemplates.test.ts` - new file

### Claims
- **C1** [code] `Dsl::conditionBodyPattern()` captures key, pipe, operator and value as groups 1-4, the pipe built from the spec's `pipeOperator`, `pipeArgs` and `pipeArgsEnd`.
- **C2** [code] `Dsl::conditionBarePattern()` matches a key with an optional pipe and nothing else, groups 1-2.
- **C3** [code] `conditionPattern()` and `conditionBarePattern()` in `dsl.ts` build the same shapes from the same spec keys.
- **C4** [code] `Conditionals::read()` returns the looked-up value unchanged when it is `''`, and otherwise applies the pipe through `PipeFormatter::apply()`.
- **C5** [code] In `useConditionalTemplates.ts`, `evaluateCondition()` applies the pipe through `applyFormatter()` only when the value is not undefined, null or `''`.
- **C6** [code] The right-hand side of a comparison is never formatted on either side.
- **C7** [code] `Conditionals::structuralProblem()` returns `unknown_pipe` when an `if`/`elseif` condition's pipe names no formatter in `Dsl::isFormatter()`.
- **C8** [code] `Conditionals::describeProblem()` words `unknown_pipe` with the list from `Dsl::formatterNames()`.
- **C9** [code] `Conditionals::keys()` reports a piped condition's key without its pipe.
- **C10** [code] `BotCommandResolver::resolve()` and `AlertMessageRenderer` pass the user's `locale` preference to `Conditionals::render()`.
- **C11** [test] `BotCommandConditionalsTest` asserts `[[[if:bot:args.0|login = overlabels]]]` matches `overlabels`, `@overlabels`, `Overlabels` and `@OverLabels`.
- **C12** [test] `BotCommandConditionalsTest` asserts an unknown left-side formatter is refused at save time, in `if` and in `elseif`.
- **C13** [test] `useConditionalTemplates.test.ts` asserts the same four spellings, the literal right-hand side, `|round` comparing numerically and an absent value staying absent.
- **C14** [unverified] Against the tree before this change, 9 tests in `BotCommandConditionalsTest` and 6 in `useConditionalTemplates.test.ts` failed.

### Unchanged
- `Dsl::conditionPattern()` (the allowlist extractor used by `OverlayTemplate::extractTemplateTags()`) already captured only the key before any `|`; it is not in the diff.
- `ControlConditions::problems()` treats a piped `enabled_if` subject as its bare key and runs its choice check against the unformatted right-hand side; it was not taught about pipes.

### Risk
A left-side `|number`, `|currency`, `|date`, `|distance` or `|speed` makes the value locale text, so a numeric comparison on it falls back to a string comparison. Documented on `/help/conditionals`, not refused.
