## OL-2612-057 - feat(dashboard): the welcome dialog lets new accounts pick a product, and the funnel follows it

**Shipped:** 2026-12-31
**Commit:** `git log --grep=OL-2612-057` finds this record; the work is in `c5065433`, `bed1e167` and `1335688e`

### Surface
- `config/welcome.php` - new file: the products on the cards, the seasonal one and the stand-ins, each with its line
- `app/Support/WelcomePicker.php` - new file: turns that config into cards
- `app/Http/Controllers/DashboardController.php` - `welcomeProducts` prop, `dismissWelcomeDialog()`
- `app/Models/User.php` - a comment that named the old dialog
- `app/Models/SignupJourney.php` - the four new columns
- `app/Support/SignupJourneys.php` - `choseInDialog()`, `furthest()`, `furthestSql()`
- `app/Support/WelcomeFunnel.php` - the pick, going on to all products and closing the dialog
- `database/migrations/2026_12_31_120000_add_dialog_choice_to_signup_journeys.php` - new file: four columns on `signup_journeys`, one filled from stored clicks
- `routes/web.php` - `POST /dashboard/welcome-dialog/dismiss`
- `app/Http/Controllers/Admin/AdminFunnelController.php` - the dialog's choices per path and per signup, the before and since windows
- `app/Http/Controllers/Admin/AdminVoidUserController.php` - an install page as a step
- `resources/js/components/WelcomeDialog.vue` - three product cards, reports being closed
- `resources/js/components/WelcomeDialog.dom.test.ts` - new file, five tests
- `resources/js/pages/dashboard/index.vue` - hands the cards to the dialog
- `resources/js/pages/admin/funnel/index.vue` - the new steps, "Picked in the dialog", the two windows, skipped steps
- `resources/js/pages/admin/void-users/index.vue` - the install page step
- `resources/js/pages/admin/void-users/show.vue` - the same
- `resources/js/types/index.d.ts` - `WelcomeProduct`
- `resources/js/utils/journeyLabels.json` - `See all products` added
- `tests/Feature/DashboardWelcomeTest.php` - six new tests
- `tests/Feature/WelcomeFunnelTest.php` - eight new tests
- `tests/Feature/SignupJourneyTest.php` - two new tests, one extra assertion in an existing one

### Claims
- **C1** [code] `WelcomePicker::cards()` returns at most as many cards as `welcome.products` plus one, and fills a slot that is null, unlisted, without a `hero` or already shown from `welcome.stand_ins`, in that order.
- **C2** [test] `offers the chosen products, each with an image and an install page that opens` asserts the slugs `twitch-chat-overlay`, `chat-plinko` and `snow-overlay`, that each image file exists, and that each `products.manage` page answers 200 for that product.
- **C3** [test] `fills an empty seasonal slot with the first stand-in` asserts `chat-emote-bubbles` as the third card when `welcome.seasonal` is null.
- **C4** [test] `replaces a product that is not available` asserts the same for a product that does not exist, one that is not listed and one without an image.
- **C5** [code] `DashboardController::index()` passes `welcomeProducts` beside the props listed in OL-2611-022 C1, and it is an empty list when `$isNewUser` is false.
- **C6** [test] `WelcomeDialog.dom.test.ts` asserts each card links to `products.manage` with its slug and `from=welcome-dialog`, and the last link to `products.index` with the same `from`.
- **C7** [test] `WelcomeDialog.dom.test.ts` asserts one POST to `dashboard.welcome-dialog.dismiss` after "Maybe later" and one after Escape, and none after clicking the links.
- **C8** [code] `WelcomeFunnel::openedInstallPage()` stamps `dialog_card_at` and `dialog_card_slug` on the user only when `from` is `welcome-dialog`.
- **C9** [test] `records the first product picked in the dialog, once` asserts the first pick and its time are kept on the user and on the journey after a repeat and after a pick of another product.
- **C10** [test] `records going on to all products and closing the dialog, once each` asserts the first `dialog_at` and `dialog_dismissed_at` on the user, and `dialog_all_at` and `dialog_dismissed_at` on the journey, are kept after a second round.
- **C11** [code] `WelcomeFunnel::dismissedDialog()` stamps the user inside a transaction on a row read with `lockForUpdate()`.
- **C12** [test] `records no dismissal for a visitor or for an admin looking through an account` asserts a redirect for a guest, and no `welcome_funnel` preference on either account while impersonating.
- **C13** [code] `SignupJourneys::choseInDialog()` writes nothing once the journey has an `installed_at`.
- **C14** [test] `still counts what a deleted account did with the dialog` asserts one pick, one visit to all products and one dismissal on the `dashboard` path from three erased accounts.
- **C15** [code] `AdminFunnelController::deletedSignups()` reads `dialog_at` from the journey's `dialog_all_at`; `on_stream_at` and `banner_at` are still null for every deleted account (supersedes OL-2612-053 C9 for `dialog_at`).
- **C16** [test] `keeps someone who picks in the dialog in the dashboard group, all the way to the install` asserts the `dashboard` path for an account with a stored entrance, and for one without whose `welcome_shown_at` is later than its install page.
- **C17** [code] `AdminFunnelController::index()` with `picker=before` covers signups and installs from `BEFORE_PICKER_FROM` (2026-12-14) up to but not including `PICKER_SINCE` (2026-12-31), and with `picker=since` those from `PICKER_SINCE` on; both days start at midnight in the app's time zone.
- **C18** [test] `shows signups from before and since the picker apart` asserts which signups each window lists around both boundaries, and that an unknown `picker` value is ignored.
- **C19** [code] In `funnel/index.vue` the welcome dialog, products page and product page of a signup without a time for them read "skipped" when it has an `install_page_at` or `installed_at`.
- **C20** [code] In `funnel/index.vue` the new dialog steps are `sub` steps, so they carry no loss.
- **C21** [code] `SignupJourneys::furthest()` returns `install_page` for a journey with an `install_page_at`, else its `furthest_step`, else `dashboard`; the Void users list, filter, detail page and `void_by_step` use it (supersedes the "Got as far as" line under Unchanged in OL-2612-053).
- **C22** [test] `does not say someone never left the dashboard who went from the dialog to an install page` asserts `void_by_step`, the `furthest` filter and the detail page for such a journey.
- **C23** [test] `finds the clicks on the dialog button from before the product cards` asserts the migration sets `dialog_all_at` to the earliest stored click on `Go check out the products`, and leaves a journey without one empty.

### Unchanged
- `DashboardController::claimWelcomeDialog()` still decides who gets the dialog and when: no product installed, and not shown in the last 30 days. Closing the dialog is recorded for the funnel only and does not change that.
- `WelcomeBanner.vue`, the card under the dialog that also leads new accounts to the products, is not in the diff.
- `ProductController::manage()`, the install page the cards open, already called `WelcomeFunnel::openedInstallPage()` for a product that is not installed; it is not in the diff.
- `SignupJourney::furthest_step` and `SignupJourneys::STEPS` hold the same values as before; `install_page` is worked out when read and never stored.

### Risk
The migration adds four nullable columns to `signup_journeys` and fills `dialog_all_at` in the same run.
On Void users, existing journeys that opened an install page move from their earlier step to "An install
page". Signups on December 31st 2026 from before the deploy count as since the picker.
