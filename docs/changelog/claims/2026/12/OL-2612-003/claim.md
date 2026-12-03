## OL-2612-003 - feat(ducks): share a saved duck, and its link preview shows the duck

**Shipped:** 2026-12-03
**Commit:** `git log --grep=OL-2612-003`

### Surface
- `app/Http/Controllers/Ducks/DuckDesignController.php` - `show()` reads `?duck=`, shares a duck card as Open Graph data, passes `sharedDesign`; new private `sharedDuck()`
- `app/Services/Ducks/DuckPixels.php` - new file, PHP twin of `designPixels()` in `duckSprites.ts`
- `app/Services/OgImageService.php` - new `urlForDuck()`
- `resources/views/og/duck.blade.php` - new file, the 1200x630 SVG card template
- `resources/js/pages/ducks/Designer.vue` - `sharedDesign` prop starts the bench, Share button per saved duck, `?duck=` dropped from the URL on edit
- `resources/js/ducks/duckPixels.fixtures.json` - new file, 31 designs and their grid fingerprints
- `resources/js/ducks/duckPixels.fixtures.test.ts` - new file, the Vitest side of the fixture
- `tests/Unit/DuckPixelsTest.php` - new file, the Pest side of the fixture
- `tests/Feature/DuckDesignPageTest.php` - two new tests for share links

### Claims
- **C1** [code] `DuckDesignController::sharedDuck()` returns null unless the `duck` query value is a string matching `^[a-z0-9]{10}$` (`DuckDesign::PUBLIC_ID_LENGTH`).
- **C2** [code] `DuckDesignController::sharedDuck()` returns null when the matching `DuckDesign` has no user or its user `isBanned()`.
- **C3** [code] When `sharedDuck()` returns a design, `show()` shares `og.url` as `route('ducks.designer', ['duck' => <public_id>])`.
- **C4** [code] When `sharedDuck()` returns a design, `show()` shares `og.image` as `url(OgImageService::urlForDuck(<design>))`.
- **C5** [code] When `sharedDuck()` returns null, `show()` shares the same Open Graph array as before this change (Duck'n Quack hero image, `og.url` = `route('ducks.designer')`).
- **C6** [code] `show()` shares `canonical` as `route('ducks.designer')` whether or not a duck is shared.
- **C7** [code] `show()` passes the shared design's `design` array as the Inertia prop `sharedDesign`, or null.
- **C8** [code] Nothing in `show()` renders a card for a `?d=` link: `urlForDuck()` is called only on the `sharedDuck()` branch.
- **C9** [code] `OgImageService::urlForDuck()` draws with `DuckPixels::draw()` and passes one run per horizontal stretch of one non-null colour to `renderOrCached()` with template `og.duck`.
- **C10** [code] `urlForDuck()` therefore stores a rendered card at `public/og/<sha256>.png` and returns `/ogimage.png` when the render fails, through the existing `renderOrCached()` / `renderToFile()`.
- **C11** [code] `DuckPixels::draw()` returns 20 rows of 32 cells, each a colour string or null.
- **C12** [test] `DuckPixelsTest` "draws every fixture design exactly as the browser does" asserts the FNV-1a fingerprint of `DuckPixels::draw()` equals the fixture fingerprint for all 31 cases in `duckPixels.fixtures.json`.
- **C13** [test] `duckPixels.fixtures.test.ts` asserts `designPixels()` produces each fixture fingerprint.
- **C14** [test] `duckPixels.fixtures.test.ts` asserts the first 27 fixture designs equal `speciesDesign(0..26)`.
- **C15** [code] The first 27 fixture fingerprints equal `BUILT_IN_FINGERPRINTS` in `duckDesign.test.ts`.
- **C16** [unverified] Changing `DuckPixels::OUTLINE` by one digit failed `DuckPixelsTest` at case 0, and changing one Harlequin mark failed it at case 14; both were restored.
- **C17** [code] The Mallard preset mark at (4, 11) falls on a cell the Mallard design leaves empty, so it draws in neither implementation.
- **C18** [test] `DuckDesignPageTest` "a shared saved duck opens on the bench with its own preview card" asserts the `sharedDesign` prop, the card's `og:title`, the `?duck=` `og:url`, the `/ducks` canonical, and an `og:image` matching `/og/<64 hex>.png` or `/ogimage.png`.
- **C19** [test] `DuckDesignPageTest` "a ?d= link, an unknown id or a banned author gets the plain designer card" asserts `sharedDesign` is null and `og:image` is the Duck'n Quack hero for a `?d=` link, an unknown id, a path-like id, and a banned author's design.
- **C20** [code] In `Designer.vue`, `startingDesign()` returns a copy of `props.sharedDesign` before reading `?d=`, `?from=` or the local draft.
- **C21** [code] In `Designer.vue`, `rememberUrl()` deletes the `duck` query parameter along with `from` before setting `d`.
- **C22** [code] In `Designer.vue`, `share(id)` writes `<origin>/ducks?duck=<id>` to the clipboard and shows "Link copied" on that duck's button for 2000 ms.
- **C23** [unverified] A card rendered locally with a working `resvg` showed the duck on a pond panel above "Designed in the Overlabels Duck Designer" and "Design your own: overlabels.com/ducks".
- **C24** [unverified] In Firefox, `/ducks?duck=<a local saved id>` opened that duck on the bench with the URL left at `?duck=`, and every saved duck showed a Share button. The Share button itself was not clicked.

### Unchanged
- `designPixels()` in `resources/js/ducks/duckSprites.ts` is what `DuckPixels` copies and what the fixture fingerprints come from; `duckSprites.ts` is not in the diff.
- `?d=` design links come from `duckDesignLink.ts` (commit `df979861`, which has no claim); that file is not in the diff.
- The pond loads viewer designs through `DuckDesignController::fetch()`, which applies the same gone-or-banned rule as `sharedDuck()`; `fetch()` is not in the diff.

### Risk
A card is stored at its hash URL in `public/og/` the first time a share link is fetched. Deleting the
duck or banning its author stops the page offering that card, but does not delete the stored PNG.
