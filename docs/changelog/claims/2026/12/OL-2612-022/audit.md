## Audit of OL-2612-022 - feat(conditions): a pipe on the left of a condition formats the value before comparing

**Audited:** 2026-12-13
**Commit:** 1b312f1bddae181f8b91b3917d2cc2bc19180714
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Support/Dsl.php` `conditionBodyPattern()` + private `conditionSubject()` @1b312f1b - `'/^'.conditionSubject().'\s*('.$ops.')\s*(.+)$/'`, subject is `([keyStart][keyRest]*)(?:pipeOperator([pipeArgs]*[pipeArgsEnd]))?`, so groups 1 key, 2 pipe, 3 operator, 4 value; `tests/Unit/DslTest.php` datasets assert the four groups and pass. Same @HEAD (no diff 1b312f1b..HEAD) |
| C2 | CONFIRMED | `app/Support/Dsl.php` `conditionBarePattern()` @1b312f1b - `'/^'.conditionSubject().'$/'`; DslTest "splits a bare condition into key and optional pipe" passes |
| C3 | CONFIRMED | `resources/js/utils/dsl.ts:63-90 @1b312f1b` - `conditionSubject()` uses `lex.keyStart`, `lex.keyRest`, `lex.pipeOperator`, `lex.pipeArgs`, `lex.pipeArgsEnd`; `conditionPattern()` and `conditionBarePattern()` wrap it as in PHP |
| C4 | CONFIRMED | `app/Support/Conditionals.php` `read()` @1b312f1b - returns `$value` when `$pipe === ''` or `$value === ''`, else `PipeFormatter::apply($value, $pipe, $locale)` |
| C5 | CONFIRMED | `resources/js/composables/useConditionalTemplates.ts:449-458 @1b312f1b` - `applyFormatter(String(variableValue), condition.pipe, locale)` only when `variableValue !== undefined && !== null && !== ''` |
| C6 | CONFIRMED | `Conditionals::evaluate()` @1b312f1b only strips quotes from `$m[4]`; `parseCondition()` in `useConditionalTemplates.ts` @1b312f1b only strips quotes from `comparisonMatch[4]`; "keeps the right-hand side a literal" passes in both suites |
| C7 | CONFIRMED | `Conditionals::structuralProblem()` @1b312f1b line 131 - returns `unknown_pipe` when `isset($token['condition'])` and `unknownPipe()` is non-null; only `if`/`elseif` tokens carry `condition` (`Conditionals.php:322,326 @1b312f1b`); `unknownPipe()` tests `Dsl::isFormatter($name)` |
| C8 | CONFIRMED | `Conditionals::describeProblem()` @1b312f1b - `'unknown_pipe' => ... implode(', \|', Dsl::formatterNames())` |
| C9 | CONFIRMED | `Conditionals::keys()` -> `conditionKey()` @1b312f1b returns `$m[1]` of the body or bare pattern; test "reports the key, not the pipe" passes |
| C10 | CONFIRMED | `app/Services/Bot/BotCommandResolver.php:138,143 @1b312f1b` and `app/Services/Messages/AlertMessageRenderer.php:218,223 @1b312f1b` - `$locale = (string) ($user->preference('locale', 'en-US'))` passed as `locale: $locale` |
| C11 | CONFIRMED | `tests/Feature/BotCommandConditionalsTest.php` "formats the value a condition reads through a pipe on its key" with dataset of all four spellings; `php artisan test --filter=BotCommandConditionalsTest` 40 passed |
| C12 | CONFIRMED | same file, "refuses an unknown formatter on the left of a condition at save time" - `if` case (`lgoin`) and `elseif` case (`nope`) both `REFUSED:`; passed |
| C13 | CONFIRMED | `resources/js/composables/useConditionalTemplates.test.ts` @1b312f1b - `it.each` over the four spellings, "keeps the right-hand side a literal", "compares a piped number numerically" (`round = 3` true, `round > 3` false for 3.4), "leaves an absent value absent"; `npm test -- resources/js/composables/useConditionalTemplates.test.ts` 9 passed |
| C14 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Unchanged line 2 holds as written: `ControlConditions::problems()` is not in the diff, but `split()` (in the diff, listed) now returns the key without its pipe, so a piped `enabled_if` subject now passes the "declared `c:` key" check where before it would have failed it. This is the behaviour the line discloses.
- Tests run: `php artisan test --filter=BotCommandConditionalsTest` (40 passed), `php artisan test tests/Unit/DslTest.php` (34 passed), the Vitest file above (9 passed). HEAD equals the shipped commit.
