## OL-2612-055 - feat(products): Fireworks Overlay v4, midnight in the time zone you pick

**Shipped:** 2026-12-30
**Commit:** `git log --grep=OL-2612-055`

### Surface
- `resources/js/fireworks/fireworksSettings.ts` - `LOCAL_TIME`, the `timeZone` setting read from `--fw-time-zone`, `startOfYear()`, and a `timeZone` argument on `newYearClock()`, `msToNextNewYear()` and `rehearsalOffset()`
- `resources/js/fireworks/fireworksShow.ts` - passes `settings.timeZone` to those three; `applySettings()` resets the clock state when it changes
- `resources/js/fireworks/fireworks.test.ts` - a describe block for time zones, and `timeZone` in the settings test
- `resources/js/pages/products/design.vue` - a line of help text for the group that holds `time_zone`
- `resources/recipes/fireworks-overlay/fireworks.md` - the `time_zone` control, its CSS property, reworded `when` and `clock` descriptions; counts 34 to 35
- `resources/recipes/fireworks-overlay/manifest.json` - `version` 4, a changelog entry, a personal Time zone group, a reworded highlight, FAQ answer and note
- `tests/Feature/ProductFireworksOverlayTest.php` - 35 controls, the new control's default, its CSS binding, and that no look holds it

### Claims
- **C1** [code] `readFireworksSettings()` returns `LOCAL_TIME` as `timeZone` when `--fw-time-zone` is empty, `local`, or a zone `Intl.DateTimeFormat` rejects.
- **C2** [code] With `LOCAL_TIME`, `dateIn()` and `startOfYear()` read the date and midnight through `Date`'s local getters and constructor.
- **C3** [code] With any other zone, `startOfYear()` returns the moment January 1st 00:00 begins on that zone's wall clock.
- **C4** [code] `applySettings()` sets `clockOffset` to 0 and `lastSince` to null when `timeZone` changes.
- **C5** [code] `time_zone` is a text control with default `local`, a `choices` list, and `enabled_if` `c:when != always`.
- **C6** [code] The manifest's `Time zone` group is `personal` and holds `time_zone` only.
- **C7** [code] No preset in the manifest sets `time_zone`.
- **C8** [test] `fireworks.test.ts` "goes off at midnight in Madrid for an OBS in England, an hour before London" asserts 10 seconds left in Madrid and 3610 in London at 2026-12-31T22:59:50Z.
- **C9** [test] `fireworks.test.ts` "labels every place on the list with the offset it has at New Year" asserts each label's UTC offset against 2027-01-01.
- **C10** [test] The same test asserts each listed zone had the same offset on 2022-01-01.
- **C11** [test] `ProductFireworksOverlayTest` "never lets a look move the time zone" asserts `time_zone` is a designer key and not one of `ProductDesigner::lookKeys()`.
- **C12** [unverified] OBS 33.0.3 on Windows ships an `icudtl.dat` that carries time zone data 2022c.
- **C13** [unverified] In Chrome, on the production build with the page clock shifted to 2026-12-31T22:59:46Z, the demo frame set to Europe/Madrid counted down in fireworks; at 22:59:53Z, set to Europe/London, it showed 1:00:08.
- **C14** [unverified] A local version 3 install updated to version 4 through the product page, and Midnight in saved `Europe/Madrid` from the designer.
- **C15** [unverified] Not seen: the time zone running inside OBS itself.

### Unchanged
- An overlay installed before version 4 sets no `--fw-time-zone`, so it keeps the clock of the computer running OBS (C1, C2).

### Risk
- Existing installs get the setting only by pressing Update on the product page.
- The choice stays until the streamer changes it; nothing switches it back after New Year.
