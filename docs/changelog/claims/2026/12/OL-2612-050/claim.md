## OL-2612-050 - feat(obs): one tile to drag into OBS, and the link is no longer shown

**Shipped:** 2026-12-29
**Commit:** `git log --grep=OL-2612-050`

### Surface
- `resources/js/components/ObsLinkTile.vue` - new: the tile that is dragged into OBS, or clicked to copy the link
- `resources/js/components/ObsLinkTile.dom.test.ts` - new file
- `resources/js/utils/obsDrag.ts` - new: `obsDragUrl()`, which puts the name and size OBS reads on the link
- `resources/js/utils/obsDrag.test.ts` - new file
- `resources/js/components/AddToObsButton.vue` - uses the tile, takes a `size`, shorter instructions, no warning before it opens, a Cancel button, reworded checkbox
- `resources/js/components/TokenUrlDialog.vue` - a `link` slot around the copy hint and URL box; `copyHint` and `warning` are optional
- `resources/js/components/ProductNavStrip.vue` - passes `size` to the button
- `resources/js/components/templates/AddToObsPanel.vue` - its sentence says to drag, not to copy the URL
- `resources/js/pages/products/design.vue` - passes the previewed size to the button when it is not the full canvas
- `resources/js/pages/products/show.vue` - passes each overlay's `size` to its button
- `resources/js/types/index.d.ts` - `size` on `ProductNav.obs`
- `resources/js/utils/journeyLabels.json` - `Copy OBS link` added, the checkbox label replaced
- `app/Support/ProductDesigner.php` - new method `sourceSize()`
- `app/Support/ProductNav.php` - `size` in the `obs` array
- `app/Http/Controllers/ProductController.php` - `size` on each installed overlay that is not an alert
- `tests/Feature/ProductNavTest.php` - one new test, one expectation extended
- `CLAUDE.md` - one line in Key Architecture Notes

### Claims
- **C1** [test] `never puts the token on the page, before or after a click` asserts that `ObsLinkTile` renders without the token in the document's HTML in both states.
- **C2** [test] `hands OBS a link that carries the name` asserts that `dragstart` sets `text/uri-list` and `text/x-moz-url` to the link with `layer-name` before the fragment.
- **C3** [test] `copies the plain link on a click and says the size to type` asserts that a click writes the link without `layer-` parameters to the clipboard, and that the tile then shows 1920 by 1080, or the overlay's own size when it has one.
- **C4** [code] `obsDragUrl()` adds `layer-width` and `layer-height` only when a size is passed.
- **C5** [test] `keeps the token in the fragment, whatever the overlay is called` asserts that a name holding `&`, `#`, `%` and `?` is encoded into the query and leaves the fragment intact.
- **C6** [code] `ProductDesigner::sourceSize()` returns null when the manifest declares no designer, when the overlay is not the designer's overlay, and when the size is `DEFAULT_STAGE`.
- **C7** [test] `sizes the browser source for the chat feed, and follows its layout` asserts 500 by 800 for a fresh Twitch Chat install and 1920 by 80 once its `layout` control is `ticker`, in `ProductNav` and, for the ticker, on the product page.
- **C8** [code] `AddToObsButton.vue` is the only caller that fills the `link` slot of `TokenUrlDialog.vue`.
- **C9** [code] `TokenUrlDialog.vue` opens without the confirm dialog when it gets no `warning`, and `AddToObsButton.vue` passes none.
- **C10** [code] Cancel in `AddToObsButton.vue` closes the dialog without emitting `done`.
- **C11** [unverified] OBS names and sizes a dropped link's browser source from `layer-name`, `layer-width` and `layer-height`, uses the canvas size without them, and strips them from the address it keeps (`OBSBasic::AddDropURL`).
- **C12** [unverified] A browser source created by hand in OBS starts at 800 by 600 (`obs-browser-plugin.cpp`).
- **C13** [unverified] The tile was dropped into OBS from Jasper's browser on 2026-12-29, and OBS's own dialog showed the link with `layer-name=Chat Tower`.

### Unchanged
- `EventsFeedLinkButton.vue` opens the same `TokenUrlDialog` and still shows its link and the warning before it, because it passes a `warning` and no `link` slot; it is not in the diff.
- The QR code section of `TokenUrlDialog.vue` still encodes the link, token included, and stays closed until it is opened; that block is not in the diff.
- `stageFor()` in `designerStage.ts` picks the designer's preview size by the same rule `sourceSize()` applies on the server; it is not in the diff.

### Risk
- A click on Add to OBS makes a new access token at once, where the warning's Cancel used to come first. A cancelled one stays on the Tokens page, unused.
- OBS shows the full link, token included, in its "Add Source via URL" dialog and in the browser source's settings. Overlabels cannot change that.
- On a page with no product behind it (a template's own Add to OBS tab), the size is unknown: a dragged source gets the canvas size and a click says 1920 by 1080, also for an overlay made for a smaller box.
