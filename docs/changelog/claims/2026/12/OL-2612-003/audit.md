## Audit of OL-2612-003 - feat(ducks): share a saved duck, and its link preview shows the duck

**Audited:** 2026-12-03
**Commit:** b2ca3a7f (sole commit carrying the trailer; it is also HEAD, so every @b2ca3a7f reading holds @HEAD)

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/Ducks/DuckDesignController.php:79 @b2ca3a7f` - `! is_string($publicId) \|\| preg_match('/^[a-z0-9]{'.DuckDesign::PUBLIC_ID_LENGTH.'}$/', ...) !== 1` returns null; `app/Models/DuckDesign.php:31 @b2ca3a7f` `PUBLIC_ID_LENGTH = 10` |
| C2 | CONFIRMED | `DuckDesignController.php:85 @b2ca3a7f` - null when `$design === null \|\| $design->user === null \|\| $design->user->isBanned()` |
| C3 | CONFIRMED | `DuckDesignController.php:41 @b2ca3a7f` - `'url' => route('ducks.designer', ['duck' => $shared->public_id])` |
| C4 | CONFIRMED | `DuckDesignController.php:44 @b2ca3a7f` - `'image' => url($og->urlForDuck($shared->design))` |
| C5 | CONFIRMED | `DuckDesignController.php:47-55 @b2ca3a7f` is byte-identical to the `og` array at `DuckDesignController.php:36-44 @df979861` (hero `/products/duckn-quack-hero.jpg`, `url` = `route('ducks.designer')`) |
| C6 | CONFIRMED | `DuckDesignController.php:38 @b2ca3a7f` - `view()->share('canonical', route('ducks.designer'))`, unconditional |
| C7 | CONFIRMED | `DuckDesignController.php:66 @b2ca3a7f` - `'sharedDesign' => $shared?->design` |
| C8 | CONFIRMED | `show()` never reads `d`; `urlForDuck()` is called only at `DuckDesignController.php:44 @b2ca3a7f`, inside `$shared !== null ? [...]` |
| C9 | CONFIRMED | `app/Services/OgImageService.php:113-127 @b2ca3a7f` - iterates `DuckPixels::draw($design)`, emits one `{x,y,w,c}` per run of identical colour, skips null runs, calls `renderOrCached(['runs' => $runs], 'og.duck')` |
| C10 | CONFIRMED | `OgImageService.php:483-495 @b2ca3a7f` - sha256 of the context, `public_path("og/{$hash}.png")`, returns `self::DEFAULT_IMAGE` (`:22`, `/ogimage.png`) when `renderToFile()` returns false (`:498-547`: missing fonts dir or `ProcessFailedException`) |
| C11 | CONFIRMED | `app/Services/Ducks/DuckPixels.php` `draw()` @b2ca3a7f builds `$px` with `array_fill(0, HEIGHT=20, array_fill(0, WIDTH=32, null))` and fills only colour strings; `DuckPixelsTest` "a grid is 20 rows of 32" passed |
| C12 | CONFIRMED | `tests/Unit/DuckPixelsTest.php:31,34 @b2ca3a7f` - `toHaveCount(31)` then per-case fingerprint `toBe($case['fingerprint'])`; `php artisan test --filter=DuckPixelsTest`: 2 passed (53 assertions) |
| C13 | CONFIRMED | `resources/js/ducks/duckPixels.fixtures.test.ts:23 @b2ca3a7f` - `fingerprint(designPixels(c.design))` `toBe(c.fingerprint)` for every case; `npx vitest run resources/js/ducks/duckPixels.fixtures.test.ts`: 2 passed |
| C14 | CONFIRMED | `duckPixels.fixtures.test.ts:28-29 @b2ca3a7f` - for each of `SPECIES` (27, per `BUILT_IN_FINGERPRINTS` length in `duckDesign.test.ts`) `fixtures.cases[i].design` `toEqual` `speciesDesign(i)`; passed in the same run |
| C15 | CONFIRMED | `node` comparison @b2ca3a7f: `cases.slice(0,27).map(fingerprint)` equals the 27 entries of `BUILT_IN_FINGERPRINTS` (`resources/js/ducks/duckDesign.test.ts:21-49`) in order -> `equal true` |
| C16 | UNVERIFIABLE | tagged [unverified] (fail-first runs against a tree that no longer exists) |
| C17 | CONFIRMED | Mallard (`resources/js/ducks/duckSprites.ts:405-418 @b2ca3a7f`, fixture case 17) has no `tail`/`crest`/`sail`; (4, 11) is outside the body ellipse ((4-14)^2/11.5^2 + (11-16)^2/25 > 1) and not in `TAIL['base']`; marks draw only where the region grid is set (`duckSprites.ts:689` `if (g[y]?.[x])`, `DuckPixels.php` `if (($g[$y][$x] ?? null) !== null)`) |
| C18 | CONFIRMED | `tests/Feature/DuckDesignPageTest.php:44-58 @b2ca3a7f` - asserts `sharedDesign`, `og:title`, `?duck=` `og:url`, `/ducks` canonical, `og:image` matching `/og/[0-9a-f]{64}\.png$\|/ogimage\.png$`; `php artisan test tests/Feature/DuckDesignPageTest.php`: 14 passed |
| C19 | CONFIRMED | `DuckDesignPageTest.php:60-69 @b2ca3a7f` - loops a `?d=` URL, `?duck=zzzzzzzzzz`, `?duck=../../etc` and the banned author's `public_id`, asserting `sharedDesign` null and the hero `og:image`; passed in the same run |
| C20 | CONFIRMED | `resources/js/pages/ducks/Designer.vue:42 @b2ca3a7f` - `if (props.sharedDesign) return { ...props.sharedDesign };` precedes the `d`, `from` and `readDraft()` reads (`:43-49`) |
| C21 | CONFIRMED | `Designer.vue:156-158 @b2ca3a7f` - deletes `from`, deletes `duck`, then sets `d` |
| C22 | CONFIRMED | `Designer.vue:219-223 @b2ca3a7f` - `writeText(\`${window.location.origin}/ducks?duck=${id}\`)`, sets `copiedShare` to `id`, clears after 2000 ms; `:432` renders `'Link copied'` when `copiedShare === saved.id` |
| C23 | UNVERIFIABLE | tagged [unverified] (a local resvg render) |
| C24 | UNVERIFIABLE | tagged [unverified] (a browser observation) |

Unchanged: `git diff --stat df979861 b2ca3a7f -- resources/js/ducks/duckSprites.ts resources/js/ducks/duckDesignLink.ts` is empty; the controller hunks touch only `show()` and the new `sharedDuck()`, and `fetch()` (`DuckDesignController.php:127-137 @b2ca3a7f`) is untouched and applies the same null-user / `isBanned()` rule.

### Surface
Complete.

### Findings
None.

### Notes
- `app/Services/OgImageService.php:92-99 @b2ca3a7f`: `urlForDuck()` and its docblock were inserted between `urlForUpdate()`'s docblock and `urlForUpdate()`, so that docblock now sits orphaned above `urlForDuck()`'s own and `urlForUpdate()` has none. No behaviour change; worth moving back if the file is touched again.
- OL-2611-056 C1 calls `designPixels()` "the one drawing path"; `DuckPixels` is now a second, server-side copy. The claim names `designPixels()` as its source in Unchanged and the shared fixture fails either test if the two drift, so this does not mislead in practice, but OL-2611-056 C1 is no longer true repo-wide.
- Tests run: `DuckPixelsTest` (2 passed), `DuckDesignPageTest` (14 passed), `duckPixels.fixtures.test.ts` (2 passed). The working tree stayed clean after the runs.
