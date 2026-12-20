## Audit of OL-2612-024 - feat(products): Fireworks Overlay for OBS, with a New Year countdown

**Audited:** 2026-12-20
**Commit:** 04ce1da4a8cba2365e6727aac5e69a0d2b988941 (HEAD at audit time, so @HEAD = @04ce1da4 throughout)

**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/fireworks/fireworksTag.ts:19,25-26 @04ce1da4` - `PLACEHOLDER` is `<div class="ol-fireworks" data-fireworks-show></div>`, `replaceFireworksTags()` splits on the literal `FIREWORKS_TAG`; `OverlayRenderer.vue:691 @04ce1da4` runs it under `templateUsesFireworks` (= `sourceUsesFireworks()`, line 229); same at @HEAD |
| C2 | CONFIRMED | `OverlayRenderer.vue:749,753 @04ce1da4` - `onBeforeElChildrenUpdated` returns false for `data-fireworks-show`; `OverlayRenderer.vue:1792,1802 @04ce1da4` - `destroyFireworks()` inside `onUnmounted`; same at @HEAD |
| C3 | CONFIRMED | `OverlayRenderer.vue:987 @04ce1da4` - `mountFireworksShow(el, { silent: Boolean(props.demo) })`; `fireworksShow.ts:96 @04ce1da4` - `options.silent ? { ...s, sound: false } : s`; same at @HEAD |
| C4 | CONFIRMED | `fireworksShow.ts:100-112 @04ce1da4` - `container: el`, `mode: 'fullscreen'`, `background: false`, `performance: { preset: settings.quality, respectReducedMotion: false }` (spread after `engineOptions()`, so it wins); same at @HEAD |
| C5 | CONFIRMED | `fireworksSettings.ts:78-108 @04ce1da4` - reads all 14 listed properties, `num()` clamps, `pick()` falls back to `DEFAULT_SETTINGS` (line 45); same at @HEAD |
| C6 | CONFIRMED | `fireworksShow.ts:57,136-144,180-184 @04ce1da4` - `LOOK_INTERVAL_MS = 500`; `setStyle()` on look change, `setOptions(engineOptions(next))` always, `applyPalette()` on look/theme/colors change; `applyPalette()` (130-134) uses `setColorTheme()` or `show.palettes`; same at @HEAD |
| C7 | CONFIRMED | `fireworksSettings.ts:165-177 @04ce1da4` - non-null only for month 11 day 31 (`year = getFullYear() + 1`) and month 0 day 1 (`year = getFullYear()`), local-time getters; same at @HEAD |
| C8 | CONFIRMED | `fireworksSettings.ts:205-218 @04ce1da4` - `[]` for `always`; numbers at `-n * 1000 - textLead` (211), message at `-textLead`, finale at 0; `fireworksShow.ts:64 @04ce1da4` `TEXT_LEAD_MS = 1800`, matching `sync = now + 1800` at `node_modules/grand-fireworks-js/GrandFireworks.js:2352` (v1.11.1); same at @HEAD |
| C9 | CONFIRMED | `fireworksShow.ts:59,66,164-178 @04ce1da4` - 100 ms interval, fires when `at > lastSince && at <= since && since - at < STALE_CUE_MS` (1500), `syncRunning()` starts/stops by `shouldRun()`; `fireworksSettings.ts:226-231 @04ce1da4` midnight window `[-(10000 + textLead + 500), afterMinutes * 60000)`; same at @HEAD |
| C10 | CONFIRMED | `fireworksShow.ts:157-158 @04ce1da4` - `el.closest('[data-midnight-text]')`, `midnightMessage(holder?.dataset.midnightText ?? '', cue.year)`; `fireworks.md:34 @04ce1da4` puts the attribute on the stage; same at @HEAD |
| C11 | CONFIRMED | `previewScene.ts:90-93 @04ce1da4` - expands to `{ kind: 'fireworks' }`; `OverlayRenderer.vue` `handlePreviewScene` calls `rehearseFireworks()` -> `rehearse()`; `fireworksShow.ts:192-199` sets `clockOffset = rehearsalOffset(Date.now())`, default `COUNTDOWN_FROM + 2` = 12 s (`fireworksSettings.ts:185`); same at @HEAD |
| C12 | CONFIRMED | `fireworksShow.ts:53-54,115 @04ce1da4` - string constant set as `data-credit` on `.grand-fireworks-root` (the engine's root class, `GrandFireworks.js:1281`); built `public/build/assets/fireworksShow-un7NkT0v.js` contains the notice string and no `/*` comment; same at @HEAD |
| C13 | CONFIRMED | `resources/js/fireworks/fireworks.test.ts @04ce1da4` covers every listed area (tag swap 21-25, parsing/clamping 29-76, palettes 86-93, clock 97-105, rehearsal 112-118, cues 122-136, `shouldRun` 138-147, scene 151-153); `npm test -- resources/js/fireworks/fireworks.test.ts` - 16 passed |
| C14 | CONTRADICTED | `php artisan test --filter=ProductFireworksOverlayTest` - 10 passed, and all listed items are asserted except "the tag catalog entry": `ProductFireworksOverlayTest.php:118-122 @04ce1da4` only asserts `mapTwitchDataForTemplates([], 'Fireworks')` has `fireworks_show => ''`, which comes from the literal at `TemplateDataMapperService.php:340-341 @04ce1da4`, not from the `COMPUTED_TAGS` entry at line 255 |
| C15 | UNVERIFIABLE | tagged [unverified] |
| C16 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** test narrower than claim - C14 says `ProductFireworksOverlayTest` asserts the tag catalog entry, but its test "lists the fireworks tag in the tag catalogue" (`tests/Feature/ProductFireworksOverlayTest.php:118-122 @04ce1da4`) checks only the mapper's hardcoded `'fireworks_show' => ''` (`app/Services/TemplateDataMapperService.php:340-341`). Removing the `COMPUTED_TAGS` entry (line 255) would leave it passing. Either assert `TemplateDataMapperService::tagCatalog()` has the key, or record that the test pins the server render only.

### Notes
- Unchanged line confirmed: `vite.config.mts` is not in the diff.
- C8 does not mention the extra `start` and `stop` cues that `midnight` mode adds (`fireworksSettings.ts:209,215`). C9 covers that window, so this is wording only.
- OL-2612-019 C13 ("every other scene keeps `SCENE_MS[key] ?? DEFAULT_SCENE_MS`") no longer describes `sceneMs()` (`overlayDemo.ts @04ce1da4`): a `fireworks.countdown` scene now gets `FIREWORKS_COUNTDOWN_MS`. This claim's Surface discloses the change but does not cite 019.
- The Pest build-chunk test passed because a production build was already in `public/build` (`public/hot` also exists, so the dev server may be running).
