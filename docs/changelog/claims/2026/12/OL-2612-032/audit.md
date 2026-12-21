## Audit of OL-2612-032 - refactor(overlay): the six drawn widgets share one slot helper

**Audited:** 2026-12-22
**Commit:** `22697c8f` (no trailer, named by the claim) + `688183ec` (`Changelog: OL-2612-032`), audited as one diff `22697c8f^..688183ec`
**Verdict:** CLEAN

### Claims
| Claim | Verdict | Evidence |
|-------|---------|----------|
| C1 | CONFIRMED | `resources/js/utils/widgetSlot.ts:52-73 @688183ec` - `load()` runs only from `sync()` when `mount` is null, and returns early on `mount \|\| loading`; nothing in `createWidgetSlot()` calls it at creation. Same @HEAD (HEAD = 688183ec) |
| C2 | CONFIRMED | `resources/js/utils/widgetSlot.ts:57-60 @688183ec` - `.then((fn) => { mount = fn; sync(); })` |
| C3 | CONFIRMED | `resources/js/utils/widgetSlot.ts:61-66 @688183ec` - `console.warn(\`${definition.name} failed to load\`, err)`, `mount` stays null, `loading = false` in `finally`, so the next `sync()` reaches `load()` again |
| C4 | CONFIRMED | `resources/js/utils/widgetSlot.ts:77-94 @688183ec` - per `querySelectorAll(definition.selector)` element: mount + `instances.set` + `onMount` when absent, `update` always; absent elements destroyed and deleted |
| C5 | CONFIRMED | `resources/js/components/OverlayRenderer.vue:871 @688183ec` - `const widgetSlots: WidgetSlot<WidgetInstance>[] = [globeSlot, plinkoSlot, snowSlot, fireworksSlot, duckPondSlot, chatArtSlot];` |
| C6 | CONFIRMED | `OverlayRenderer.vue:672 @688183ec` - `for (const slot of usedWidgets.value) source = slot.definition.replaceTags(source);`; `:874` - `usedWidgets` filters `widgetSlots` by `slot.definition.uses(rawHtml.value ?? '')` |
| C7 | CONFIRMED | `OverlayRenderer.vue:728 @688183ec` - `onBeforeElChildrenUpdated: (fromEl) => !widgetSlots.some((slot) => slot.holds(fromEl))`; `widgetSlot.ts:104` `holds` = `el.matches(definition.selector)`; all six selectors are the bare attribute selectors the old guard tested (`[data-checkin-globe]` ... `[data-chat-art]` in the six `*Tag.ts` files) |
| C8 | CONFIRMED | `OverlayRenderer.vue:731 @688183ec` - `for (const slot of usedWidgets.value) slot.sync();`; `:1521` - `for (const slot of widgetSlots) slot.destroy();` in `onUnmounted` |
| C9 | CONFIRMED | `OverlayRenderer.vue:795 @688183ec` - `m.mountFireworksShow(el, { silent: Boolean(props.demo) })` |
| C10 | CONFIRMED | `OverlayRenderer.vue:846-849 @688183ec` - `onMount` calls `setSample(chatArtSample)` under `props.sample \|\| props.demo`; `update` calls `setState(chatArt)` |
| C11 | CONFIRMED | `OverlayRenderer.vue:815 @688183ec` - `instance.setPond(duckPond)`; `:753` - `instance.update(data.value ? pinsFromData(data.value) : [])` |
| C12 | CONFIRMED | `OverlayRenderer.vue:769 @688183ec` - `onMount: () => sampleFeed?.burst(SAMPLE_BURST)`; @22697c8f^ `syncPlinkos()` set `mounted = true` per new board and called `if (mounted) sampleFeed?.burst(SAMPLE_BURST)` once per sync |
| C13 | CONFIRMED | `OverlayRenderer.vue @688183ec` - the four computeds at `:211,214,220,223`; read at `:1713` and `:1834` (checkin re-syncs, `globeSlot.sync()`), `:1354` (chat-socket condition, Plinko), `:1393` and `:1401` (pond and art payload setup), `:1569` and `:1574` (presence joins) |
| C14 | CONFIRMED | `resources/js/components/OverlayRenderer.widgets.dom.test.ts @688183ec` tests at `:200`, `:219`, `:229` (20 `control.updated` writes, `[data-fake-widget]` child checked), `:247`, `:257` (`[[[if:c:show]]]` around snow, `mounted('snow')` length 2). `npm test -- resources/js/utils/widgetSlot.dom.test.ts resources/js/components/OverlayRenderer.widgets.dom.test.ts`: 2 files, 17 tests passed |
| C15 | CONFIRMED | same file `:269` (globe `update` > 0, `setPond` after `.duck.updated`, `setState` after `.chat_art.updated`, zero `setSample`), `:288` (one `drop` for `m-1`/`ada`, one `moderate`), `:304` (`duck-pond.1234`, `chat-art.1234`), `:312` (no presence joins, fireworks mount arg `{ silent: true }`, `setSample` > 0, one `rehearse` and more `setSample` after a `preview-scene`), `:330` (`.alert-content .shout` = `ada followed`). Passed in the run above |
| C16 | CONFIRMED | `resources/js/utils/widgetSlot.dom.test.ts @688183ec` `:53` (no load before sync, one load for two syncs), `:67` (onMount once, 3 updates for 3 syncs), `:82` (removal, two new mounts), `:98` (destroy), `:110` (warning `thing failed to load`, second load mounts), `:128` (no mount without container). Passed in the run above |
| C17 | UNVERIFIABLE | tagged [unverified] (run against a pre-change renderer plus hand-made breaks) |
| C18 | UNVERIFIABLE | tagged [unverified] (hand-made breaks of the final renderer) |
| C19 | UNVERIFIABLE | tagged [unverified] (local browser observation) |

### Surface
Complete. `git show --stat` of `22697c8f` lists `OverlayRenderer.vue`, `OverlayRenderer.widgets.dom.test.ts`, `widgetSlot.dom.test.ts`, `widgetSlot.ts`; of `688183ec`, `OverlayRenderer.vue` plus the claim and `changelog-2026-12.md` (exempt). All four are in Surface; nothing phantom.

### Findings
None.

### Notes
- Unchanged lines hold: no `*Tag.ts` or widget module appears in either stat; `handleDuckUpdated()` and `handleChatArtUpdated()` appear in the combined diff only as hunk-header context, bodies (with `if (props.sample) return;`) untouched.
- The demo test (`OverlayRenderer.widgets.dom.test.ts:313`) mounts with `sample: true` as well as `demo`, which is what `resources/js/overlay/demo.js @688183ec` passes, so it matches a real product demo.
- Earlier claims name symbols this refactor removes (`syncGlobes()` in OL-2611-047 C29 and OL-2611-049 C1, `loadSnowModule()`/`templateUsesSnow` in OL-2611-043 C2, `syncFireworks()`/`destroyFireworks()` in OL-2612-024 C2-C3, the attribute guard in OL-2609-007 C3). The behaviour each records still holds through the slots; only the names are superseded, by this claim.
