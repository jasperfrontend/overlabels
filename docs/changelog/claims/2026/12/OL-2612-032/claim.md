## OL-2612-032 - refactor(overlay): the six drawn widgets share one slot helper

**Shipped:** 2026-12-22
**Commits:** two, shipped together. `22697c8f` (the helper, the mount tests and snow on the
helper) carries no trailer; the second is `git log --grep=OL-2612-032` (the other five widgets).
Audit the range `22697c8f^..<that commit>`.

### Surface
- `resources/js/utils/widgetSlot.ts` - new file (`22697c8f`): `createWidgetSlot()`, `WidgetDefinition`, `WidgetSlot`, `WidgetInstance`
- `resources/js/utils/widgetSlot.dom.test.ts` - new file (`22697c8f`)
- `resources/js/components/OverlayRenderer.widgets.dom.test.ts` - new file (`22697c8f`)
- `resources/js/components/OverlayRenderer.vue` - both commits: the globe, Plinko, snow, fireworks, duck pond and Chat Makes Art blocks (module variable, loading flag, instance map, `load*`, `sync*`, `destroy*`) replaced by six `createWidgetSlot()` definitions, the `widgetSlots` list and the `usedWidgets` computed; `compiledHtml`, the morphdom `onBeforeElChildrenUpdated` guard, the post-morphdom sync and `onUnmounted` loop over them; the `templateUsesSnow` and `templateUsesFireworks` computeds and five `import type { *Instance }` lines removed; the Plinko chat tap, `rehearseFireworks()`, `setDuckPond()`, `playChatArtSample()`, `setChatArt()` and the two checkin re-syncs read the slots

### Claims
- **C1** [code] `createWidgetSlot()` loads the definition's chunk on the first `sync()` only, never at creation, and starts no second load while one is running.
- **C2** [code] When the load resolves, `createWidgetSlot()` stores the mount function and calls `sync()` again.
- **C3** [code] A failed load calls `console.warn` with `<name> failed to load`, leaves no mount function, and the next `sync()` loads again.
- **C4** [code] `sync()` mounts one instance per element matching `selector` that has none, keyed by that element, calls `onMount` once for it, calls `update` for every present instance, and destroys and forgets the instance of an element no longer present.
- **C5** [code] `OverlayRenderer.vue` declares `widgetSlots` as `[globeSlot, plinkoSlot, snowSlot, fireworksSlot, duckPondSlot, chatArtSlot]`.
- **C6** [code] `compiledHtml` applies `replaceTags` only for slots in `usedWidgets`, which filters `widgetSlots` by `definition.uses(rawHtml.value ?? '')`.
- **C7** [code] The morphdom `onBeforeElChildrenUpdated` guard returns false for any element a slot `holds()` (matches its selector).
- **C8** [code] After morphdom the renderer calls `sync()` on every slot in `usedWidgets`, and `onUnmounted` calls `destroy()` on every slot in `widgetSlots`.
- **C9** [code] The fireworks slot mounts with `{ silent: Boolean(props.demo) }`.
- **C10** [code] The Chat Makes Art slot's `onMount` calls `setSample(chatArtSample)` when `props.sample || props.demo`; its `update` calls `setState(chatArt)`.
- **C11** [code] The duck pond slot's `update` calls `setPond(duckPond)`; the globe slot's `update` calls `update()` with `pinsFromData(data.value)`, or `[]` without data.
- **C12** [code] The Plinko slot's `onMount` calls `sampleFeed?.burst(SAMPLE_BURST)` once per mounted board. Before, it was called once per sync in which any board mounted; the two differ only for a template with two boards.
- **C13** [code] `templateUsesGlobe`, `templateUsesPlinko`, `templateUsesDuckPond` and `templateUsesChatArt` remain, and are still read by the checkin re-syncs, the chat-socket condition, the pond and art payload setup, and the presence-channel joins.
- **C14** [test] `OverlayRenderer.widgets.dom.test.ts` mounts the real renderer with all six widget modules faked and asserts: each mounts once into its placeholder; no module loads for a template without the tags; all six survive 20 re-renders with their drawn child intact; all six are destroyed on unmount; a snow placeholder behind `[[[if]]]` is destroyed when the condition turns false and mounted anew when it turns true.
- **C15** [test] The same file asserts the globe gets `update`, the pond gets `setPond` after `.duck.updated`, the art stage gets `setState` after `.chat_art.updated` and no `setSample` in a real overlay, a `!drop` chat line becomes one `drop` and a CLEARMSG one `moderate`, a real overlay joins `duck-pond.1234` and `chat-art.1234`, a product demo joins neither, mounts fireworks with `silent: true`, gives the art stage a sample and plays a preview scene's fireworks rehearsal and art round, and an `.alert.triggered` broadcast renders in `.alert-content`.
- **C16** [test] `widgetSlot.dom.test.ts` asserts C1 to C4: no load before the first sync, one load for two syncs, `onMount` once and `update` on every sync, removal and new mounts, destroy, the warning and the retry, and no mount without a container.
- **C17** [unverified] Against the renderer before either commit, all ten tests in C14 and C15 passed; five deliberate breaks of that renderer (the guard's snow attribute, the pond's unmount, the Plinko drop, silent fireworks, presence joined in demos) each failed exactly one of them.
- **C18** [unverified] Against the final renderer, four deliberate breaks (guard always true, no unmount destroy, no art sample, the pond left out of `widgetSlots`) each failed at least one of them.
- **C19** [unverified] On the local dev build, every widget mounted a canvas in its placeholder: Chat Makes Art and fireworks in their product demo frames, snow, the duck pond, Plinko and the checkin globe in their product designers; the Plinko designer's sample chat dropped and scored balls.

### Unchanged
- The six tag modules (`globeTag.ts`, `plinkoTag.ts`, `snowTag.ts`, `fireworksTag.ts`, `duckPondTag.ts`, `chatArtTag.ts`) and the six widget modules are not in the diff.
- `handleDuckUpdated()` and `handleChatArtUpdated()` keep their bodies, including the `props.sample` early return.

### Risk
A widget whose placeholder selector is not on `widgetSlots` would be wiped by the next re-render; the
list is now the only place the guard learns about a widget.
