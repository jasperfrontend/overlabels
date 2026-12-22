## Audit of OL-2612-037 - feat(overlay): sanitize overlays with an HTML parser instead of regexes

**Audited:** 2026-12-22
**Commit:** 0add06f0ce9c84f478f9ef0d24d926ece5a3ac4c
**Verdict:** FINDINGS

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `app/Services/HtmlSanitizationService.php:46-61 @0add06f0` - returns `cut()`'s output when `cleanTree($root) === 0`, else `$root->innerHTML` if a second `cleanTree()` finds nothing, else `''` |
| C2 | CONFIRMED | `app/Services/HtmlSanitizationService.php:76-78 @0add06f0` - `css` and `compiled_css` go to `self::cut()`, the other fields to `sanitize()` |
| C3 | CONFIRMED | `resources/js/components/OverlayRenderer.vue:559 @0add06f0`, `resources/js/composables/useOverlayAlerts.ts:174 @0add06f0`; neither file assigns `innerHTML` or uses `v-html` |
| C4 | CONFIRMED | `resources/js/utils/overlayMarkup.ts:35-37 @0add06f0` |
| C5 | CONFIRMED | `tests/Unit/HtmlSanitizationTest.php:182,186 @0add06f0` and `resources/js/utils/sanitize.test.ts:7,13 @0add06f0` iterate both lists in full; both files run and passed |
| C6 | CONFIRMED | `tests/fixtures/html-sanitizer.json:164 @0add06f0` onward, asserted equal to the input in both test files; passed |
| C7 (markup) | CONFIRMED | `resources/js/utils/overlayMarkup.dom.test.ts:5-10 @0add06f0` covers a handler, a script link, `script` and `iframe`; passed |
| C7 (head field) | CONTRADICTED | `resources/js/utils/overlayMarkup.dom.test.ts:21-24 @0add06f0` - the head input holds only an `onload` handler and a `script`; no script link and no `iframe` (F1) |
| C8 | UNVERIFIABLE | tagged [unverified] |
| C9 | UNVERIFIABLE | tagged [unverified] |

HEAD is the audited commit, so there is no drift.

Tests run: `php artisan test --filter=HtmlSanitization` - 74 passed;
`npm test -- resources/js/utils/sanitize.test.ts resources/js/utils/overlayMarkup.dom.test.ts` - 49 passed.

### Surface
Complete.

### Findings
- **F1** test narrower than claim - C7 says the head field is asserted "the same", but `resources/js/utils/overlayMarkup.dom.test.ts:21-24 @0add06f0` asserts only a handler and a `script`; add a head case with a script link (for example `<link href="javascript:...">`) or restate C7. The code is not in doubt: `parseOverlayHead()` calls the same `clean()` as `parseOverlayMarkup()`.
- **F2** undisclosed scope - Risk names `meta http-equiv="refresh"` as the thing newly removed, but `app/Services/HtmlSanitizationService.php:35,37,111-112 @0add06f0` also newly forbids `base`, `noscript`, `frame`, `frameset`, `applet`, `srcdoc`, SVG animations that target `href` or `on*`, and a value starting with `javascript:` or `vbscript:` in ANY attribute; record these, because an author using one loses it on save and on screen.

### Notes
- F2 was checked by running the class at `0add06f0^` and at `0add06f0` on the same inputs: `<base>`, `<noscript>`, `<frame>`, `<applet>`, `<animate attributeName="href">` and `<p title="javascript: tips">` came back unchanged from the old one and lost the tag or attribute in the new one. `frameset`, `srcdoc` and `vbscript:` were read from the code, not run.
- An unclosed `<form>` opening tag is also removed now; the old pattern needed a closing tag.
