# Claude Code Memory Export

Last updated: 2026-08-06

---

## Project Overview

This is a Laravel 12 + Vue 3 application for managing Twitch overlays. It uses Inertia.js for seamless frontend/backend integration, TypeScript for type safety, and TailwindCSS v4 with Shadcn/Vue components for UI.

## Scope Discipline

**Do exactly what was asked. The stated scope is the deliverable.** Overstepping it is
the single thing in this project that has produced an outright angry rejection, and both
times the code that got "improved" was working fine before it was touched.

- **Working code is not a bug because it lacks a guard.** If a fix seems to require
  changing unrelated code that currently works, STOP and say so before touching it.
  Worked example: a cosmetic empty-string edge case was reframed as a broken headline
  feature, the year-old `latest()` pattern was rewritten with defensive gates, and the
  whole thing had to be reverted.
- **Never widen a small ask into an infrastructure change.** "Scrub the bucket name out
  of this PR description" is an edit to a PR description. It is not a new bucket and a
  rewritten git history. Asking permission first does not make the wide version the right
  proposal - propose the narrow one.
- Never rewrite git history, force-push, recreate cloud resources, or touch prod unless
  asked in that moment. Approval for one of these never carries to the next.
- **Smallest diff that solves the stated problem.** Refactors, renames and "while I was in
  there" cleanups are separate work and need their own green light.
- **Finding a bigger underlying problem is a reason to stop and report, not a licence to
  fix it.** Present the finding and wait. That is a good outcome, not an interruption.

## Reporting Back

- **Five bullets maximum, plain language.** Lead with what changed and what to look at.
  Dense end-of-task summaries have twice produced "no idea what this all means", which
  costs a whole extra round trip to undo.
- No file-by-file inventories, no listing what the tests are called, no restating the
  design decisions already recorded elsewhere. Detail that only matters to a future
  maintainer belongs in the changelog or in this file, not in the summary.
- **A root cause is a hypothesis until evidence proves it.** Say "likely X, verifying",
  then show the reproduction, the failing-then-passing test, or the actual output. Never
  assert a fix works without it. Three separate sessions were lost to confident wrong
  diagnoses that had to be unwound. See the `/rootcause` skill.
- Say plainly what was skipped, left out or is still unverified. A quiet omission reads as
  done and gets found out later.

## Essential Commands

### Development
```bash
composer run dev          # Full dev environment (server + queue + vite), aliased as `crd`
php artisan serve         # Laravel server
npm run dev              # Vite dev server
php artisan queue:work   # Queue worker
```

### Testing & Quality
```bash
php artisan test         # PHP tests (Pest framework)
npm test                 # Frontend unit tests (Vitest, run once)
npm run test:watch       # Vitest in watch mode
npm run typecheck        # vue-tsc --noEmit
npm run lint             # ESLint with auto-fix
npm run format           # Prettier formatting
php artisan pint         # PHP code style fixes
```

CI runs the check-mode variants (`pint --test`, `format:check`, `lint:check`) plus `npm test`,
`npm run typecheck` and `pest`. All of them must pass before a PR merges.

Never use bash heredoc (<<EOF) to write files. Always use the Write or Edit tool directly.

### Build & Deploy
```bash
npm run build            # Production build
php artisan migrate      # Run database migrations
php artisan optimize     # Cache configuration
```

## Environment

- Windows 10, PHP 8.4 via Herd (exe at `/c/Users/jmstu/.config/herd/bin/php84/php.exe`)
- `php` is on PATH - use `php artisan ...` directly
- `gh` is available as a GitHub CLI tool
- PostgreSQL database
- Repo: [jasperfrontend/overlabels](https://github.com/jasperfrontend/overlabels) on GitHub
- Do NOT use Linux commands for file manipulation - use Windows equivalents

### Environment Variables

Critical variables:
- `TWITCH_CLIENT_ID`, `TWITCH_CLIENT_SECRET`: Required for Twitch integration
- `APP_URL`: Must be correct for webhooks
- `DB_CONNECTION`: sqlite (default) or pgsql
- `TELESCOPE_ENABLED`: Enable debugging tools (dev only)

## Architecture

### Core Systems

**Twitch Integration**: Deep integration through OAuth and EventSub webhooks. User authentication is based on `twitch_id` (not email). `TwitchApiService` handles all API interactions including token refresh.

**Overlay System**: Templates stored in `overlay_templates` table with a custom `[[[tag]]]` system that parses Twitch data dynamically (see Template Tags below). Access controlled through `OverlayAccessToken` - 64-char hex token lives in the URL fragment (never sent to server), server stores sha256(plainToken). Render pipeline: `authenticate.blade.php` -> `overlay/app.js` (creates Echo/Reverb) -> `OverlayRenderer.vue`.

**Frontend Stack**: Vue 3 components in `/resources/js/`. Inertia.js eliminates separate API endpoints for most operations. Pages in `/Pages/`, reusable components in `/components/`, UI primitives in `/components/ui/`. Components follow Shadcn/Reka-UI/Vue patterns. Composables in `/composables/`, TypeScript types in `/types/`. Tailwind v4 with CSS layers.

**Route Organization**: Routes split across `/routes/`: `web.php` (main), `api.php` (public API), `auth.php` (authentication), `settings.php` (user settings), `admin.php` (admin panel - must load BEFORE the catch-all route).

**API Endpoints**:
- Public overlay rendering: `/api/overlay/render` (rate-limited)
- Twitch webhook: `/api/twitch/webhook`
- External webhooks: `POST /api/webhooks/{service}/{webhook_token}` (no auth/CSRF)
- Template operations require authentication through Inertia

**Testing**: Feature tests in `/tests/Feature/`, unit tests in `/tests/Unit/`. Pest framework with Laravel-specific helpers. Tests use `RefreshDatabase`.

Frontend unit tests are Vitest, co-located as `resources/js/**/*.test.ts`, configured in
`vitest.config.mts` (deliberately separate from `vite.config.mts`, which loads the Vue/Tailwind
plugins and shells out to `git rev-parse` at module scope). Scope is the pure TypeScript Pest cannot
reach - the DSL, tag parser, two-pass template renderer, formatters. `environment: 'node'` for the
`unit` project. Added Aug 2026 alongside the foreach tag-injection fix (PR #230), which had no
automated coverage to catch it.

A second `dom` project runs `*.dom.test.ts` in happy-dom (a simulated DOM, not a browser): components
are mounted with Vue's own `createApp()`, and anything that draws, such as three.js, is faked. First
used for the Chat Checkin globe missing real checkins (OL-2611-049). A real-browser run (Vitest
Browser Mode with the installed Firefox) is still an open decision.

### Key Architecture Notes

- `useEventSub.ts` reuses `window.Echo` instead of creating a duplicate connection
- `useOverlayHealth.ts` composable handles: retry with backoff, WebSocket monitoring, periodic health checks, auto-reload
- Banner styles live in the blade template (not in Vue) so they're available before Vue mounts
- Overlay auth uses 64-char hex tokens in URL fragments (never sent to server)
- Two broadcast channels: `twitch-events` (global) and `alerts.{user_twitch_id}` (per-user)
- **The Add to OBS dialog never shows the link** (OL-2612-050, `ObsLinkTile.vue`). A streamer live on stream read none of the text, selected the URL by hand and pasted it into a source of his own, which OBS starts at 800x600. A dragged link carries `layer-name` (and `layer-width`/`layer-height` for an overlay that is not full screen), which OBS turns into the source's name and size. Do not bring the URL box back, and do not make the tile an `<a>`: browsers show a link's address on hover and while dragging.
- OBS browser sources can't show console errors - visual banners are the only way to communicate errors to streamers

### Important Services

- `TwitchApiService`: All Twitch API interactions (including `getStreamStatus()` for Helix stream checks)
- `StreamStateMachineService`: Deterministic stream state machine with confidence-based Helix verification
- `StreamSessionService`: Stream session lifecycle (open/close sessions, reset controls, per-stream counters)
- `TemplateDataMapperService`: owns `TAG_CATALOG` (every static template tag) and maps a Twitch payload onto it
- `OverlayAccessService`: Access control for overlays
- `AdminAuditService`: Append-only audit logging
- `ExternalControlService`: External service control updates
- `ExternalAlertService`: External service alert dispatch
- Queue workers handle background tasks (EventSub processing)

## Stream State Machine (Implemented Apr 2026)

- Deterministic state machine: `offline` -> `starting` -> `live` -> `ending` -> `offline`
- `stream_states` table: user_id (unique), state, confidence (float 0-1), last_event_at, last_verified_at, helix_stream_id, current_session_id (FK), grace_period_until
- EventSub events only trigger transitions (set state to starting/ending with confidence 0.25). Helix API (`GET helix/streams`) is the source of truth.
- **`stream.online` fires once, so an account set up mid-stream never gets it** (OL-2612-048). `FinalizeEventSubSetup` therefore asks Helix once, through `pickUpRunningStream()`, and only for an account in `offline`. A yes enters at `starting` like the event would; the confidence window is unchanged.
- **A refused `!stack` or `!checkin` asks Twitch again** (OL-2612-049, `LiveRecheck`): at most once a minute per channel, as a queued job, and the bot says "Found it" once the stream is confirmed. After a "not live" answer chat gets the plain refusal and later checks are silent. A stream we saw end stays ended for 5 minutes, because Helix can lag and a wrong pick-up would reset the per-stream counters. The streamer is never asked to confirm being live: Twitch knows, and the heartbeat would overrule them.
- `StreamStateMachineService`: core service with `handleEventSubOnline()`, `handleEventSubOffline()`, `verify()`, `transitionToLive()`, `transitionToOffline()`
- `VerifyStreamState` job: polls Helix, updates confidence (+/- 0.25), evaluates transitions. Self-dispatches with delays (10s for starting/ending, 60s heartbeat for live).
- Confidence threshold: 0.75 required for live/offline transitions. `StreamState::isConfidentlyLive()` checks both state and confidence.
- Grace period: 120 seconds in `ending` state before finalizing. Handles OBS crashes - if Helix shows stream is back, reverts to `live`.
- Session stitching: if stream goes offline and comes back within 5 minutes, existing session is reopened (ended_at cleared) instead of creating new.
- Retroactive repair: session `started_at` corrected to match Helix `started_at`.
- Event grouping: `stream_session_id` FK on `twitch_events` and `external_events`. Stamped via `stampEventsWithSession()` once at the go-live transition - it only covers the ~seconds between `started_at` and Helix confirmation, so events arriving DURING the live stream keep a null FK and are never re-stamped. The FK is near-empty in practice: do NOT group per-session with `WHERE stream_session_id = ...`. Aggregate by a per-session time window over `created_at`/`twitch_timestamp` instead (see `StreamSessionController::buildWindowsCte()`).
- `StreamSessionService::isLive()` and `handleEvent()` now use confidence-based check instead of raw session existence.
- Broadcasting handled by state machine (removed from `openSession`/`closeSession`). `StreamStatusChanged` includes state, confidence, startedAt.
- Safety-net scheduler: every 5 minutes, re-dispatches VerifyStreamState for stuck states (last_verified_at > 5 min ago).
- App access token cached for 50 minutes in `TwitchEventSubService::getAppAccessToken()`.
- Frontend: `useStreamState` composable, green/orange dot on avatar in `AppHeader.vue`, uptime counter.

## Controls System (Implemented Feb 2026)

- `overlay_controls` table: id, overlay_template_id (nullable!), user_id, key, label, type, value, config (json), sort_order, source, source_managed
- `OverlayControl` model: `sanitizeValue()`, `resolveDisplayValue()`, `createForTemplate()`, `provisionServiceControl()`, `broadcastKey()`
- Carbon `diffInSeconds` bug: use `$start->diffInSeconds($now)` not `$now->diffInSeconds($start)` (latter returns negative)
- Template syntax: `[[[c:key]]]` or namespaced `[[[c:kofi:donations_received]]]` - colon already in regex char class
- Broadcast: `ControlValueUpdated` -> `alerts.{twitch_id}` channel, broadcastAs `control.updated`
- Service-managed controls: `source_managed=true` -> `setValue()` and `update()` return 403
- User-scoped controls: `overlay_template_id=null`, available in all user's overlays
- Namespaced broadcast key: "kofi:donations_received" -> stored in data as "c:kofi:donations_received"
- Empty `overlay_slug` in broadcast = user-scoped; OverlayRenderer applies to all overlays

### Control reset lifecycle (fixed Aug 2026)

- **The go-live reset is scoped by KEY, never by source.** `StreamSessionService::resetControls()` selects on `PER_STREAM_CONTROL_KEYS`, the ten `*_this_stream` counters. Do not widen it back to `where('source', 'twitch')` with no key filter.
- A key belongs on that list only if its label promises per-stream scope. The reset is the *only* thing implementing that promise: `handleEvent()` increments purely additively (`$current + $step`) and nothing else ever zeroes a counter.
- The three `latest_cheer*` presets deliberately do NOT reset. They are most-recent values, and all 25 equivalents across the five donation services persist across streams. They were swept into the reset for four months because they share `source='twitch'` with controls the filter predated - which broke the bits/donation parity they were added (`c6be780`) to provide.
- `latest_cheerer_name` is a `text` control with no `config`, so the old reset wrote `(string) ($control->config['reset_value'] ?? 0)` = the literal string `"0"` into it. `"0"` is falsy in conditionals (`useConditionalTemplates.ts`) but a bare `[[[c:key]]]` renders it verbatim - `replaceTagsWithFormatting` blanks only on undefined/null/object/`''`, and `?? default` backstops absence only.
- `_at` is `$control->updated_at` (`OverlayTemplateController` render query), so ANY write moves it. That is why a control being reset at go-live won every `latest()` race at stream start. `latest()`/`toComparable()` are correct and are not the place to fix anything.
- `GpsIntegrationController::resetControls()` is the reference shape: explicit key list, per-session keys only, cumulative `distance` left alone behind a separate manual endpoint.
- Pinned by `tests/Feature/StreamControlResetTest.php` (9 tests). Three assert the behavior and were verified to fail against the old filter; the rest pin scoping (other users, other sources, user-created controls sharing a key name).
- A per-control "should this survive the reset" toggle was discussed and deliberately parked. If revisited: `config['reset_on_stream_start']` needs no migration, but `update()`/`setValue()` 403 on `source_managed` - which is every control the reset touches - so it needs a carve-out or a separate surface.

## Pipe Formatting System (Implemented Apr 2026)

- Syntax: `[[[tag_name|formatter]]]` or `[[[tag_name|formatter:args]]]`
- Built-in formatters: `round`, `duration`, `currency`, `date`, `number`, `uppercase`, `lowercase`
- Duration patterns: `hh:mm:ss`, `mm:ss`, `dd:hh:mm:ss` etc. - units overflow into the largest present unit
- Formatter utility: `resources/js/utils/formatters.ts` - pure functions, zero dependencies, uses native `Intl` APIs
- `OverlayRenderer.vue` uses `TAG_REGEX` for single-pass replacement: matches tag + optional pipe, resolves value, applies formatter
- `TAG_REGEX`: `/\[\[\[([\w.:\-]+)(?:\|([\w.:\- ]+))?]]]/g` - group 1 = tag key (hyphens supported for any future hyphenated service names), group 2 = pipe expression
- PHP `extractTemplateTags()` regex: `/\[\[\[([a-zA-Z0-9_.][a-zA-Z0-9_.:\-]*?)(?:\|[a-zA-Z0-9_.:% -]+)?]]]/` - tag key includes hyphens; pipe char class includes space for patterns like `date:dd-MM-yyyy HH:mm`
- PHP `extractTemplateTags()` strips pipe expressions to extract clean tag names for the allowlist
- Global locale stored on `users.locale` (default `en-US`), passed via API response as `json.locale`
- Settings UI: Appearance page has locale picker with live number/currency/date preview

## Template Tags (rewritten Aug 2026)

- **`TemplateDataMapperService::TAG_CATALOG` is the one and only declaration of a static template
  tag.** One entry per tag carrying path, category, type, label, description and sample.
  `getTemplateMappings()`, `getTagCategories()`, `getAvailableTemplateTags()`,
  `getSampleTemplateData()` and `tagBrowser()` are all derived from it. **Adding a tag is one entry
  there and nothing else** - no migration, no seeding, no backfill.
- **There is no tags table.** `template_tags`, `template_tag_categories`, `template_tag_jobs` and
  `user_templates` were dropped in PR #264. Every account gets the identical list, so there was
  nothing to store: prod held 1155 rows expressing 82 distinct names, none ever edited. Gone with
  them: `JsonTemplateParserService`, `GenerateTemplateTags`, `CleanupRedundantTags`, the admin Tags
  screen, the ghost-user tag reassignment and the deletion bookkeeping.
- **Before that, the generator walked the Twitch JSON payload and invented tag names from paths**,
  so your tag list was a snapshot of what your account happened to contain the night you signed up,
  and a second job existed to delete a subset of the artefacts the first one made. Do not
  reintroduce anything shaped like that.
- **A drift guard test is load-bearing.** The mapping, categories, descriptions and samples used to
  be four hand-maintained lists, and they disagreed: `[[[channel_tags]]]` and
  `[[[followers_latest_name]]]` were advertised, described and previewed by the tag browser while
  the mapping produced neither, so both rendered nothing for months. `TemplateTagCatalogTest`
  asserts every tag the categories advertise is one the mapping produces. Keep it.
- **Do not gate tags per account.** An affiliate/scope gate was built and deleted before merge:
  Twitch serves subscriptions and goals only to affiliates, so those tags resolve to empty for
  everyone else, and empty renders as nothing. Meanwhile the starter kit every account copies
  already references `subscribers_*`, so a gate hides tags sitting in the user's own overlay.
- **`user_*` is the most recent user who triggered an event, NOT your account.**
  `OverlayRenderer.vue` spreads each inbound EventSub payload straight into the overlay's tag data,
  and Twitch names the acting user's fields `user_*`, so one follow repoints every bare `user_*` tag
  at the follower. This is intended and is what the callout in `TemplateTagsList.vue` warns about.
  `[[[channel_avatar]]]` exists because of it: EventSub calls the broadcaster `broadcaster_user_*`
  and never `channel_*`, so nothing in an event payload can collide with a `channel_*` tag. Two
  tests pin that - one that no channel tag intersects the event keys, one that the `user_*`
  collision still exists.
- **`/tags` is a live reference, not a generator.** Built per request from the catalog with the
  account's own values. A tag with no live value shows NOTHING - never the catalog sample, which
  reads as real data (`overlay_name` once displayed "My Awesome Overlay"). It mirrors
  `ControlsManager.vue` for filter, collapse-all and grouping; keep the two in step.
- List-valued tags (`channel_tags`, `channel_content_labels`) join with commas via
  `JOINED_ARRAY_TAGS` and join **scalars only** - Twitch's PATCH body for content labels uses
  objects, and a bare `implode()` on that shape would print the word `Array` onto a stream.

## Bot Commands, and what "expression" is allowed to mean (renamed Aug 2026)

- **"Expression" means a jsep formula in an Expression Control. Nothing else.** It previously meant six
  things. If you are about to name something "expression", it had better be evaluated by
  `expression-engine.mjs`.
- `BotCommand` / `bot_commands` = the user's custom chat commands (was `BotExpression` /
  `bot_expressions`). `BotBuiltin` / `bot_builtins` = the per-user registry of which BUILT-IN verbs are
  enabled and at what tier (was `BotCommand` / `bot_commands`). The two swapped names in one migration.
- Columns: `bot_commands.reply` is the templated text the bot speaks (was `expression`).
  `bot_commands.hidden` and `bot_aliases.hidden` (were `hidden_from_commands`).
- `overlay_templates.tts_message` and `overlay_templates.chat_message` (were `tts_expression` and
  `bot_message_expression`). `App\Services\Messages\PipeFormatter` (was `Expressions\ExpressionFormatter`)
  and `AlertMessageRenderer` (was `AlertExpressionRenderer`).
- `BotCommandMapController` serves the whole command map (`GET /internal/bot/commands`).
  `BotCommandController` is the fire endpoint. Do not conflate them.
- **The command map `type` discriminator and every `/internal/bot/*` URL are cross-repo contracts.** The
  bot lives in its own repo and deploys independently, so changing one is a four-step rollout, in order:
  the bot learns the new value while still accepting the old, the app switches to emitting the new one
  behind a compatibility alias, the bot drops the old value, the app deletes the alias. Skipping ahead
  breaks every custom chat command in every channel for the length of the gap. `type` is
  `builtin | custom | alias | recipe_trigger | list_append | list_meta`; `custom` was `expression` until
  Aug 2026, and the rename above is the worked example of the full sequence.
- **Every chat command name is checked by `App\Support\CommandNames::owner()`** (Dec 2026): built-ins,
  Bot Commands, aliases, recipe triggers, List appenders and the `!list` meta-command are one namespace,
  and the command map settles a clash silently in that order. The four save paths (both bot validators,
  `ListAppenderController`, `ListActionWebController::saveMeta`) used to each check a different subset.
  A new kind of chat command adds itself there, not a fifth hand-rolled check. Existing collisions in
  prod were left as they are.
- In the bot's `src/bot.js`, a local dispatcher must never share a name with the API function it
  imports from `overlabelsApi.js` - the inner call resolves to the dispatcher itself and recurses
  forever. Convention there is API `fireX`, local `fireXInvocation`.
- **The bot repo has a test suite as of Aug 2026: `npm test`** (56 tests, `node:test`, zero
  dependencies, CI on PRs). Run it for anything you touch there. It still has NO lint script, so
  `node --check` remains the only check for files the suite does not reach (`reverbClient.js`, most
  of `bot.js`). Tests stub `global.fetch` rather than mocking `overlabelsApi.js`, because that is
  the single door everything outbound goes through - keep new tests on that pattern, and import
  `test/setup.js` FIRST in every test file or `config.js` throws on missing env at import time.
- Past changelog entries were deliberately NOT rewritten by the rename. They record what was true when
  they were written. Same for the dated design specs in `resources/help/reference/*.md` (depth 0,
  not served - `HelpReferenceService` scans `depth == 1` only).
- **Migrations must not reference Eloquent models. Use `DB::table('literal_name')`.** A migration is
  dated but its model references are not: `App\Models\X` resolves against today's codebase, so a
  rename silently repoints an old migration at a different table and a moved method makes it fatal.
  All six bot seed migrations had both problems after the rename above, and their `down()` deletes
  would have taken real user rows with them (swept Aug 17th 2026 - that changelog entry is the worked
  example). Freeze any seeded list as a literal in the file too, or a migration dated in April will
  seed whatever the constant grew into by August.
- **`[[[if]]]` / `elseif` / `else` / `endif` work in bot command replies AND alert TTS / chat
  messages (Aug 26th 2026).** `App\Support\Conditionals` is the PHP if-family half of the overlay
  block engine, same evaluation rules, run on the source BEFORE the single tag pass in both
  `BotCommandResolver` and `AlertMessageRenderer`. `foreach` is refused at save time - a message is
  one line. `Conditionals::describeProblem()` is the ONE place the save-gate sentences live (bot
  validator and `OverlayTemplateController::messageBlocksRule()` both call it). The earlier "no if in
  chat, per the tags-never-reparse rule" claim was a mis-citation: that rule bans rescanning
  substituted output, and blocks never touch output. `counter:` inside a condition only reads.
- **A new builtin bot command is two edits, always.** `BotBuiltin::DEFAULTS` for everyone who opts in
  from now on, and a backfill migration for everyone who already has. Ship one without the other and
  the command works for exactly one of those two groups and is silent for the other - no error
  anywhere, because the bot's dispatcher drops commands missing from the map by design. This has
  happened twice (`!s` in April, `!followage` / `!accountage` in May).
  **The exception is a product's own verbs: `BotBuiltin::INSTALL_ONLY`** (Duck'n Quack's `duck`,
  `pop`, `quack`, Nov 2026). They are not in DEFAULTS and have no backfill: `installFor()` adds them
  when the product is installed, skipping a name the account already uses, and `uninstallFor()`
  removes them. Keep them out of DEFAULTS, which doubles as the reserved-word list, so installing
  nothing never reserves `!pop` in a channel. Each entry still declares its `owner` and `service`.
- **Every builtin declares an `owner` in that same DEFAULTS entry, and it is not a column** (Sept
  10th 2026, OL-2609-062). `OWNER_USER` is the streamer's to switch off and re-tier on
  `/settings/bot/builtins`; `OWNER_PRODUCT` (plus a `service` key - `!stack`/`!tower`/`!checkin`) and
  `OWNER_PLATFORM` (`!enablecontrols`/`!disablecontrols`) are frozen, and
  `BotBuiltinsController::update()` **403s them rather than the page merely hiding the knob** - the
  same arrangement `OverlayControl::setValue()` has for `source_managed`. Ownership is a property of
  the verb, identical for every account, so there is nothing to store and the two edits above stay
  two. A product's command is frozen because disabling it breaks the product the streamer installed,
  from a page that looks unrelated to it; the controls pair is frozen because it IS the master switch
  for `controls_enabled`, so switching it off strands that switch with no chat route back.
- **`enabled` and `permission_level` on `bot_builtins` were always honoured - there was just no UI.**
  The command map has filtered `->where('enabled', true)` and published the tier since the registry
  existed, so the page writes two columns the bot already read. That is why switching a builtin off
  needed no bot change. A per-builtin cooldown WOULD: builtins are the one command type with no
  `cooldown_seconds` anywhere and they ride the bot's channel-wide `COMMAND_COOLDOWN_MS`. Adding one
  is an additive map field (bot learns to read it with the channel window as fallback, then the app
  emits it), not a `type` change - two steps, not four. Not built; product commands take their pacing
  from their integration's own setting instead.

## Living Twitch Title (Sept 2026)

- `/settings/title`, `LivingTitleService`, `SyncLivingTitle`, `preferences.living_title`. A one-line
  tag template rendered by **`BotCommandResolver` unchanged** (same shape and data as a bot reply,
  bot-context tags resolve empty) and PATCHed to Twitch through `TwitchApiService::updateChannel()`,
  **the only write helper the platform has**. Scope `channel:manage:broadcast` is in
  `REQUIRED_SCOPES`; every pre-existing account re-auths once.
- **Three rules, not negotiable.** (1) `channel_title` is refused in the template - our PATCH fires
  `channel.update`, the app consumes it, the tag would feed on itself. `rand:` and list `:random`
  are refused beside it: a value that differs every render defeats "only write on change". (2) A
  `channel.update` whose title differs from `last_written` PAUSES the feature; resume is the
  streamer's click or a save. Nothing written yet = nothing to protect, so no pause. (3) One write
  per 30 s at most, and only when the rendered string differs from `last_written`.
- **"Any event" is implemented as two hooks, not a list**: `TwitchEventSubController` after the
  cache refresh (channel.update judged, everything else scheduled) and `OverlayControl::booted()`
  `saved` - every control write on the platform passes through `save()`. Do not add a curated list
  of triggering events; do not add a third dispatch site without a reason the two miss.
- The debounce is a `Cache::add` key with the delay as TTL; the job forgets it FIRST. Trailing-edge,
  so a burst's last event is always rendered. `SyncLivingTitle` is deliberately not
  `ShouldBeUnique` (see the VerifyStreamState lesson).
- `last_written` is stored BEFORE the PATCH so our own echo is recognized however fast it lands;
  a failed PATCH puts the previous value back. Both sides go through `fit()` (one line, single
  spaces, 140) so Twitch's whitespace normalization cannot make our own title look foreign.
- **The category is a one-shot write, never remembered, never re-asserted by a render.** Streamers
  change category from the dashboard mid-stream; the title must not fight them. Search is
  `GET helix/search/categories` proxied with the streamer's token.
- The handoff's example tag `channel_game_name` does not exist; the tag is `channel_game`.
- **`[[[raiders]]]` and "Thank your raiders" (Nov 26th 2026).** `App\Services\StreamRaiders`:
  logins of channels that raided the LIVE session (`StreamSession::activeFor`), newest first, each
  once; no live session = empty. Resolved by `BotCommandResolver` only when the text names it, so
  bot replies get it too. In the title, `LivingTitleService::renderWithRaiders()` renders once with
  a placeholder (the resolver's `$overrides`), then fills whole names newest-first into the room
  the streamer's text leaves; if none fit it renders again with `raiders` empty so an
  `[[[if:raiders]]]` line disappears whole. The settings page's "Thank your raiders" button only
  appends that line to the template: it is the first of a row of one-click "title features", and
  the next one is another button there, not a product.

## External Integrations (Implemented Mar 2026)

- Pipeline: ExternalWebhookController -> verifyRequest -> parsePayload -> normalizeEvent -> ExternalEvent (dedup on service+message_id) -> ExternalControlService.applyUpdates -> ExternalAlertService.dispatch
- `ExternalServiceDriver` interface in `app/Contracts/` - getServiceKey, verifyRequest, parseEventType, normalizeEvent, getSupportedEventTypes, getAutoProvisionedControls, getControlUpdates
- `ExternalServiceRegistry` maps service key -> driver class
- `ExternalIntegration`: UUID webhook_token (routing key), encrypted credentials (Crypt::encryptString), settings (json), enabled, last_received_at
  - Use `setCredentialsEncrypted(array)` / `getCredentialsDecrypted()` - NOT raw $fillable assignment
  - In tests: pass pre-encrypted credentials directly to factory->create(['credentials' => Crypt::encryptString(...)])
- `ExternalEvent` append-only model (UPDATED_AT = null), global dedup on (service, message_id)
- `ControlValueUpdated::dispatch()` uses variadic `...$arguments` - use POSITIONAL args, not named args

### Chat notices and Plus Points (Sept 2026)

- **Twitch does not expose Plus Points anywhere in the API.** Verified 2026-09-07 on
  CasualElephant's prod rows (a partner with a live Plus goal, consent given): 630 goal events since
  June, all `follow` or `subscription`, never a value near his tracker's 28. Do not look for a
  `plus_program` goal type, and do not propose Helix as the source.
- Plus Points are a **monthly ledger of charges** (+1/+2/+6 per paid recurring sub charged, gifts and
  Prime excluded, reset on the 1st), not a weighted count of current subscribers. A snapshot of
  `GET /subscriptions` is the wrong model, and `subscribers_points` is Sub Points, which includes
  Prime and gifts and moves both ways.
- **`channel.chat.notification` is the only route**, and it yields a floor: it is the one EventSub
  payload with `is_prime`, and the only one reporting `gift_paid_upgrade` / `prime_paid_upgrade`, but
  a renewal the viewer did not share never appears in chat. Nothing fixes that.
- The subscription rides on the bot: condition `{broadcaster_user_id, user_id: bot}`, app token,
  bot's `user:read:chat` + `user:bot` and streamer's `channel:bot` (already in `REQUIRED_SCOPES`),
  so no streamer re-auths. The bot's Twitch id is `TWITCHBOT_USER_ID` (public, `env.clear` in
  `config/deploy.yml`, `1130071166`). Twitch also accepts the bot being a **moderator** of the
  channel in place of `channel:bot`; that is a read grant, not the bot moderating, and is the
  fallback for a streamer who will not log in again.
- **Twitch checks scopes per CLIENT ID, and Overlabels has two Twitch apps.** The main app
  (`TWITCH_CLIENT_ID`) is what streamers authorize and what creates every EventSub subscription; the
  bot app (`TWITCHBOT_CLIENT_ID`) is what `bot_tokens` and the bot container use. The bot account's
  `user:bot` on the bot app counts for NOTHING on the main app: the first backfill 403'd
  ("subscription missing proper authorization") on exactly the 13 accounts that passed the
  `channel:bot` gate. The @overlabels account therefore logs in to Overlabels once via
  `/auth/redirect/twitch?scopes=bot`, which adds `TwitchScopeService::BOT_ACCOUNT_SCOPES` to the
  request (OL-2609-024). Only that account ever uses it. If a later plain login by that account
  turns out to drop the grant on Twitch's side, log in via `?scopes=bot` again - existing
  subscriptions are not revoked by it, only new creates re-check.
- **Bot replies work by MOD STATUS, not by `channel:bot` (confirmed Sept 7th 2026).** The bot
  sends "as app" through the BOT app, and Twitch requires that app to hold `user:bot` from the bot
  AND `channel:bot` from the broadcaster, or the bot to be a moderator. Streamers grant
  `channel:bot` to the MAIN app, which the bot app never sees, so that scope has been decorative
  for sends since May 16th 2026 - the May 16th changelog's "re-auth fixes the 401" is wrong. The
  bot is modded in every channel where replies have ever worked (jasperdiscovers, ticanuk) and not
  in casualelephant's, where they never have. `/settings/integrations` already tells streamers to
  run `/mod overlabels`; that instruction is the load-bearing one. Decision: leave it as-is. Do not
  pitch moving the bot onto the main app unless replies fail in a channel that HAS modded it.
- **The rows are store-only.** `TwitchEventSubController::STORE_ONLY_EVENTS` returns right after
  `TwitchEvent::create()` + meter: no counters, no alert, no overlay broadcast, no delivery outcome.
  A `sub` notice arrives next to the `channel.subscribe` for the same viewer, so anything else
  double-counts. Pinned by `ChatNotificationSubscriptionTest` (7 tests; the store-only one was
  verified to fail with the guard disabled).
- **Rolling a new event type out to existing accounts is manual.** `eventsub:monitor --fix` sets
  up only accounts that were never connected, accounts with a failed subscription, and (since
  OL-2611-032) accounts with a `not_found_on_twitch` row - a healthy account never gets a new
  type from it. It has run report-only since 2026-11-21 (issue #342). Run
  `eventsub:backfill-goals` once on prod after the deploy; it is generic and idempotent despite
  its name.
- Nothing reads the ledger yet. Next step, when it comes: a month of rows on CasualElephant's
  channel compared against his tracker, THEN decide the shape (a `plus_points_this_month`
  source-managed control with a scheduler reset at 00:00 UTC on the 1st was the leading option) and
  the name, which must not promise Twitch's number if it is a floor.

### Chat Tower (Product #3, shipped Sept 10th 2026, OL-2609-051..055)

- **The whole physics is `App\Services\Tower\TowerPhysics`**, pure functions, block-width units (a
  block is 4 wide). Unaimed `!stack` lands in `[-1, 1]`, aimed `left|right` in `[0.45, 1.6]` on its
  side. Lean = the top block's `x` (running sum of offsets). Sway = `0.055 * height`. Topples when
  `abs(lean) + sway > 4`. Retuning is a constant there, never a rebuild; `TowerPhysicsTest` pins the
  shape of the rule.
- **Same shape as Checkin, deliberately**: `TowerServiceDriver` (refuses webhooks), one internal
  door `POST /api/internal/bot/tower/{login}` (`action` stack/status), `tower_blocks` as standing
  state (a topple deletes every row), eleven `c:tower:*` controls with three `*_this_stream` keys on
  the go-live reset, `tower_lifetime` setting (per_stream clears the blocks at go-live), and a
  one-block `tower.updated` delta. `TowerService` is the only writer.
- **Only a standing tower counts.** The block that topples it sets no record and raises no
  `tallest_*` control; `TowerBlock::record` marks record blocks so the announcement fires once per
  tower and a topple knows it took the record tower down. `tallest_tower_record` and
  `tallest_tower_this_stream` are written on a STRICT beat only, so their `_at` means "the record
  moved", which the overlay's record flash keys on.
- **His three decisions (2026-09-10)**: no cost to toppling beyond being named; the record roster is
  ALL-TIME and lives in the `tower_record` List (rewritten with one name per viewer, bottom to top,
  every time a standing tower passes the record; no list = the height still moves); the bot is
  silent on a plain stack and speaks only on a topple, the first block past a real record, and
  every tenth block.
- **The client holds a toppled tower for `TOPPLE_HOLD_MS` (3 s) with `tower.falling = '1'`** so a
  CSS transition can tumble the blocks; `tower.toppled_by` / `toppled_height` survive the clear
  until the next block. The window is the TOP fifty blocks (`TowerBlock::WINDOW`, no per-user cap):
  the camera follows the top. `towerSlots.ts` mirrors `checkinSlots.ts`.
- **Two cooldowns pace `!stack`, in two repos.** The per-viewer one is the streamer's
  `cooldown_seconds` setting, validated `min:1` and defaulting to 5 in `TowerIntegrationController`
  and floored at 1 in `BotTowerController` (the floor is the `Cache::add` TTL, and 0 would store
  nothing and remove the backstop). The other is the bot's, and it is per CHANNEL per command, not
  per viewer - `createCooldown` in the bot's `src/bot.js` keys on `${channel}:${command}`, so it is
  the ceiling on how fast a whole chat can stack, broadcaster exempt. `COMMAND_COOLDOWN_MS` is 1000
  on the bot role in its `config/deploy.yml`; the code default stays 5000. Lowering the per-viewer
  setting alone changes nothing a busy chat can feel.
- The product overlay (`resources/recipes/chat_tower/tower.md`) is an `/engine` build; its inputs
  live in gitignored `docs/private/engine/chat-tower/`. Re-export from there, never hand-edit the
  recipe copy. The chat color a block carries is `event.color` from Twurple, validated to
  `#RRGGBB` server-side before it reaches a style attribute.

### Floods become numbers (Nov 26th 2026, #346, OL-2611-038)

- **Jasper's principle: big data turns into a big number; the payload is discarded.** Lists of
  viewers are Helix's job, not ours. `App\Services\Floods\FloodGate` is the whole mechanism.
- At intake (`handleTwitchEvent()`, after the scrubber, before the row), per streamer and kind, the
  events of one burst (arrival gaps under `KEEP_OPEN_SECONDS`) are counted. The first
  `PASS_THROUGH` (100) are handled as always. Past that a follow or a redemption is NEVER stored or
  queued: counted, payload kept in a rolling list of the last `KEPT` (100), and the batch result is
  `stored` - the front desk retries anything it does not recognize, so never invent a new result.
- **Follows and channel point redemptions only** (redemptions per reward). Subs, cheers, gifts and
  raids are never counted away: rare next to follows, and money.
- `FloodTick` on the streamer's lane every `TICK_SECONDS` applies the count in one go: per-stream
  counter (`StreamSessionService::handleEvent(..., $times)`), `EventMeter`, ONE overlay broadcast
  carrying `flood_count` (the overlay's `followers_total` rule reads it via `byPath`; the payload is
  the newest kept event, so `user_*` is the latest follower) with its own `message_id` (the store
  drops repeated ids), `AlertBursts::grow()` so a long burst still re-announces as it doubles, and
  once per tick the follower/goal cache refresh and `LivingTitleService::schedule()` that
  `processStoredEvent()` does per event (both rate-limited on their own; OL-2611-040).
- ONE summary row per flood: `outcome = flood_counted`, `event_data.flood_count`. When the flood ends
  the kept events become `burst_absorbed` rows and the summary keeps the rest ("+5,400 more"); a flood
  small enough to keep whole deletes its summary. **Any query that counts `twitch_events` rows must
  add `COALESCE((event_data->>'flood_count')::int, 1)`** - stream session stats and the dashboard's
  moments already do.
- **Every follow and redemption claims its message id on arrival** (`Cache::add`, atomic,
  `DEDUP_SECONDS`), not only counted ones. Cloudflare Queues delivers at least once: a copy of one
  of the first hundred arriving after the hundred was counted on top of its row (+45/+53 on 55k
  runs) until 28620d29. A passed event whose row fails to store `release()`s the claim, so the
  front desk's retry still lands. Do not narrow the claim back to counted events, and do not move
  it to `flush()` (c6d6e548: a message in two batches at once counted twice).
- The batch endpoint buffers (`buffer()` / `flush()` in a `finally`): per counted event two cache
  calls, per batch one write of the count, the kept list and the tick (43841351). The counts live
  in the cache store (evictable; losing a key costs part of a count, nothing else).
- **Verify any change here by reconciling a flood**: the follows the database accounts for (sum of
  `flood_count`, else 1) must equal the 200s the sender got. That check found both holes above.
- The front desk Worker waits at most `MAX_SEND_WAIT_MS` (2 s) for the queue write before
  answering (0d07d695): after ~25 quiet minutes the queue takes up to ~20 s per write for the
  first ~19 s of a burst, measured with the `X-Front-Desk-Send-Ms` header. A write still running
  finishes in `waitUntil`; a late failure goes to Laravel in the background.

### Overlabels Overload Report (Nov 26th 2026, #345, OL-2611-041)

- **A busy stretch on stream becomes a public timeline page.** `App\Services\OverloadReports\BusyStretch`
  is the whole mechanism, `ReportKinds` the counting and wording (pure). A stretch opens with the first
  ticked event **while confidently live at its START** (or in test mode, which switches itself off
  after an hour), stays open while ticked events keep coming, closes after `quiet_seconds` (default
  60) without one, and becomes a report if it held `threshold` events (default 50). Settings live in
  `preferences.overload_report`, read through `BusyStretch::settings()` - no defaults in `User`.
- **Numbers and timestamps only, never a viewer.** A dot is a kind, two timestamps and counts.
  `OverloadReportTest` asserts no name, id or message reaches the stored row. Keep it so.
- **One dot = a run of one kind** (Jasper, 2026-11-26): follows in a row merge until another kind cuts
  in; a raid, a gift bomb and a hype train are always their own dot. A gift bomb counts as its
  `total`, its recipients never again. A hype train counts ONCE at `begin`; progress/end only raise its
  dot's level, because the subs and cheers inside it count as themselves. Channel points and charity
  are off by default. The kinds are viewer actions only, deliberately not "every subscribed type":
  goal and poll progress fire on the same follows and would count them twice.
- **Two hooks, both on the streamer's lane**, so the one cache key per streamer is never written by two
  workers: the end of `processStoredEvent()` and `FloodGate::apply()` (a tick counts as its `n`).
  `CloseBusyStretch` runs on that lane too and re-dispatches itself while events keep coming. The
  quiet spell runs from when an event was HANDLED, so a lane that is behind cannot close a stretch
  that is still pouring in. The state is in the evictable cache: losing it costs that report only.
- **The link is `/report/<map slug>/<8 random digits>`**, the same `MapSlugService` slug as the public
  map, `throttle:60,1`, `noindex` (meta and header), plus a `.md` twin for the export and a print
  stylesheet for Save as PDF. Kept `OverloadReport::KEEP_DAYS` (90), shown on the page, pruned daily.
  Not the abuse report on an overlay: that is `OverlayReport` / `reports.store`.
- **Chat:** one line through `BotChatOutbox` only when the bot is enabled AND `BotModeratedChannels`
  says it is a moderator. Unknown posts nothing. Settings page `/settings/overload-report` shows which.
- **On by default; the one chat opt-out is `!ol report stop`** (Jasper, 2026-11-26). Backend verb
  `report:stop` in `BotChatAdminService`, behind `!ol`'s moderator gate; the bot forwards subject
  `report` as it forwards `title` (bot repo `olReport.test.js`). Chat can only switch it OFF - the way
  back is the settings page - and every chat line ends with the opt-out, because nobody asked for it.
- **Download as PDF is Gotenberg** (Jasper's private instance, basic auth; `services.gotenberg`, env
  `BR_GOTENBERG_URL` + `GOTENBERG_API_BASIC_AUTH_*`, three Kamal secrets). `ReportPdf` posts the page's
  own HTML to `/forms/chromium/convert/html`; never call `/health` (it has no auth). The printer has no
  idea of the reader's clock, so the link carries `?tz=` from the browser and the print copy is rendered
  with fixed times in that zone, no script and no buttons. No URL configured = the page offers the
  browser's Print instead of the link. A configured printer that fails still shows the link; the
  click answers a plain-text 503 that says to use the browser's Print. `throttle:6,1`: each request is a
  Chromium render.

### Donation integration controllers (consolidated Aug 2026)

- The five donation integrations (kofi, streamlabs, fourthwall, bmac, throne) all extend `DonationIntegrationController`. It owns `show()`, `setTestMode()`, `seedDonationCount()` and `disconnect()`; subclasses supply `service()` and their connect flow only. GPS deliberately does NOT extend it (telemetry, not donations - no test mode, no seed).
- Subclass hooks: `credentialFlags()` (prop name => credential key, for `has_token`-style booleans), `showsWebhookUrl()` (false for the OAuth pair), `beforeDisconnect()` (Fourthwall deregisters its remote webhook).
- **Every connect flow MUST go through `connectIntegration()`.** That is the single place `provision()` is called, which is what makes "connect a service, get its controls" true. Before this, only streamlabs/fourthwall/gps provisioned - kofi/bmac/throne gave you a working webhook and zero controls to read it from, because the render payload is built from control rows (`OverlayTemplateController` render query).
- `provision()` is idempotent, so it is called on EVERY connect, not just the first. A driver that gains a control later picks it up on the next reconnect.
- `IntegrationProvisioningTest` pins this; 6 of its 8 tests were verified to fail when the `provision()` call is removed. It also asserts structurally that every donation service's show route resolves to a `DonationIntegrationController` subclass, so a sixth integration cannot reintroduce the bug with a hand-rolled controller.

### Ko-fi Integration

- Ko-fi driver: payload is form-encoded body with `data` JSON field - use `$request->input('data')` to get string
  - In tests: use `$this->post(url, ['data' => json_encode($payload)])` NOT `postJson`
- Ko-fi controls ARE auto-provisioned on connect, like every other integration (fixed Aug 2026 - it previously provisioned nothing). Provisioning and template-authoring are separate concerns: provisioning creates the user-scoped rows, the presets modal is how you discover which keys exist while writing a template.
- `ControlFormModal.vue` shows Ko-fi presets when `connectedServices` includes 'kofi' AND template.type === 'static'
- `ExternalControlService::applyUpdates()` uses `->with('template')->get()` (not `->first()`); loops all matching controls
- `OverlayControl` relationship is `template()` not `overlayTemplate()` - use `$control->template?->slug`
- `renderAuthenticated()` uses `c:` + `broadcastKey()` for source_managed controls -> `c:kofi:donations_received`
- `connectedServices` prop threaded: OverlayTemplateController::show() -> show.vue -> ControlsManager.vue -> ControlFormModal.vue

### StreamLabs Integration

- OAuth-based: user clicks "Authenticate with StreamLabs" button, standard OAuth 2.0 Authorization Code flow with a `state` the session hands out and the callback checks (`StreamLabsIntegrationController::OAUTH_STATE_KEY`)
- **API version: v2.0 since Sept 11th 2026 (OL-2609-064).** The March note that said "v1.0, NOT v2.0, their docs are misleading" was wrong the other way: dev.streamlabs.com marks v1.0 deprecated, every path is identical under `/api/v2.0`, and the access token may only travel as a Bearer header. **A v1.0 app cannot be used with v2.0 - Streamlabs requires re-registering the app** (streamlabs.com/dashboard, OAuth clients), which yields a NEW client id and secret. `STREAMLABS_CLIENT_ID` / `STREAMLABS_CLIENT_SECRET` in GitHub secrets must be the v2.0 pair or the authorize step fails before the user sees a Streamlabs page. Unapproved apps allow 10 whitelisted users; approval is requested from that same dashboard.
- The token exchange returns a `refresh_token` too; it is stored in credentials and not used. The access token is used once, to fetch the socket token, and the listener runs on the socket token from then on. Their OAuth page still says the token never expires.
- Scopes: `socket.token`, `donations.read`. `donations.create` was requested from the start and never called - dropped in OL-2609-097, because asking for a write permission we have no code to use makes the consent screen meaningless. Do not re-add it.
- Only `donation` event type supported in v1
- Uses Socket.IO (pull model) via server-side Node.js listener, NOT webhooks
- `streamlabs-listener.mjs` bridges StreamLabs Socket.IO -> POST to `/api/webhooks/streamlabs/{webhook_token}`
- Listener fetches active integrations from `GET /api/internal/streamlabs/integrations` (authenticated by `STREAMLABS_LISTENER_SECRET`)
- Verification: `X-Listener-Secret` header checked against per-integration `listener_secret` credential
- Auto-provisions 6 controls: `donations_received`, `latest_donor_name`, `latest_donation_amount`, `latest_donation_message`, `latest_donation_currency`, `total_received`
- Env vars: `STREAMLABS_CLIENT_ID`, `STREAMLABS_CLIENT_SECRET`, `STREAMLABS_LISTENER_SECRET`
- OAuth callback: `GET /auth/callback/streamlabs` (in web.php with `auth.redirect` middleware)
- Settings routes: under `settings/integrations/streamlabs` prefix
- App approval: unapproved apps limited to 10 whitelisted users - closed beta banner shown on settings page
- Template syntax: `[[[c:streamlabs:donations_received]]]`
- In tests: use `postJson` with `X-Listener-Secret` header (NOT form-encoded like Ko-fi)

### StreamElements: REMOVED (Aug 2026)

The StreamElements integration was built in Apr 2026 and removed entirely on 2026-08-04, after
Razer (which acquired StreamElements) changed the privacy policy to claim ownership of
user-generated content, with an accept-or-delete-your-account dialog. Nobody was using it.

Do NOT rebuild it, and do not propose it when listing candidate donation integrations. The
decision is about the counterparty, not the code. Removed: driver, settings controller and page,
the Socket.IO listener + its Dockerfile + Kamal accessory, the internal integrations endpoint,
`STREAMELEMENTS_LISTENER_SECRET`, and all provisioned control data (via migration
`2026_08_04_120000_purge_streamelements_integration_data`).

Donation services are now five: Ko-fi, Streamlabs, Fourthwall, Buy Me a Coffee, Throne. Copy that
counts them ("five donation services", "five pipes") lives in `resources/views/welcome/`.

## Privacy and data retention (swept Sept 18th 2026, OL-2609-097)

**The governing rule: Overlabels does not store personal data about THIRD PARTIES beyond what is
publicly retrievable about them anyway.** A viewer's public display name, login, Twitch id and
avatar are defensible - putting them on stream is the product. Their email, postal address, phone
number, Discord identity, or what they wagered on a prediction are not. No donor ever agreed to
Overlabels holding anything; they gave it to Ko-fi. Jasper is EU-based and treats this as a hard
constraint, not a preference.

- **Two scrubbers, one on each side, both matching by KEY NAME at any depth rather than by known
  path.** `App\Services\External\PayloadScrubber` runs in all five donation drivers (BMAC also
  drops `total_amount_charged` itself; it skipped the scrubber until 2026-12), and
  `App\Services\TwitchPayloadScrubber` runs in `TwitchEventSubController` **before enrichment**, so
  no avatar is fetched for a viewer about to be dropped. Name-matching is deliberate: the payloads
  that carry an address are the ones nobody has seen yet. A Ko-fi commission carries a full postal
  address in `shipping`; prod had that key on all 21 stored rows, empty only because no commission
  had arrived.
- **Ko-fi echoes our own `verification_token` back in every payload**, and it was being stored next
  to the event while the integration row carefully encrypted it. It is in `DENIED_KEYS` for that
  reason. If a service ever echoes a secret, the fix is the denylist, not a new column.
- **`is_anonymous` is enforced by us, not trusted to Twitch.** `TwitchPayloadScrubber` nulls the
  user trigram itself. The frontend guard in `useNormalizeEvent.ts` must test `is_anonymous` FIRST -
  it was written as `e?.user_name ?? (e?.is_anonymous ? 'Anonymous' : ...)`, where `??`
  short-circuits on a present name, so it looked like a guard and was not.
- **`outcomes[].top_predictors[]` is dropped.** Nothing reads it; the mapper only surfaces aggregate
  `outcomes.N.users` / `channel_points`. Hype train `top_contributions[]` is KEPT - that is a public
  leaderboard Twitch puts on stream itself. The scrubber is narrow on purpose.
- **`external_events.supporter_email_hash` and `private_metadata` are GONE** (dropped, not
  deprecated). `encrypted:array` sounds safe and is not: the cast decrypts on attribute access, and
  the admin events page paginated whole models into an Inertia prop, so fifty donors' addresses at a
  time were being serialized into page HTML. **Admin list pages project with `->through()`; never
  paginate a whole model that holds a payload.** A sha256 of an email is still personal data.
- **User Twitch tokens are encrypted at rest** via `App\Casts\EncryptedOrNull`, NOT Laravel's
  `encrypted`. The lenient cast returns null on an undecryptable value so a plaintext row written by
  an old container mid-deploy degrades to a re-auth instead of throwing on every read forever. The
  columns were `varchar(255)` on prod and had to be widened first: **Postgres rejects an over-length
  varchar rather than truncating**, so encrypting without the `ALTER` would have broken every login
  at once. `ensureValidToken()` null-guards before `validateToken(string)`.
- **Account erasure finishes the job.** `UserDeletionService` runs in three phases: read what the
  external cleanup needs, delete in one transaction, then release external resources best-effort.
  It revokes the Twitch grant (`TwitchTokenService::revokeToken()`, the first write that endpoint
  ever had), hands EventSub subscriptions back, deregisters the Fourthwall webhook, deletes R2
  images, and deletes `twitch_events` and `sessions` rows that no cascade reaches. **An unreachable
  third party must never leave a user with an account they asked to destroy** - every external step
  is wrapped in `attempt()` and logged, never re-raised.
- **Audit rows are redacted, not deleted, and only on self-serve erasure.** `eraseAccount($user,
  redactAuditTrail: true)` blanks the identity keys; the admin path keeps them, because the record of
  who was removed and why is the point. Bounded by a 2-year prune instead.
- **Retention now covers everything.** Added Sept 2026: `checkins` 90 days from last check-in (a
  self-declared city tied to a name was held forever; `pin_lifetime = per_stream` only filters the
  DISPLAY, it never deleted a row), `list_append_history` 90 days, `admin_audit_logs` 2 years.
- **No IP geolocation anywhere.** The admin sessions page's ip-api.com lookup is removed along with
  `stevebauman/location`, `config/location.php` and the `ExtendedIpApi`/`ExtendedPosition` drivers.
  `config/ban.php`'s `block_by_country` is hardcoded false, not an env var, for the same reason.
  `App\Services\Location\GeoMath` is ours and stays.
- **Never log a request body.** `TwitchEventSubController` logged the whole body on a JSON parse
  failure; it logs `strlen($body)` now. Telescope hides the donation/viewer parameter names and the
  internal secret headers, because its production filter still captures failed requests in full.
- **`last_webhook_activity` is gone and must not come back.** It mirrored every inbound webhook,
  including the full event payload, into ONE global cache key shared by every account, and nothing
  read it. Dead debug code does not need a tenancy model.

## Database Backups (Implemented Aug 2026)

- Daily `pg_dump` at 16:00 UTC from the scheduler role to Cloudflare R2 and Scaleway. Moved off 03:00 on 2026-08-14: the dump is ~1.5 MB and takes seconds, so there was no load window to hide in, and the only thing 03:00 reliably achieved was timing the failure alert to arrive while the one person who can act on it was asleep. 16:00 UTC puts the alert at ~16:30, early evening in Amsterdam. Pinned by `BackupDatabaseTest`. See `docs/deploy/database-backups.md` - it is the restore procedure too.
- `BackupDatabase` command: dump -> implausibility floor (10 KB) -> stream to `r2` disk -> read size back to verify -> delete local. Any failure posts to `BACKUP_ALERT_WEBHOOK_URL` (Discord, optional).
- The app image carries `postgresql-client-16` from **PGDG**, and the pin is deliberate. The FrankenPHP base is **Debian 13 (trixie)**, which ships client 17 and would have worked against the 16 server unaided; PGDG exists here to keep the client major explicit instead of drifting with the base image. Bumping prod Postgres past 16 means bumping the Dockerfile the same day, or backups fail that night. The apt line uses `$VERSION_CODENAME` - never hardcode a suite.
- Dumps open with `\restrict` and close with `\unrestrict` (pg_dump 16.14+). That is a psql meta-command from PG 18, backpatched only to 17.6. **Restore with the psql 18 binaries**: local psql 17.5 warns and continues by default, but aborts with exit 3 under `ON_ERROR_STOP=on`, which the restore procedure sets.
- Dump flags `--no-owner --no-privileges` are load-bearing: without them a restore aborts on the unknown `overlabels` role anywhere but prod.
- The bucket is `overlabels-backups`, **EU jurisdiction**. The jurisdiction is part of the endpoint host (`<account>.eu.r2.cloudflarestorage.com`); the non-jurisdictional host 403s, which looks exactly like a bad credential. Check `R2_JURISDICTION` before rotating keys.
- Dumps are NOT client-side encrypted. Deliberate: EU jurisdiction + Cloudflare DPA/SCCs + R2 at-rest AES-256 covers it, and a passphrase living only in GitHub secrets is a single point of failure that destroys every historical backup. Do not re-pitch encrypting them.
- Retention is a 30-day R2 lifecycle rule set on the bucket, deliberately not code.
- Dead-man's switch is Healthchecks.io via Laravel's built-in `pingOnSuccess`/`pingOnFailure`, wired in `routes/console.php` on the SCHEDULE not the command - so a manual `backup:database` cannot satisfy the switch and mask a dead scheduler. `HC_PING_URL` empty = no pings registered. Check is Period 1 day / Grace 30 min, so it alerts ~03:30 UTC.
- The `r2` disk is the only one with `throw => true` (a silent false would report a failed upload as a good backup) and pins `request_checksum_calculation`/`response_checksum_validation` to `when_required`, because aws-sdk-php >= 3.337 defaults to CRC32 trailers that R2 has been inconsistent about accepting.
- Adding any Kamal secret means THREE places: the `env:` block in `.github/workflows/deploy.yml`, the variable list in the loop that writes `.kamal/secrets`, and `env.secret:` in `config/deploy.yml`. GitHub secrets are the source of truth; `.kamal/secrets` is regenerated every deploy. The local `.kamal/secrets` is drifted and unused.

## Image Storage on R2 (moved off Cloudinary Aug 2026)

- Template screenshots and kit thumbnails live on the **`images`** disk (Cloudflare R2 bucket `overlabels-images`, EU), served from `https://images.overlabels.com`. `POST /images/upload` -> `ImageUploadController` -> `ImageUploadService`. Rows in `image_uploads` (was `cloudinary_uploads`; `public_id` -> `path`, `secure_url` -> `url`). See `docs/deploy/image-storage.md`.
- **`images` is a SEPARATE bucket and a SEPARATE API token from the `r2` backup disk.** The images token is used on the web request path; a leak of it must not reach `overlabels-backups`. Do not merge the disks or reuse the credentials.
- Cloudinary's named upload presets became Intervention Image at upload time: crop to 16:9, WebP q82, metadata stripped. `template_screenshot` -> 1280x720, `kit_thumbnail` -> 2560x1440. **`coverDown`, never `cover`** - a small upload is cropped to the ratio but never upscaled to the ceiling.
- **`pathForUrl()` returning null for foreign URLs is load-bearing.** A row still holding a Cloudinary URL must never resolve to a key in our bucket, or `deleteByUrl` deletes whatever collides. It also rejects traversal and query strings. Test-pinned both ways.
- **There is no watermark and R2 cannot bring it back as it was.** `brandedUrl()` was a Cloudinary delivery-time URL transformation; R2 is plain object storage with no transformation layer. Reinstating it means baking a second derivative at upload. Deliberately dropped, not overlooked - do not re-pitch a URL-transform watermark.
- **Prod migrated off Cloudinary on 2026-08-18 and the importer has been deleted** (it was entrypoint scaffolding with an explicit removal trigger - don't reintroduce a permanent one). `docs/private/Cloudinary_Archive_*.zip` is NOT a usable restore source: it is flat, prefix-stripped and `-1`-suffixed on collisions, so nothing in it maps back to a `public_id`.
- **Local dev was deliberately NOT migrated** - `overlabels.test` may still render Cloudinary URLs, and local uploads fail safely (caught, "Upload failed"). **Never point a local install at the prod images bucket**: `deleteByUrl()` checks the LOCAL DB for references, so a local delete would destroy an object prod still uses. A local setup needs its own bucket.
- Objects are immutable: keys carry a ULID and are written `Cache-Control: public, max-age=31536000, immutable`. A replaced image is a new key; the old one goes when `deleteByUrl` finds nothing referencing it.
- The `images` disk is `throw => false` unlike the backup disks - the controller catches and renders a friendly message, and a thrown exception would bypass it.
- **`R2_IMAGES_URL` is persisted into every stored URL, not derived at render.** Changing it orphans every existing image until the rows are rewritten.
- `images.overlabels.com` requires the **whole overlabels.com zone on Cloudflare DNS** (records gray-clouded; only `images` proxied). Subdomain zones are Enterprise, partial CNAME setup is Business, `r2.dev` is rate-limited and dev-only. There is no free way to attach just the subdomain.

## Admin Panel (Implemented Feb 2026)

- `role` varchar + `is_system_user` bool + `softDeletes` on `users` table
- Ghost user: `twitch_id = 'GHOST_USER'`, `is_system_user = true`, seeded via `GhostUserSeeder`
- `admin_audit_logs` table: append-only (`UPDATED_AT = null`)
- Middleware: `EnsureAdminRole` (abort 404 for non-admins), `HandleImpersonation` (session swap)
- Route middleware: `admin.role` only (no `auth.redirect`) - unauthenticated users also get 404
- All admin controllers in `app/Http/Controllers/Admin/`
- Vue pages in `resources/js/pages/admin/` (lowercase)
- `isAdmin` + `impersonating` shared via `HandleInertiaRequests::share()`
- `OverlayTemplate::factory()` defaults `fork_of_id` to null (use `->forked()` to create a parent). Never give a self-referential FK a nested factory as its default - it recurses with no base case, commits one User per level via `owner_id`, and never lands a single template. See `FactoryRecursionTest`
- `tests/Pest.php` updated to `->in('Feature', 'Unit')` for Laravel TestCase in unit tests

### The admin table (Dec 2026)

- **Every admin page that lists rows goes through `App\Support\AdminTable` + `components/admin/AdminTable.vue`**,
  and nothing else. The controller declares columns; search, filters, toggles, date ranges, sorting,
  paging and the phone cards are all derived from them. Page props are always `rows` (a paginator)
  and `table` (the description). `AdminTableCoverageTest` pins the twelve pages (users, templates,
  events, tokens, sessions, bans, reports, logs, audit, updates, highlights, ducks) both ways -
  server shape and the Vue page mounting `AdminTable` with no `<table>` of its own. A new admin
  list page goes on that list. Funnel, growth, announcements, Twitch bot, lockdown and kits are
  deliberately not on it (kits: new accounts no longer get one copied, so it is not worth a list).
- A cell slot must always render an element. A slot that renders only a false `v-if` falls back
  to the default cell, which prints the raw value (the ducks page showed "false"): wrap it.
- It is the THIRD list component, and admin-only. `CollectionList.vue` stays the one for
  streamer-facing pages; do not use the admin table there.
- **`project()` is required** - `resolve()` throws without it. Admin list pages never paginate a
  whole model (privacy sweep above). Moving the pages onto it stopped three of them shipping data
  they never showed: session `payload`, access-log user agents, update bodies.
- `after()` enriches only the projected rows on screen (ban marks, stream loads). A column filled
  there cannot be searched or sorted, so declare it without either.
- Column types: `text`, `number`, `date` (`->range()` adds whole-day from/to), `boolean`, `choice`
  (a select), `user` (`LEFT JOIN users AS <key>_user`, searched by name AND Twitch id, sorted by
  name; the query selects `<key>_user_id` / `<key>_user_name`, the row must send `<key>_id` /
  `<key>_name` for the default link cell). `->field()` is the SQL to search and sort on; **qualify
  it whenever a user column is joined**, or `name` / `created_at` turn ambiguous.
- A choice filter is `whereRaw("<field> = ?")`, so its field can be computed (tokens' and bans'
  status are a `CASE`). `->defaultChoice('active')` makes the list open on a value; its "All" is
  then sent as `all`, because an empty value means the default.
- Search is case-insensitive `ILIKE` with `%`, `_` and `\` escaped. Sorting accepts only columns
  declared `sortable()`, puts empty values last, and breaks ties on the primary key (`primaryKey()`
  - qualify it when joining; highlights break ties ascending to match the dashboard).
- **Sorting is limited to what the indexes carry on big tables.** `twitch_events` does not sort by
  user. Adding an index is a migration and needs its own yes.
- UI inside admin pages: plain `<button>` with `btn` classes from `overlabels-buttons.css`, plain
  `<input class="input-border">`, `SettingSwitch` for on/off. Not the `Button` / `Input` / Reka
  checkbox components. `AdminPruneBar` is the one "prune older than" bar.

## Alert Targeting (Implemented Mar 2026)

- `alert_template_static_overlays` pivot table: self-referential on overlay_templates, cascadeOnDelete, unique constraint
- `AlertTriggered` event has `?array $targetOverlaySlugs = null` property (backward-compatible)
- `broadcastWith()` includes `target_overlay_slugs` in the `alert` array
- All broadcast points: TwitchEventSubController::renderEventAlert, ExternalAlertService::dispatch, ExternalEventController::replay
- `OverlayRenderer.vue` early-exits in `handleAlertTriggered()`: if targetSlugs !== null and slug not in list, return
- Semantic: empty pivot = the account's live Alerts overlay if it has one, else null slugs = fires on ALL overlays (see below)

### One Alerts overlay per account (Nov 2026, OL-2611-007)

- `users.alerts_overlay_id` names the account's Alerts overlay, a transparent private static overlay
  made by `App\Services\Alerts\AlertsOverlay::ensure()`. `users.alerts_overlay_live_at` is stamped by
  the render endpoint the first time OBS loads it (`markLive()`).
- **An untargeted alert renders only in the Alerts overlay, and only once it is live.** Before that it
  renders everywhere, as it always did: creating the overlay must never take alerts off a stream
  before it is in OBS. Explicit targets always win. `AlertsOverlay::targetSlugs()` (the three
  broadcast sites) and `firesOn()` (render payload `alert_sources`) are the one rule; never inline
  the old `isNotEmpty() ? pluck('slug') : null` again.
- **A kit that holds its author's Alerts overlay merges its controls into the copier's** in
  `Kit::fork()` instead of copying a second static overlay. That is how a kit ships settings for its
  alerts (Subtle's `subtle_position`): an alert's own controls never reach the screen in a host
  overlay, and alerts are not meant to carry controls.
- `AlertsOverlayPanel.vue` is the ONE place that shows it (create, Add to OBS, live or not), fed by
  `AlertsOverlay::pageState()` as the `alertsOverlay` prop: on a kit with alerts (owner), an alert's
  "On stream" tab (edit and show), creating an alert, and an alert product's OBS step. Its `reload`
  prop names the page prop that carries the state (`installed` on a product page).
- **An alert product's OBS step** (`ProductController::yourOverlays()`, OL-2611-010) is done when the
  Alerts overlay is live, or when a real overlay link served any static overlay in the last 30 days
  (until the Alerts overlay is live, alerts really do show there). Otherwise it asks for the Alerts
  overlay. It no longer offers the person's newest overlays.
- **Alerts carry no controls and have no Add to OBS** (Jasper, 2026-11-10, OL-2611-008). The alert
  pages have no Controls, Values or Add to OBS tabs, and `OverlayControlController::store()` /
  `importForkedControls()` 422 on an alert. TTS and chat lines read any of the user's controls, so
  nothing needs one on the alert. An existing standalone alert URL still renders; nothing blocks it.

### Kits are the front door (Nov 2026, OL-2611-009)

- **A new account lands on `/dashboard` after its first Twitch login, NOT on the kit picker**
  (unless `url.intended` says otherwise). Sending new sign-ups to `/start` shipped Nov 10th and was
  reverted Nov 13th 2026 by Jasper: alerts are one product among many, and a new account belongs
  on the dashboard with the welcome banner like everyone else. `/start` still exists, linked from
  nowhere. `OnboardNewUser` no longer copies the starter kit or keyword-matches alert names onto
  Twitch events; it only makes the webhook secret. A new account owns nothing until it picks.
- **Featured kits = `kits.featured_at` set + public**, oldest feature first, read through
  `App\Services\Kits\FeaturedKits::cards()` only. They fill `/start`, open `/kits` as "Ready-made
  kits" (and are left out of its public list), and lead the Alerts shelf on /products
  (`featured_kits` prop, sent only when that shelf is on the page). Set by hand; there is
  no admin toggle. `Kit::fork()` clears it, so a copy is never featured.
- A featured kit must declare its `alert_triggers`, or a copy has nothing to assign and its card
  names no service.
- `is_starter_kit` now only matters to `IdleAccountSweep`, which still treats a copy of the starter
  kit as nothing, so an account that picked only the starter kit is pruned like the old silent copy.

### Alert sources (Nov 2026, OL-2611-005)

- **An alert's source does not have to ride its broadcast.** Reverb refuses an events request over
  10 KB, and alerts used to carry html + css on every fire, so a bigger alert could be saved and
  never show. The render payload now ships `alert_sources` (head, html, css + `version`, a content
  hash from `OverlayTemplate::sourceVersion()`) for every alert that can fire on the overlay.
- `AlertTriggered` always carries `alert_template_slug` + `alert_template_version`, and inlines the
  source only under `INLINE_SOURCE_BUDGET`. Over it, html/css/head go out as EMPTY STRINGS with
  `source_omitted: true` - never null, the pre-change renderer throws on a null html. The overlay uses, in order: the inlined source, a
  mount-time copy with the same version, a fetch from `api.overlay.alert-source`
  (`utils/alertSources.ts`). Do not move the template back onto every broadcast, and do not chunk.
- `api.overlay.alert-source` is a read in the same shape as the render call: token in the body,
  nothing written, no `recordAccess()`. Keep it that way (overlays never phone home).
- An alert's `head` now applies (it was never broadcast before). One slot, `[data-alert-head]`,
  replaced per alert; head stylesheets are warmed with `rel=preload` at mount.

### Kit preview and kit triggers (Nov 2026, OL-2611-006)

- **`AlertEventSamples` is the one source of sample events** for every trigger the Triggers page
  offers. Samples are RAW payloads run through the real driver / Twitch mapper, never hand-written
  tag bags. A new event type needs a sample (`AlertEventSamplesTest` fails otherwise), and a Twitch
  sample must produce every tag its `eventsub-tags` reference page documents.
- **Kits declare `alert_triggers`** (`[{template_id, service, event_type, duration_ms}]`, same
  shape as a recipe's `alert_triggers`). They drive the preview buttons AND what the owner can
  assign. `Kit::alertTriggers()` is the only reader and drops stale rows.
- **Copying assigns nothing** (Jasper, 2026-11-09; it used to wire every free event on copy). Which
  alert fires on someone's stream is their call: the kit page's "On your stream" list has Assign per
  event and Assign all, both confirming first and naming any alert they replace.
  `POST kits.assign` -> `Kit::assignAlertTriggers($keys)` takes the event over: every other mapping
  on it is deleted, variant ladders included, and the kit's alert is switched on. The confirm names
  only the FIRST other alert on an event (`wiring.other_alert` is one name).
- **The preview is sample-data only, in a `sandbox=""` srcdoc frame,** through
  `renderTemplateSource()` (`utils/alertPreview.ts`). Never the overlay renderer with a token: that
  would render the kit AUTHOR's live data to a stranger. No live-value tier, ever.
- **Private = not shared, not unusable** (Jasper, 2026-11-09). Private alerts in a public kit play
  in the preview; their source still stays out of the kit `.md` and the template listing.
- `AlertStage.vue` and the samples are deliberately generic: the alert editor's preview and the
  product pages are the next obvious homes for them.

## Provider Icons (Implemented Jul 2026)

- 4x4 grid SVG icons identify the source service in the events feed (`EventsTable.vue`). Shape is the PRIMARY identity channel - legible in sunlight and under color vision deficiency even with no color at all. Replaced the color-only `eventDotClass` dot (which mixed event-type + source color).
- Color is layered back on as REINFORCEMENT, not sole identity (redundant encoding = the a11y-correct way to add color): `eventDotClass(event)` is applied to the icon in `EventsTable.vue`. It resolves by event type first - Twitch types get a `text-*` class (sets `currentColor`, which the SVG `fill` inherits) - then falls back to source, where external services get a `fill-*` class (colors the SVG directly). So Twitch reads as calm texture and a Ko-fi-orange icon pops pre-attentively. Do NOT reduce this back to shape-only or color-only; the pairing is deliberate.
- Encoding: each icon is a `uint16`, one bit per grid cell. Bit 15 (MSB) = top-left, filling left-to-right, top-to-bottom to bit 0 (bottom-right). A binary literal reads exactly like the grid.
- `resources/js/utils/providerIcons.ts`: pure module, `PROVIDER_ICONS` map (source -> {bits, label}), `iconCells()`, `providerIcon()`, `iconDistance()` (Hamming). `resources/js/components/ProviderIcon.vue` renders the SVG with `fill=currentColor` (so a `text-*` class tints it), `role="img"` + `aria-label`. Color class strings are full literals in `useEventColors.ts` so Tailwind's scanner keeps them.
- Adding a provider: pick an unused `uint16` with 4-8 filled cells, confirm `iconDistance() >= 6` against every existing icon. Current set's min pairwise distance is 8.
- Icon SHAPE is keyed by `source` (twitch/kofi/streamlabs/streamelements/bmac/fourthwall/throne), NOT event type - all Twitch events share the Twitch ring. Icon COLOR is keyed by event type for Twitch (and by source for externals - see the reinforcement bullet). Event type is additionally carried by the adjacent text label. `TemplateTable.vue` still uses `eventTypeDotClass` in a different context (which event triggers a template).

## Contextual Help (Implemented Jul 2026)

- Help pages declare where they are relevant, in a flat `context:` frontmatter line: `context: templates.index?type=block, templates.show?type=block, builder.create`. The association lives in the markdown, NOT in a central route map - writing the page wires it up.
- Key is the **route name**, not the URL. Optional `?k=v` constraints narrow one name down to a state (`/templates` is one route serving four filter states). Wildcards use `Str::is()`, so `settings.bot.*` works.
- Declared constraints must match; **undeclared query params are ignored** (so `search`/`sort`/`page` never break a match). There is no allowlist of meaningful params and none is needed.
- `HelpContext::add(['type' => $template->type])` injects context the URL cannot carry (one route, three template types). It merges into the same bag as the query string - one matcher.
- `HelpContext::for()` returns ALL matches, best first: exact-over-wildcard, then constraint count, then literal pattern length, then slug. No `priority:` key on purpose - specificity is the only currency.
- Shared as the `help` Inertia prop (`HelpLink[]`: slug, title, lead, url). Card copy uses the page's `heading` + `lead`, NOT `title` + `description` - the latter are written for browser tabs and search results and run too long for a 375px panel. A test caps both at panel length.
- `HelpBeacon.vue` renders it: floating bottom-right button on every app page (mounted once in `AppLayout`), dot when help matched, 375x650 panel. Links open in a new tab - the point is helping with the page you are on, so navigating away from it would undo the feature.
- `Alt+H` toggles the beacon, next to `Alt+R` for the docs search (Alt = open a panel to read, Ctrl = do something). Registered via `useKeyboardShortcuts`, so it self-lists in the `Ctrl+K` dialog - there is no static shortcut list anywhere to update.
- Two tests are load-bearing: every declared context must name a real route (catches renames), and no single context may resolve to more than 3 pages (stops generic routes rotting into a link farm). Both verified to fail when violated - keep them.

## Help Documentation (unified Aug 2026)

Everything under `/help` is ONE system: one Blade layout, one markdown renderer, one index, one stylesheet, one search index. Before PR #248 it was four (Inertia prose, Blade reference, a copy of the reference bundled into the app for Alt+R, and browser-rendered `/updates`), with two competing definitions of `.help-prose` loaded on the same page.

### Writing a help page or a tutorial

**The directory decides everything. That is the whole API.**

```
resources/help/pages/<slug>.md              -> a guide,    /help/<slug>
resources/help/pages/tutorials/<slug>.md    -> a tutorial, /help/tutorials/<slug>
resources/help/reference/<category>/<slug>.md -> a reference entry
```

Dropping a file in gets you the route, the `.md` twin, the sitemap entry, the search index entry, the sidebar group and (for tutorials) the badge. **Never add a table, controller, route or component for a help page** - if that seems necessary, something has gone wrong. `HelpPage::all()` walks `pages/` recursively and `HelpCorpus::kindOf()` reads the `tutorials/` prefix; that prefix is the only difference between a guide and a tutorial.

Filename is the URL: lowercase, digits, hyphens between words, at most one level of nesting. `HelpPage::SLUG_PATTERN` rejects anything else and the page silently will not exist.

Frontmatter is FLAT `key: value`. No YAML parser, nothing nested:

```markdown
---
title: Show a donation goal bar - Overlabels Tutorial
description: Longer sentence for the meta description and the search result.
heading: Show a donation goal bar
lead: The paragraph under the H1, and the HelpBeacon card body.
section: Live data
context: templates.create?type=static
canonical: https://overlabels.com/help/tutorials/donation-goal-bar
keywords: donation goal, progress bar, goal bar, fundraiser
---
```

- `title` / `description` are for the browser tab and Google, and may run long.
- `heading` / `lead` are the on-page H1 and intro AND the beacon card copy.
- **`section:` is REQUIRED on a guide and forbidden on a tutorial or deep dive** (their directory
  already places them). It must be one of `HelpCorpus::SECTIONS`, verbatim: `Getting started`,
  `Tags & syntax`, `Building overlays`, `Live data`, `Bot & chat`, `Integrations & testing`,
  `For machines`. The landing page columns, the sidebar tree, breadcrumbs, previous/next and
  "Related docs" are all derived from it. `HelpTaxonomyTest` names a guide without one, a value
  off the list, a section nothing uses, and an index.md that files a page under a different heading
  than its frontmatter. Adding an eighth section is one constant entry (label => one-line
  description, printed on its landing card) plus at least one page, plus an icon in
  `help/_section-icon.blade.php` if the fallback book is not wanted.
  **Order within a section, and among tutorials and deep dives, is index.md order**
  (`HelpCorpus::sortByIndex()`): the author already decides what comes first there, so there is no
  `order:` key to keep in step. (Sept 2026, from a Claude Design canvas; before that the guides were
  one alphabetical list.)
- **`keywords:` is for words a page is ABOUT but never SAYS** - "dono" on the donation tutorial,
  "mods" on the bot page. Comma-separated, optional, multi-word terms stay whole (`bang snippets` is
  one keyword). Since Sept 2026 search sees into every section of a body, so a word the page uses is
  found without one; do not pad a page's keywords with words already in its headings. A declared
  keyword still leads the results when it matches exactly.
- **If the page declares a `context:`, `heading` is capped at 40 chars and `lead` at 320** (the panel is 375px). No context, no cap. `HelpContextTest` names the offending slug.
- `context:` is optional and often should be omitted. **Max 3 pages may resolve to one context.** As of Aug 2026 `templates.create?type=static` is FULL at 3 of 3 (bare `templates.create` from `conditionals`/`formatting` matches any bag, plus one tutorial), so claiming it means displacing something. Check before adding one: `HelpContext::for('some.route', ['type' => 'static'])` in tinker returns everything that would resolve.

**Link every new page from `resources/help/pages/index.md`, under the `###` heading that matches its
`section:`.** A test enforces both: `llms.txt` names `/help.md` as the crawl entry point, so an
unlinked page is undiscoverable, and index.md is the hand-written twin of the derived landing page,
so the two must file a page the same way. `/help` itself is `help/landing.blade.php`, built from
`HelpCorpus::sections()` - index.md's body is served only as `/help.md`. The two Inertia help pages
that cannot carry frontmatter are listed via `HelpCorpus::SECTION_EXTRAS`.

Free in the body: `##` becomes a TOC with stable anchors, fenced blocks get a Copy button, `[[[tag]]]` becomes a click-to-copy pill (inside code blocks too), `> [!NOTE|TIP|WARNING|IMPORTANT]` become callouts, `[[slug]]` resolves to a reference entry, `$$tex$$` renders with KaTeX.

Then: `php artisan help:build-index` (so local search sees it) and `php artisan test --filter=Help`. Deploy needs nothing manual - the entrypoint runs `route:cache` and `help:build-index`.

### Architecture

- **`App\Support\HelpMarkdown` is the one pipeline.** Stage order is load-bearing and commented: extract math -> wikilinks -> convert -> restore math -> callouts -> tag widgets -> heading anchors. Steps 2 and 6 cannot swap: the wikilink regex relies on its lookbehind to stay out of `[[[tag]]]`, so the tags must still be intact when it runs.
- **Soft breaks are per-kind, not global.** Reference entries are written one statement per line and need `<br />`; guides are prose wrapped at ~100 columns and would break mid-sentence. `HelpMarkdown::render($body, $links, softBreaks:)` - the caller decides. Test-pinned in both directions.
- `App\Support\HelpCorpus` is the unified index behind the nav, the sitemap, the wikilink map and search. `HelpNav` builds the section-aware sidebar as one tree shape for both corpora (`help/_tree.blade.php`, native `<details>`, the branch holding the current page open, everything else collapsed to a row with a count). Search results drop under the search field (`help/_search.blade.php`, included exactly once per page), not into the sidebar - the landing has none.
- **These pages are Blade, not Inertia, and must stay that way.** Documentation a crawler cannot read is documentation only existing users can find. `HelpController::show()` and `HelpReferenceController::show()` both answer an `X-Inertia` request with 409 + `X-Inertia-Location` so in-app `<Link>`s hard-load instead of parsing HTML as an Inertia payload. **This is not SSR** - it is a hand-written Blade view, and the SSR ban is unrelated and still absolute.
- A test asserts, for every page of every kind, that the whole rendered body appears byte-for-byte in the response. It fails for the entire corpus at once if anything puts these back behind a shell.
- **The sitemap is derived from `HelpCorpus`, never hand-listed.** The old array had rotted by fourteen pages.
- `/help/integration-presets` stays Inertia deliberately (live data from `controlPresets.ts`); it uses `AppLayout` directly. Do not "finish the job" by converting it.
- **Chat Castle is gone (2026-09-08, OL-2609-034).** The chat-driven dungeon game shipped in April 2026, was shelved in May on art direction, and was removed entirely: seven `Game*` models and their tables, `app/Services/Gamejam`, the `gamejam.*` routes, the `/help/gamejam` Vue page and `HelpLayout.vue`, the room builder, 1300 tracked asset files, and the six bot verbs `join`, `p`, `h`, `a`, `s`, `castlehelp` from `BotBuiltin::DEFAULTS` plus their `bot_builtins` rows. Do not rebuild it, and do not propose it as a chat-game base; the `!checkin` integration is the shape a chat feature takes now.
- **`public/help-reference-index.json` is a documented public contract** ("BYOF" on the reference page, plus `/help/help-reference-index-json`). It is still emitted byte-identically alongside the newer unified `help-index.json`. Do not merge or reshape it.
- **Search is MiniSearch (BM25) over SECTIONS, not Fuse over pages (Sept 2026, OL-2609-032).** On
  stream, "controls", "chat", "controls chat", "enablecontrols", "twitch controls" and "bot controls"
  all failed to find `/help/bot/commands`, which says `!enablecontrols` three times under a heading
  called Controls. Fuse was a fuzzy string matcher run over each page as one 20 KB blob: it could not
  split a query into words, and its length norm scored a term buried in a long body as coincidence.
  `HelpMarkdown::sections()` splits a body at every h2/h3 with the SAME id the renderer gives the
  heading (shared `headingId()`), `HelpCorpus` carries `sections` and the unified index ships them
  in place of `body`; a result links to `/help/bot/commands#controls`. `HelpSearchIndexTest` walks
  the whole corpus asserting section ids equal rendered heading ids - keep it, a drift there is a
  result that opens the top of the page instead of the answer. The root `index` page has no
  sections on purpose (a landing's sections are link lists).
- Ranking lives in `resources/js/utils/helpSearch.ts`, shared by the Alt+R palette and the on-page
  box. Decisions there, each with its reason in a comment: every word must match, then any word;
  filler words (`how`, `do`, `the`...) dropped from index and query; plural stemming only;
  letters-and-digits tokenizer (the default kept backticks inside words); page title on the intro
  record at weight 3 and on every section at weight 1 (at 3 the Controls guide's 45 sections WERE
  the answer to "controls"); BM25 `b` 0.35 (short reference sections beat the section with the
  table in it); max 3 sections per page. `keywordMatch` (exact leads, prefix appends) and
  `sectionMatch` (a reference folder by name) run alongside the engine as before. The old
  "raid -> Random Rolls and Counters" tuning was a fuzzy artefact of `raid` ~ `rand` - the guide
  never says raid - and was dropped. `helpSearch.corpus.test.ts` pins the six on-stream queries
  against the real index; it skips in CI (index built after `npm test`) and runs on every local gate.
- **Do not restore `cache: 'force-cache'` on the index fetch.** It served a corpus predating the last deploy.
- The `chat` reference slug deliberately shadows the `/help/chat` page slug in the wikilink map, declared in `HelpCorpus::SHADOWED_PAGE_SLUGS` and pinned in both directions. Any other collision is a bug.

## Collection List (Implemented Aug 2026)

- `CollectionList.vue` is the ONE component for rendering a collection of rows. Generic (`generic="TItem"`), typed, with `item` / `actions` / `empty` slots. Every streamer-facing page that lists things uses it; admin list pages use the admin table instead (see "The admin table" under Admin Panel). A sixth list design is the regression this exists to prevent.
- It replaced five designs for one idea. `TemplateTable.vue` (rendered no table - a relic name from when it was one) and `TemplateList.vue` (a copy of it that had drifted) are both deleted, merged into `TemplateCollection.vue`. `/triggers` and `/dashboard/lists` had each invented their own row from scratch.
- The row skin is `.collection-row` in `resources/css/collection.css` (renamed from `.overlabels-background`, which described nothing). It carries border + hover + active ONLY. Padding is deliberately not in it: baking padding into a skin is what let every caller override it with a different value and produce four densities from one class. `CollectionList` sets `p-3`; anything using the skin directly sets its own.
- **Rows navigate by stretched link**: the row is a plain container with an absolutely positioned `<Link>` covering it. This is why middle-click, ctrl-click and "copy link address" work. Interactive content inside the `item` slot needs its own `relative z-10`, since the stretched link paints over anything unpositioned. Do NOT go back to `role="button"` + `router.visit` (loses all anchor semantics) or to nesting buttons inside an `<a>` (invalid HTML; the nested button also navigates).
- Actions are hover-revealed only from `md` up. Below that they stay visible - a touch device has no hover, and hiding them there made the kebab menu unreachable.
- **`EventsTable.vue` and `ControlsManager.vue` are deliberately NOT converted.** Each row is wrapped in a popover / collapsible respectively, so they are a different shape, not the same row with different content. They stay on `.collection-row` so they still move with the skin. Do not "finish the job" unprompted.
- Empty states go through `EmptyState.vue` (via `emptyMessage`/`emptyDashed` props or the `empty` slot), not hand-rolled dashed divs.
- External event labels derive from `SERVICE_LABELS` in `resources/js/utils/services.ts`. The old hardcoded per-service map covered Ko-fi and Streamlabs only and had rotted into "bmac: donation" for the three donation services added after it was written.

## Twitch Chat Overlay (Implemented Aug 2026)

- `[[[foreach:chat as msg]]]` renders live chat in any static overlay. **The overlay connects to Twitch DIRECTLY**, anonymous IRC-over-WebSocket (`justinfan`, no credentials). Nothing is relayed through Overlabels, and the overlay never phones home.
- Files: `utils/ircParser.ts` (parsing), `utils/chatSlots.ts` (window -> `chat.*` slots), `composables/useTwitchChat.ts` (socket). The socket only opens when the template actually renders chat.
- Per-message tags: `author`, `login`, `text`, `html`, `color`, `badges`, `badge_images`, `at`, `id`, `mod`, `sub`, `vip`, `broadcaster`, `first`, `source_channel`, plus `chat.count`. Index 0 is OLDEST. `at` is Unix seconds.
- **The window size is a foreach cap like any other**: `foreach_caps.chat` in user preferences, set on `/settings/account`, default 50, ceiling `FOREACH_CAP_MAX`. It is the ONLY cap enforced client-side - the other four slice a Twitch payload in `TemplateDataMapperService` before the overlay sees it, but chat has no server-side array because the overlay reads Twitch directly. It ships as `chat_window` in the render payload and becomes the socket's window size via `setWindowSize()`. `clampWindow()` must fall back to the DEFAULT on NaN, not to 1: `Number(json.chat_window)` from an older server is NaN and would otherwise pin every overlay to a one-message feed.
- `chat.N.html`, `chat.N.badge_images` and `emotes.N.html` are the ONLY foreach fields rendered unescaped (`HTML_SAFE_FOREACH_FIELDS`, keyed by iterable). **Bracket defusing still applies inside them** - skipping that reopens the PR #230 injection hole through a side door.
- Deletions are not optional: CLEARMSG removes one message, CLEARCHAT purges a user or clears the room. Purge by user id, falling back to login, and NEVER to "clear everything".

### Chat Emote Bubbles and the `emotes` loop (Sept 26th 2026, OL-2609-139)

- **`[[[foreach:emotes as e]]]` is the second view of the chat socket**: one item per emote
  OCCURRENCE (five PogChamps = five items), oldest first, built in `useTwitchChat.flush()` from the
  same queue as `messages` and moderated by the same actions. `emoteSlots.ts` mirrors
  `chatSlots.ts`. `e.x`/`e.y`/`e.seed` are FNV-1a hashes of the occurrence id, folded to 0-99:
  random-looking, identical on every rebuild, so a bubble mid-flight never jumps. Do not replace
  them with `Math.random()`.
- **Its buffer is `EMOTE_WINDOW` (100), a fixed bound and NOT a foreach cap.** The chat window is
  the streamer's feed setting and can be three lines; deriving emotes from it would sweep bubbles
  away mid-flight. How many to SHOW is the template's job (`max_bubbles` control).
- **Third-party emotes are resolved at INGEST** through `setEmoteResolver()` (the renderer hands
  in `emoteParser.emoteUrl`). A message landing before the library is ready contributes its
  Twitch emotes only, deliberately: a bubble appearing seconds late reads as a glitch. The chat
  feed's rebuild-on-ready does not apply here.
- **The on-screen cap is `.bubble:nth-last-child(-n + [[[c:max_bubbles ?? 40]]])`.** A tag in a
  selector cannot become a `var()`, and the fast path would emit an invalid selector silently; the
  `?? 40` is what sends the stylesheet to the slow path. Running CSS animations survive the style
  swap (verified in Chrome). A conditional cannot do it: `[[[if:a < b]]]` takes a literal on the
  right, never a second tag.
- Product = `resources/recipes/chat-emote-bubbles/`, one overlay, ten controls, and since
  OL-2609-141 a designer of its own declared in its manifest (Soap, Winter, Valentine; see the
  "Control vocabularies and the unified product designer" subsection). Looks are `bubble` (CSS),
  `snow` and `heart` (SVG data-URI masks tinted by `bubble_color`). `pop_after` folds
  accumulate-and-pop and float-off into one number, like chat's `lifetime`.
- **A background Chrome tab looks like a frozen renderer**: `requestAnimationFrame` never fires
  and CDP screenshots time out. Check `document.visibilityState` before blaming the overlay; the
  snow look was wrongly suspected for twenty minutes.
- Hero SVGs from Claude Design carry a c2pa manifest in `<metadata>` plus an `xmlns:c2pa`; every
  product test asserts the file has no `c2pa`. Strip both before committing.

### Chat Plinko (Nov 7th 2026, OL-2611-002)

- **The first product that ships its own script.** `[[[plinko_board]]]` is the `[[[checkin_globe]]]`
  pattern exactly: a literal pre-pass swaps the tag for a placeholder (`resources/js/plinko/plinkoTag.ts`),
  a lazy chunk (`plinkoBoard.ts`) mounts a canvas in it, morphdom is told to leave its children alone.
  The physics is pure functions in `plinkoPhysics.ts`, pinned by `plinko.test.ts`. The streamer still
  writes no script; the flat refusal of user JavaScript is untouched.
- **Fed by the overlay's own chat socket, never by the bot.** `useTwitchChat.onMessage()` taps every
  message BEFORE the feed's filters: `hide_commands` is about a chat feed and must not swallow the
  `!drop` a game listens for, while `hidden_logins` is still honoured. `onModeration()` hands CLEARMSG /
  CLEARCHAT to the board: a deleted `!drop` loses its ball or queue spot, a timeout or ban also loses the
  chatter's score. This is why there is no cooldown: the bot's 1 s channel-wide command cooldown would
  have dropped all but one `!drop` a second, which is why a counter-based version was abandoned.
- **Chat order is game order, and that is what scales.** One ball per login at a time (queued or
  falling), a release rate (`--plinko-rate`, default 10/s) up to a cap in flight (`--plinko-max-balls`,
  150), everyone else in a visible line. Measured 61 fps in headless Firefox at 20, 200, 2000 and 20000
  players, 20000 lines parsed in 0.13 s. OBS has not been measured.
- **The command word is the streamer's, not the template's** (`preferences.plinko.command`, default
  `drop`, `User::plinkoCommand()`), because `!drop` is already a well-known command from another chat
  game. Set on `/products/chat-plinko/settings` (`PlinkoSettingsController`), which 404s unless the
  product is installed and is listed on the integrations overview on the same condition, as a
  hand-added row with its own `status` ("Listening for !drop"), since Plinko is not in the service
  registry: nothing connects. It is NOT on `/settings/chat`, whose `settings.chat.update` is also the
  chat designer's fixed-shape JSON endpoint. It ships as a
  top-level `plinko_command` in the render payload (the renderer matches messages against it) and as
  the `[[[plinko_command]]]` tag for the overlay's copy. Read at load: a change needs an OBS reload.
- **Looks are CSS custom properties on `.ol-plinko`.** Rows, ball cap and rate are read once at
  MOUNT (a change needs the browser source reloaded); the colors and font are re-read every
  `LOOK_INTERVAL_MS` (500), which is what lets the designer repaint the canvas live. Since
  OL-2611-029 the board's colors point at the `:root` palette, which reads five `*_color` controls.
- **Scores live in the overlay's memory and reset when it reloads.** Deliberate: nothing phones home.
- Local testing: `overlabels.test` serves through the Vite dev server when `public/hot` exists, so a
  `VITE_CHAT_HOSE=1` build is never what the page runs. Fake Twitch instead, by replacing
  `window.WebSocket` for `irc-ws.chat.twitch.tv` before load (`evaluateOnNewDocument`) and feeding
  PRIVMSG lines to its `onmessage`. That exercises the real parser, tap and board.

### Chat Makes Art (Dec 12th 2026, OL-2612-019)

- **Duck'n Quack's arrangement, reused whole.** The server referees, the overlay only draws: one
  standing row per channel (`chat_art_rounds`, `ChatArtRound`), `ChatArtService` the only writer,
  `chat_art.updated` on `alerts.{twitch_id}` carrying the whole round, the render payload's top-level
  `chat_art` with `server_now` so the overlay plays the reveal on the server's clock. Settings live on
  an `ExternalIntegration` row, service `chat_art`, that is NOT in `ExternalServiceRegistry`;
  `ChatArtProduct::installed()/uninstalled()` hook `ProductController`, and the settings page
  (`ChatArtSettingsController`) 404s unless installed, like `DuckSettingsController`.
- **One internal door**, `POST /api/internal/bot/chat-art/{login}`, fed by the bot's generic forward of
  the streamer's command word (bot repo, deployed BEFORE the app: until then `!shape` reaches nothing).
  Every refusal is silent by design (D4): a wrong number, a second shape, a closed gate.
- **The gate**: Reverb occupancy of `private-chat-art.<twitch_id>` AND (confidently live OR Test mode).
  A stack waiting on a closed gate keeps waiting with its idle timer standing still.
  Test mode while NOT confidently live also lifts one-shape-per-chatter, so a streamer can fill a
  stack alone; live, the rule holds even with Test mode left on.
  `EvaluateChatArt` runs on the streamer's lane (`ProcessTwitchEvent::queueFor()`, `twitch-events` or
  `twitch-events-N`), which the LOCAL queue worker does not serve (`alerts,default`): locally, call
  `ChatArtService::evaluate()` by hand.
- **The point budget (D10) is a frame-rate guard, not a game rule.** Every point is a triangle on the
  canvas. Default 200, range 30-600; the shape that goes over shrinks to what is left (minimum 3) and
  starts the reveal. Measured in OBS 33: 200 held about 37 fps worst case on a busy machine, 300+ fell
  to 32. The settings page carries the frame-rate sentence; keep it if the field moves.
- **Formations**: nine commons dealt from a bag (`formation_bag` on the row, refilled so a new bag
  never opens with the one just shown), Galaxy 1 in 30, Heart and Butterfly 1 in 60 each rolled first, odds in
  `resources/js/chatArt/formations.json` (shared by PHP via `ChatArtCatalogue`). The announcement goes
  through `BotChatOutbox` only when the bot is enabled and `BotModeratedChannels` says moderator;
  `ChatArtFormations::announcement()` and the overlay's `rareLine()` are the same sentence, pinned both sides.
- **Palettes**: five built-ins plus up to five of the streamer's own; modes random (never the same
  twice running), rotation (catalog order, NOT the order they were saved) and fixed. The "too alike"
  and dark-under-blend warnings show on own palettes only, since a streamer cannot edit a built-in, so
  every built-in must pass both under every blend mode (`ChatArtPaletteTest` pins it; Ocean, Sunset
  and Forest were retuned one color each to get there).
- **Drawing**: `[[[chat_art]]]` is the duck pond / Plinko tag pattern (pre-pass placeholder, lazy
  `chatArtStage` chunk, morphdom guard). The renderer (`chatArt/renderer.ts`) is a pure function of
  the round and the time since `revealAt`; batched drawing stays OFF (slower in OBS, measured). The
  look is CSS custom properties on `.ol-chat-art` read every 500 ms, so the designer repaints live.
- **The designer's scenes use their own event, `chat_art.round` {formation}** (schema enum,
  `expandScene` step `chatArt`): it restarts the overlay's made-up rounds from now, all flying into
  that formation. There is nothing server-side to fake, so it is not a list of broadcasts like Tower's.
  `overlayDemo.ts` holds such a scene for one whole `SAMPLE_CYCLE`. The demo partial is
  `welcome/demos/art.blade.php`, in the three hand-kept `$demos` maps.

### Full-screen palette designer (Nov 20th 2026, OL-2611-029)

- Plinko, Chat Tower and Follower Bowling each declare a manifest `designer` with the same three
  themes (Twilight = the original violet/pink, Nordic, Moss). Their `:root` palette variables read
  `[[[c:*_color]]]` controls; every other color on screen (`--line`, the see-through glows) is
  `color-mix()` of a palette variable, so a theme never leaves a stray hardcoded tint. Keep it so:
  a new color in these overlays is a palette variable, never a literal.
- Palette variables are named by purpose, not by color (`--highlight`, `--warning`, `--danger`,
  `--record`). Do not reintroduce `--pink` and friends.
- Existing installs were upgraded by
  `2026_11_20_120000_give_installed_fullscreen_products_their_palette_controls` ONLY when html and
  css matched a shipped version byte for byte; hand-edited ones were skipped and logged.
- **The preview plays the game.** Plinko (commit 9985ab00, no claim): the `sample_chat` extra, and
  `createChatSampleFeed()`'s third argument (`SampleChatGame`) makes half the sample chat the drop
  command. Tower and Bowling (OL-2611-030): `designer.scenes`, each a list of the events the server broadcasts
  (`control.updated`, `list.updated`, plus the `tower.stack` / `tower.topple` shorthands), expanded
  by `utils/previewScene.ts` and handed to the frame's REAL handlers by `handlePreviewScene()` in
  sample mode only. Expressions evaluate in the overlay, so a scene sets raw inputs and the rest
  follows. Never write, broadcast or touch the record from a scene, and never add a button that
  stacks or bowls for real. Bowling's outcome is seeded by the throw's second, so its scene cannot
  promise a strike; do not copy the dice formula into the designer to force one.
- `postMessage` of a Vue prop throws DataCloneError (props are reactive proxies): send a JSON copy.

### The strip over an installed product (Dec 26th 2026)

- **Overview, Design and Settings of an installed product share one navigation bar**,
  `ProductNavStrip.vue`, fed by `App\Support\ProductNav` as the `nav` prop. It is drawn before the
  page's own padding so nothing below can move it. (`ProductStrip.vue` is the dashboard's row of
  installed products, something else.) Do not add a "back to the product" link to any of the three.
- **Tabs are derived, never listed per product**: Design needs a `designer` block AND its overlay still
  there (the designer 404s without it), Settings needs the manifest's `settings` link. Only Overview
  left = no tabs. Add to OBS adds the product's overlay, or the Alerts overlay for an alert product.
- **A product's settings are at `/products/<slug>/settings`**, one literal route each
  (`products.settings.<slug>`), because a manifest's settings link names a route without parameters.
  The forms still save to `/settings/integrations/...`; only the old GETs redirect, with
  `Route::get()`, since `Route::redirect()` answers every method and would swallow the saves.
- **Chat Tower and Chat Checkin settings exist only with the product installed** (his decision):
  not listed under Integrations and redirected to the install page without it.

### Live product demos (Nov 27th 2026)

- **Chat Tower and Follower Bowling demo themselves with their REAL overlay**, on the homepage and
  their product pages (`welcome/demos/_overlay-demo.blade.php`). `App\Services\Recipes\ProductDemo`
  builds the render payload straight from the recipe (`OverlayMarkdown::parse` + ingredient defaults,
  the integration's provisioned controls, the manifest's Lists empty, sample followers), writing
  nothing, in the shape `renderAuthenticated` returns. `/api/overlay/demo/{slug}` serves it and
  `/products/{slug}/demo-frame` is the page; OverlayRenderer's `demo` prop fetches it instead of the
  token render and skips health checks. No `user_twitch_id` in the payload = no Echo listeners.
- `resources/js/welcome/overlayDemo.ts` frames it and plays the manifest's `designer.scenes` into
  it on a loop through the same `preview-scene` message the designer sends. **A product has a demo
  exactly when its designer declares scenes** - no list of products to keep. Homepage: behind a
  "Play the live demo" click, so the page loads none up front; product page: `autostart`, once in
  view. The loop pauses off screen.
- Plinko and Checkin keep their own script demos; Chat Overlay and Emote Bubbles keep CSS loops.
  The old CSS imitations of Tower and Bowling (`welcome.css`, the bowling section of
  `welcome-demos.css`) are deleted - do not bring a drawing back where the product can run.

### Control vocabularies and the unified product designer (started Sept 27th 2026, OL-2609-140)

- **A text control's allowed values live on the row, as `config.choices`**, declared in the overlay
  document's Control detail list (`- choices=[{"value":..,"label":..,"hint":..}]`, or a bare list
  of strings) and installed, imported and copied like `min`/`max`. `resources/js/utils/controlChoices.ts`
  is the one reader; the Controls tab (`ControlPanel.vue`) and the designer both render a select
  from it. Nothing enforces the vocabulary server-side yet: `sanitizeValue()` still accepts any
  string for `text`, so a select is a courtesy, not a gate.
- `OverlayMarkdown::behaviourPairs()` walks a line left to right and reads a JSON value to its
  matching bracket. Before this it split on commas, so no array config ever survived a round trip;
  the emitter had been writing them with `json_encode()` all along.
- **A product's designer is its manifest's `designer` block, and nothing else** (shipped
  2026-09-28, OL-2609-141). `overlay` (an `installs.overlays` ref), `groups` (titles and control
  keys, page order), `presets` (key, label, blurb, and a `values` bundle), optional `skin_key` (the
  text control the strip above the groups writes, one button per preset), `extras` (a closed enum:
  `sample_chat`, `chat_window`, `chat_filters`) and `stage` (preview sizes, the last matching
  `when` wins). `App\Support\ProductDesigner` is the ONE reader; `ChatPresets` and `ChatDesigner`
  are deleted. Every route and controller that used to gate on the chat slug gates on
  `ProductDesigner::declared($manifest)` now, and the product page card does too. Twitch Chat and
  Chat Emote Bubbles both declare one (Bubbles: Soap, Winter, Valentine; no skin; 1920x1080).
- **The validator holds the block against the overlay document** (`RecipeManifestValidator::
  designerErrors()`, pinned by `RecipeDesignerBlockTest`): every grouped key is a declared control,
  every text/number/boolean/color control (`ProductDesigner::KNOB_TYPES`) is in exactly one group
  or is the skin key, a counter/timer/expression/datetime may not be grouped, a preset names every
  designer key and no other, a preset value for a control with `choices` is one of them, and a
  preset's skin value is its own key. A manifest that would give a product a broken designer fails
  the catalog read, not a streamer's page. Nothing enforces the vocabulary server-side for a
  streamer's own writes: `sanitizeValue()` still accepts any string for `text`.
- **`ControlKnob.vue` (`resources/js/components/controls/`) is the ONE widget for a designer-type
  control**, mounted by both the designer and the Values tab. The row decides the widget: choices
  -> select with hint, `webfont` -> FontPicker, boolean -> checkbox, color -> native picker beside
  an editable field, number -> slider bounded by the row's min/max PLUS an exact number box. Two
  events: `input` (continuous, for the designer's optimistic debounce) and `commit` (a finished
  change, the one to write on). The designer shows no receipt because the preview frame is one;
  **the Values tab shows "Saved: <value>" beside the row's label for two seconds on every commit**,
  because that tab is not the overlay and nothing on it shows a value landing. Do not put a save
  button inside the knob: the designer has none and the two pages must stay one widget.
- The Values tab is rows in the designer's shape (label, widget, description under, `c:key` small
  at the right), not cards; the type badge and the constraints line are gone. Counter, timer,
  expression, datetime, free text and source-managed rows keep their own widgets under the same
  label line. The font shortlist is `BunnyFonts::SUGGESTED` and reaches the tab as the `fonts` prop
  from `OverlayTemplateController`.
- **Saved looks (`user_chat_presets`) carry a `product` column**, unique on
  `(user_id, product, name)`, every pre-existing row stamped `twitch-chat-overlay`. A look is only
  listed on, and reachable from, the designer it was saved on: a chat look's keys mean nothing to
  the bubbles overlay. The cap of 20 is per product. The table and model keep their `Chat` names.
- Tower and Checkin integration settings stay on their settings pages; a designer edits overlay
  controls only. Ingredients are not settings either (baked at install).
- **A knob can gray itself out: `config.enabled_if`** (Nov 19th 2026, OL-2611-023), declared like
  `choices` (`- enabled_if=["c:look != plain"]`) and travelling with the row. Each entry is the
  body of an `[[[if:...]]]`, parsed and evaluated by the overlay engine's own functions
  (`utils/controlConditions.ts` calls `useConditionalTemplates`), a list means ALL must hold.
  **Equality is a single `=`** - the DSL has no `==`, it reads as `=` against "= value", and the
  validator refuses it. No `disabled_if`, no "or": `!=` covers it and two opposite keys could
  contradict. Born from a pipe syntax (`[[[c:x|disabled:look:plain]]]`) that was rejected because
  a pipe is per tag occurrence and "disabled" is a property of the control.
- `ControlKnob` greys the knob out in place with a native `<fieldset disabled>` (color picker and
  font search included) and shows the reason under it. Jasper chose gray-out over hide so nothing
  moves. Disabling NEVER changes a value, so no condition can feed another and cycles cannot
  matter. UI only, like `choices`: presets, chat and the overlay are untouched.
- Both sides of a condition must be knob types (`ProductDesigner::KNOB_TYPES`), so a live counter
  cannot make a field flicker mid-stream. `App\Support\ControlConditions::problems()` holds every
  recipe overlay to that through `RecipeManifestValidator`, plus: a `c:` key the overlay declares,
  not itself, and a `=`/`!=` value that is one of the subject's `choices`. The frontend ignores
  anything malformed, so a bad hand-written declaration can only leave a knob enabled.
- **A number control can be an angle knob: `config.angle_colors`** (Nov 19th 2026, OL-2611-025),
  two color keys of the same overlay, first color first. `ControlKnob` draws `AnglePicker.vue`
  (a circle painted with the two live colors, a line to drag, the exact box beside it) instead of
  a slider; the caller resolves the keys to values (`angleColors` prop), because a knob only knows
  its own row. **The angle is where the FIRST color sits, clockwise from twelve o'clock** - the
  overlay's `calc(180deg + angle)`, not CSS's own 0deg. That offset lives in `gradientCss()`
  (`utils/angleKnob.ts`) and the bubbles CSS only, and `angleKnob.test.ts` reads `bubbles.md` to
  hold them together. `AngleKnob::problems()` holds recipes to it (number control, two declared
  color keys). Arrow keys step 1, Shift 15; Shift-drag snaps to 15.
- **The control dialog sends back every config key it draws no field for** (fixed 2026-11-19,
  `utils/controlConfigPayload.ts`). It used to send `config: null` for text, color and boolean and
  six fields alone for a number, and the server stores config whole, so renaming a label wiped
  `choices` (a select became a text box), `webfont` and `enabled_if`. `DIALOG_KEYS` lists what the
  dialog owns; a new config key that the dialog does NOT draw needs nothing, one it DOES draw goes
  on that list. Every other config writer (fork import, template import, kit copy, install) already
  copied config whole.

### Chat load testing (Aug 2026)

- `resources/js/dev/chatHose.ts` synthesizes tagged IRC lines and feeds them through `useTwitchChat.injectRawLine()` - the REAL parser - so a load test exercises parsing, filters, the ordered queue, flush batching, window trimming and moderation. Injecting into `messages` directly would skip everything worth measuring.
- **Gated at BUILD time**: `import.meta.env.VITE_CHAT_HOSE === '1'`. Vite inlines it, so an ordinary build eliminates the import site and the module never enters the graph - zero bytes, nothing to leave switched on. Build with `VITE_CHAT_HOSE=1 npm run build`, then drive it from the console with `__olChatHose.start({ rate: 50 })`.
- Do NOT convert that to a runtime check (query param, window flag, server boolean). It would compile in. `DevToolsExcludedFromBuildTest` inspects the BUILT assets and was verified to fail against a `VITE_CHAT_HOSE=1` build.
- `chatHose.test.ts` runs generated lines through `parseIrcLine`/`toChatMessage`, including that emote POSITIONS line up with the text. A malformed fixture would mean debugging the instrument instead of the overlay.
- **Chat volume does not load the server at all.** The overlay reads Twitch directly, and the bot posts one aggregated summary per channel per 30-60s, so a channel doing 50k messages/min costs Laravel exactly what a quiet one does. Server load scales with NUMBER OF CHANNELS, not chat volume - a "hammer prod with chat" test measures nothing.

### keepNames is load-bearing (fixed Aug 2026)

- **`build.rollupOptions.output.keepNames: true` in `vite.config.mts` is NOT cosmetic. Do not remove it.** `@mkody/twitch-emoticons` guards its abstract base with `if (new.target.name === Emote.name) throw`. The minifier renamed the base class AND all four subclasses to `e`, so the guard was true for every subclass and constructing any BTTV/FFZ/7TV emote threw "Base Emote class cannot be used".
- Symptom was **prod-only and silent**: third-party emotes rendered as plain text on prod while Twitch emotes worked (those come from IRC tag positions and never construct a library object), and dev was fine because dev is not minified. `Promise.allSettled` in `useEmoteParser` swallowed all seven failures with no logging.
- The library's own build script uses esbuild `--keep-names` for exactly this reason. Bundling its `src/` through our build opted us out of that.
- Cost is ~+18 KB on the (lazy, idle-loaded) emote chunk and ~+190 KB across all JS uncompressed. Correctness wins.
- Pinned by `tests/Feature/EmoteLibraryMinificationTest.php`, which inspects the BUILT chunk. CI runs `npm run build` before Pest, so it has a real artifact; it skips locally when `public/build` is absent. Verified to fail when `keepNames` is removed. **No unit test can catch this class of bug** - they all run against unminified source, so the suite stays green while prod is broken.
- `useEmoteParser.initialize()` now names each source and logs which one failed, plus a warning when zero third-party emotes cached. That is the diagnostic that was missing.

### Chat badge artwork (Aug 2026)

- `[[[msg.badge_images]]]` renders Twitch badge `<img>` tags. `[[[msg.badges]]]` still emits bare set names for CSS classes and MUST NOT change - templates in the wild use it.
- `GET /api/overlay/badges/{channelId}` mirrors the emote endpoint exactly: app token server-side, 24 h cache, `throttle:60,1`, no auth (badge art is public). Returns `{ global: {...}, channel: {...} }`, each keyed `set/version` to match the IRC tag (`moderator/1,subscriber/12`).
- **`global` and `channel` are returned separately on purpose, do not merge them.** A Shared Chat message carries a collab partner's badge VERSIONS, but their channel-specific art (subscriber, bits, founder) lives in a manifest we never fetched. Resolving those against our channel map renders OUR subscriber emblem for someone who subscribes elsewhere - it states something false about a viewer, which is worse than rendering nothing. `badgeImages()` picks `global` whenever `sourceRoomId` is set. `channel` already has global folded in, so a native message needs one lookup.
- Uses `image_url_2x` (36px). Twitch's own chat renders badges at 18px, so 2x survives OBS scaling without paying 4x the bytes.
- `ircParser.ts` has BOTH `badgeNames()` (names, for `msg.badges`) and `badgeVersions()` (`['moderator/1']`, for art). They answer different questions - do not collapse them.
- **`badge_images` is the SECOND entry in `HTML_SAFE_FOREACH_FIELDS`**, so it renders unescaped. It is safe only because `badgeRenderer.ts` echoes nothing from chat: `src` comes from the server-fetched manifest and is pinned to `static-cdn.jtvnw.net`, alt/title are escaped anyway, and an unknown badge key produces NO element rather than being interpolated. All three are test-pinned and were verified to fail when removed.
- The manifest fetch is gated on `templateUsesBadgeArt` - most chat templates only want the CSS class names, and must not pay for art they never draw.

### Chat display filters (Aug 2026)

- Two per-user settings at `/settings/chat`: `hide_commands` (hide messages starting with `!`) and `hidden_logins`. Stored in the `preferences` jsonb column via `User::PREFERENCE_DEFAULTS['chat_filters']` - **no migration, no new table**. Both default to showing everything: deciding for the streamer which chatters are worth rendering was explicitly rejected.
- **`chat_filters` is deliberately NOT in `User::$appends`**, unlike `locale` and `foreach_caps`. A list of logins the streamer has hidden is private, and appending it would leak it into every incidental User serialization. Callers ask for it explicitly - the settings page and the render payload, nowhere else. Pinned by a test.
- The filters MUST reach the client: the overlay reads chat directly from Twitch, so the server never sees a message and cannot filter one. That means the hidden list is visible to anyone holding the overlay token, which is already true of everything else in that payload.
- **Filtering happens at INGEST** in `useTwitchChat.handleLine()`, not at render. A hidden message must not occupy one of the 50 window slots, or a chatter spamming commands pushes real messages off the overlay while showing nothing themselves.
- `resources/js/utils/chatFilters.ts` is the pure part (`toChatFilters`, `shouldHideMessage`); it degrades to "show everything" on a malformed payload rather than throwing inside the socket handler. Filters apply to Shared Chat foreign messages too.
- **This is NOT a moderation or safety feature and must never be described as one** - see the standing rule that Overlabels is not a safety tool. Deletions (CLEARMSG/CLEARCHAT) are a separate mechanism, are not optional, and are honoured regardless of these settings. The settings page says so in as many words.

### Chat controls (Aug 2026)

- Four controls, all `source='twitch'`, `source_managed=true`: `chat_messages_this_stream`, `unique_chatters_this_stream`, `latest_chatter_name`, `latest_chat_message`. The first two ARE on `PER_STREAM_CONTROL_KEYS`; the `latest_*` pair deliberately is NOT (same rule as `latest_cheer*`).
- **Fed by the BOT, never by the overlay.** `POST /internal/bot/chat-stats/{login}` takes one aggregated summary every 30-60s: `{message_count, chatters[], latest_chatter_name, latest_chat_message}`. Rejected: Laravel subscribing to `channel.chat.message` by webhook (one synchronous POST per message, and a slow webhook risks Twitch killing the user's OTHER subscriptions via `notification_failures_exceeded`).
- `chatters` is the distinct logins seen in THAT WINDOW. Stream-scoped uniqueness is resolved server-side in `mergeChatters()` against a cached set (`chat:chatters:{user_id}`), because the bot is a thin relay and would lose the set on every restart.
- `unique_chatters_this_stream` only ever moves UPWARD within a stream. A cache flush restarts the set from empty, and without the `max()` guard the counter would visibly count down on stream. `resetControls()` therefore has to `Cache::forget()` the set at go-live, or the counter stays pinned at last stream's total.
- Counts are **native-only**: the bot excludes Shared Chat foreign messages so a collab cannot inflate the numbers. The feed shows more than the counter counts - that is intended.
- The summary is ignored unless the channel is confidently live, and returns 200 with `applied:false` so the bot does not retry.
- `latest_chat_message` is stored RAW, like `latest_cheer_message`. Do NOT "sanitize" it with `strip_tags()`: that eats from `<` to the next `>` or end of string, so "i <3 you" becomes "i ". Render-side encoding plus `defuseBrackets()` is what makes it safe.
- Pinned by `tests/Feature/BotChatStatsTest.php` (18 tests); the go-live cache clear and the upward-only guard were both verified to fail when removed.

## Shared GeoNames gazetteer (Dec 2026)

- `geo_places` / `GeoPlace`, `geo:import` and `PlaceResolverService` were built for Chat Checkin and
  are now SHARED with the GPS sessions place search (`/dashboard/gps-sessions?search=`). Removing
  either product must keep all three for the other. The place search is pinned by
  `GpsSessionsPageTest`.
- GeoNames is CC BY 4.0: every page that uses it shows the credit itself (Checkin settings and help,
  GPS sessions while a place search is on). A new user of the resolver owes the same line.

## Development Workflow

### Setting Up Twitch Integration
1. Create Twitch app at dev.twitch.tv
2. Set `TWITCH_CLIENT_ID` and `TWITCH_CLIENT_SECRET` in `.env`
3. For local webhook testing, use ngrok and update webhook URL in Twitch settings

### Working with Templates
Templates use `[[[tag_name]]]` syntax (see Template Tags above). **Nothing validates the tags you
write**: `OverlayTemplate::extractTemplateTags()` regexes them out of your HTML and that list
becomes the render allowlist, so a typo renders as nothing rather than erroring, and a brand new
catalog entry works the moment it exists. The editor is CodeMirror
(`components/templates/TemplateCodeEditor.vue`) with custom syntax highlighting; Builder-composed
overlays get the grid editor instead, and ejecting to code is one-way.

### Database Changes
Always create migrations for schema changes. Test rollback before committing. Use seeders for test data generation.

## Versioning

- Current version: `0.1.0`
- Version is set in TWO places - bump both when asked:
  - `package.json` -> `"version"` field
  - `composer.json` -> `"version"` field
- Uses semver: MAJOR.MINOR.PATCH

## Workflow Preferences

### STOP: check the working tree first

**At the start of EVERY conversation, run `git status` before doing anything the user asked for.**

If the working tree is dirty (any modified, staged, or untracked files), **do not start the task**.
Stop, show the user exactly which files are dirty, and tell them the tree should be cleaned first -
committed, stashed, or discarded, their choice. Then wait.

Be strict about this. Jasper consistently forgets he has uncommitted work in progress, and it is not
good: the risk is that unrelated changes get swept into a commit, or that his work in progress gets
clobbered by a checkout, a stash, or a branch switch that a later step needs to make.

- This applies to the whole tree, not just files related to the request. Dirty is dirty.
- Being careful to stage selectively is **not** a substitute for stopping. Do that only after he
  has been told and has decided to continue.
- The only way past this is Jasper explicitly saying to proceed anyway after being warned. Once he
  has said so, continue without raising it again for the rest of that conversation.

### Committing and pushing

- **Default since 2026-08-28: commit on `main` and push. No branch, no PR.** Branch + PR only
  when asked for one in that moment. The old branch-per-change flow ran the gate twice and put
  zero seconds between merge and prod, and the follow-up 3-line change always arrived seconds
  after the PR landed.
- **A push to `main` deploys only after CI passes** (since 2026-11-29, Jasper: a slower deploy over
  a red CI arriving after the broken commit is live). `deploy.yml` calls `tests.yml` and `lint.yml`
  as reusable workflows and its `deploy` job `needs:` both, mauke's shape; the two no longer
  trigger on a push to `main` themselves. Before that CI ran beside the deploy, blocking nothing.
  The full local gate runs before a push of real work: `php artisan pint --test && npm run format:check && npm run lint:check && npm test &&
  npm run typecheck && npm run build && php artisan test` (build before pest - two tests inspect
  the built assets). Red gate = no push. `/deploy` runs exactly this (renamed from `/ship` on 2026-11-24: Claude Code now ships a built-in `/ship` that opens a PR and watches CI, the opposite of this flow).
- **`/deploy` is for big work; `/push` is for the rest** (Jasper, 2026-12-20). `/deploy` (gate,
  changelog, claim, `/settle`) is for a multi-file logic change, a migration, new PHP behaviour or a
  real feature that earns a changelog entry. A frontend-only change with no structural change -
  Vue, CSS, copy, a recipe's text, a control description - goes out with `/push`: commit the tree,
  pull `--ff-only`, push to main, no gate and no questions. CI still gates the deploy, so a broken
  push simply does not go live. Pick by the kind of change; do not ask which.
- "Ship it" means `/deploy` for big work and `/push` for a frontend or copy change: one shot, no
  confirmation pause. Never the built-in `/ship`.
- **A claim file is written ONLY when a prose changelog entry is written, or when Jasper asks
  for one** (decided 2026-09-25). There is no path rule any more. The earlier rules - every commit
  from 2026-09-01, then every logic change from 2026-09-17 - produced 135 claims in 25 days, and a
  $120 cold audit of all of them on 2026-09-24 found one real prod bug (OL-2609-087, two unnamed
  routes) and a long tail of findings about the paperwork itself. The record was costing more than
  it caught. When one IS written: `docs/changelog/claims/YYYY/MM/OL-YYMM-NNN/claim.md`, same commit
  as the change, the same ID on the prose heading and in the commit as a `Changelog: OL-2609-004`
  trailer, Surface complete. A commit with no prose entry carries no trailer. **Full format and
  rules: `docs/changelog/claims-guide.md`.**
- **Scrutinize Sally, the claims auditor, BLOCKS a `/deploy` when she finds something broken**
  (Jasper, 2026-12-26; she was advisory from 2026-09-17 until then). She is the `sally`
  agent in `.claude/agents/`, run cold through `/sally <ID>`; `audit.md` lands beside the claim.
- **She runs LOCALLY and only locally. There is no CI for her, and a new one must not be built**
  (removed 2026-09-19, OL-2609-113). `.github/workflows/scrutinize.yml` existed for one day and is
  gone. It was never the cheaper path and the reason is arithmetic, not disappointment: a CI audit
  bills the Anthropic API at roughly $2 a run, on a repo where every push to `main` is a deploy and
  pushes are frequent, while `/sally` costs nothing at the margin. Auditing the ~100 unaudited
  claims that way would have cost more than a year of everything else the project spends.
  **CI bought no coldness either** - that was the case for it, and it was wrong. `/sally` spawns a
  fresh subagent that never sees the calling conversation and is handed an ID and nothing else, so
  the two are equally cold. What CI actually added was running unattended and a pristine checkout,
  and neither is worth per-commit dollars. The eight claims OL-2609-105..112 are the whole attempt:
  five walls in a row (the action refuses a `push` event, OIDC permissions, the GitHub App, API
  credit, then a revoked git credential), and the wall it died on is the honest one - `main` is a
  protected branch requiring `ci` and `quality`, the audit commit carries the skip token so those
  checks can never run on it, and classic branch protection has no per-actor bypass. Finishing it
  meant loosening branch protection to buy something that costs money per commit.
- **Remy fixes what Sally finds** (2026-09-18): the `remy` agent, run cold through `/remy <ID>`,
  resolves each finding to FIXED (test red then green), RECORD (a new claim restates the truth) or
  SKIPPED (with the reason), writes `remedy.md` beside the audit and a NEW claim. Shipped `claim.md`
  and `audit.md` are never edited; every correction is a new claim citing the old one inline. Remy
  commits locally and never pushes. His claim goes back to Sally when he changed code.
- **`/settle <ID>` is the standard way both run**, and `/deploy` starts it BEFORE it pushes a commit
  with a `Changelog:` trailer (Jasper, 2026-12-26). Sally audits, Remy fixes, and **after every code
  fix the gate and Sally run again, until she finds nothing broken**. Then one push carries the
  change, the audits and the remedies together. No push when something is still broken, when a fix
  needs Jasper's decision, after three rounds without an end, or when Sally or Remy cannot run for
  whatever reason (credits, a limit, an outage). Findings are marked `[broken]` or `[record]`: a
  `[record]` finding is paperwork, Remy corrects it once, and it neither blocks nor starts another
  round. That is what keeps the claim loop closed. The skill is `~/.claude/skills/settle/SKILL.md`.
- **The prose changelog is separate and keeps its higher bar: only a real feature, a big refactor
  or a substantial functionality change** (removing StreamElements, adding `channel_avatar`, a
  settings-page revamp), or when asked. Never for tiny or visual iterations: button borders, prose,
  colors, icons, unifying styles. Entries go in `docs/changelog/changelog-YYYY-MM.md` (per-month),
  same commit as the change. **From September 2026 its heading carries the same ID as the claim
  file** (`## OL-2609-004 - September 1st, 2026 - fix(twitch): ...`) so the two files cannot drift
  apart unnoticed. Anything shipped before 2026-09-01 has no claim file, no ID and no commit
  trailer - the old heading format stands, and August 2026 and earlier are never backfilled.
- If unsure whether to commit first or apply changes first, commit first then apply
- NEVER use em dashes in user-facing copy or code. Use hyphens with spaces instead.
- NEVER call "Fork" in frontend-facing UI. Always use "Copy" instead.

