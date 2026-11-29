## Audit of OL-2611-054 - feat(ducks): a hailstorm ends a round nobody can pop in, and a quack in it is a dive

**Audited:** 2026-11-29
**Commit:** ea41275a0ce6408dad57a58e0f483667b13f68c5 (one commit carries the trailer; it is HEAD, so @ea41275a and @HEAD are the same tree)
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/Ducks/DuckService.php:392-412 @ea41275a` - LIVE branch breaks on any in-play `hit_at !== null`, handles count 1 and empty, then `elseif ($pond->storm_at === null && $inPlay->every(fn (Duck $d) => $d->pops < 1))` sets `storm_at = round($now + self::STORM_WARNING, 3)` and `next_hail_at = storm_at`; `STORM_WARNING = 5.0` at :103 |
| C2 | CONFIRMED | `DuckService.php:408 @ea41275a` - the only write of `storm_at` to a non-null value requires `every(pops < 1)` |
| C3 | CONFIRMED | `DuckService.php:430-436 @ea41275a` - `elseif ($pond->next_hail_at !== null && $pond->next_hail_at <= $now)` calls `dropHail()` then `next_hail_at = round($now + self::HAIL_TICK, 3)`; `HAIL_TICK = 1.0` at :109 |
| C4 | CONFIRMED | `DuckService.php:522-523 @ea41275a` - `$elapsed = max(0.0, $now - $pond->storm_at)`, `$stones = min(self::HAIL_MAX_STONES, 1 + (int) floor($elapsed / self::HAIL_RAMP_SECONDS))`; constants 4 and 5.0 at :115-117 |
| C5 | CONFIRMED | `DuckService.php:524,530-536 @ea41275a` - `$aim = min(HAIL_AIM_MAX, HAIL_AIM_START + HAIL_AIM_GROWTH * $elapsed)`; aimed stones land at the mark's x plus `getFloat(-HAIL_AIM_SPREAD, HAIL_AIM_SPREAD)`, otherwise `getFloat(0, TRACK_LENGTH)`; both clamped to the track at :537; constants 0.3, 0.05, 0.85, 40.0 at :124-130 |
| C6 | CONFIRMED | `DuckService.php:529,540 @ea41275a` - `$standing` = ducks with `hit_at === null && inPlayAt($landsAt)`, re-filtered per stone; a hit is only searched for when `$standing->count() > 1` |
| C7 | CONFIRMED | `DuckService.php:543 @ea41275a` - hit candidate requires `! $d->divingAt($landsAt, $pond->storm_at)` |
| C8 | CONFIRMED | `DuckService.php:549-560 @ea41275a` - one `DuckPondUpdated::dispatch` per stone with `'hail' => true, 'byId' => 0, 'fromX' => $landX, 'landX' => $landX`, and `$changed[] = $hit[0]->toPond()` after `hit_at = $landsAt` is saved |
| C9 | CONFIRMED | `app/Models/Duck.php:106-112 @ea41275a` - `$stormAt !== null && last_quack_at !== null && last_quack_at >= $stormAt && $at >= last_quack_at && $at < last_quack_at + DuckService::DIVE_SECONDS`; `DIVE_SECONDS = 3.0` at `DuckService.php:106` |
| C10 | CONFIRMED | `DuckService.php:310-312 @ea41275a` - `if ($pond->state === DuckPond::LIVE && $duck->hit_at !== null && $duck->divingAt($duck->hit_at, $pond->storm_at)) { $duck->hit_at = null; }` |
| C11 | CONFIRMED | `DuckService.php:248-249 @ea41275a` - `targetsAt` filters `! $d->divingAt($at, $stormAt)`; `popperCanBeHit` adds `! $popper->divingAt($now + DuckPhysics::MAX_FLIGHT, $stormAt)`, and a straight-up pop lands at `poppedAt + MAX_FLIGHT` (`DuckPhysics.php:99 @ea41275a`) |
| C12 | CONTRADICTED (compound) | First half CONFIRMED: `DuckService.php:430-432 @ea41275a` nulls both when state is not LIVE. Second half ("in `afterAdmin()` for every admin verb") CONTRADICTED: `afterAdmin()` (:1052-1056) nulls both, but it is called only from `adminStart()` success path (:948), `adminStop()` (:973) and `adminReset()` (:1010); `adminSpawn()`, `adminOptions()`, `adminSetEnabled(true)` (`BotChatAdminService.php:84-86`) and `adminStart()`'s "a round is already on" return (:933-937) never reach it |
| C13 | CONFIRMED | `DuckService.php:1137-1139 @ea41275a` - `if ($pond->next_hail_at !== null) { $due[] = $pond->next_hail_at; }` in `schedule()` |
| C14 | CONFIRMED | `DuckService.php:497-500 @ea41275a` - after the pop branch, `storm_at !== null && storm_at <= $now && quacks_left > 0 && getInt(1, 10) <= 4` returns `'quack'` |
| C15 | CONFIRMED | `resources/js/ducks/duckPondState.ts:297-302 @ea41275a` - live round: null `stormAt` gives `Round N`, before it `Hailstorm in ${Math.max(1, Math.ceil(stormAt - serverNow))}`, after it `Round ${n} - Hailstorm! Quack to dive` |
| C16 | CONFIRMED | `duckPondState.ts:278-282 @ea41275a` - `if (pop.hail)` returns `px: toPx(pop.landX)`, `py: launchY + maxArc * (1 - p * p)`; `popperPx` unused on that path |
| C17 | CONFIRMED | `duckPondState.ts:193-197 @ea41275a` - `target && target.hitAt !== p.landsAt ? { ...p, hitId: null } : p` over every kept pop |
| C18 | CONFIRMED | `duckPondState.ts:203-219 @ea41275a` - `DIVE_SECONDS = 3`, `DIVE_MOVE_SECONDS = 0.25`, `DIVE_STEPS = 4`; same storm/`lastQuackAt >= stormAt`/`[q, q+3)` window as `Duck::divingAt()`, depth stepped by `Math.ceil(edge / DIVE_MOVE_SECONDS * DIVE_STEPS) / DIVE_STEPS` |
| C19 | CONTRADICTED | `php artisan test --filter=DuckStormTest`: 8 passed (48 assertions). C2, C3, C6, C7, C10, the non-storm quack and C11 flat pop are each asserted (`tests/Feature/DuckStormTest.php:73-173 @ea41275a`). C1 is covered only in part: the test at :57-71 asserts `storm_at` = now + `STORM_WARNING` and that `toPond()['stormAt']` carries it; it does not assert `next_hail_at = storm_at`, and no case has a ball pending (`hit_at` set on an in-play duck) or a `storm_at` already set |
| C20 | UNVERIFIABLE | tagged [unverified]; fail-first runs against a tree that no longer exists |
| C21 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** claim false (C12, second half) - `afterAdmin()` (`app/Services/Ducks/DuckService.php:1052 @ea41275a`) clears the storm only for `start` (when it actually starts a round), `stop`, `reset` and `disable`, not for `spawn`, `options`, `enable` or a `start` refused with "a round is already on"; a later claim should restate C12 (and the Surface line "storm cleared ... by every admin verb") as the verbs that reach `afterAdmin()`.
- **F2** test narrower than claim (C19) - `tests/Feature/DuckStormTest.php:57-71 @ea41275a` asserts only the `storm_at` value for C1, not `next_hail_at = storm_at` and not the pending-ball or already-stormed preconditions; either add those assertions or restate C19 as covering C1's `storm_at` timing only.

### Notes
- Tests run: `DuckStormTest` 8/8 passed; `tests/Feature/DuckPondTest.php` + `tests/Feature/DuckFakesTest.php` 29/29 passed; `npm test -- resources/js/ducks/duckPond.test.ts` 38/38 passed.
- `quack()` now takes the pond row lock first (`DuckService.php:298 @ea41275a`, `pondFor(lock: true)`), which also `firstOrCreate`s a pond row on a quack; Surface's "dive rules in ... `quack()`" covers it implicitly, lock order matches `pop()` and `evaluate()` (pond, then ducks).
- Unchanged lines hold: `DuckPhysics.php`, `duckSample.ts` and the `DuckPond` state constants are not in the diff; `duckSample.ts` contains no `storm` reference @ea41275a.
- No `CLAUDE.md` rule or earlier claim (OL-2611-052, OL-2611-053) is contradicted; the `DuckFakesTest` cap now counts fakes in play, matching OL-2611-052 C10's "capped at `MAX_FAKES` in play".
