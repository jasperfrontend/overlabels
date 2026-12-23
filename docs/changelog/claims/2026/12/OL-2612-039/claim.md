## OL-2612-039 - feat(chat-art): release Fireworks, Spirograph and Butterfly

**Shipped:** 2026-12-23
**Commit:** `git log --grep=OL-2612-039`, plus e84a1e24, b6ada5aa and 34ab0543, committed before this ID was allocated and pushed with it

### Surface
- `resources/js/chatArt/formations.json` - three new entries, `timeline.splitEnd` added, later timeline marks moved 1000 ms
- `resources/js/chatArt/formations/fireworks.ts` - new formation
- `resources/js/chatArt/formations/spirograph.ts` - new formation
- `resources/js/chatArt/formations/butterfly.ts` - new formation
- `resources/js/chatArt/formations/bloom.ts` - rebuilt
- `resources/js/chatArt/curve.ts` - new, shared by Spirograph and Butterfly
- `resources/js/chatArt/renderer.ts` - the split gap ends at `splitEnd`
- `resources/js/chatArt/timeline.ts` - `Timeline.splitEnd`
- `resources/js/chatArt/chatArtSample.ts` - sample rounds skip candidates
- `resources/js/chatArt/chatArt.test.ts` - split act test, new act marks
- `resources/js/chatArt/chatArtOverlay.test.ts` - sample round test
- `tests/Feature/ChatArtRoundTest.php` - reveal length 14.5
- `tests/Feature/ChatArtSettingsTest.php` - twelve formations
- `resources/help/pages/chat-makes-art.md` - formation list and odds
- `resources/recipes/chat-makes-art/manifest.json` - product page counts and odds
- `CLAUDE.md` - formation counts and odds

### Claims
- **C1** [code] `formations.json` lists twelve formations: nine `common` and three `rare`.
- **C2** [code] The rare formations are `galaxy` with odds 30, `heart` with odds 60 and `butterfly` with odds 60.
- **C3** [code] `fireworks` and `spirograph` have rarity `common`.
- **C4** [code] The timeline is `splitEnd` 3800, `flyStart` 4800, `holdStart` 6800, `exitStart` 13000, `end` 14500.
- **C5** [code] In `createArtRenderer()` the split gap reaches its full size at `splitEnd`, and shape rotation continues until `flyStart`.
- **C6** [test] `chatArt.test.ts` "pulls the triangles apart, then holds them apart while they circle" asserts that the gap is the same at `splitEnd` and just before `flyStart` while the triangles have moved.
- **C7** [code] `sampleRound()` never picks a formation with rarity `candidate`.
- **C8** [code] No formation has rarity `candidate`, so C7 changes no sample round today.
- **C9** [code] The `fireworks` formation has `holdSpin` 0 and uses one to five bursts, one below 8 triangles.
- **C10** [code] The `butterfly` formation draws one mirror copy of every triangle, which reflects it left to right.
- **C11** [code] The `bloom` formation repeats a stack of fewer than 18 triangles around the center until there are at least 18 petals.
- **C12** [code] The `bloom` formation's innermost layer has its tips at the center, and every other petal has its tip on its layer's circle pointing inward.
- **C13** [code] The help page names all nine common formations and all three rare ones with their odds.
- **C14** [code] The product manifest says twelve formations and three rare ones about once every 15 rounds.
- **C15** [unverified] Bloom came out complete and symmetrical in a scrubber sheet of 30 rounds, 1 to 14 shapes.

### Unchanged
- `ChatArtFormations::pick()` and `ChatArtCatalogue` read the catalogue and the timeline from `formations.json`, so the new entries and lengths reach the server through them; neither file is in the diff.
- `formations/heart.ts` samples its own curve; it does not use the new `curve.ts` and is not in the diff.
- The `changelog` array in the product manifest, whose version 1 summary says nine formations, is not edited.

### Risk
- A streamer who saved their formation list has `formations_enabled` without the three new ids, so the new formations stay off until they switch them on.
- An overlay page loaded before the deploy has no code for the new ids until it reloads: `formationFor()` draws the first catalogue entry while the bot names the new formation.
- None of the changes has been run in OBS, so frame rate there is unmeasured.
