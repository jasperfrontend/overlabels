## Audit of OL-2612-019 - feat(chat-art): the settings page, the designer, the product page and the docs

**Audited:** 2026-12-12
**Commit:** cd55e7980b140276d80efd5631c17ef00c4d6d1d (the only commit carrying `Changelog: OL-2612-019`)
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Http/Controllers/Settings/ChatArtSettingsController.php @cd55e798` - `integration()` at :172-174 is `abort_unless(ChatArtProduct::installedFor($user), 404)`; called by `show` :36, `saveCommand` :78, `saveRules` :87, `savePaletteChoice` :101, `destroyPalette` :125, `saveFormations` :133, `writePalette` :158 (the body of `storePalette` and `updatePalette`); `setTestMode` validates at :147, then calls it at :148. Unchanged @HEAD |
| C2 | CONFIRMED | `tests/Feature/ChatArtSettingsTest.php:61` asserts `assertNotFound()` on GET of the page and POST of `/rules`; `php artisan test --filter=ChatArtSettingsTest` 8 passed (86 assertions) |
| C3 | UNVERIFIABLE | tagged [unverified]: a fail-first run against a tree that no longer exists |
| C4 | CONFIRMED | `ChatArtSettingsController.php:88-92 @cd55e798` - `max_stack` min:1 max:`MAX_STACK_LIMIT`, `budget` `BUDGET_MIN`..`BUDGET_MAX`, `idle_seconds` `IDLE_MIN`..`IDLE_MAX`, `cooldown_seconds` min:0 max:`COOLDOWN_MAX`, then `saveSettings()` at :94; `app/Services/ChatArt/ChatArtService.php:59,61,64 @cd55e798` - 20, 30, 600. Unchanged @HEAD |
| C5 | CONFIRMED | `tests/Feature/ChatArtSettingsTest.php:86-100` - saved rules read back via `ChatArtService::settings()`, budget 601 gives `assertSessionHasErrors('budget')` and `budget` stays 300; passed |
| C6 | CONFIRMED | `resources/js/pages/settings/integrations/chat-makes-art.vue:235-237 @cd55e798` - the quoted sentence, word for word, under the `Point budget` label. Unchanged @HEAD |
| C7 | CONFIRMED | `chat-makes-art.vue:332 @cd55e798` - `v-if="palette.own && palette.warnings.length"`; `ChatArtPalettes::warnings()` run on the built-ins from `resources/js/chatArt/palettes.json @cd55e798` returns a "look almost the same" warning for Ocean (3/7, 4/7), Sunset (1/2), Forest (3/4); `app/Services/ChatArt/ChatArtPalettes.php` is not in the diff. @HEAD all five built-ins return `[]` (palettes.json retuned in 3f6f1e28, no claim; see F1) |
| C8 | CONFIRMED | `chat-makes-art.vue:177,190 @cd55e798` - `bg-yellow-500` on the switch, `text-yellow-500` on `FlaskConical`; `resources/js/pages/settings/integrations/ducks.vue:136,150 @cd55e798` uses the same two classes |
| C9 | CONFIRMED | `tests/Feature/ChatArtSettingsTest.php:165-186` - row is null before install, then matches `url_slug` `chat-makes-art` and status `Listening for !shape`; passed |
| C10 | CONFIRMED | `resources/js/utils/previewScene.ts:84 @cd55e798` - pushes `{ kind: 'chatArt', payload: { formation, start: nowSeconds } }` only for a non-empty string formation; `previewScene.test.ts:93,108,124 @cd55e798` assert the step, the skip of `formation: ''`, and every `chat-makes-art` scene expanding; `npm test` on both files 21 passed |
| C11 | CONFIRMED | `resources/js/components/OverlayRenderer.vue @cd55e798` - :1019-1020 `playChatArtSample` sets every instance's sample to `sampleRound(now, { start, formation })`, called on a `chatArt` step at :2063; :1055 `props.sample \|\| props.demo` sets the sample on mount; :1609 payload `chat_art` skipped on `!props.sample && !props.demo`; :1786 the `chat-art.` private channel has the same guard |
| C12 | CONFIRMED | `resources/js/chatArt/chatArtOverlay.test.ts:93 @cd55e798` - at `start` state `collecting` with 1 shape; at `start + SAMPLE_CYCLE - 0.5` state `revealing`, formation `heart`; at the next cycle formation `heart`; passed |
| C13 | CONFIRMED | `resources/js/welcome/overlayDemo.ts:35-37 @cd55e798` - `Math.ceil(SAMPLE_CYCLE * 1000)` when any event is `chat_art.round`, else `SCENE_MS[scene.key] ?? DEFAULT_SCENE_MS`; used at :112. Unchanged @HEAD |
| C14 | CONFIRMED | `tests/Feature/ProductChatMakesArtTest.php:58` validates the shipped manifest (`listed: true`, `designer` with four `chat_art.round` scenes, `pitch`) against `recipe-manifest.schema.json`, whose enum @cd55e798:537 includes `chat_art.round`; `php artisan test --filter=ProductChatMakesArtTest` 4 passed |
| C15 | CONFIRMED | `public/products/chat-makes-art-hero.jpg` - `getimagesize` gives 1280x720 image/jpeg; no `c2pa` bytes; file identical @cd55e798 and @HEAD |
| C16 | UNVERIFIABLE | tagged [unverified]: a manual Firefox observation |

### Surface
Complete.

### Findings
- **F1** changed without a claim - C7's second sentence (Ocean, Sunset and Forest return a "look almost the same" warning) is true @cd55e798 but false @HEAD: commit 3f6f1e28 changed one color each in `resources/js/chatArt/palettes.json` and added a test in `tests/Feature/ChatArtPaletteTest.php` that every built-in returns no warning, and it carries no `Changelog:` trailer and no claim. No code to fix; record that 3f6f1e28 supersedes C7's second sentence, so a reader of C7 does not expect built-ins to warn.

### Notes
- C11: the `!props.demo` guard on the `chat-art.` channel (`OverlayRenderer.vue:1786 @cd55e798`) is not in this diff; it was already there. Only the payload guard at :1609 and the mount at :1055 changed here.
- The CLAUDE.md Palettes bullet this commit added ("Ocean, Sunset and Forest trip the too-alike check themselves") was rewritten by 3f6f1e28 as well; CLAUDE.md @HEAD is consistent with the retuned palettes.
- Tests run @HEAD: `ChatArtSettingsTest` (8 passed), `ProductChatMakesArtTest` (4 passed), Vitest `chatArtOverlay.test.ts` + `previewScene.test.ts` (21 passed). None of these files changed after cd55e798.
