## OL-2612-038 - docs(claims): what the overlay sanitizer newly removes, and what its head test covers

Remedies OL-2612-037 audit F1, F2.

**Shipped:** 2026-12-22
**Commit:** `git log --grep=OL-2612-038`

### Surface
- `docs/changelog/claims/2026/12/OL-2612-037/remedy.md` - new file

### Claims
- **C1** [test] `overlayMarkup.dom.test.ts` "cleans a head field the same way" asserts that `parseOverlayHead()` removes an `onload` handler and a `script`; it has no script link and no `iframe` in its input (corrects OL-2612-037 C7, audit F1).
- **C2** [code] `parseOverlayHead()` and `parseOverlayMarkup()` in `resources/js/utils/overlayMarkup.ts` call the same `clean()` (audit F1).
- **C3** [code] `HtmlSanitizationService::TAGS` contains `base`, `noscript`, `frame`, `frameset` and `applet` (adds to OL-2612-037 Risk, audit F2).
- **C4** [code] `HtmlSanitizationService::forbidsElement()` forbids `animate`, `set`, `animatemotion` and `animatetransform` when their `attributeName` is `href` or `xlink:href`, or starts with `on` (adds to OL-2612-037 Risk, audit F2).
- **C5** [code] `HtmlSanitizationService::forbidsAttribute()` forbids `srcdoc` on every element (adds to OL-2612-037 Risk, audit F2).
- **C6** [code] `HtmlSanitizationService::forbidsAttribute()` forbids any attribute, whatever its name, whose value starts with `javascript:` or `vbscript:` (adds to OL-2612-037 Risk, audit F2).
- **C7** [code] `forbidsElement()` and `forbidsAttribute()` in `resources/js/utils/sanitize.ts` forbid the same tags, animations, attribute and value prefixes as C3 to C6 (audit F2).
- **C8** [unverified] The `HtmlSanitizationService` from before OL-2612-037 returned one sample of each of the following unchanged, and the current one removed the tag or attribute: the five tags of C3, `animate` on `href`, `set` on `xlink:href`, `animate` on `onclick`, `srcdoc` on a `p`, `title="javascript: tips"`, `title="vbscript: tips"` and `href="vbscript:a"` (audit F2).

### Unchanged
- `HtmlSanitizationService.php`, `sanitize.ts`, `overlayMarkup.ts` and their tests are described here and are not in the diff.

### Risk
An author who uses anything in C3 to C6 loses that tag or attribute on save and on screen. That
includes plain text in an attribute, such as a `title` that starts with `javascript:`.
