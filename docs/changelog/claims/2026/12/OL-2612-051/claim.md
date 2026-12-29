## OL-2612-051 - fix(obs): the strip on the Design page adds the size of the layout on screen

Remedies OL-2612-050 audit F1.

**Shipped:** 2026-12-29
**Commit:** `git log --grep=OL-2612-051`

### Surface
- `resources/js/pages/products/design.vue` - new computed `liveNav`, handed to `ProductNavStrip` in place of `nav`
- `resources/js/pages/products/design.dom.test.ts` - new file
- `docs/changelog/claims/2026/12/OL-2612-050/remedy.md` - new: the outcome of that audit's finding

### Claims
- **C1** [code] `liveNav` in `design.vue` replaces `nav.obs.size` with `obsSize`, the size the page's own Add to OBS button gets, when `nav.obs.template.id` is the designed overlay's id (corrects OL-2612-050's Surface line for `design.vue`, which covered the page's own button only, audit F1).
- **C2** [test] `gives both buttons the size of the layout picked just now` asserts that the strip's button and the page's own button both get 500 by 800 at load and both get 1920 by 80 after the `layout` select is changed to `ticker`.
- **C3** [test] `leaves the size alone when the strip adds another overlay` asserts that the strip keeps the server's size when its overlay is not the designed one.
- **C4** [unverified] C2's test failed before `liveNav` existed, with `500x800` for the strip and `1920x80` for the page's own button.

### Unchanged
- `ProductNavStrip.vue` still passes `nav.obs.size` to its button; the live value reaches it through the `nav` prop, so the component is not in the diff.
- `ProductNav::obs()` still computes the size at page load for the Overview and Settings pages, which draw the same strip; it is not in the diff.
