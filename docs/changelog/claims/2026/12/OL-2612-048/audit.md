## Audit of OL-2612-048 - fix(streams): notice a stream that was already running at sign-up

**Audited:** 2026-12-29
**Commit:** 795faf32e41bd792eb418ed3c7b9b0dcd798ec0d
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/StreamStateMachineService.php:87-89 @795faf32` - returns when `state !== STATE_OFFLINE`, before the token and Helix calls at 91 and 96; HEAD is the same commit |
| C2 | CONFIRMED | `app/Services/StreamStateMachineService.php:91-105 @795faf32` - `getStreamStatus($appToken, $user->twitch_id)`, returns unless `is_live`, then `handleEventSubOnline($user, [])` |
| C3 | CONFIRMED | `app/Services/StreamStateMachineService.php:92-94 @795faf32` - returns when `$appToken` is falsy, nothing written to the state |
| C4 | CONFIRMED | `app/Jobs/FinalizeEventSubSetup.php:60 @795faf32` dispatches `EventSubSetupCompleted`; line 71 calls `pickUpRunningStream()` |
| C5 | CONFIRMED | `app/Jobs/FinalizeEventSubSetup.php:70-77 @795faf32` - `catch (Throwable $e)` with `Log::warning` |
| C6 | CONFIRMED | `tests/Feature/EventSubSetupFinalizeTest.php @795faf32` - asserts `STATE_STARTING`, `isLive()` false after one `verify()`, true with a non-null `currentSession` after the second; ran, passed |
| C7 | CONFIRMED | same file `@795faf32` - datasets "not live" and "no answer" assert `STATE_OFFLINE` and `assertNotPushed(VerifyStreamState::class)`; both ran, passed |
| C8 | CONFIRMED | same file `@795faf32` - state and confidence 0.5 asserted unchanged for `starting`, `live`, `ending`; all three ran, passed |
| C9 | CONFIRMED | same file `@795faf32` - `getStreamStatus` mocked `once()` to throw, `EventSubSetupCompleted` asserted dispatched; ran, passed |
| C10 | UNVERIFIABLE | tagged [unverified] |
| C11 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Ran `php artisan test --filter=EventSubSetupFinalizeTest`: 10 passed (31 assertions). `--filter=StreamStateMachineTest`: 4 passed (18 assertions).
- All three Unchanged lines hold: `app/Models/StreamState.php`, `routes/console.php` and `app/Http/Controllers/Api/Internal/BotTowerController.php` are not in the diff, and `routes/console.php:319 @795faf32` selects only `starting`, `live` and `ending`.
- C3 has no assertion of its own: the re-verify test mocks a null app token but asserts only the broadcast. The claim is tagged [code], so this is not a finding.
