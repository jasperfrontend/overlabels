## OL-2612-043 - fix(privacy): never store what is on screen in the new-account click record

**Shipped:** 2026-12-26
**Commit:** `git log --grep=OL-2612-043`

### Surface
- `app/Support/SignupJourneys.php` - `ownLabel()` and `destination()` in place of `withoutName()`, docblock
- `resources/js/utils/signupJourney.ts` - `ownLabel()` in place of `clip()`, `describeTarget()` uses it, docblocks
- `resources/js/utils/journeyLabels.json` - new file, the click labels that may be stored
- `database/migrations/2026_12_27_120000_blank_private_labels_in_signup_journeys.php` - new file, blanks stored labels and link addresses
- `resources/js/utils/signupJourney.dom.test.ts` - three new tests, two changed, two removed
- `tests/Feature/SignupJourneyTest.php` - three new tests, the account-name test folded into the first of them

### Claims
- **C1** [code] `SignupJourneys::record()` stores an event's `target` only when it is an exact entry of `resources/js/utils/journeyLabels.json`, else null.
- **C2** [code] `describeTarget()` in `signupJourney.ts` returns a `target` only when it is an entry of that same file, else null.
- **C3** [code] `describeTarget()` tries `data-journey`, `aria-label`, `title` and the visible text in that order, and returns the first that is on the list.
- **C4** [code] No entry of `journeyLabels.json` contains `://` or `#`.
- **C5** [code] `SignupJourneys::destination()` returns the URI pattern of the matching GET route, so a route parameter is stored as its placeholder.
- **C6** [code] `SignupJourneys::destination()` keeps the address as sent for a route whose URI starts with `products/`, and for `external:` followed by a host name.
- **C7** [code] `SignupJourneys::destination()` returns null for a path that only the fallback route matches and for a value that does not start with a single `/`.
- **C8** [code] The migration sets `signup_journey_events.target` to null for every row whose target is not in its own frozen `LABELS` list.
- **C9** [code] The migration sets `href` to null for addresses under `/dashboard/lists/`, `/lists/`, `/map/`, `/overlay/`, `/report/`, `/notices/` and `/notifications/`, and replaces numeric segments with `{id}` in the others except those under `/products/`.
- **C10** [code] The migration deletes no rows, and its `down()` restores nothing.
- **C11** [test] `SignupJourneyTest` `it stores a label only when it is one of our own button texts` asserts that an overlay link with a token, a viewer's name, an overlay name and the account's own name are stored as null, and that `Add to OBS` is stored.
- **C12** [test] `SignupJourneyTest` `it stores where a link goes without the names and numbers in its address` asserts eight addresses, among them a list, a public map and an overlay.
- **C13** [test] `SignupJourneyTest` `it blanks what was stored before the fixed list, and keeps the clicks` runs the migration on five stored clicks and asserts each one's `target` and `href`.
- **C14** [test] `signupJourney.dom.test.ts` asserts that `describeTarget()` returns a null `target` for the overlay link, a clickable row and checkbox with a viewer's name, and a link, label and select with typed text.
- **C15** [unverified] Before this change a record on prod held a click label with the first 18 of the 64 characters of an overlay access token.
- **C16** [unverified] The new tests in C11 to C14 were run against the code before the fix, and the cases that expect a private text to be dropped failed.

### Unchanged
- Which accounts are followed, for how long, and which event kinds exist: `trackingFor()`, `followed()` and `KINDS` in `SignupJourneys` are not in the diff.
- An event's `route` is a route name and is stored as sent. `record()` still only clips it.
- The status "Void" on `/admin/void-users` still counts product installs only: `SignupJourneys::status()` is not in the diff.
- `resources/views/legal/privacy.blade.php` and `resources/help/pages/your-data.md` describe this record. Neither is in the diff.

### Risk
The migration permanently blanks labels on prod. Database backups keep the old texts for up to 30
days. A click written by the old container between the migration and the switch to the new one is not
blanked. A button whose text is not on the list shows up in the timeline without a name.
