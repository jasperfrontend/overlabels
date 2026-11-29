## OL-2611-054 - feat(ducks): a hailstorm ends a round nobody can pop in, and a quack in it is a dive

**Shipped:** 2026-11-29
**Commit:** `git log --grep=OL-2611-054`

### Surface
- `database/migrations/2026_11_29_150000_add_hailstorm_to_duck_ponds.php` - new: nullable doubles `storm_at` and `next_hail_at` on `duck_ponds`
- `app/Models/DuckPond.php` - the two columns fillable and cast to float; `toPond()` carries `stormAt`
- `app/Models/Duck.php` - new `divingAt(float $at, ?float $stormAt)`
- `app/Services/Ducks/DuckService.php` - storm and hail constants, storm start in `evaluate()`, new `dropHail()`, dive rules in `pop()` and `quack()`, fake ducks dive, storm cleared outside a live round and by every admin verb, `next_hail_at` scheduled
- `resources/js/ducks/duckPondState.ts` - `PondRound.stormAt`, `PondPop.hail`, `diveDepth()`, hail fall in `ballAt()`, storm banner in `roundBanner()`, dodged balls lose their `hitId` in `applyDuckUpdate()`
- `resources/js/ducks/duckPond.ts` - a diving duck drops under the bottom edge while its name bubble stays at the surface
- `resources/js/ducks/duckPond.test.ts` - round-shape expectation gains `stormAt: null`; new hailstone and hailstorm tests
- `tests/Feature/DuckStormTest.php` - new file
- `tests/Feature/DuckPondTest.php` - render payload round-shape expectation gains `'stormAt' => null`
- `tests/Feature/DuckFakesTest.php` - the auto-spawn cap test counts fake ducks in play instead of all fake rows
- `resources/help/pages/duckn-quack.md` - storm step in "How a round goes", new "Dive in the hailstorm" section, `!quack` line mentions the dive

### Claims
- **C1** [code] In `DuckService::evaluate()`, a LIVE round with at least two ducks in play, no ball pending on any of them and every duck in play at `pops < 1` gets `storm_at = now + STORM_WARNING` (5.0) and `next_hail_at = storm_at`, when `storm_at` was null.
- **C2** [code] A storm is never started while any duck in play has a pop.
- **C3** [code] `evaluate()` calls `dropHail()` when the round is LIVE and `next_hail_at <= now`, then sets `next_hail_at = now + HAIL_TICK` (1.0).
- **C4** [code] `dropHail()` drops `min(HAIL_MAX_STONES, 1 + floor(elapsed / HAIL_RAMP_SECONDS))` stones per batch, where `elapsed` is seconds since `storm_at`; `HAIL_MAX_STONES` is 4 and `HAIL_RAMP_SECONDS` is 5.0.
- **C5** [code] Each stone is aimed at a random standing duck with probability `min(HAIL_AIM_MAX, HAIL_AIM_START + HAIL_AIM_GROWTH * elapsed)` (0.85, 0.3, 0.05), landing within `HAIL_AIM_SPREAD` (40) track units of it; otherwise it lands uniformly on the track.
- **C6** [code] A stone can only hit when more than one duck is standing (in play at its landing time with `hit_at` null), so hail never dooms the last standing duck.
- **C7** [code] A stone never hits a duck for which `Duck::divingAt($landsAt, $pond->storm_at)` is true.
- **C8** [code] Each stone is broadcast as its own `DuckPondUpdated` whose `pop` has `hail: true`, `byId: 0`, `fromX` equal to `landX`, and carries the hit duck (with its `hit_at`) when it hits.
- **C9** [code] `Duck::divingAt()` is true only when `stormAt` is not null, `last_quack_at >= stormAt`, and the moment falls in `[last_quack_at, last_quack_at + DuckService::DIVE_SECONDS)`; `DIVE_SECONDS` is 3.0.
- **C10** [code] `DuckService::quack()` clears a duck's `hit_at` when the round is LIVE and the duck is diving at that `hit_at`.
- **C11** [code] `DuckService::pop()` excludes diving ducks from a ball's targets, and a straight-up pop does not hit its own popper when the popper is diving at landing.
- **C12** [code] `storm_at` and `next_hail_at` are set to null at the end of `evaluate()` whenever the round is not LIVE, and in `afterAdmin()` for every admin verb.
- **C13** [code] `schedule()` includes `next_hail_at` among the moments it wakes for.
- **C14** [code] `fakeChoice()` returns `quack` with 4 in 10 odds for a fake duck with quacks left while a storm has started, when it did not pop.
- **C15** [code] `roundBanner()` in `duckPondState.ts` returns `Hailstorm in N` before `stormAt` and `Round N - Hailstorm! Quack to dive` after it, for a live round.
- **C16** [code] `ballAt()` draws a `hail` pop at `toPx(landX)`, falling from `launchY + maxArc` to `launchY`, ignoring `popperPx`.
- **C17** [code] `applyDuckUpdate()` sets `hitId` to null on any ball whose target duck's `hitAt` no longer equals the ball's `landsAt`.
- **C18** [code] `diveDepth()` mirrors `Duck::divingAt()` with `DIVE_SECONDS = 3` in `duckPondState.ts`, stepping in and out over `DIVE_MOVE_SECONDS` in `DIVE_STEPS` steps.
- **C19** [test] `DuckStormTest` covers C1, C2, C3, C6 (three ducks on one spot played to a champion), C7, C10, a quack outside a storm leaving `hit_at` alone, and C11 for a flat pop.
- **C20** [unverified] With the `divingAt` check removed from `dropHail()`, "nothing lands on a diving duck" failed; with the standing-count guard loosened to `> 0`, "hail never takes the last duck standing" failed.
- **C21** [unverified] The storm, the hail and the dive have not been seen running in OBS or a browser; only the unit and feature tests have exercised them.

### Unchanged
- `DuckPhysics::resolve()` decides pops exactly as before; the dive rule reaches it only through the `targetsAt` callback and `popperCanBeHit` argument that `pop()` passes in.
- `duckSample.ts`, the designer's sample game, builds its own rounds and never starts a storm.
- The round states (`resting`, `starting`, `live`, `champion`) are unchanged: the storm is a field on a live round, not a new state.

### Risk
A migration adds two nullable columns to `duck_ponds`. An OBS pond still running the previous build ignores `stormAt` and `hail`, so until the browser source reloads it draws each stone as a straight-up pop rising from and landing on `landX`, and a diving duck stays on the surface.
