## OL-2612-049 - feat(bot): a refused !stack or !checkin has Twitch asked again

**Shipped:** 2026-12-29
**Commit:** `git log --grep=OL-2612-049`

### Surface
- `app/Services/LiveRecheck.php` - new: the refusal reply, the throttle and the follow-up line
- `app/Jobs/CheckForRunningStream.php` - new: the queued question to Twitch
- `app/Services/StreamStateMachineService.php` - `pickUpRunningStream()` returns its outcome, `transitionToLive()` triggers the follow-up line
- `app/Http/Controllers/Api/Internal/BotTowerController.php` - the offline refusal goes through `LiveRecheck::refuse()`
- `app/Http/Controllers/Api/Internal/BotCheckinController.php` - the same
- `tests/Feature/LiveRecheckTest.php` - new file
- `tests/Feature/BotTowerTest.php` - `Queue::fake()` in the offline refusal test
- `tests/Feature/BotCheckinTest.php` - `Queue::fake()` in the two offline refusal tests
- `resources/help/pages/chat-tower.md` - one sentence on the check
- `resources/help/pages/checkin.md` - one sentence on the check
- `CLAUDE.md` - one line in the Stream State Machine section

### Claims
- **C1** [code] `BotTowerController::store()` and `BotCheckinController::store()` return the reply of `LiveRecheck::refuse()` for an account that is not confidently live.
- **C2** [code] In `BotTowerController::store()` that reply is not reached when the tower's test mode applies.
- **C3** [code] `LiveRecheck::refuse()` dispatches `CheckForRunningStream` only when the account's `StreamState` is `offline` and its `last_verified_at` is null or at least 300 seconds old.
- **C4** [test] `a channel is checked at most once a minute, whichever command asks` asserts one `CheckForRunningStream` for three commands across both services, and a second one 61 seconds later.
- **C5** [test] `a refused command asks Twitch, and the bot says so when the stream turns out to be live` asserts, for both commands, the "checking with Twitch" reply, no `BotChatOutbox` row before the stream is confirmed, and exactly one row naming the command after it.
- **C6** [test] `when Twitch says the stream is offline, chat hears the plain refusal` asserts that after a "not live" answer the reply is the command's own refusal line, also 61 seconds later when the check is queued again.
- **C7** [test] `no answer from Twitch is not taken for offline` asserts that a null answer from `getStreamStatus()` leaves the "checking with Twitch" reply in place.
- **C8** [test] `a stream that just ended is not looked up again` asserts that an `offline` state verified just now queues no check, and that six minutes later it does.
- **C9** [test] `a stream that is already being confirmed needs no extra check, and the waiting chat is told` asserts that a `starting` state queues no `CheckForRunningStream` and still leads to one `BotChatOutbox` row.
- **C10** [code] `StreamStateMachineService::pickUpRunningStream()` returns true when Twitch says live, false when it says not live, and null when the account is not `offline`, there is no app token, or `getStreamStatus()` returned null.
- **C11** [code] `LiveRecheck::announce()` writes nothing when no command is waiting or when the user's `bot_enabled` is false.
- **C12** [code] `transitionToLive()` calls `LiveRecheck::announce()` through `DB::afterCommit()`.
- **C13** [unverified] With each of the 300-second guard, the "not live" memory, the throttle and the `announce()` call removed in turn, `LiveRecheckTest` failed.

### Unchanged
- `FinalizeEventSubSetup` still calls `pickUpRunningStream()` and ignores the value it now returns; the job is not in the diff.
- `StreamState::CONFIDENCE_THRESHOLD` and `CONFIDENCE_INCREMENT` decide when a picked-up stream counts as live; neither is in the diff.
- `DuckPondGate` and `ChatArtGate` also wait for a confidently live stream, and stay silent when it is not; they queue no check and are not in the diff.

### Risk
- Narrows the first Risk line of OL-2612-048: an account whose live check got no answer no longer has to wait for its next `stream.online` when it has Chat Tower or Chat Checkin, because the next refused command asks again.
- `CheckForRunningStream` runs on the `default` queue, next to `VerifyStreamState`. While Twitch does not answer, one check can hold that worker for about half a minute.
