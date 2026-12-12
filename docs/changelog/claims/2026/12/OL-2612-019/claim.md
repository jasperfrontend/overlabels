## OL-2612-019 - feat(chat-art): the settings page, the designer, the product page and the docs

The game itself landed in five earlier local commits without a claim (677f395e round state and the internal door, 953f7931 the overlay and the recipe, 248c2134 palettes, 017b2975 formations and the announcement, 05590c33 exits). This claim covers the commit that lists it.

**Shipped:** 2026-12-12
**Commit:** `git log --grep=OL-2612-019`

### Surface
- `app/Http/Controllers/Settings/ChatArtSettingsController.php` - new file, the settings page and its eight writes
- `routes/settings.php` - nine `settings.integrations.chat-art.*` routes
- `app/Http/Controllers/Settings/IntegrationController.php` - a `chat_art` row on the integrations overview when installed
- `resources/js/pages/settings/integrations/chat-makes-art.vue` - new file, the settings page
- `resources/recipes/chat-makes-art/manifest.json` - `listed: true`, hero, highlights, notes, pitch, designer (groups, presets, scenes, stage)
- `resources/recipes/recipe-manifest.schema.json` - `chat_art.round` added to the scene event enum and description
- `resources/js/utils/previewScene.ts` - `chat_art.round` expands to a `chatArt` step
- `resources/js/chatArt/chatArtSample.ts` - `sampleRound(now, { start, formation })`
- `resources/js/components/OverlayRenderer.vue` - plays a `chatArt` scene step; demo mode draws sample rounds and skips the payload round
- `resources/js/welcome/overlayDemo.ts` - a `chat_art.round` scene is held for one `SAMPLE_CYCLE`
- `resources/views/welcome/demos/art.blade.php` - new file; `chat-makes-art => art` in the `$demos` maps of `products/page.blade.php`, `products/pitch.blade.php`, `welcome/products.blade.php`
- `public/products/chat-makes-art-hero.jpg` - new file, 1280x720
- `public/llms.txt` - a Chat Makes Art row in the products table
- `resources/help/pages/chat-makes-art.md` - new file; linked from `resources/help/pages/index.md` under Bot & chat
- `tests/Feature/ChatArtSettingsTest.php` - new file, 8 tests
- `resources/js/chatArt/chatArtOverlay.test.ts`, `resources/js/utils/previewScene.test.ts` - new tests for the scene step and scene-started sample rounds
- `tests/Feature/ProductCategoryTest.php`, `ProductInstallTest.php`, `ProductChatPlinkoTest.php`, `ProductTowerTest.php`, `ProductDucknQuackTest.php`, `ProductBowlingTest.php`, `ProductTwitchChatTest.php` - shelf positions and counts shifted by the new listed product
- `tests/Feature/ProductSlugRenameTest.php` - `chat-makes-art` added to `$bornHyphenated`
- `CLAUDE.md` - a Chat Makes Art section
- `docs/changelog/changelog-2026-12.md` - prose entry

### Claims
- **C1** [code] Every `ChatArtSettingsController` action calls the private `integration()`, which aborts 404 unless `ChatArtProduct::installedFor($user)`. `setTestMode` validates its body first, then calls it.
- **C2** [test] `ChatArtSettingsTest` "is not there for an account without the product" asserts 404 on the page and on the rules write for an account without the product.
- **C3** [unverified] With the `abort_unless` line removed, C2's test failed; the controller was restored.
- **C4** [code] `saveRules` validates `budget` against `ChatArtService::BUDGET_MIN`/`BUDGET_MAX` (30/600), `max_stack` 1 to `MAX_STACK_LIMIT` (20), `idle_seconds` `IDLE_MIN` to `IDLE_MAX`, `cooldown_seconds` 0 to `COOLDOWN_MAX`, and hands the result to `ChatArtService::saveSettings()`.
- **C5** [test] `ChatArtSettingsTest` asserts a saved rule set reads back through `ChatArtService::settings()`, and that a budget of 601 is refused and leaves 300 stored.
- **C6** [code] The settings page shows the D10 sentence under "Point budget": "How many points all the shapes in one round can add up to. When a shape would go over, it gets the points that are left, and the art starts. A higher budget makes bigger art, but every point is a triangle OBS has to draw, so a higher budget can lower your overlay's frame rate. 200 is the default and still looks smooth."
- **C7** [code] The page renders palette warnings only for the streamer's own palettes (`palette.own && palette.warnings.length`). The built-ins Ocean, Sunset and Forest return a "look almost the same" warning from `ChatArtPalettes::warnings()`; that function is not in the diff.
- **C8** [code] The Test mode switch uses `bg-yellow-500` and a `text-yellow-500` flask when on, the same classes as `ducks.vue`.
- **C9** [test] `ChatArtSettingsTest` "is listed on the integrations overview only once installed" asserts no `chat_art` row before install and, after, a row with `url_slug` `chat-makes-art` and status `Listening for !shape`.
- **C10** [code] `expandScene` turns `{ event: 'chat_art.round', formation }` with a non-empty string formation into `{ kind: 'chatArt', payload: { formation, start: nowSeconds } }` and skips it otherwise; `previewScene.test.ts` asserts both and asserts every `chat-makes-art` manifest scene event expands.
- **C11** [code] `OverlayRenderer.vue` sets every chat art instance's sample to `sampleRound(now, { start, formation })` on a `chatArt` step; instances mounted with `props.sample || props.demo` draw sample rounds, and the payload's `chat_art` and the `chat-art` presence channel are both skipped in demo mode as well as sample mode.
- **C12** [test] `chatArtOverlay.test.ts` asserts a scene-started sample round collects with one shape at its start and reveals into the named formation in that cycle and the next.
- **C13** [code] `overlayDemo.ts` holds a scene containing a `chat_art.round` event for `Math.ceil(SAMPLE_CYCLE * 1000)` ms; every other scene keeps `SCENE_MS[key] ?? DEFAULT_SCENE_MS`.
- **C14** [test] `ProductChatMakesArtTest` "ships a manifest the catalogue accepts" passes with the listed manifest, designer and pitch, so `RecipeManifestValidator` accepts the new scene event and the designer block.
- **C15** [code] `public/products/chat-makes-art-hero.jpg` is 1280x720 and contains no `c2pa` bytes.
- **C16** [unverified] In Firefox: the settings page rendered every section, the designer's Heart scene built a stack and flew it into a heart, and the product page's live demo played a Sunflower round.

### Unchanged
- `ChatArtService`, `ChatArtPalettes`, `ChatArtFormations` and the round logic the settings page writes through are not in the diff.
- The other products' demos and scenes: `expandScene`'s existing kinds and the default scene timing are unchanged.

### Risk
- A local install made before 05590c33 has no `exit` control, so its designer shows no Exit knob. The product was never on prod, so no real install is in that state.
- The bot repo change (local commit 8f16a10) must deploy before this, or `!shape` reaches nothing.
