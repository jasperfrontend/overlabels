## OL-2612-056 - feat(products): Fireworks Overlay v5, say how long the time zone counts

**Shipped:** 2026-12-30
**Commit:** `git log --grep=OL-2612-056`

### Surface
- `app/Services/FireworksTimeZone.php` - new; `endsAt()` works out the end of a stay, `endExpired()` writes the place back to `local`
- `routes/console.php` - schedules `endExpired()` hourly as `fireworks:end-time-zones`
- `resources/recipes/fireworks-overlay/fireworks.md` - the `time_zone_for` control; counts 35 to 36
- `resources/recipes/fireworks-overlay/manifest.json` - `version` 5, a changelog entry, `time_zone_for` in the personal Time zone group, a sentence in the FAQ answer
- `resources/js/pages/products/design.vue` - the group's help text no longer says "This one"
- `tests/Feature/FireworksTimeZoneTest.php` - new; the ends, the reset, the broadcast, the choices and the schedule
- `tests/Feature/ProductFireworksOverlayTest.php` - 36 controls, and that no look holds `time_zone_for`

### Claims
- **C1** [code] `FireworksTimeZone::endsAt()` returns, for `new_year`, the first January 2nd 00:00 in the place's own time zone after `$since`.
- **C2** [code] It returns `$since` plus 3, 7, 14 or 30 days for `3_days`, `1_week`, `2_weeks` and `1_month`.
- **C3** [code] It returns null for `always` and for any stay it does not know.
- **C4** [code] `endExpired()` passes the later `updated_at` of `time_zone` and `time_zone_for` as `$since`.
- **C5** [code] `endExpired()` skips a `time_zone` control whose overlay has no `time_zone_for` control.
- **C6** [code] On an end it writes `local` with `writeValue()` and dispatches `ControlValueUpdated` for the overlay's slug.
- **C7** [code] `time_zone_for` is a text control with default `new_year`, disabled while `time_zone` is `local` or `when` is `always`.
- **C8** [test] `FireworksTimeZoneTest` "keeps the place through New Year's Day and ends it as January 2nd begins there" asserts Europe/Madrid still held at 2027-01-01 22:59:59 UTC and `local` at 23:00:00 UTC.
- **C9** [test] "tells the overlay once, and leaves everything without an end alone" asserts one broadcast over two runs, and that `always` and an overlay without `time_zone_for` keep their place.
- **C10** [test] "knows every stay the overlay offers" asserts the control's choices are `new_year`, the keys of `FireworksTimeZone::DAYS` and `always`.
- **C11** [test] "is on the schedule every hour" asserts the cron expression `0 * * * *`.

### Unchanged
- `resources/js/fireworks/` runs the countdown and reads only `time_zone`; it is not in the diff, and the overlay does no expiring of its own.

### Risk
- A place picked in version 4 gets `new_year` when its install updates to version 5, so it ends on January 2nd. Not updated, it never ends.
- An end lands on the next whole hour, not on the minute.
