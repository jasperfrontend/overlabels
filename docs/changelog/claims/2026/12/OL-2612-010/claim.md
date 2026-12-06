## OL-2612-010 - feat(products): a reminder for an unfinished install, and a reward when it is done

**Shipped:** 2026-12-06
**Commit:** `git log --grep=OL-2612-010`

### Surface
- `app/Services/Recipes/ProductSetupNotices.php` - new: checks each unfinished install, sends one reminder and one reward, owns `realLinks()`
- `app/Console/Commands/SendProductSetupNotices.php` - new: `products:setup-notices`
- `routes/console.php` - schedules `products:setup-notices` every five minutes, without overlapping
- `database/migrations/2026_12_06_120000_add_setup_notices_to_product_installs.php` - new: `reminded_at`, `completed_at`, `predates_setup_notices` on `product_installs`, the last set true on every existing row
- `app/Models/ProductInstall.php` - the three new columns in fillable, casts and the docblock
- `app/Notifications/NotificationKinds.php` - new kind `unfinished_setup`
- `app/Http/Controllers/ProductController.php` - `realLinks()` delegates to `ProductSetupNotices::realLinks()`; unused `OverlayAccessToken` import removed
- `tests/Feature/ProductSetupNoticesTest.php` - new file

### Claims
- **C1** [code] `ProductSetupNotices::run()` checks only `product_installs` rows with a `recipe_instance_id`, a null `uninstalled_at` and a null `completed_at`.
- **C2** [code] An install counts as finished in `ProductSetupNotices::check()` when `ProductSetup::steps()` holds no `missing` wire and `obsDone()` is true.
- **C3** [code] `ProductSetupNotices::obsDone()` requires every non-alert overlay in the install's `primitive_map` to have an `overlay_access_logs` row from a token in `realLinks()`; an alert-only install is done when `AlertsOverlay::pageState()['live']` or a real link served one of the account's static overlays in the last 30 days; an install with no overlays is done.
- **C4** [code] `ProductSetupNotices::realLinks()` excludes tokens whose `metadata->purpose` is `ProductDesigner::TOKEN_PURPOSE`, and `ProductController::realLinks()` returns it.
- **C5** [code] For a finished install of a product whose manifest has `requires_bot`, `check()` returns without stamping anything when `BotModeratedChannels::moderates()` is null.
- **C6** [code] A finished install gets `completed_at`; it is sent a `success` notification only when `predates_setup_notices` is false.
- **C7** [code] The reward adds one `BotChatOutbox` row with `ProductSetupNotices::CHAT_LINE` only when the product requires the bot, `bot_enabled` is true and `moderates()` returned true.
- **C8** [code] An unfinished install with `predates_setup_notices` true has it set to false.
- **C9** [code] An unfinished install with a null `reminded_at` and an `installed_at` at least `REMIND_AFTER_HOURS` (24) old gets `reminded_at` and one `unfinished_setup` notification linking to `products.manage`.
- **C10** [code] `ProductSetupNotices::reminderBody()` counts the open wires plus one when OBS is not done, says "something" instead of the product in its first sentence, and names only the first open step.
- **C11** [code] The migration sets `predates_setup_notices` true on every row present when it runs, through `DB::table`.
- **C12** [code] `NotificationKinds::KINDS['unfinished_setup']` has tone `problem`, in-app on and Discord off by default, nothing locked, and a `product` detail.
- **C13** [test] `ProductSetupNoticesTest` asserts the one-step reminder body for an unmodded bot with the globe loaded, and for a modded bot with nothing loaded, word for word, each sent once over two runs.
- **C14** [test] `ProductSetupNoticesTest` asserts the two-step body when neither the mod nor the OBS load is done.
- **C15** [test] `ProductSetupNoticesTest` asserts no reminder before 24 hours, none for an uninstalled product, and that a designer-preview load does not count as OBS.
- **C16** [test] `ProductSetupNoticesTest` asserts one `success` notification and one chat line with the exact `CHAT_LINE` text when an install finishes, across two runs.
- **C17** [test] `ProductSetupNoticesTest` asserts nothing is sent and `completed_at` stays null while Helix answers 503.
- **C18** [test] `ProductSetupNoticesTest` asserts a finished `predates_setup_notices` install is completed with no notification and no chat line, and an unfinished one is reminded and then rewarded once fixed.
- **C19** [unverified] With the guards in C5 and C6 replaced by constants, the C17 and C18 tests failed (run 2026-12-06 against the uncommitted tree).

### Unchanged
- `ProductSetup::STEPS` supplies the step sentences the reminder quotes; it is not in the diff, so the setup banner and the reminder say the same thing.
- `ProductInstall::loaded()` and its `first_loaded_at` stamp are not read by the new code and are not in the diff: the OBS check reads the access log the product page reads.
- `BotChatOutbox::STALE_AFTER_SECONDS` still discards an undelivered chat line after 60 seconds; not in the diff.

### Risk
The first run reminds every existing install that is unfinished and older than a day, once. A
read of prod on 2026-12-06 counted about 105 live installs; the estimate was 15 to 25 reminders.
