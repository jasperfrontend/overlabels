## Audit of OL-2612-039 - feat(chat-art): release Fireworks, Spirograph and Butterfly

**Audited:** 2026-12-23
**Commit:** b7584f535ccbdc3942ac1d28d74b1345ea46000a (trailer), plus e84a1e24, b6ada5aa and 34ab0543 named on the claim's Commit line. Audited as one diff, `f290fc62..b7584f53`. HEAD is b7584f53, so shipped and HEAD are the same tree.
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/chatArt/formations.json:14-25 @b7584f53` - twelve entries, nine `common`, three `rare` |
| C2 | CONFIRMED | `resources/js/chatArt/formations.json:20,22,25 @b7584f53` - `galaxy` odds 30, `heart` odds 60, `butterfly` odds 60 |
| C3 | CONFIRMED | `resources/js/chatArt/formations.json:23-24 @b7584f53` - both `"rarity": "common"` |
| C4 | CONFIRMED | `resources/js/chatArt/formations.json:5-11 @b7584f53` - `splitEnd` 3800, `flyStart` 4800, `holdStart` 6800, `exitStart` 13000, `end` 14500 |
| C5 | CONFIRMED | `resources/js/chatArt/renderer.ts:217 @b7584f53` - gap divides by `T.splitEnd - T.splitStart`, clamped to 1; `renderer.ts:209` - rotation uses `Math.min(t, T.flyStart)` |
| C6 | CONFIRMED | `resources/js/chatArt/chatArt.test.ts:210 @b7584f53` - asserts the spread at `flyStart - 1` is close to the spread at `splitEnd` (2 decimals) and the positions are not equal. Ran `npm test -- resources/js/chatArt/chatArt.test.ts -t "pulls the triangles"`: 1 passed |
| C7 | CONFIRMED | `resources/js/chatArt/chatArtSample.ts:39,58 @b7584f53` - picks from the catalogue filtered on `rarity !== 'candidate'` |
| C8 | CONFIRMED | `resources/js/chatArt/formations.json:14-25 @b7584f53` - no `candidate` entry |
| C9 | CONFIRMED | `resources/js/chatArt/formations/fireworks.ts:9-11,24 @b7584f53` - 1 burst under 8 triangles, 2 under 18, otherwise at most 5; `holdSpin: 0` |
| C10 | CONFIRMED | `resources/js/chatArt/formations/butterfly.ts:88-90 @b7584f53` - one copy, `mirror: true`, `rotate: Math.PI`; `types.ts:71` defines `mirror` as a reflection across the horizontal line, applied before the rotation, so the result is left to right |
| C11 | CONFIRMED | `resources/js/chatArt/formations/bloom.ts:5,8,58-61 @b7584f53` - `Math.ceil(18 / count)` repeats, evenly rotated |
| C12 | CONFIRMED | `resources/js/chatArt/formations/bloom.ts:52,56 @b7584f53` - last layer at `center`; the others at `reach` with `angle: theta + Math.PI` |
| C13 | CONFIRMED | `resources/help/pages/chat-makes-art.md:61-66 @b7584f53` - nine common names, three rare names with 30, 60 and 60 |
| C14 | CONFIRMED | `resources/recipes/chat-makes-art/manifest.json:30-31 @b7584f53` - "one of twelve formations", "Three rare formations turn up about once every 15 rounds" |
| C15 | UNVERIFIABLE | tagged [unverified] |

### Surface
Complete.

### Findings
None.

### Notes
- Also run: `npm test -- resources/js/chatArt` (163 passed) and `php artisan test --filter=ChatArt` (78 passed).
- `resources/js/chatArt/geometry.ts:80 @b7584f53` still names Bloom as a user of `slenderScale()`; the rebuilt `bloom.ts` no longer imports it. Comment only.
- `CLAUDE.md` ties the point budget to triangles on the canvas; Butterfly's mirror copy draws twice the round's triangles. The claim's Risk already says OBS frame rate is unmeasured.
