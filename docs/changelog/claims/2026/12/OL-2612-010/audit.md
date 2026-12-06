## Audit of OL-2612-010 - feat(products): a reminder for an unfinished install, and a reward when it is done

**Audited:** 2026-12-06
**Commit:** 0a069de02e270b6b2f86259216021bd9a74b489b (the only commit carrying `Changelog: OL-2612-010`; it is also HEAD at audit time, so every @0a069de0 reading equals @HEAD)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/Recipes/ProductSetupNotices.php:47-49 @0a069de0` - `whereNotNull('recipe_instance_id')`, `whereNull('uninstalled_at')`, `whereNull('completed_at')`; same @HEAD |
| C2 | CONFIRMED | `ProductSetupNotices.php:64,68 @0a069de0` - `$open` filters `ProductSetup::steps()` on `state` = `WiringCatalog::MISSING` (`'missing'`, `app/Support/WiringCatalog.php:36 @HEAD`); finished branch is `$missing === null && $obsDone` |
| C3 | CONFIRMED | `ProductSetupNotices.php:161-169 @0a069de0` - non-alert slugs must all appear in `OverlayAccessLog` through `realLinks()`; `:172` no overlays returns true; `:176` `pageState($user)['live']`; `:179-182` real-link load of a `static` overlay owned by the user within `subDays(30)` |
| C4 | CONFIRMED | `ProductSetupNotices.php:195 @0a069de0` - `whereNull('metadata->purpose')->orWhere('metadata->purpose', '!=', ProductDesigner::TOKEN_PURPOSE)`; `app/Http/Controllers/ProductController.php:1248 @0a069de0` returns `ProductSetupNotices::realLinks($userId)` |
| C5 | CONFIRMED | `ProductSetupNotices.php:72-74 @0a069de0` - `moderates()` only when `requires_bot`; `$requiresBot && $modded === null` returns before the `completed_at` update at `:77` |
| C6 | CONFIRMED | `ProductSetupNotices.php:77-80 @0a069de0` - `completed_at` set, `reward()` (kind `SUCCESS`, `:136`) only when `! predates_setup_notices` |
| C7 | CONFIRMED | `ProductSetupNotices.php:80,145-150 @0a069de0` - chat flag is `$requiresBot && $user->bot_enabled && $modded === true`; one `BotChatOutbox::create` with `sprintf(self::CHAT_LINE, $name)` |
| C8 | CONFIRMED | `ProductSetupNotices.php:86-87 @0a069de0` |
| C9 | CONFIRMED | `ProductSetupNotices.php:37,90-92,123,126 @0a069de0` - `REMIND_AFTER_HOURS = 24`, `installed_at->lte(now()->subHours(...))`, kind `UNFINISHED_SETUP`, link `route('products.manage', ...)` |
| C10 | CONFIRMED | `ProductSetupNotices.php:92 @0a069de0` count = `$open->count() + ($obsDone ? 0 : 1)`; `:106-114` first sentence says "something", only `$missing` (first open wire) is named |
| C11 | CONFIRMED | `database/migrations/2026_12_06_120000_add_setup_notices_to_product_installs.php:29 @0a069de0` - `DB::table('product_installs')->update(['predates_setup_notices' => true])` |
| C12 | CONFIRMED | `app/Notifications/NotificationKinds.php:116-124 @0a069de0` - tone `problem`, `IN_APP => true`, `DISCORD => false`, `locked => []`, details `product` |
| C13 | CONTRADICTED (half) | Compound. Half 1 CONFIRMED: `tests/Feature/ProductSetupNoticesTest.php:118-134 @0a069de0` (unmodded, globe loaded) runs `runSetupNotices()` twice and asserts one reminder with the exact body. Half 2 CONTRADICTED: `:136-147 @0a069de0` (modded, nothing loaded) asserts the exact body and a count of 1, but calls `runSetupNotices()` once (`:141`), so "sent once over two runs" is not asserted for that case. Test passes |
| C14 | CONFIRMED | `ProductSetupNoticesTest.php:149-158 @0a069de0` - unmodded, no load, exact "There are 2 steps missing" body; passes |
| C15 | CONFIRMED | `ProductSetupNoticesTest.php:172-180` (23 h, zero reminders), `:247-256` (uninstalled, zero notifications), `:160-170` (preview load: reminder 1, success 0) `@0a069de0`; all pass |
| C16 | CONFIRMED | `ProductSetupNoticesTest.php:182-200 @0a069de0` - two runs after finishing, one `SUCCESS`, one outbox row equal to the full `CHAT_LINE` text for Chat Checkin; passes |
| C17 | CONFIRMED | `ProductSetupNoticesTest.php:202-213 @0a069de0` - Helix faked 503, zero `SUCCESS`, zero outbox rows, `completed_at` null; passes |
| C18 | CONFIRMED | `ProductSetupNoticesTest.php:215-227` (finished predates: zero notifications, zero chat, `completed_at` set) and `:229-245` (unfinished predates: one reminder, flag false, then one `SUCCESS` and one chat line) `@0a069de0`; both pass |
| C19 | UNVERIFIABLE | tagged [unverified]; a fail-first run against an uncommitted tree is outside the repo by contract |

Tests run: `php artisan test --filter=ProductSetupNoticesTest` - 10 passed (29 assertions).

### Surface
Complete.

### Findings
- **F1** test narrower than claim - C13 says each one-step reminder is "sent once over two runs", but `tests/Feature/ProductSetupNoticesTest.php:136-147 @0a069de0` ("reminds about OBS when the bot is a moderator but the globe never loaded") runs the command once; either add a second `runSetupNotices()` to that test or restate C13 in a new claim so only the first case claims the two-run check.

### Notes
- Unchanged lines hold: `ProductSetup.php`, `BotChatOutbox.php` and `ProductInstall::loaded()` are not in the diff; `first_loaded_at` appears in `ProductInstall.php` only as unchanged context; `STALE_AFTER_SECONDS = 60` at `app/Models/BotChatOutbox.php:32 @HEAD`.
- `ProductController::realLinks()` moved without a behaviour change, so OL-2610-006 C7 still describes the subquery it returns.
- Scope items in the hunks (removed `OverlayAccessToken` import, `withoutOverlapping()` on the schedule, `ProductInstall` docblock now "four moments") are each named in Surface.
