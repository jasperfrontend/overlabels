## OL-2612-053 - feat(admin): the funnel shows the two ways people sign up, and counts deleted accounts

**Shipped:** 2026-12-30
**Commit:** `git log --grep=OL-2612-053`

### Surface
- `database/migrations/2026_12_30_120000_add_entrance_to_signup_journeys.php` - new file: `entry_route`, `entry_slug` and `install_page_at` on `signup_journeys`, filled for existing rows from their stored page views
- `app/Models/SignupJourney.php` - the three columns
- `app/Support/SignupJourneys.php` - `signedUp()`, `openedInstallPage()`, and `routeFor()` taken out of `destination()`
- `app/Support/WelcomeFunnel.php` - `openedInstallPage()`
- `app/Http/Controllers/ProductController.php` - `manage()` records the visit when the product is not installed
- `routes/web.php` - the Twitch callback records where a new account is being sent
- `app/Http/Controllers/Admin/AdminFunnelController.php` - totals per path, deleted accounts, paged installs
- `app/Http/Controllers/Admin/AdminVoidUserController.php` - `include_deleted` toggle and `prune()`
- `routes/admin.php` - `DELETE /admin/void-users/prune`
- `resources/js/pages/admin/void-users/index.vue` - the prune bar, and a sentence on what the list leaves out
- `resources/js/pages/admin/funnel/index.vue` - two step lists, "Came for", the entrance per signup, a pager under the installs
- `resources/js/components/Pagination.vue` - `pageName` prop
- `tests/Feature/WelcomeFunnelTest.php` - five new tests, two adjusted for deleted accounts
- `tests/Feature/LoginRedirectTargetTest.php` - two new tests, the login helper can create a new account
- `tests/Feature/SignupJourneyTest.php` - four new tests, one adjusted to ask for deleted accounts
- `tests/Feature/ProductInstallHistoryTest.php` - reads the installs from the paged prop

### Claims
- **C1** [code] The Twitch callback in `routes/web.php` calls `SignupJourneys::signedUp()` only when `$isNewUser`, inside `rescue()`, with the path it is about to redirect to.
- **C2** [test] `remembers which page a new account was heading to` asserts the stored `entry_route` and `entry_slug` for an install page, an install page of a product that does not exist, no destination, and a destination on another site.
- **C3** [test] `records no entrance for an account that already existed` asserts no journey holds an `entry_route` after such a login.
- **C4** [code] `SignupJourneys::signedUp()` stores a route name (or the route's URI pattern when it has no name) and a slug only when `RecipeCatalog::find()` knows it; it never stores the address.
- **C5** [test] `stamps the install page only while that product is not installed` asserts no `install_page_at` for an account that opens the page after installing, and one on both the user and the journey for an account that opens it before.
- **C6** [test] `splits signups by the door they came in through` asserts a recorded install-page entrance and an install with no earlier step both land on the `install` path, a dashboard entrance lands on `dashboard`, and a products-page visit after the first install is not counted as a step.
- **C7** [test] `does not guess a door for a signup from before the steps were recorded` asserts the `unknown` path for a signup dated before 2026-10-23 without a stored entrance.
- **C8** [test] `still counts a signup whose account was deleted, on the path it came in through` asserts it is in `totals.signed_up`, `totals.deleted` and `paths.install`, and not in `rows`.
- **C9** [code] `AdminFunnelController::deletedSignups()` reads journeys without a user and sets `on_stream_at`, `banner_at` and `dialog_at` to null for every one of them.
- **C10** [test] `pages the installs apart from the signups, and counts all of them` asserts `INSTALLS_PER_PAGE` rows on the first page, `installs_page=2` leaving the signup list on page 1, and `install_totals.installed` equal to the full count.
- **C11** [test] `works out the entrance of earlier sign-ups from the first page they reported` asserts what the migration fills in for a journey with page views and leaves empty for one without.
- **C12** [code] `Pagination.vue` reads and writes the query parameter named by `pageName`, which defaults to `page`.
- **C13** [code] In `funnel/index.vue` only the numbered steps carry a loss, counted from the numbered step before.
- **C14** [test] `leaves deleted accounts out of the void users list, and still counts them` asserts a journey without a user is listed only with `include_deleted` on, and is in `summary.void` either way.
- **C15** [test] `prunes old deleted accounts and never one that still exists` asserts `prune()` removes journeys without a user past the period, their events with them, and keeps a journey of the same age whose user exists.
- **C16** [test] `refuses a prune without a known period, or by anyone but an admin` asserts nothing is deleted in either case.
- **C17** [code] `AdminVoidUserController::prune()` writes a `signup_journeys.pruned` audit entry with the period and the count.

### Unchanged
- `IdleAccountSweep` decides which accounts are erased from `installed_at` in the same `welcome_funnel` preference the new install-page stamp is written to; it is not in the diff.
- The "Got as far as" steps on Void users come from `furthest_step`, whose values are `SignupJourneys::STEPS`; that still holds `listing` and `product` only, so opening the install page is not one of them.
- `SignupJourneys::prune()`, the daily schedule, still removes journeys after `KEEP_JOURNEY_DAYS` (365).
- Where a login sends people is the same: the safe destination when there is one, `/dashboard` otherwise.

### Risk
The migration adds three nullable columns and fills two of them in the same run. Percentages on the
page drop, because accounts deleted since December 13th 2026 now count as signups. Pruning deleted
accounts on Void users cannot be undone and takes them out of the funnel's numbers as well.
