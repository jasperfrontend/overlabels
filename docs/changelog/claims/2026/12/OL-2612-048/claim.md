## OL-2612-048 - fix(streams): notice a stream that was already running at sign-up

**Shipped:** 2026-12-29
**Commit:** `git log --grep=OL-2612-048`

### Surface
- `app/Services/StreamStateMachineService.php` - new method `pickUpRunningStream()`
- `app/Jobs/FinalizeEventSubSetup.php` - calls it after the completion broadcast
- `tests/Feature/EventSubSetupFinalizeTest.php` - four new tests, two helpers, existing `handle()` calls take the new argument
- `CLAUDE.md` - one line in the Stream State Machine section

### Claims
- **C1** [code] `StreamStateMachineService::pickUpRunningStream()` returns without calling Helix when the account's `StreamState` is anything other than `offline`.
- **C2** [code] For an `offline` account it calls `TwitchApiService::getStreamStatus()` with the app access token, and calls `handleEventSubOnline()` only when the answer has `is_live` true.
- **C3** [code] It returns without changing the state when there is no app access token.
- **C4** [code] `FinalizeEventSubSetup::handle()` calls `pickUpRunningStream()` after dispatching `EventSubSetupCompleted`.
- **C5** [code] `FinalizeEventSubSetup::handle()` catches any `Throwable` from `pickUpRunningStream()` and logs it as a warning.
- **C6** [test] `a streamer who signs up while already live is picked up as live` asserts that the finalize job leaves the account in `starting`, that one `verify()` later `StreamSessionService::isLive()` is still false, and that a second `verify()` makes it true with a current session.
- **C7** [test] `finalize leaves an offline account offline when Twitch does not say it is live` asserts that both a "not live" answer and a null answer leave the state `offline` with no `VerifyStreamState` queued.
- **C8** [test] `finalize does not touch a stream that is already being followed` asserts that state and confidence are unchanged for `starting`, `live` and `ending`.
- **C9** [test] `a live check that blows up neither fails the job nor swallows the broadcast` asserts that `EventSubSetupCompleted` is dispatched when `getStreamStatus()` throws.
- **C10** [unverified] The tests in C6 and C9 were run against the tree before the fix and failed.
- **C11** [unverified] On production, account 290 had its `stream.online` subscription created on 2026-12-28 at 22:53:11 UTC, received a `stream.offline` at 23:31:38 UTC, and has no `stream.online` event and no stream session.

### Unchanged
- `StreamState::CONFIDENCE_THRESHOLD` and `CONFIDENCE_INCREMENT` decide when `starting` becomes `live`; neither is in the diff.
- The `stream-state:safety-net` schedule in `routes/console.php` still selects only `starting`, `live` and `ending`, so it never looks at an `offline` account; it is not in the diff.
- `BotTowerController` still refuses `!stack` for an account that is not confidently live; it is not in the diff.

### Risk
- The live check is asked once per subscription setup. If Twitch does not answer at that moment, the account stays `offline` until its next `stream.online`.
- `FinalizeEventSubSetup` also runs after a reconnect and after a repair by `eventsub:monitor`, so a missed stream can be picked up there too. Going live resets the per-stream controls, as it does for any stream.
