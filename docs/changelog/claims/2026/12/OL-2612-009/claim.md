## OL-2612-009 - feat(bot): the bot settings page is two steps, and it sees the mod land

**Shipped:** 2026-12-06
**Commit:** `git log --grep=OL-2612-009`

### Surface
- `app/Http/Controllers/Settings/BotSettingsController.php` - `show()` adds `setup_command`, `twitch_login` and a deferred `moderation` prop; new private `moderation()` and `setupCommand()`
- `resources/js/pages/settings/integrations/bot.vue` - the status box rebuilt as two steps with a done state, a copy button, a Twitch chat popout and polling; the "How it works" box and the Connected/Not connected badge removed
- `tests/Feature/BotSettingsModerationTest.php` - new file

### Claims
- **C1** [code] `BotSettingsController::show()` passes `moderation` as `Inertia::defer()`, so it is absent from the first page response.
- **C2** [code] `BotSettingsController::moderation()` returns null when `bot_enabled` is false, without calling `BotModeratedChannels`.
- **C3** [code] `BotSettingsController::moderation()` calls `BotModeratedChannels::forget()` before `moderates()`, so every request asks Helix rather than reading the five-minute cache.
- **C4** [code] `BotSettingsController::moderation()` maps `moderates()` true/false/null to `modded`/`not_modded`/`unknown`.
- **C5** [code] A `Throwable` from `moderates()` is caught in `BotSettingsController::moderation()` and returns `unknown`.
- **C6** [code] `BotSettingsController::setupCommand()` returns the first `!word` in the description of the product named by `ProductSetup::activeSlug()`, only when that manifest has `requires_bot` true, else null.
- **C7** [test] `BotSettingsModerationTest` asserts `moderation` loads as `modded`, `not_modded`, `unknown` on a Helix 503, `unknown` on a connection exception, and null with no HTTP sent while the bot is off.
- **C8** [test] `BotSettingsModerationTest` asserts two consecutive views return `not_modded` then `modded` from a Helix sequence, so the answer is not cached between views.
- **C9** [test] `BotSettingsModerationTest` asserts `setup_command` is `!checkin` during a `chat-checkin` setup flow and null outside one.
- **C10** [code] `bot.vue` renders a single green "The bot is ready" block, and no step rows, when `bot.enabled` and `moderation === 'modded'`.
- **C11** [code] `bot.vue` renders a "Back to {productSetup.name}" `Link` to `productSetup.url` inside the ready block only when the shared `productSetup` prop is set.
- **C12** [code] `bot.vue` polls `router.reload({ only: ['moderation'] })` every `POLL_EVERY_MS` (5000) while the bot is on, not ready, and `document.visibilityState` is `visible`, for at most `POLL_FOR_MS` (10 minutes).
- **C13** [code] `bot.vue` restarts the polling window and asks once on the window `focus` event.
- **C14** [code] `openChat()` in `bot.vue` opens `https://dashboard.twitch.tv/popout/u/<twitch_login>/stream-manager/chat` with `window.open` popup features and prevents the anchor default only when `window.open` returns a window.
- **C15** [code] `bot.vue` no longer renders the "How it works" box or a `Badge`.
- **C16** [code] The element carrying `data-product-target="bot-toggle"` is still present in `bot.vue`, wrapping both steps and the ready block.
- **C17** [unverified] The Twitch popout URL opens the logged-in broadcaster's own chat with a message box (seen once in Firefox, 2026-12-06).
- **C18** [unverified] Helix `moderation/channels` lists a channel within seconds of `/mod overlabels`.

### Unchanged
- `BotModeratedChannels` is the same service the product checklist wire `product.bot_modded` reads through `WiringFacts`; it is not in the diff, and its cache TTL still applies to the checklist and the setup banner.
- `BotSettingsController::setEnabled()` and the `settings.integrations.bot.enabled` route that the switch posts to are not in the diff.

### Risk
One Helix call per view of the bot settings page while the bot is on, and one every 5 seconds while
someone sits on step 2, for up to 10 minutes. All on the bot account's token.
