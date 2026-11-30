## OL-2611-057 - docs(claims): restate OL-2611-056 C4 as checkable against the pre-refactor tree

Remedies OL-2611-056 audit F1.

**Shipped:** 2026-11-30
**Commit:** `git log --grep=OL-2611-057`

### Surface
- `docs/changelog/claims/2026/11/OL-2611-056/remedy.md` - remedy of the OL-2611-056 audit

### Claims
- **C1** [code] `duckPixels(i)` from `resources/js/ducks/duckSprites.ts @9c9a76e7^`, fingerprinted with the FNV-1a `fingerprint()` in `resources/js/ducks/duckDesign.test.ts`, yields for all 27 species exactly the 27 entries of `BUILT_IN_FINGERPRINTS` in that test, in order (corrects OL-2611-056 C4, audit F1).
