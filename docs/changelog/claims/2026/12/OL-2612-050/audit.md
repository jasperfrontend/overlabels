## Audit of OL-2612-050 - feat(obs): one tile to drag into OBS, and the link is no longer shown

**Audited:** 2026-12-29
**Commit:** dd608fd9471880c0437d3042b8df0b131b76e439
**Verdict:** FINDINGS

HEAD was dd608fd9 during this audit, so every line quoted `@dd608fd9` is also `@HEAD`.

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/components/ObsLinkTile.dom.test.ts:31 @dd608fd9` - `document.body.innerHTML` does not contain the token, before and after `tile.click()`; passed |
| C2 | CONFIRMED | `resources/js/components/ObsLinkTile.dom.test.ts:42 @dd608fd9` - `text/uri-list` equals `...?layer-name=Chat%20Tower#<token>`, `text/x-moz-url` is that link plus a newline and the name; passed |
| C3 | CONFIRMED | `resources/js/components/ObsLinkTile.dom.test.ts:53-56 @dd608fd9` - `writeText` called with the plain link; tile text checked for 1920 / 1080 with a null size and 500 / 800 with a size; both cases passed |
| C4 | CONFIRMED | `resources/js/utils/obsDrag.ts:25 @dd608fd9` - `if (size) params.push(...)` |
| C5 | CONFIRMED | `resources/js/utils/obsDrag.test.ts:17 @dd608fd9` - name `Q&A #1 = 100%?`; hash stays `#abc123`, `layer-name` decodes to the name, the query lacks the token; passed |
| C6 | CONFIRMED | `app/Support/ProductDesigner.php:308-326 @dd608fd9` - null on no declared designer or another overlay id; line 325 returns null when the size is `DEFAULT_STAGE` |
| C7 | CONFIRMED | `tests/Feature/ProductNavTest.php:111 @dd608fd9` - 500x800, then 1920x80 after `layout` = `ticker` in `ProductNav`, and `installed.overlays.0.size` 1920x80 on the product page; `--filter=ProductNavTest` 29 passed |
| C8 | CONFIRMED | `grep '#link' resources/js` has one hit, `resources/js/components/AddToObsButton.vue:102 @dd608fd9`; the other caller, `EventsFeedLinkButton.vue`, fills `instructions` and `footer` only |
| C9 | CONFIRMED | `resources/js/components/TokenUrlDialog.vue:73-79 @dd608fd9` - `mint()` is called directly without a `warning`; `AddToObsButton.vue:93-101 @dd608fd9` binds none |
| C10 | CONFIRMED | `resources/js/components/AddToObsButton.vue:124 @dd608fd9` - `@click="close()"`; `emit('done')` is only on line 127 |
| C11 | UNVERIFIABLE | tagged [unverified] |
| C12 | UNVERIFIABLE | tagged [unverified] |
| C13 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
- **F1** [broken] stale size on the Design page - the strip's Add to OBS button gives OBS the wrong size after a layout change. `resources/js/pages/products/design.vue:911 @dd608fd9` hands the strip `nav` as it was at page load, and `resources/js/components/ProductNavStrip.vue:81 @dd608fd9` passes `nav.obs.size` from it. The designer saves controls with axios and never refreshes `nav`; its only `router.reload` (`design.vue:802`) asks for `preview_url`, and the strip reloads `nav` only after `done` (`ProductNavStrip.vue:33`). Trigger: open `/products/twitch-chat-overlay/design` with a stacked layout, switch `layout` to `ticker`, click Add to OBS in the strip: the dragged link carries `layer-width=500&layer-height=800` and a click says Width 500, Height 800, while the ticker needs 1920 by 80. The page's own button (`design.vue:1160`) uses the live `obsSize` and is right, so two buttons on one page disagree; ticker to stacked fails the same way round. Give the strip on the Design page the live size, with a test.

### Notes
- Tests run: Vitest `ObsLinkTile.dom.test.ts` and `obsDrag.test.ts` (7 passed), `signupJourney` (16 passed); Pest `ProductNavTest` (29 passed), `SignupJourney` (31 passed), `RecipeDesignerBlockTest` (22 passed); `npm run typecheck` reported no errors. F1 comes from reading the code, not from a browser run.
- `AddToObsButton.vue:33 @dd608fd9` still has the comment that "Close this screen and continue" is "the only way the dialog closes"; Cancel now closes it too.
- `AddToObsPanel.vue:19 @dd608fd9` promises "the right name and size", but that panel passes no `size`, so a Twitch Chat overlay added from its template page gets the canvas size. The claim's Risk section discloses this.
