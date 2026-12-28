## Audit of OL-2612-049 - feat(bot): a refused !stack or !checkin has Twitch asked again

**Audited:** 2026-12-29
**Commit:** 3ed2fed595ddcf0a6fbde5e8c9762766c8900b5a (also HEAD at the time of the audit)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/Api/Internal/BotTowerController.php:156-161 @3ed2fed5` and `app/Http/Controllers/Api/Internal/BotCheckinController.php:115-120 @3ed2fed5` - both return `['reply' => $this->liveRecheck->refuse(...)]` when `StreamSessionService::isLive()` is false |
| C2 | CONFIRMED | `app/Http/Controllers/Api/Internal/BotTowerController.php:132,156 @3ed2fed5` - `$testing = ! $live && $integration->test_mode`; the refusal needs `! $live && ! $testing` |
| C3 | CONFIRMED | `app/Services/LiveRecheck.php:51-65 @3ed2fed5` - `starting` returns first, any other non-`offline` state or a `last_verified_at` after `now()-300s` returns `$closed`; the only dispatch is at line 64, behind the 60-second throttle |
| C4 | CONFIRMED | `tests/Feature/LiveRecheckTest.php:138 @3ed2fed5` - tower, checkin, tower give 1 push; after 61 seconds a second push. Ran, passed |
| C5 | CONFIRMED | `tests/Feature/LiveRecheckTest.php:92 @3ed2fed5` - both datasets: the checking reply, outbox count 0 before `confirmLive()`, then exactly one message containing the command. Ran, passed |
| C6 | CONFIRMED | `tests/Feature/LiveRecheckTest.php:112 @3ed2fed5` - both services: the closed line, again after 61 seconds, with 2 pushes in total. Ran, passed |
| C7 | CONFIRMED | `tests/Feature/LiveRecheckTest.php:149 @3ed2fed5` - null answer, 61 seconds later the reply is still the checking line. Ran, passed |
| C8 | CONFIRMED | `tests/Feature/LiveRecheckTest.php:158 @3ed2fed5` - `last_verified_at = now()` gives no push; after 6 minutes 1 push. Ran, passed |
| C9 | CONFIRMED | `tests/Feature/LiveRecheckTest.php:171 @3ed2fed5` - `starting` gives no push, one outbox row after `confirmLive()`. Ran, passed |
| C10 | CONFIRMED | `app/Services/StreamStateMachineService.php:89-112 @3ed2fed5` - null at 92 and 97, null or false at 102, true at 111 |
| C11 | CONFIRMED | `app/Services/LiveRecheck.php:78-84 @3ed2fed5` - returns before `BotChatOutbox::create()` when `$command === null` or `! $user->bot_enabled` |
| C12 | CONFIRMED | `app/Services/StreamStateMachineService.php:399 @3ed2fed5` - `DB::afterCommit(fn () => $this->liveRecheck->announce($user))` inside `transitionToLive()` |
| C13 | UNVERIFIABLE | tagged [unverified]; a fail-first run against modified trees |

### Surface
Complete.

### Findings
None.

### Notes
- Tests run at 3ed2fed5, all passing: `LiveRecheckTest` (13), `BotTowerTest` (24), `BotCheckinTest` (23), `EventSubSetupFinalizeTest` (10).
- Supersedes the exact reply text in OL-2609-010 C1: an offline `!checkin` can now answer with the checking line first. Nothing being stored offline is unchanged.
- The 300-second guard also covers a start that was reverted as a false alarm: `verify()` sets `last_verified_at` before `verifyStarting()` falls back to `offline` (`app/Services/StreamStateMachineService.php:207,239 @3ed2fed5`), so for 5 minutes after that a command gets the plain refusal and queues no check. C3 states the condition correctly; the CLAUDE.md line names only a stream that ended.
