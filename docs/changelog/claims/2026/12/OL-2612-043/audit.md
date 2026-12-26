## Audit of OL-2612-043 - fix(privacy): never store what is on screen in the new-account click record

**Audited:** 2026-12-26
**Commit:** 77973958585b9edbe29f9bf09eefe328dcf259b5 (also HEAD at the time of the audit)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Support/SignupJourneys.php:167 @77973958` - `target` is `self::ownLabel(...)`; lines 245-250 return the label only when it is a key of the flipped `journeyLabels.json`, else null |
| C2 | CONFIRMED | `resources/js/utils/signupJourney.ts:45,51-55 @77973958` - `LABELS.has(clean) ? clean : null`, `LABELS` built from the imported `journeyLabels.json` |
| C3 | CONFIRMED | `resources/js/utils/signupJourney.ts:67-70 @77973958` - `data-journey` ?? `aria-label` ?? `title` ?? `textContent`, each through `ownLabel()` |
| C4 | CONFIRMED | Script over all 475 entries of `resources/js/utils/journeyLabels.json @77973958`: none contains `://` or `#` |
| C5 | CONFIRMED | `app/Support/SignupJourneys.php:276 @77973958`; run: `/templates/1312/edit/` gives `/templates/{template}/edit`, `/map/x/3` gives `/map/{slug}/{sessionId}`, the same on the plain and the compiled route collection |
| C6 | CONFIRMED | `app/Support/SignupJourneys.php:259,275 @77973958`; run: `/products/chat-tower/settings` comes back unchanged |
| C7 | CONFIRMED | `app/Support/SignupJourneys.php:263-265,274 @77973958`; run: `/no/such` and `//evil` give null |
| C8 | CONFIRMED | `database/migrations/2026_12_27_120000_blank_private_labels_in_signup_journeys.php:497-500 @77973958` - `whereNotIn('target', self::LABELS)` to null |
| C9 | CONFIRMED | Same file, lines 503-509 `@77973958` - the seven prefixes are set to null, then `/[0-9]+` segments become `/{id}` where `href !~ '^/products/'` |
| C10 | CONFIRMED | Same file, lines 495-515 `@77973958` - only `update()` calls in `up()`, `down()` holds a comment only |
| C11 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:92 @77973958` - five data sets, as claimed; passed |
| C12 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:106 @77973958` - eight data sets, list, public map and overlay among them; passed |
| C13 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:123 @77973958` - five clicks, `target` and `href` asserted for each; passed |
| C14 | CONFIRMED | `resources/js/utils/signupJourney.dom.test.ts:33,40 @77973958` - overlay link, `div role="button"`, checkbox, link, label and select all assert a null `target`; passed |
| C15 | UNVERIFIABLE | tagged [unverified] |
| C16 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Ran `php artisan test --filter=SignupJourneyTest` (26 passed), `npm test -- resources/js/utils/signupJourney` (16 passed) and `npm run typecheck` (no errors).
- The migration's `LABELS` and `journeyLabels.json` hold the same 475 entries `@77973958`.
- `SignupJourneys.php:268 @77973958`: an `href` with a backslash makes `Request::create()` throw a `BadRequestException`, which the `HttpExceptionInterface` catch does not cover. The tracker sends `URL.pathname`, which has no backslashes, so only a hand-made request gets there.
- The server reads `resources/js/utils/journeyLabels.json` at runtime. The `Dockerfile` copies it into the runtime image (`COPY . .`) and `.dockerignore` does not exclude it.
