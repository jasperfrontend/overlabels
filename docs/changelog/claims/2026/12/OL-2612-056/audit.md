## Audit of OL-2612-056 - feat(products): Fireworks Overlay v5, say how long the time zone counts

**Audited:** 2026-12-30
**Commit:** 237bc6c42fe06d336815dfa0552aaa236a10022f (is HEAD, so every line below reads the same at both)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/FireworksTimeZone.php:51-54 @237bc6c4` - `$since` moved to `$place`, January 2nd 00:00 of that year when `$since` is before it, else of the next year |
| C2 | CONFIRMED | `FireworksTimeZone.php:30,43-45 @237bc6c4` - `DAYS` is 3, 7, 14, 30 for the four keys, returned as `$since->addDays(...)` |
| C3 | CONFIRMED | `FireworksTimeZone.php:47-49 @237bc6c4` - anything not in `DAYS` and not `new_year` returns null |
| C4 | CONFIRMED | `FireworksTimeZone.php:77 @237bc6c4` - `$place->updated_at->max($stay->updated_at)` |
| C5 | CONFIRMED | `FireworksTimeZone.php:70-75 @237bc6c4` - `continue` when no `time_zone_for` row exists on the same `overlay_template_id` |
| C6 | CONFIRMED | `FireworksTimeZone.php:82-88 @237bc6c4` - `writeValue(self::LOCAL)`, then `ControlValueUpdated::dispatch($place->template->slug, ...)` when the owner has a `twitch_id` |
| C7 | CONFIRMED | `resources/recipes/fireworks-overlay/fireworks.md:179,242 @237bc6c4` - text, default `new_year`, `enabled_if=["c:when != always", "c:time_zone != local"]` |
| C8 | CONFIRMED | `tests/Feature/FireworksTimeZoneTest.php:45-58 @237bc6c4` - `Europe/Madrid` at 2027-01-01 22:59:59, `local` at 23:00:00; passed |
| C9 | CONFIRMED | `FireworksTimeZoneTest.php:89-108 @237bc6c4` - two `endExpired()` runs, `assertDispatchedTimes(..., 1)`, both other places still `Asia/Tokyo`; passed |
| C10 | CONFIRMED | `FireworksTimeZoneTest.php:110-117 @237bc6c4` - `toEqualCanonicalizing(['new_year', ...array_keys(DAYS), 'always'])`; passed |
| C11 | CONFIRMED | `FireworksTimeZoneTest.php:119-124 @237bc6c4` - expression `0 * * * *`; `routes/console.php:289-290 @237bc6c4`; passed |

### Surface
Complete.

### Findings
None.

### Notes
- Ran `php artisan test --filter=FireworksTimeZoneTest` (15 passed) and `--filter=ProductFireworksOverlayTest` (12 passed). All 69 places the overlay offers are in PHP's `timezone_identifiers_list()` (local PHP 8.4.29, tz data 2026.6), so `new_year` has an end for each.
- Supersedes OL-2612-055 C6 (the Time zone group held `time_zone` only) and its Risk line "nothing switches it back after New Year".
- The Risk line on updating covers an overlay updated in place. A hand-edited one is kept as it is and a new overlay with default values is installed beside it (`app/Services/Recipes/ProductUpgrade.php:130-152 @237bc6c4`), so the place on the edited one gets no `time_zone_for` and never ends.
