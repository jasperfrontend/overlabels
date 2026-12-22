## OL-2612-037 - feat(overlay): sanitize overlays with an HTML parser instead of regexes

**Shipped:** 2026-12-22
**Commit:** `git log --grep=OL-2612-037`

### Surface
- `app/Services/HtmlSanitizationService.php` - rewritten: `cut()` removes forbidden pieces from the source, `parse()` and `cleanTree()` judge the result with PHP's HTML5 parser
- `resources/js/utils/sanitize.ts` - rewritten as the twin of the rules and `cut()`; exports `forbidsElement` and `forbidsAttribute`
- `resources/js/utils/overlayMarkup.ts` - new file: `parseOverlayMarkup()` and `parseOverlayHead()`
- `resources/js/components/OverlayRenderer.vue` - static markup and head go through `overlayMarkup.ts`
- `resources/js/composables/useOverlayAlerts.ts` - alert markup and alert head go through `overlayMarkup.ts`
- `tests/fixtures/html-sanitizer.json` - new file: the cases both languages run
- `tests/Unit/HtmlSanitizationTest.php` - runs the shared cases, plus deep nesting and a stylesheet
- `resources/js/utils/sanitize.test.ts` - new file
- `resources/js/utils/overlayMarkup.dom.test.ts` - new file

### Claims
- **C1** [code] `HtmlSanitizationService::sanitize()` returns the output of `cut()` when `cleanTree()` finds nothing in it, and otherwise the parser's cleaned `innerHTML`, or an empty string if that still fails.
- **C2** [code] `sanitizeTemplateFields()` gives `css` and `compiled_css` only `cut()`.
- **C3** [code] `OverlayRenderer.vue` and `useOverlayAlerts.ts` hand morphdom the result of `parseOverlayMarkup()` and no longer assign overlay markup to `innerHTML` of an element of the page's document.
- **C4** [code] `parseOverlayMarkup()` parses in a document made by `document.implementation.createHTMLDocument()`.
- **C5** [test] `HtmlSanitizationTest` and `sanitize.test.ts` both run every `removed` and `kept` case of `tests/fixtures/html-sanitizer.json`.
- **C6** [test] The `kept` cases, which include conditions holding `<` and `>` and tags inside tags, come back unchanged.
- **C7** [test] `overlayMarkup.dom.test.ts` asserts handlers, script links, `script` and `iframe` are removed from markup, and the same for a head field.
- **C8** [unverified] All 1,151 production overlays and revisions came through `sanitizeTemplateFields()` unchanged.
- **C9** [unverified] Of 6,000 generated inputs 2,131 ran code in Chrome untreated; none did after `sanitize()` alone, and none after `parseOverlayMarkup()` alone. The two `cut()` twins gave the same output for all 6,000.

### Unchanged
- The Content-Security-Policy of OL-2612-036 is not in the diff.
- Stored overlays are not rewritten; the renderer cleans them when they are shown.

### Risk
Redrawing costs more: about 1.5 ms instead of 0.25 ms for 900 elements in desktop Chrome. Any
`meta http-equiv="refresh"` is now removed, not only one with a script or data address.
