## Remedy of OL-2612-024 - feat(products): Fireworks Overlay for OBS, with a New Year countdown

**Remedied:** 2026-12-20
**Claim:** OL-2612-025

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `tests/Feature/ProductFireworksOverlayTest.php:121` now asserts `TemplateDataMapperService::tagCatalog()` has `fireworks_show`; "lists the fireworks tag in the tag catalogue, rendered empty by the server" failed with the `COMPUTED_TAGS` entry removed, then passed with it restored |
