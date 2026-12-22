## OL-2612-033 - refactor(overlay): alerts move out of the renderer into useOverlayAlerts; two alert fixes

**Shipped:** 2026-12-22
**Commits:** one, `git log --grep=OL-2612-033`.

### Surface
- `resources/js/composables/useOverlayAlerts.ts` - new file: `useOverlayAlerts()`, `OverlayAlertsOptions`, and the alert code moved from the renderer (`AlertData`, `QueuedAlert`, `HTML_SAFE_ALERT_FIELDS`, `escapeRegex`, `PendingTtsEntry`, `PENDING_TTS_MAX_AGE_MS`, the preload maps, `alertSources`, `currentAlert`, `alertQueue`, `compiledAlertHtml` and its morphdom `watchEffect`, `showAlert`, `dismissAlert`, `injectAlertStyle`, `injectAlertHead`, `warmAlertHeadStylesheets`, `fetchAlertSource`, `injectAlertCompiledStyle`, `handleAlertTriggered`, `playAlertSound`, `installAudioPreloadLinks`, the TTS functions), plus new `destroy()` and `loadPayload()`
- `resources/js/components/OverlayRenderer.vue` - the same code removed; `useOverlayAlerts()` called beside `alertContainer`; the mount-time alert lines replaced by `alerts.loadPayload(json)`; `alertQueue.clear()` in `onUnmounted` replaced by `alerts.destroy()`; the `.alert.triggered` and `.tts.ready` listeners point at `alerts.*`; the `alertQueue` and `alertSources` imports removed
- `resources/js/components/OverlayRenderer.alerts.dom.test.ts` - new file

### Claims
- **C1** [code] Inside `useOverlayAlerts()` the moved code differs from the removed renderer code only in these names: `userLocale.value` -> `locale.value`, `alertContainer.value` -> `container.value`, `getNodeKey: getMorphNodeKey` -> `getNodeKey`, `eventStore.clearOverlayTriggers()` -> `onDismiss()`, `props.token` -> `token`, `props.slug` -> `slug`, `loadEmoteParser()` -> `emotes.load()`, `emoteParser.parseEmotes(` -> `emotes.parse(`; and in C5 and C6.
- **C2** [code] The renderer passes `slug: props.slug`, `token: props.token`, `locale: userLocale`, `data`, `container: alertContainer`, `getNodeKey: getMorphNodeKey`, `emotes: { load: loadEmoteParser, parse: emoteParser.parseEmotes }` and `onDismiss: () => eventStore.clearOverlayTriggers()`.
- **C3** [code] `loadPayload(json)` sets `alertCssPreload`, `alertSoundPreload`, calls `installAudioPreloadLinks`, sets `alertSources` from `toAlertSourceMap(json.alert_sources)` and calls `warmAlertHeadStylesheets`, the five lines it replaces in the renderer's `onMounted`, at the same point.
- **C4** [code] The renderer listens with `alerts.handleAlertTriggered` on `.alert.triggered` and `alerts.handleTtsAudioReady` on `.tts.ready`, and reads `currentAlert` from `alerts.currentAlert`.
- **C5** [code] `showAlert()` calls `injectAlertStyle(alertData.css)` unconditionally, and `injectAlertStyle()` removes `#alert-style` and returns without adding one when the string is empty. Before, `injectAlertStyle()` was called only when `alertData.css` was truthy, so an alert without CSS kept the previous alert's `#alert-style`.
- **C6** [code] `destroy()` clears `alertQueue`, empties `pendingTts`, clears `ttsPendingTimer`, and pauses and drops `alertSoundPlayer` and `ttsAudioPlayer`; `onUnmounted` calls it. Before, `onUnmounted` called only `alertQueue.clear()`.
- **C7** [test] `OverlayRenderer.alerts.dom.test.ts` mounts the real renderer with fetch, Echo and `Audio` faked and asserts: the rendered alert, `#alert-compiled-style` before `#alert-style`, the `[data-alert-head]` link; an ordinary tag encoded and `event.message.text` not encoded again; an alert targeted elsewhere ignored and one targeted here shown; two alerts shown in turn; each sound played when its alert shows; a voice held while its alert waits and played after `tts_delay_ms`; a voice targeted elsewhere ignored; an alert with `source_omitted` fetched from the alert-source endpoint with slug and token and rendered with the fetched compiled CSS.
- **C8** [test] The same file asserts C5 (no `#alert-style` after an alert without CSS follows one with it) and C6 (after unmount no fake player is left unpaused, and a voice waiting for its delay does not play).
- **C9** [unverified] Against the renderer before this change the eight tests in C7 passed, and six deliberate breaks of that renderer each failed exactly one of them. The two tests in C8 were written after the move and failed against the moved code before C5 and C6 were applied.
- **C10** [unverified] Against the final code, deliberate breaks of each part of C5 and C6 (empty-string return, timer clear, each player's pause) each failed one test, as did three breaks of moved code (alert targeting, `markTtsShown` on show, the HTML-safe pre-pass).
- **C11** [unverified] On the local dev build, two alerts handed to `alerts.handleAlertTriggered` in the Follower Bowling demo frame showed in turn about 500 ms apart with their CSS applied, each sound played as its alert appeared, and the second alert's voice played 100 ms after it showed. This was before C5 and C6.

### Unchanged
- `utils/alertQueue.ts` and `utils/alertSources.ts` are not in the diff.
- A newer voice still cancels a voice waiting for its delay (`scheduleTts()`).
- An alert's compiled CSS was already removed on every alert (`injectAlertCompiledStyle()`).
