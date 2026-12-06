## Audit of OL-2612-009 - feat(bot): the bot settings page is two steps, and it sees the mod land

**Audited:** 2026-12-06
**Commit:** 5c4387e4d1c3094e0e9d28285cbc3bdf0f1f4288 (HEAD; no later commits)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/Settings/BotSettingsController.php:46 @5c4387e4` - `'moderation' => Inertia::defer(fn () => $this->moderation($user))`; `tests/Feature/BotSettingsModerationTest.php:48 @5c4387e4` asserts `missing('moderation')` on the first response; same @HEAD |
| C2 | CONFIRMED | `BotSettingsController.php:56-58 @5c4387e4` - `if (! $user->bot_enabled) return null;` before `app(BotModeratedChannels::class)` at :60; same @HEAD |
| C3 | CONFIRMED | `BotSettingsController.php:61 @5c4387e4` `$channels->forget()` precedes `moderates()` at :64; `forget()` is `Cache::forget('bot:moderated_channels')` (`app/Services/BotModeratedChannels.php:60-63 @5c4387e4`), TTL 300 at :27; same @HEAD |
| C4 | CONFIRMED | `BotSettingsController.php:69-73 @5c4387e4` - `match ($modded) { true => 'modded', false => 'not_modded', null => 'unknown' }`; same @HEAD |
| C5 | CONFIRMED | `BotSettingsController.php:63-67 @5c4387e4` - `try { moderates(...) } catch (Throwable) { $modded = null; }` -> `unknown`; same @HEAD |
| C6 | CONFIRMED | `BotSettingsController.php:81-91 @5c4387e4` - `ProductSetup::activeSlug($user)`, `RecipeCatalog::find($slug)`, null unless `$manifest['requires_bot']`, then `preg_match('/!\w+/', $manifest['description'] ...)` first match else null; same @HEAD |
| C7 | CONFIRMED | `BotSettingsModerationTest.php @5c4387e4` - `modded` (:61), `not_modded` (:68), `unknown` on `Http::response([], 503)` (:75), `unknown` on `ConnectionException` (:82), null + `Http::assertNothingSent()` with `bot_enabled => false` (:100-105). `php artisan test --filter=BotSettingsModerationTest`: 8 passed (143 assertions) |
| C8 | CONFIRMED | `BotSettingsModerationTest.php:89-98 @5c4387e4` - `Http::sequence()` `[]` then `424242`; two `moderationOnPage($user)` calls expect `not_modded` then `modded`; passed in the run above |
| C9 | CONFIRMED | `BotSettingsModerationTest.php:107-118 @5c4387e4` - `ProductSetup::start($user, 'chat-checkin')` -> `setup_command` `'!checkin'`; no flow -> `null`; `resources/recipes/chat-checkin/manifest.json:7,17 @HEAD` description's first `!word` is `!checkin`, `requires_bot: true`; passed |
| C10 | CONFIRMED | `resources/js/pages/settings/integrations/bot.vue:37 @5c4387e4` `ready = bot.enabled && moderation === 'modded'`; :158 `v-if="ready"` block with "The bot is ready" (:164); step rows only in the `v-else` template at :181-271; same @HEAD |
| C11 | CONFIRMED | `bot.vue:171-178 @5c4387e4` - `<Link v-if="productSetup" :href="productSetup.url">` "Back to {{ productSetup.name }}" inside the ready block; `productSetup` from `page.props` (:35), shared at `app/Http/Middleware/HandleInertiaRequests.php:139 @HEAD` |
| C12 | CONFIRMED | `bot.vue:46-47 @5c4387e4` `POLL_EVERY_MS = 5000`, `POLL_FOR_MS = 10 * 60 * 1000`; `tick()` :63-66 returns past `pollUntil` or when `visibilityState !== 'visible'`; `askTwitch()` :52-61 returns when `!bot.enabled || ready`, else `router.reload({ only: ['moderation'] })`; interval set :75 |
| C13 | CONFIRMED | `bot.vue:68-71 @5c4387e4` - `wake()` resets `pollUntil` and calls `askTwitch()`; bound to `window` `focus` at :76 |
| C14 | CONFIRMED | `bot.vue:100-116 @5c4387e4` - URL `https://dashboard.twitch.tv/popout/u/${encodeURIComponent(twitch_login)}/stream-manager/chat`; `window.open(..., 'popup,width=...')`; `event.preventDefault()` only inside `if (popup)` |
| C15 | CONFIRMED | `bot.vue @5c4387e4` - no `Badge` import or usage, no "How it works" text; the diff removes both (`Badge` import, `Connected`/`Not connected` badges, the `How it works` `<ol>`) |
| C16 | CONFIRMED | `bot.vue:156 @5c4387e4` - `data-product-target="bot-toggle"` div wraps the ready block (:158) and the `v-else` steps template (:181-271), closing at :272 |
| C17 | UNVERIFIABLE | tagged [unverified] |
| C18 | UNVERIFIABLE | tagged [unverified]; Twitch-side latency, not checkable in-repo |

### Surface
Complete.

### Findings
None.

### Notes
- `bot:moderated_channels` is one key shared by every account, so each view and each 5 s poll of this page refetches and re-puts the answer all readers see (checklist wire, setup banner, the Overload Report chat gate). That keeps the Unchanged line true (TTL still applies) but a Helix 503 during a poll caches `unknown` for every reader for 300 s. Same `forget()`-then-read pattern as `ProductController::show()` (OL-2609-042 C5).
- C13: `wake()` asks only once the deferred `moderation` prop has loaded (`props.moderation !== undefined`, `bot.vue:70 @5c4387e4`), and `askTwitch()` still skips when the bot is off or ready. That is wording, not a finding.
