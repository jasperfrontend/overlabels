## OL-2611-053 - docs(claims): restate the Duck'n Quack record where the audit found it wrong

Remedies OL-2611-052 audit F1, F2, F3, F4, F5, F6, F7, F8, F9.

**Shipped:** 2026-11-29
**Commit:** `git log --grep=OL-2611-053`

### Surface
- `docs/changelog/claims/2026/11/OL-2611-052/remedy.md` - remedy of the OL-2611-052 audit

### Claims
- **C1** [code] An automatic round starts only while `DuckPondGate::isOpen()` holds (`DuckService.php` gated path) (corrects OL-2611-052 C5, audit F1).
- **C2** [code] `DuckService::adminStart()`, reached from chat through `BotChatAdminService` (`duck:start`, behind `!ol`), sets the pond `LIVE` and increments `round` without consulting `DuckPondGate::isOpen()` (corrects OL-2611-052 C5, audit F1).
- **C3** [code] The occupancy signal is the PRIVATE channel `private-duck-pond.<twitch_id>`: `DuckPondGate::pondOnScreen()` asks Reverb's channel info for `'private-'.presenceChannel()`, and `OverlayRenderer.vue` joins it with `Echo.private`; no presence channel is involved (corrects OL-2611-052 C5, audit F2).
- **C4** [code] `DuckPondGate::pondOnScreen()` returns `true` when the Reverb channel-info call throws, and logs a warning; an unreachable Reverb reads as a pond on screen, so rounds keep starting (corrects OL-2611-052 Risk, audit F3).
- **C5** [code] `DuckMotion::at()` and `duckAt()` compute a duck's HORIZONTAL track position from spawn time, start x, speed, direction and `leavesAt` (corrects OL-2611-052 C1, audit F4).
- **C6** [code] `duckPond.ts` `duckPixelX()` passes `duckAt()` the time clamped to `hitAt` for a hit duck, so `hitAt` is also an input to where a duck is drawn (corrects OL-2611-052 C1, audit F4).
- **C7** [code] `duckPond.ts` `drawDucks()` moves each duck vertically on the client (a bob, and a `drop` below the edge once hit) and overrides facing with `throwFacing()` for a moment after a pop (corrects OL-2611-052 C1, audit F4).
- **C8** [code] `channel:read:vips` is not in `TwitchScopeService::REQUIRED_SCOPES`; the constant OL-2611-052 C9 named as `User::REQUIRED_SCOPES` does not exist (corrects OL-2611-052 C9, audit F5).
- **C9** [code] `BotBuiltin::INSTALL_ONLY` is a third list of builtins beside `DEFAULTS`, each entry declaring `owner` `OWNER_PRODUCT` and `service` `ducks`, with no backfill migration; `CLAUDE.md`'s "a new builtin bot command is two edits, always" and "every builtin declares an `owner` in that same DEFAULTS entry" do not cover it, and `CLAUDE.md` is not changed here (audit F6).
- **C10** [code] `DuckSupport::startingPops()` gives a joining chatter 1 pop, 2 for a tier 2 sub, 3 for a tier 3 sub, plus 1 for a VIP; it is called from `BotDuckController` on join (audit F7).
- **C11** [code] `startingPops()` makes a Helix `TwitchApiService::getUserSubscriptionTier()` call, and an `isVip()` call only when the streamer holds `channel:read:vips`, cached per streamer and chatter for `TIER_CACHE_SECONDS` (600); a failed lookup counts as no sub and no VIP (audit F7).
- **C12** [code] `DuckService::setCommandWords()` (route `settings.integrations.ducks.commands`) writes each of the streamer's own duck command words as a hidden `bot_aliases` row targeting `<verb> {*}`, removing the previous ones first (audit F8).
- **C13** [code] `DuckProduct::uninstalled()` calls `DuckService::removeCommandWords()`, which deletes those `bot_aliases` rows (audit F8).
- **C14** [code] `TwitchScopeService::getMissingScopes()` diffs the user's granted scopes against `scopesFor($user)`, not `REQUIRED_SCOPES`, so an account with Duck'n Quack installed (enabled `ducks` integration) and no `channel:read:vips` grant is reported missing that scope through the `twitchScope` Inertia prop in `HandleInertiaRequests` (audit F9).

### Risk
- An account that installed Duck'n Quack without granting `channel:read:vips` sees the missing-scope re-auth prompt until it logs in again (audit F9).
