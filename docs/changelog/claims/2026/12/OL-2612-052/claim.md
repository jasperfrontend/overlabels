## OL-2612-052 - fix(obs): the Overview page asks for the size again after browser Back

Settles OL-2612-050: the item its `remedy.md` run left as still broken.

**Shipped:** 2026-12-29
**Commit:** `git log --grep=OL-2612-052`

### Surface
- `resources/js/pages/products/show.vue` - a `navigate` listener that reloads `installed` and `nav` when the page comes from the browser's history
- `resources/js/pages/products/show.dom.test.ts` - new file

### Claims
- **C1** [code] `show.vue` registers `router.on('navigate', ...)` when it mounts and calls `router.reload({ only: ['installed', 'nav'] })` when `event.detail.type` is `history`.
- **C2** [test] `asks the server again, because Back shows the page as it was left` asserts exactly one such reload for a `history` navigation.
- **C3** [test] `does not ask twice for a page that just came from the server` asserts no reload for `initial` and `visit`.
- **C4** [test] `stops listening once the page is gone` asserts one listener while the page is mounted and none after it is unmounted.
- **C5** [unverified] C2's test failed before the listener existed.
- **C6** [unverified] In Chrome on the local site, with the Twitch Chat layout changed on the Design page and then browser Back, the strip's Add to OBS said the old size before this change and the new size after it.

### Unchanged
- `onReturn()` in `show.vue` still reloads the same two props when the window regains focus, and still not once the OBS step is done; it is not in the diff.
- `ProductNav::obs()` and `ProductController` already compute the size from the layout as it is stored; neither is in the diff.
