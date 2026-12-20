## OL-2612-025 - fix(products): the fireworks catalogue test asserts the tag catalogue entry

Remedies OL-2612-024 audit F1.

**Shipped:** 2026-12-20
**Commit:** `git log --grep=OL-2612-025`

### Surface
- `tests/Feature/ProductFireworksOverlayTest.php` - "lists the fireworks tag in the tag catalogue, rendered empty by the server" also asserts `TemplateDataMapperService::tagCatalog()` has the key `fireworks_show`
- `docs/changelog/claims/2026/12/OL-2612-024/remedy.md` - remedy of the OL-2612-024 audit

### Claims
- **C1** [test] `ProductFireworksOverlayTest` "lists the fireworks tag in the tag catalogue, rendered empty by the server" asserts `TemplateDataMapperService::tagCatalog()` has the key `fireworks_show`, which comes from the `COMPUTED_TAGS` entry in `app/Services/TemplateDataMapperService.php`, so the tag catalogue entry OL-2612-024 C14 named is now asserted (corrects OL-2612-024 C14, audit F1).
- **C2** [test] The same test still asserts `mapTwitchDataForTemplates([], 'Fireworks')` has `fireworks_show => ''`.
- **C3** [unverified] With the `fireworks_show` entry removed from `COMPUTED_TAGS`, the test failed with "Failed asserting that an array has the key [fireworks_show]"; with the entry restored it passed.

### Unchanged
- `app/Services/TemplateDataMapperService.php`, which holds the `COMPUTED_TAGS` entry and the literal `'fireworks_show' => ''` the test reads, is not in the diff; the entry was removed only for the failing run and restored byte for byte.
