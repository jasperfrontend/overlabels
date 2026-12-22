## Remedy of OL-2612-037 - feat(overlay): sanitize overlays with an HTML parser instead of regexes

**Remedied:** 2026-12-22
**Claim:** OL-2612-038

| Finding | Outcome | What |
|---------|---------|------|
| F1 | RECORD | OL-2612-038 C1 restates what the head test in `overlayMarkup.dom.test.ts` covers; C2 records that head and markup share `clean()` |
| F2 | RECORD | OL-2612-038 C3 to C7 list what the sanitizer newly forbids; C8 records the old and new class run on the same samples |
