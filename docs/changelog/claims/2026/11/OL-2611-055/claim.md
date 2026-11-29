## OL-2611-055 - docs(claims): restate which duck admin verbs clear the storm, and what DuckStormTest asserts for the storm start

Remedies OL-2611-054 audit F1, F2.

**Shipped:** 2026-11-29
**Commit:** `git log --grep=OL-2611-055`

### Surface
- `docs/changelog/claims/2026/11/OL-2611-054/remedy.md` - new: remedy of the OL-2611-054 audit

### Claims
- **C1** [code] `DuckService::afterAdmin()` sets `storm_at` and `next_hail_at` to null, and is called only from `adminStart()` when it actually starts a round, `adminStop()` and `adminReset()`; `adminSetEnabled(false)` reaches it through `adminStop()` (corrects OL-2611-054 C12, audit F1).
- **C2** [code] `adminSpawn()`, `adminOptions()`, `adminSetEnabled(true)` and an `adminStart()` that returns "a round is already on" or the not-enough-ducks message do not call `afterAdmin()`, so they leave `storm_at` and `next_hail_at` as they were (corrects OL-2611-054 C12 and its Surface line "storm cleared ... by every admin verb", audit F1).
- **C3** [test] For OL-2611-054 C1, `DuckStormTest` "every duck out of pops in a live round brings the storm, after a warning" asserts only that `storm_at` is `now + STORM_WARNING`, that `toPond()['stormAt']` carries it, and that no hail is broadcast before the storm; it does not assert `next_hail_at = storm_at`, a pending ball blocking the storm, or an already-set `storm_at` being left alone (corrects OL-2611-054 C19, audit F2).
