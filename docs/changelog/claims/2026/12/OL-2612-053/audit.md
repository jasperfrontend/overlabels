## Audit of OL-2612-053 - feat(admin): the funnel shows the two ways people sign up, and counts deleted accounts

**Audited:** 2026-12-30
**Commit:** 0bb19b1935d4895a9152aac34cdee231ca2b5c43 (also HEAD at the time of the audit)
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `routes/web.php:728-732 @0bb19b19` - `if ($isNewUser)`, `rescue(fn () => SignupJourneys::signedUp($user, parse_url($landing, PHP_URL_PATH) ?: '/'))`, then `redirect($landing)` |
| C2 | CONFIRMED | `tests/Feature/LoginRedirectTargetTest.php:91 @0bb19b19` - four datasets, `entry_route` and `entry_slug` asserted in each; ran, passed |
| C3 | CONFIRMED | `tests/Feature/LoginRedirectTargetTest.php:102 @0bb19b19` - `whereNotNull('entry_route')->count()` is 0; ran, passed |
| C4 | CONFIRMED | `app/Support/SignupJourneys.php:115-130 @0bb19b19` - route name or `'/'.uri()`, slug only when `RecipeCatalog::find()` is not null |
| C5 | CONTRADICTED | Journey half and the "after installing" half: asserted. User half: `tests/Feature/WelcomeFunnelTest.php:195 @0bb19b19` asserts `install_page_slug` on the user, not `install_page_at`; ran, passed (F2) |
| C6 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:207 @0bb19b19` - paths of all three rows, and `gained('install', 'listing')` is 0; ran, passed |
| C7 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:245 @0bb19b19` - account created 2026-10-20, path is `unknown`; ran, passed |
| C8 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:253 @0bb19b19` - `signed_up` +1, `deleted` +1, `paths.install.install_page` +1, id absent from `rows`; ran, passed |
| C9 | CONFIRMED | `app/Http/Controllers/Admin/AdminFunnelController.php:213,225,226,230 @0bb19b19` - `whereDoesntHave('user')`, the three keys are literal `null` |
| C10 | CONFIRMED | `tests/Feature/WelcomeFunnelTest.php:271 @0bb19b19`; ran, passed |
| C11 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:284 @0bb19b19` - runs `down()` and `up()`, asserts `entry_route` and `install_page_at` filled, `entry_route` null for the journey without views; ran, passed |
| C12 | CONFIRMED | `resources/js/components/Pagination.vue:89,97-101 @0bb19b19` - default `'page'`, get, set and delete all use `props.pageName` |
| C13 | CONFIRMED | `resources/js/pages/admin/funnel/index.vue:158-168 @0bb19b19` - a `sub` step returns `lost: 0` and does not move `previous` |
| C14 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:342 @0bb19b19`; ran, passed (see Notes) |
| C15 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:355 @0bb19b19` - journey of 91 days and its event gone, the 100-day one with a user kept, also with `all`; ran, passed |
| C16 | CONFIRMED | `tests/Feature/SignupJourneyTest.php:372 @0bb19b19` - count is still 1 after both requests; ran, passed |
| C17 | CONFIRMED | `app/Http/Controllers/Admin/AdminVoidUserController.php:90-93 @0bb19b19` - `signup_journeys.pruned` with `period` and `deleted_count` |

### Surface
Complete.

### Findings
- **F1** [broken] wrong "Came for" - an account that installed product A before this shipped and opens the install page of product B afterwards is shown and counted as having come for B. `WelcomeFunnel::openedInstallPage()` (`app/Support/WelcomeFunnel.php:87 @0bb19b19`) stamps `install_page_slug` without checking that the account already installed something, while `SignupJourneys::openedInstallPage()` (`app/Support/SignupJourneys.php:137 @0bb19b19`) does check; `AdminFunnelController.php:313 @0bb19b19` then reads `install_page_slug` before `installed_slug`. Reproduced with a throwaway test outside the repo: account with `created_at` 10 days ago, no entrance, `POST /products/chat-checkin/install`, a day later `GET /products/chat-tower/install`; the row's `came_for` went from `chat-checkin` to `chat-tower` with `path` still `install`. It reaches every install-path account without an `entry_slug`, and the migration leaves `entry_slug` empty for all existing rows. Do not let an install page opened after the first install decide `came_for`, and add a test for this sequence.
- **F2** [record] test narrower than claim - C5 says the test asserts an `install_page_at` on both the user and the journey, but for the user it only asserts `install_page_slug` (`tests/Feature/WelcomeFunnelTest.php:195 @0bb19b19`), and no other test asserts the user's `install_page_at` is set. The code does write it (`app/Support/WelcomeFunnel.php:87 @0bb19b19`). Restate what the test covers, or assert the stamp.

### Notes
- Tests run: `WelcomeFunnelTest` 15 passed, `LoginRedirectTargetTest` 12 passed, `SignupJourneyTest` 35 passed, `ProductInstallHistoryTest` 6 passed; `npm run typecheck` reported no errors.
- C14: the named test reads `summary.void` only with the toggle off; with `include_deleted=1` it is asserted by `shows admins what void users did last, and no one else` (`tests/Feature/SignupJourneyTest.php:327 @0bb19b19`).
- An admin delete with `delete_content` or `assign_ghost` soft-deletes (`AdminUserController.php:248 @0bb19b19`), so the journey keeps its `user_id`: the funnel counts that account as deleted, but Void users still lists it without the toggle and `prune()` never removes it.
