## OL-2612-007 - feat(notifications): the bell, notices, bans, Discord and announcements

**Shipped:** 2026-12-05
**Commit:** `git log --grep=OL-2612-007` is the shipping commit (changelog and this claim).
The part it ships is the six commits before it, `1fbcd29d..7efe59ef` (`git log --grep='(notifications)'`).

### Surface
- `database/migrations/2026_12_04_200000_create_notifications_table.php` - the notifications table, with a `kind` column
- `database/migrations/2026_12_05_000000_create_moderation_records_table.php`, `app/Models/ModerationRecord.php` - the moderation record
- `database/migrations/2026_12_05_010000_add_discord_webhook_to_users_table.php`, `app/Models/User.php` - encrypted, hidden webhook URL and its failed-at stamp
- `app/Notifications/NotificationKinds.php`, `NotificationPayload.php`, `NotificationRouting.php`, `NotificationPrune.php`, `OverlabelsNotification.php` - the core: kinds, the payload and its schema, the routing grid, the prune
- `app/Notifications/Channels/InAppChannel.php`, `app/Events/NotificationPushed.php` - the in-app driver and its live nudge
- `app/Notifications/Channels/DiscordChannel.php`, `app/Notifications/Discord/DiscordWebhook.php`, `app/Jobs/SendDiscordNotification.php` - the Discord driver
- `app/Notifications/RemovalNotices.php`, `app/Notifications/BanNotices.php` - the two moderation senders
- `app/Jobs/SendNotifications.php`, `app/Jobs/AnnounceProductVersion.php`, `app/Services/Recipes/ProductAudience.php`, `app/Console/Commands/SyncRecipes.php` - many-recipient sends and the product-update audience
- `app/Http/Controllers/NotificationController.php`, `resources/js/pages/notifications/index.vue`, `resources/js/components/notifications/NotificationBell.vue`, `NotificationToneIcon.vue`, `resources/js/utils/notifications.ts`, `notifications.test.ts`, `resources/js/components/AppSidebarHeader.vue`, `resources/js/types/index.d.ts` - the bell and `/notifications`
- `app/Http/Controllers/NoticeController.php`, `app/Http/Middleware/RequireNoticeAcknowledgement.php`, `bootstrap/app.php`, `resources/js/pages/notices/show.vue`, `banned.vue`, `resources/js/components/notifications/NoticeDetails.vue`, `NoticeRedress.vue` - notice pages, the block, the ban page
- `app/Http/Middleware/CheckBanned.php`, `app/Http/Controllers/Ducks/DuckDesignerAuthController.php`, `app/Http/Middleware/RestrictDuckDesigners.php`, `routes/web.php` - a banned account logs in to `/banned` only
- `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/components/ImpersonationBanner.vue` - `notificationsUnread`, and the pending notice shown to an impersonating admin
- `app/Http/Controllers/Admin/AdminTemplateController.php`, `AdminAccessTokenController.php`, `AdminDuckDesignController.php`, `AdminBanController.php`, `AdminUserController.php`, `resources/js/components/admin/RemovalReasonDialog.vue`, `resources/js/pages/admin/templates/show.vue`, `tokens/index.vue`, `ducks/index.vue`, `bans/index.vue`, `sessions/index.vue`, `users/index.vue`, `users/show.vue` - admin removals and bans ask for rule and facts; "warned before"
- `app/Http/Controllers/Admin/AdminAnnouncementController.php`, `resources/js/pages/admin/announcements/index.vue`, `routes/admin.php`, `resources/js/components/AppSidebar.vue` - announcements
- `app/Http/Controllers/Admin/AdminUpdateController.php`, `resources/js/pages/admin/updates/edit.vue` - "Notify users" on publishing a post
- `app/Http/Controllers/Settings/NotificationSettingsController.php`, `resources/js/pages/settings/Notifications.vue`, `resources/js/layouts/settings/Layout.vue`, `routes/settings.php` - `/settings/notifications`
- `app/Services/UserDeletionService.php` - erasure deletes the account's notifications
- `routes/console.php` - two daily prunes
- Tests: `NotificationCoreTest`, `NotificationBellTest`, `RemovalNoticeTest`, `BanNoticeTest`, `DiscordNotificationTest`, `NotificationSendersTest` (new); `BanhammerTest`, `PersistentLoginTest`, `DuckDesignerRoleTest`, `AdminDuckDesignTest` (updated)

### Claims
- **C1** [code] `OverlabelsNotification` does not implement `ShouldQueue`; `InAppChannel::send()` writes the row in the caller's call stack.
- **C2** [code] `NotificationPayload::make()` refuses tone `removal` for any kind not in `NotificationKinds::KEPT`, and any other tone for a kind in it.
- **C3** [code] `NotificationPayload::make()` refuses a `link` that does not start with a single `/`.
- **C4** [code] `NotificationRouting::wants()` returns true for a destination listed in the kind's `locked`, whatever the user's preferences hold.
- **C5** [code] `NotificationPrune::run()` deletes rows older than `PRUNE_AFTER_DAYS` (90) whose kind is not in `KEPT`; `routes/console.php` schedules it daily.
- **C6** [code] `RemovalNotices::send()` writes a `ModerationRecord` and notifies the owner, and returns without either for the ghost user.
- **C7** [code] The admin template hide and delete, overlay-link disable and duck delete paths call `RemovalNotices::send()` inside the same `DB::transaction()` as the change, after `RemovalNotices::validateReason()` requires `rule` and `facts`.
- **C8** [code] `RequireNoticeAcknowledgement` redirects only GET page requests (not JSON without `X-Inertia`), never while impersonating, and never for a route in `OPEN_ROUTES`, which includes `settings.account.destroy`, `overlay.*` and `api.*`.
- **C9** [code] `CheckBanned::BANNED_ROUTES` is `notices.banned` and `logout`; `admin.impersonate.stop` passes only with `impersonating_user_id` in the session.
- **C10** [code] The Twitch callback in `routes/web.php` and `DuckDesignerAuthController` log a banned user in with `Auth::login($user)` (no remember) and redirect to `notices.banned`.
- **C11** [code] `NoticeController::banned()` aborts 404 unless the user is logged in and `isBanned()`.
- **C12** [code] `ModerationRecord` stores twitch_id, kind, rule and created_at only; `prune()` removes rows older than `KEEP_DAYS` (730); `UserDeletionService` does not delete them.
- **C13** [code] `discord_webhook_url` is cast with `EncryptedOrNull` and is in `User::$hidden`; `NotificationSettingsController::show()` sends `discord.saved` and `discord.failed_at`, never the URL.
- **C14** [code] `DiscordWebhook::URL_PATTERN` accepts only https on `discord.com`, `discordapp.com` and their `ptb.`/`canary.` subdomains, path `/api/webhooks/<digits>/<token>`.
- **C15** [code] `DiscordChannel::send()` dispatches `SendDiscordNotification` with `afterCommit()`.
- **C16** [code] `SendDiscordNotification` posts `allowed_mentions` `{parse: []}`, links a `KEPT` kind to `/notices/{id}`, and never puts `details` in the embed.
- **C17** [code] On a 401 or 404 `SendDiscordNotification::markDead()` stamps `discord_webhook_failed_at` with a conditional update and sends one `problem` notification only when the stamp was newly set; `OverlabelsNotification::via()` skips Discord while the stamp is set.
- **C18** [code] `SyncRecipes::handle()` dispatches `AnnounceProductVersion` for every manifest whose row the run created with version above 1; `RecipeCatalog::sync()` and `syncAll()` dispatch nothing.
- **C19** [code] `ProductAudience::activeUserIds()` counts an install only with a non-null `recipe_instance_id` and an `overlay_access_logs` row at or after the given date, by a token whose `metadata->purpose` is not `ProductDesigner::TOKEN_PURPOSE`, for one of the install's `static_overlay_ids`, or any static overlay of the account when that list is empty.
- **C20** [code] `AnnounceProductVersion::activeSince()` is the date of the newest changelog entry below the recipe's version, or 90 days ago when there is none.
- **C21** [code] `AdminAnnouncementController::store()` refuses tone `removal`, writes an `announcement.sent` audit row with the recipient count, and sends kind `announcement` through `SendNotifications`.
- **C22** [code] `AdminUpdateController::store()` sends kind `news` only with `notify_users` true, and refuses it for a `published_at` in the future; `update()` never notifies.
- **C23** [test] `NotificationSendersTest` pins the product-update audience: an uninstalled install, a Designer-preview-only load, a load 100 days ago and a load before the previous version are left out; one notification per account; announcements follow the grid; the audit row.
- **C24** [test] `BanNoticeTest` pins that a ban whose notification insert fails rolls the ban back, that a banned account reaches only `/banned` and logout, and that the moderation record survives erasure.
- **C25** [test] `DiscordNotificationTest` pins that a rolled-back removal sends nothing to Discord and that a dead webhook is reported once.
- **C26** [unverified] Mutants were caught: the ban transaction removed, `afterCommit()` removed, the preview-token exclusion removed from `ProductAudience`, the `new` check removed from the announce hook.
- **C27** [unverified] In Firefox on a local install: acknowledging a removal notice lifts the block; the ban page via impersonation, and Stop impersonating returning to `/admin`; `/settings/notifications` renders; an admin announcement reached the bell. A real Discord webhook was not posted to.

### Unchanged
- IP bans: `CheckBanned` still answers a banned IP with a bare 404 on every route, `/banned` included.
- `AdminUserController::destroy()` (an admin deleting an account) sends no notice; the account and its notifications go together.
- `OverlayRevisions` and its `Queue::after` flush are not in the diff; the announce hook was moved from `RecipeCatalog` to `SyncRecipes` so that `RevisionBackfill::run()`, which calls `syncAll()`, never runs a job mid-command.

### Risk
- The first deploy announces nothing: every shipped version already has its row on prod, and only a newly created row announces.
- The notice page and the ban page carry two "Draft wording" passages (the redress text) awaiting Jasper's copy; the Terms and privacy policy do not yet mention the moderation record or Discord.
