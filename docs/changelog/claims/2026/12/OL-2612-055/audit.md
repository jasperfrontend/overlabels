## Audit of OL-2612-055 - feat(products): Fireworks Overlay v4, midnight in the time zone you pick

**Audited:** 2026-12-30
**Commit:** 8b6c704e6743279a1f5a360436028a4e8f6feed9 (is HEAD, so every line below reads the same at both)
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/fireworks/fireworksSettings.ts:161,251-252 @8b6c704e` - `value !== '' && value !== LOCAL_TIME && zoneFormat(value) ? value : LOCAL_TIME`; `zoneFormat()` returns null when the `Intl.DateTimeFormat` constructor throws (`:243`) |
| C2 | CONFIRMED | `fireworksSettings.ts:270,276 @8b6c704e` - `getFullYear()`/`getMonth()`/`getDate()` and `new Date(year, 0, 1, 0, 0, 0, 0)` when the format is null, which it is for `LOCAL_TIME` |
| C3 | CONFIRMED | `fireworksSettings.ts:274-279 @8b6c704e`; ran `startOfYear()` for 2027 and 2028 over the 69 listed zones plus `Intl.supportedValuesOf('timeZone')`: 842 checks, 0 where that moment is not January 1st 00:00:00 with December 31st 23:59:59 one second earlier |
| C4 | CONFIRMED | `resources/js/fireworks/fireworksShow.ts:206-210 @8b6c704e` - `clockOffset = 0; lastSince = null;` under `next.timeZone !== prev.timeZone` |
| C5 | CONFIRMED | `resources/recipes/fireworks-overlay/fireworks.md:178,238-239 @8b6c704e` - type `text`, default `local`, `choices=[...]`, `enabled_if=["c:when != always"]` |
| C6 | CONFIRMED | `resources/recipes/fireworks-overlay/manifest.json:185-187 @8b6c704e` - `"personal": true`, `"keys": ["time_zone"]` |
| C7 | CONFIRMED | `manifest.json:198 @8b6c704e` onward - parsed all 5 presets (new_year, midnight, golden, classic, night); none has a `time_zone` value |
| C8 | CONFIRMED | `resources/js/fireworks/fireworks.test.ts:179 @8b6c704e` - asserts 10_000 ms for `Europe/Madrid` and 3_610_000 ms for `Europe/London` at that moment; passed |
| C9 | CONFIRMED | `fireworks.test.ts:219,231 @8b6c704e` - each label must contain `(UTC<offset>)` computed from `startOfYear(2027, value)`; passed |
| C10 | CONFIRMED | `fireworks.test.ts:238 @8b6c704e` - the 2022-01-01 offset must equal the 2027 one, for every choice but `local`; passed |
| C11 | CONFIRMED | `tests/Feature/ProductFireworksOverlayTest.php:167 @8b6c704e` - `keys()` contains `time_zone`, `lookKeys()` does not; passed |
| C12 | UNVERIFIABLE | tagged [unverified] |
| C13 | UNVERIFIABLE | tagged [unverified] |
| C14 | UNVERIFIABLE | tagged [unverified] |
| C15 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Ran `npm test -- resources/js/fireworks/fireworks.test.ts` (33 passed) and `php artisan test --filter=` for `ProductFireworksOverlayTest` (12), `RecipeDesignerBlockTest` (22), `ProductDemoTest` (7), `ProductInstallTest` (21) and `Upgrade` (38), all passed.
- Places listed under another place's zone (Vancouver, Calgary, Winnipeg, Morocco, Fiji and the rest) were compared on 2027-01-01 with Node's time zone data 2026e: no offset differs. The tests check only the zone values, not the places named in the labels.
- Unchanged line confirmed: `fireworks.md` at the parent commit has no `--fw-time-zone`, and `DEFAULT_SETTINGS.timeZone` is `LOCAL_TIME`.
- OL-2612-024 C7 ("`newYearClock()` returns a value only on December 31st and January 1st, local time") now holds only without a zone argument; this claim's Surface discloses the argument.
