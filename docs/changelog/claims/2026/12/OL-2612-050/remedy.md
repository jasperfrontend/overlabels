## Remedy of OL-2612-050 - feat(obs): one tile to drag into OBS, and the link is no longer shown

**Remedied:** 2026-12-29
**Claim:** OL-2612-051

| Finding | Outcome | What |
|---------|---------|------|
| F1 | FIXED | `resources/js/pages/products/design.vue:565` `liveNav` gives the strip the live size; `design.dom.test.ts` "gives both buttons the size of the layout picked just now" failed then passed |
