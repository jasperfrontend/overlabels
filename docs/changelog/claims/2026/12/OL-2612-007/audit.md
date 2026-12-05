## Audit of OL-2612-007 - feat(notifications): the bell, notices, bans, Discord and announcements

**Audited:** 2026-12-05
**Commit:** c0546a42 (carries the `Changelog: OL-2612-007` trailer; changelog and claim only) plus the six commits the claim names as the part it ships, audited as one diff with it: 1fbcd29d, 37931438, a777b1e0, af35e474, dedecb1c, 7efe59ef (`git diff 1fbcd29d^ c0546a42`). Below, @c0546a42 is the shipped tree.
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Notifications/OverlabelsNotification.php:18 @c0546a42` - `class OverlabelsNotification extends Notification`, no `implements`; `app/Notifications/Channels/InAppChannel.php:24 @c0546a42` - `parent::send()` (DatabaseChannel) writes the row in the call. Same @HEAD |
| C2 | CONFIRMED | `app/Notifications/NotificationPayload.php:58-67 @c0546a42` - `$tone ??= defaultTone($kind)`; throws when `($tone === 'removal') !== $kept`; `NotificationKinds.php:51 @c0546a42` - `KEPT` is removal_notice, ban_notice. Same @HEAD |
| C3 | CONFIRMED | `app/Notifications/NotificationPayload.php:53 @c0546a42` - `link` rule `regex:#^/(?![/\\])#` (a `/` not followed by `/` or `\`); null allowed. Same @HEAD |
| C4 | CONFIRMED | `app/Notifications/NotificationRouting.php:18-20 @c0546a42` - `isLocked()` returns true before preferences are read. Same @HEAD |
| C5 | CONFIRMED | `app/Notifications/NotificationPrune.php:16-19 @c0546a42` - `whereNotIn('kind', KEPT)`, `created_at < now()->subDays(PRUNE_AFTER_DAYS)`; `NotificationKinds.php:53` - 90; `routes/console.php:247-248 @c0546a42` - `Schedule::call(fn () => NotificationPrune::run())->daily()`. Same @HEAD |
| C6 | CONFIRMED | `app/Notifications/RemovalNotices.php:46-48 @c0546a42` - ghost user returns before `ModerationRecord::remember()` (:52) and `notify()` (:54). Same @HEAD |
| C7 | CONFIRMED | @c0546a42: `AdminTemplateController.php:87,89,93` (hide: validate only when hiding, send inside transaction) and `:109,112,121` (delete); `AdminAccessTokenController.php:70,72,81`; `AdminDuckDesignController.php:55,57,61`. `RemovalNotices::validateReason()` requires `rule` and `facts` (`RemovalNotices.php:33-36`). Same @HEAD |
| C8 | CONFIRMED | `app/Http/Middleware/RequireNoticeAcknowledgement.php:26-48 @c0546a42` - passes non-GET, `expectsJson() && ! X-Inertia`, `impersonating_user_id`, and `routeIs(OPEN_ROUTES)`; list holds `settings.account.destroy`, `overlay.*`, `api.*`. `settings.account.destroy` exists (`routes/settings.php:41 @c0546a42`). Same @HEAD |
| C9 | CONFIRMED | `app/Http/Middleware/CheckBanned.php:13 @c0546a42` - `['notices.banned', 'logout']`; `:45` - `admin.impersonate.stop` passes only with `impersonating_user_id` in session. Same @HEAD |
| C10 | CONFIRMED | `routes/web.php:610-613 @c0546a42` and `DuckDesignerAuthController.php:74-77 @c0546a42` - `Auth::login($user)` then `redirect()->route('notices.banned')`; `Auth::login($user, true)` only after (:616, :80). Same @HEAD |
| C11 | CONFIRMED | `app/Http/Controllers/NoticeController.php:44 @c0546a42` - `abort_unless($user?->isBanned(), 404)`; route has no login middleware (`routes/web.php:258`). @HEAD unchanged for `banned()`; `present()` changed by 7b3f9fa8 (no claim; see Notes) |
| C12 | CONFIRMED | `database/migrations/2026_12_05_000000_create_moderation_records_table.php:23-27 @c0546a42` - id, twitch_id, kind, rule, created_at; `ModerationRecord.php:22,58` - `KEEP_DAYS` 730, `prune()`; `UserDeletionService.php:115 @c0546a42` deletes only `$user->notifications()`, no `ModerationRecord`. Same @HEAD |
| C13 | CONFIRMED | `app/Models/User.php:242,260 @c0546a42` - in `$hidden`, cast `EncryptedOrNull`; `NotificationSettingsController.php:39-42 @c0546a42` - `discord.saved` (bool) and `discord.failed_at` only. Same @HEAD |
| C14 | CONFIRMED | `app/Notifications/Discord/DiscordWebhook.php:24 @c0546a42` - `#^https://(?:(?:ptb\|canary)\.)?discord(?:app)?\.com/api/webhooks/\d+/[\w-]+$#`. Same @HEAD |
| C15 | CONFIRMED | `app/Notifications/Channels/DiscordChannel.php:20-25 @c0546a42` - `SendDiscordNotification::dispatch(...)->afterCommit()`. Same @HEAD |
| C16 | CONFIRMED | `SendDiscordNotification.php:53 @c0546a42` posts through `DiscordWebhook::post()`, which sends `allowed_mentions => ['parse' => []]` (`DiscordWebhook.php:84`); `linkFor()` :100-101 returns `/notices/{id}` for a KEPT kind; `embed()` (`DiscordWebhook.php:56-67`) reads title, body, tone, kind, never `details`. Same @HEAD |
| C17 | CONFIRMED | `SendDiscordNotification.php:55-56,79-94 @c0546a42` - 401/404 (`isDead()`) -> `whereNull('discord_webhook_failed_at')->update(...)`, notify `problem` only when `$flipped !== 0`; `OverlabelsNotification.php:39-41` skips Discord while the stamp is set. Same @HEAD |
| C18 | CONFIRMED | `app/Console/Commands/SyncRecipes.php:43-44 @c0546a42` - dispatch when `$row['new'] && $row['version'] > 1`; `new` is `wasRecentlyCreated` (`RecipeCatalog.php:146 @c0546a42`); no `dispatch` anywhere in `RecipeCatalog.php @c0546a42` (grep). Same @HEAD |
| C19 | CONFIRMED | `app/Services/Recipes/ProductAudience.php:34-35,46-56,65-67 @c0546a42` - non-null `recipe_instance_id`; access log `accessed_at >= $since` by a token whose `metadata->purpose` is null or `!= TOKEN_PURPOSE`; slug of an install overlay, or any static overlay of the account when `static_overlay_ids === []`. Same @HEAD |
| C20 | CONFIRMED | `app/Jobs/AnnounceProductVersion.php:66-75 @c0546a42` - the highest-version changelog entry below the version with a date, `startOfDay()`, else `now()->subDays(90)`. Same @HEAD |
| C21 | CONFIRMED | `AdminAnnouncementController.php:67 @c0546a42` - tone `Rule::in(TONES minus removal)`; :89 `SendNotifications::dispatch`; :91-98 audit `announcement.sent` with `recipients`; kind `ANNOUNCEMENT` :75. Same @HEAD |
| C22 | CONFIRMED | `AdminUpdateController.php:57-66,77 @c0546a42` - `notifyUsers()` only when `notify_users`, 422 for future `published_at`; `notifyUsers` is called nowhere else (only :77, defined :144), so `update()` (:97) never notifies. Same @HEAD |
| C23 | CONFIRMED | `tests/Feature/NotificationSendersTest.php` - "tells installed and active streamers..." leaves out uninstalled, preview-only, 100 days, 40 days (before v1 at 30); "tells each account once..."; "sends an announcement to everyone, following each account's grid, and audits it". Ran with `php artisan test tests/Feature/NotificationSendersTest.php`: 11 passed |
| C24 | CONFIRMED | `tests/Feature/BanNoticeTest.php` - "writes neither the ban nor the notice when the ban fails" (throws on the notifications insert, asserts not banned); "answers every other route a banned account asks for with the bare 404" (see Notes for its sweep); "keeps a minimal moderation record past self-serve erasure...". Ran: 11 passed |
| C25 | CONFIRMED | `tests/Feature/DiscordNotificationTest.php` - "sends nothing to Discord when the sender rolls back" (`Http::assertNothingSent()`); "reports a dead webhook once..." (one `problem` row, `assertSentCount(1)`, 401 and 404). Ran: 22 passed |
| C26 | UNVERIFIABLE | tagged [unverified] (fail-first runs against a tree that no longer exists) |
| C27 | UNVERIFIABLE | tagged [unverified] (manual Firefox run) |

### Surface
Complete. All 77 non-exempt paths of `git diff --stat 1fbcd29d^ c0546a42` are listed; no phantom paths.

### Findings
- **F1** contradiction with the record - the change reverses OL-2611-056 C13 ("DuckDesignerRoleTest 'a banned viewer gets the plain 404 and is not logged in'") without citing it: `DuckDesignerAuthController.php:74-77 @c0546a42` now logs the banned viewer in and redirects to `notices.banned`, and the test was renamed to "a banned viewer is sent to the ban page and nowhere else". A remedy claim should state that it supersedes OL-2611-056 C13.
- **F2** contradiction with the record - the change narrows OL-2611-056 C15 (`closedToViewers()` exempts names starting `ducks.` or equal to `logout`) without citing it: `RestrictDuckDesigners.php @c0546a42` also exempts `notices.`. Neither C8, C9 nor Unchanged mentions this. A remedy claim should record the new exemption and cite OL-2611-056 C15.

### Notes
- The claim writes the shipped range as `1fbcd29d..7efe59ef`, which in git range syntax leaves out 1fbcd29d. The claim says "six commits", so it means the range including 1fbcd29d, and that is what was audited.
- `app/Jobs/AnnounceProductVersion.php:21 @c0546a42` docblock still says it is "Dispatched once per version, by RecipeCatalog". The dispatch is in `SyncRecipes` (C18). The comment is stale and the code is correct.
- `CheckBanned @c0546a42` no longer calls `auth()->logout()` for a banned account, and nothing on the ban path cycles `remember_token`. A remember cookie issued before the ban now reaches only `/banned` while the ban lasts, and keeps working after it expires.
- BanNoticeTest's route sweep covers GET routes with no parameters, minus webhooks and `api/internal/*`. CheckBanned is global middleware and blocks everything else too.
- HEAD drift: 7b3f9fa8 (no trailer) changed `NoticeController::present()` for `acknowledged_at` and extended RemovalNoticeTest. No claim symbol is affected. ef0553cd and d78e922d added duck routes to `routes/web.php`, away from the callback in C10. Other runs, all passing: the four updated tests plus NotificationCore/Bell/RemovalNotice (90), and `notifications.test.ts` in Vitest (6).
