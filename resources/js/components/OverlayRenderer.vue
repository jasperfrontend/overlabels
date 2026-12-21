<template>
  <!-- Health Status Banner -->
  <div v-if="health.hasError.value || health.isRetrying.value" class="overlay-health-banner">
    <div class="overlay-health-banner__inner">
      <div class="overlay-health-banner__icon">!</div>
      <div class="overlay-health-banner__text">
        <div class="overlay-health-banner__message">{{ health.statusMessage.value }}</div>
        <div v-if="health.willAutoReload.value" class="overlay-health-banner__reload">Auto-reloading in {{ health.autoReloadIn.value }}s...</div>
        <div v-else-if="health.isRetrying.value && health.retryCountdown.value > 0" class="overlay-health-banner__retry">
          Next retry in {{ health.retryCountdown.value }}s...
        </div>
      </div>
    </div>
  </div>

  <div v-if="error" class="error">{{ error }}</div>

  <!-- Static Overlay Content -->
  <!-- Rendered via morphdom so existing DOM nodes are preserved across data updates.
       Give repeated elements a [[[choice.id]]] (or similar stable value) in data-key
       to unlock CSS transitions on foreach-rendered children. -->
  <div v-else ref="staticContainer" class="overlay-static-root" />

  <!-- Dynamic Alert Overlay -->
  <!-- Alert contents are morphed too, so live-updating alerts (e.g. poll.progress
       firing alert.triggered repeatedly) reuse data-key'd children instead of
       replacing them on every payload. -->
  <div v-if="!error && currentAlert" class="alert-overlay">
    <div ref="alertContainer" class="alert-content" :id="`alert-content-${currentAlert.timestamp}`" />
  </div>
</template>

<script setup lang="ts">
import { ref, shallowRef, computed, toRaw, watch, watchEffect, onMounted, onUnmounted } from 'vue';
import morphdom from 'morphdom';
import { useEventSub } from '@/composables/useEventSub';
import { useEventsStore } from '@/stores/overlayState';
import { useEventHandler } from '@/composables/useEventHandler';
import { useConditionalTemplates } from '@/composables/useConditionalTemplates';
import { useOverlayHealth } from '@/composables/useOverlayHealth';
import { useEmoteParser } from '@/composables/useEmoteParser';
import { useTwitchChat } from '@/composables/useTwitchChat';
import { type BadgeManifest, EMPTY_BADGE_MANIFEST, badgeImages, toBadgeManifest } from '@/utils/badgeRenderer';
import { toChatFilters } from '@/utils/chatFilters';
import { createAlertQueue } from '@/utils/alertQueue';
import { type AlertSource, type AlertSourceMap, headStylesheetHrefs, planAlertSource, toAlertSource, toAlertSourceMap } from '@/utils/alertSources';
import { redactedHtml, toRedactCommand } from '@/utils/chatRedact';
import type { ChatSampleFeed } from '@/utils/chatSample';
import { expandScene } from '@/utils/previewScene';
import { withChatSlots } from '@/utils/chatSlots';
import { withEmoteSlots } from '@/utils/emoteSlots';
import { DEFAULT_CHECKINS_WINDOW, clampCheckinsWindow, pinsFromData, toPin, upsertPin, withCheckinSlots } from '@/utils/checkinSlots';
import type { CheckinPin } from '@/utils/checkinSlots';
import {
  DEFAULT_TOWER_WINDOW,
  TOPPLE_HOLD_MS,
  appendBlock,
  blocksFromData,
  clampTowerWindow,
  toBlock,
  toppleSlots,
  toppleSlotsFromData,
  withTowerSlots,
} from '@/utils/towerSlots';
import { GLOBE_SELECTOR, replaceGlobeTags, sourceUsesGlobe } from '@/globe/globeTag';
import type { GlobeInstance } from '@/globe/checkinGlobe';
import { DEFAULT_PLINKO_COMMAND, isDropCommand, PLINKO_SELECTOR, replacePlinkoTags, sourceUsesPlinko } from '@/plinko/plinkoTag';
import type { PlinkoInstance } from '@/plinko/plinkoBoard';
import { replaceSnowTags, SNOW_SELECTOR, sourceUsesSnow } from '@/snow/snowTag';
import type { SnowInstance } from '@/snow/snowScene';
import { FIREWORKS_SELECTOR, replaceFireworksTags, sourceUsesFireworks } from '@/fireworks/fireworksTag';
import type { FireworksInstance } from '@/fireworks/fireworksShow';
import { DUCK_POND_SELECTOR, replaceDuckPondTags, sourceUsesDuckPond } from '@/ducks/duckPondTag';
import { applyDuckUpdate, EMPTY_POND, pondFromPayload } from '@/ducks/duckPondState';
import { SAMPLE_DUCKS_DEFAULT, sampleDuckPond, stepSampleGame } from '@/ducks/duckSample';
import type { PondState } from '@/ducks/duckPondState';
import type { DuckPondInstance } from '@/ducks/duckPond';
import { CHAT_ART_SELECTOR, replaceChatArtTags, sourceUsesChatArt } from '@/chatArt/chatArtTag';
import { applyArtUpdate, artFromPayload, EMPTY_ART, type ChatArtState } from '@/chatArt/chatArtState';
import { sampleRound } from '@/chatArt/chatArtSample';
import type { ChatArtInstance } from '@/chatArt/chatArtStage';
import type { ChatMessage } from '@/utils/ircParser';
import { useExpressionEngine } from '@/composables/useExpressionEngine';
import { useCssCustomProperties } from '@/composables/useCssCustomProperties';
import { EVENT_RULES } from '@/composables/useTwitchEventRules';
import { compileCssBindings, replaceTagsWithFormatting } from '@/utils/tagParser';
import { createTemplateMemo } from '@/utils/templateMemo';
import { listItemValues } from '@/utils/listItems';

// Canonical set of tag names declared by EVENT_RULES. These are the "twitch"
// (t.*) values exposed to the expression engine; other bare-keyed snapshot
// values in data.value stay where they are.
const TWITCH_TAG_NAMES: ReadonlySet<string> = (() => {
  const names = new Set<string>();
  for (const rules of Object.values(EVENT_RULES)) {
    for (const rule of rules) {
      if (rule && typeof rule.tag === 'string') names.add(rule.tag);
    }
  }
  return names;
})();

interface AlertData {
  head: string;
  html: string;
  css: string;
  compiledCss: string;
  data: Record<string, any>;
  duration: number;
  timestamp: number;
}

let lastUpdate = 0;
const MIN_INTERVAL = 16; // ~ 60fps

function bump() {
  const now = performance.now();
  if (now - lastUpdate < MIN_INTERVAL) return;
  lastUpdate = now;
  // trigger a benign write-action to keep computed re-evaluations sane
  data.value = { ...data.value };
}

const props = defineProps<{
  slug: string;
  token: string;
  // Generated chat instead of the channel's own, for the chat designer. See
  // startSampleChat() - the socket is never opened in this mode.
  sample?: boolean;
  // A product slug: the public product demo (homepage and product pages).
  // The payload is built from the product's own recipe with sample values
  // (/api/overlay/demo/{product}), so there is no token, no account and no
  // socket; the framing page plays the designer's scenes into it. Always
  // comes with `sample`, which is what lets those scenes in.
  demo?: string;
}>();

const head = ref<string | null>(null);
const rawHtml = ref<string>('');
const css = ref<string>('');
const compiledCssRaw = ref<string>('');
// Alert template compiled CSS preload: { slug: compiled_css }. Populated once
// on overlay mount; consulted when alerts fire so the WebSocket payload can
// carry a slug reference instead of a (potentially chonky) CSS blob per event.
const alertCssPreload = ref<Record<string, string>>({});
// Alert sound URL preload: { slug: url }. Populated once on overlay mount so
// we can emit <link rel="preload" as="audio"> + per-origin <link rel="preconnect">
// tags up front. Tested empirically as ~1s faster first-play vs. instantiating
// Audio() lazily on alert dispatch.
const alertSoundPreload = ref<Record<string, string>>({});
// Alert template sources (head, html, css + version), keyed by slug. Loaded
// at mount for every alert that can fire here, kept current from broadcasts
// and fetches. Not reactive: only read at fire time. See utils/alertSources.
let alertSources: AlertSourceMap = {};
// The overlay's data, shared by every product on it. A shallowRef: a change
// reaches the screen ONLY by replacing the whole object
// (`data.value = { ...data.value, key: value }`), never by editing it in place.
// The expression engine and the template memo (utils/templateMemo) rely on
// that too, to tell what changed. A deep ref made every one of those copies
// read each key through Vue's tracking proxy (OL-2612-031).
const data = shallowRef<Record<string, any>>();
const userLocale = ref<string>('en-US');
const error = ref('');
const templateTags = ref<string[]>([]);
const eventStore = useEventsStore();
const eventHandler = useEventHandler();
const { processTemplate } = useConditionalTemplates();
const health = useOverlayHealth();
const emoteParser = useEmoteParser();
const expressionEngine = useExpressionEngine(data);
const cssApplier = useCssCustomProperties();
const twitchChat = useTwitchChat();
// The checkins foreach cap, from the render payload. The window is
// client-enforced from the first broadcast onward (checkins.updated carries
// one pin, never the window), so the cap has to live here.
const checkinsWindow = ref<number>(DEFAULT_CHECKINS_WINDOW);
// The tower window, same arrangement: tower.updated carries one block, so
// the top-of-tower trim happens here.
const towerWindow = ref<number>(DEFAULT_TOWER_WINDOW);

/**
 * Does this template render chat at all?
 *
 * Gating the connection on the template source, rather than joining for every
 * overlay, keeps a WebSocket from sitting open for an entire stream in an OBS
 * source that never displays a message. Matches how the emote library is now
 * loaded only when something asks for it.
 */
const templateUsesChat = computed(() => {
  const source = `${rawHtml.value ?? ''}\n${css.value ?? ''}`;
  // The emotes loop is chat too: it is fed by the same socket, so a template
  // that only ever draws emotes still has to join the channel.
  return /\[\[\[foreach:\s*(chat|emotes)\s+as\s/.test(source) || /\[\[\[(chat|emotes)\.count\b/.test(source);
});

/**
 * Does this template render badge ARTWORK?
 *
 * Separate from templateUsesChat because most chat templates want
 * `[[[msg.badges]]]` for CSS classes and nothing more. Those must not pay for
 * a badge manifest they never draw - the same discipline as the emote library.
 *
 * Matches the field name rather than the loop alias, since the alias is
 * whatever the author called it (`msg`, `m`, `line`).
 */
const templateUsesBadgeArt = computed(() => {
  const source = `${rawHtml.value ?? ''}\n${css.value ?? ''}`;
  return /\[\[\[[\w]+\.badge_images\b/.test(source);
});

/**
 * Does this template embed the 3D checkin globe? Gates both the literal
 * placeholder pre-pass in compiledHtml and the lazy three.js chunk - the
 * same source-gating discipline as chat and badge art above.
 */
const templateUsesGlobe = computed(() => sourceUsesGlobe(rawHtml.value ?? ''));

/**
 * Does this template embed the Plinko board? Gates the placeholder pre-pass,
 * the lazy board chunk, and joining chat: the board is fed by `!drop`
 * messages read straight from Twitch, like the chat feed.
 */
const templateUsesPlinko = computed(() => sourceUsesPlinko(rawHtml.value ?? ''));

/**
 * Does this template embed the snowfall? Gates the placeholder pre-pass and
 * the lazy three.js snow chunk. Snow reads nothing from chat or the server.
 */
const templateUsesSnow = computed(() => sourceUsesSnow(rawHtml.value ?? ''));

/**
 * Does this template embed the fireworks show? Gates the placeholder pre-pass
 * and the lazy fireworks chunk. Like the snow it reads nothing from chat or
 * the server.
 */
const templateUsesFireworks = computed(() => sourceUsesFireworks(rawHtml.value ?? ''));

/**
 * Does this template draw a Duck'n Quack pond? Gates the placeholder pre-pass
 * and the lazy three.js pond chunk. The pond is a consumer: the server sends
 * the ducks (render payload, then duck.updated deltas) and decides everything.
 */
const templateUsesDuckPond = computed(() => sourceUsesDuckPond(rawHtml.value ?? ''));

/**
 * Does this template draw Chat Makes Art? Gates the placeholder pre-pass and
 * the lazy canvas chunk. Like the pond, a consumer: the server sends the round
 * (render payload, then chat_art.updated) and decides everything.
 */
const templateUsesChatArt = computed(() => sourceUsesChatArt(rawHtml.value ?? ''));

/**
 * The chat designer's sample feed.
 *
 * Non-null only when the overlay was loaded with `?chat=sample`, and the module
 * it comes from is imported dynamically, so an ordinary overlay in OBS neither
 * downloads the fixtures nor installs the listener. Same discipline as the
 * emote library and the badge manifest: an overlay pays for nothing it does not
 * show.
 *
 * Lines go in through `injectRawLine`, the same door the dev hose uses, so a
 * preview exercises the real parser, the real filters and the real window.
 */
let sampleFeed: ChatSampleFeed | null = null;

/** Enough messages that a look can be judged the instant the designer opens. */
const SAMPLE_BURST = 14;

/**
 * Rate, burst and clear, driven by the page that framed us.
 *
 * Only the framing window is listened to. There is nothing here worth reaching
 * for regardless - the feed is invented chat in one browser that never leaves
 * it - but a listener that answers anyone is a habit worth not forming.
 */
function handleSampleMessage(event: MessageEvent): void {
  if (event.source !== window.parent || !sampleFeed) return;

  const payload = event.data as { ol?: string; rate?: number; burst?: number; clear?: boolean } | null;
  if (!payload || payload.ol !== 'chat-sample') return;

  if (payload.clear) sampleFeed.clear();
  if (typeof payload.burst === 'number') sampleFeed.burst(payload.burst);
  if (typeof payload.rate === 'number') sampleFeed.setRate(payload.rate);
}

/**
 * A dead token in sample mode is the designer's to fix, not this frame's.
 *
 * The token is in the URL fragment this frame was loaded with, so reloading
 * ourselves retries the same dead token forever - which is what happened when
 * a second browser session opened the designer and its previewToken() swept
 * this one. Only a render of the designer page mints a fresh token, so the
 * frame cancels the auto-reload the health composable scheduled and tells the
 * page instead (design.vue recoverPreview). An overlay in OBS keeps the reload:
 * there is nobody above it to ask.
 */
watch(health.status, (status) => {
  if (status !== 'auth_error' || !props.sample || window.parent === window) return;

  health.cancelAutoReload();
  window.parent.postMessage({ ol: 'chat-sample', expired: true }, '*');
});

async function startSampleChat(): Promise<void> {
  const { createChatSampleFeed } = await import('@/utils/chatSample');

  // A Plinko board in the template turns half the sample chat into drops.
  sampleFeed = createChatSampleFeed(twitchChat, {}, { command: () => (templateUsesPlinko.value ? `!${plinkoCommand.value}` : null) });
  // A burst before any rate is set, so the designer opens onto a full feed
  // rather than an empty box filling up one message at a time.
  sampleFeed.burst(SAMPLE_BURST);
  window.addEventListener('message', handleSampleMessage);

  // The feed only exists after the render payload and a dynamic import, which
  // is well after the frame fired `load`. Without this the designer would have
  // to guess when its first message would be heard; instead it waits to be
  // told, and replies with whatever the rate is by then.
  if (window.parent !== window) {
    window.parent.postMessage({ ol: 'chat-sample', ready: true }, '*');
  }
}

/**
 * Render one chat message to safe HTML for the `chat.N.html` slot.
 *
 * Reuses the alert emote pipeline rather than growing a second one, so Twitch,
 * 7TV, BTTV and FFZ emotes all work in chat the moment they work in an alert.
 * `parseEmotes` entity-escapes the chatter's text BEFORE inserting any `<img>`,
 * which is the guarantee that makes the unescaped slot safe to render.
 *
 * Twitch emote positions ride along from the IRC `emotes` tag, which is more
 * accurate than code-matching: it cannot false-positive on a word that merely
 * contains an emote name.
 */
/**
 * Emote library loading, in two speeds.
 *
 * Nothing needs this library at mount. An alert fires minutes or hours into a
 * stream, and a chat message rendered plain for one flush is invisible because
 * the slots rebuild when the library becomes ready. So the mount path SCHEDULES
 * the load for idle time rather than racing the overlay's own first paint,
 * while anything that needs it right now starts it immediately.
 *
 * Both are idempotent, because the server-side preload hint is only a hint: an
 * alert template edited to use `event.message.text` after this overlay mounted
 * is not in `alerts_need_emotes`, and the alert path picks it up instead.
 */
let emoteLoadStarted = false;
let emoteIdleHandle: number | null = null;

function loadEmoteParser(): void {
  if (emoteLoadStarted || !userId.value) return;
  emoteLoadStarted = true;

  if (emoteIdleHandle !== null) {
    if (typeof cancelIdleCallback === 'function') cancelIdleCallback(emoteIdleHandle);
    emoteIdleHandle = null;
  }

  emoteParser.initialize(Number(userId.value)).catch(() => {
    console.warn('[OverlayRenderer] Emote parser failed to initialize');
  });
}

function scheduleEmoteParser(): void {
  if (emoteLoadStarted || emoteIdleHandle !== null) return;

  // The timeout is a ceiling, not a target: it guarantees the load happens even
  // on an overlay that never goes idle, which a busy animated one might not.
  if (typeof requestIdleCallback === 'function') {
    emoteIdleHandle = requestIdleCallback(
      () => {
        emoteIdleHandle = null;
        loadEmoteParser();
      },
      { timeout: 2000 },
    );
  } else {
    setTimeout(loadEmoteParser, 500);
  }
}

function chatMessageHtml(m: ChatMessage): string {
  // No emote parsing for a redacted message: a third-party emote is matched
  // by its code, and an image would give the message away.
  if (m.redacted) return redactedHtml(m.text);
  return emoteParser.parseEmotes(m.text, m.emotes.length ? JSON.stringify(m.emotes) : undefined);
}

/**
 * Load the Redacted font and the one rule that uses it, once, when the
 * streamer has the redact command on. `display=block` hides the text while
 * the font loads instead of showing it in a fallback face - the one thing
 * this feature must never do is flash a hidden message in plain letters.
 */
function loadRedactedFont(): void {
  if (document.getElementById('ol-redacted-font')) return;

  const link = document.createElement('link');
  link.id = 'ol-redacted-font';
  link.rel = 'stylesheet';
  link.href = `${WEBFONT_HOST}/css?family=redacted:400&display=block`;
  document.head.appendChild(link);

  const style = document.createElement('style');
  style.id = 'ol-redacted-style';
  style.textContent = ".ol-redacted { font-family: 'Redacted', sans-serif; font-weight: 400; font-style: normal; letter-spacing: normal; }";
  document.head.appendChild(style);
}

/**
 * Badge artwork, fetched once per overlay from our own server.
 *
 * Credentials stay server-side and the response is cached 24 h there, so this
 * is one small request per overlay load. Only fired when the template actually
 * renders badge images.
 */
const badgeManifest = ref<BadgeManifest>(EMPTY_BADGE_MANIFEST);

async function loadBadgeManifest(channelId: string): Promise<void> {
  try {
    const response = await fetch(`/api/overlay/badges/${channelId}`);
    if (!response.ok) return;
    badgeManifest.value = toBadgeManifest(await response.json());
  } catch {
    // No badge art is a fine outcome. The names are still in `msg.badges`,
    // and an overlay that throws here would lose the whole chat feed over
    // decoration.
    console.warn('[OverlayRenderer] Badge manifest failed to load');
  }
}

/** Render one message's badges for the `chat.N.badge_images` slot. */
function chatBadgeHtml(m: ChatMessage): string {
  return badgeImages(m, badgeManifest.value);
}

/**
 * Project the chat window into `chat.*` data slots whenever it changes.
 *
 * The composable already buffers, so this fires at most a few times a second
 * rather than once per message. `withChatSlots` replaces the whole `chat.*` set
 * instead of patching it, so a shrinking window cannot leave a deleted message
 * behind to reappear later.
 */
function refreshChatSlots(list: readonly ChatMessage[]): void {
  if (!data.value || typeof data.value !== 'object') return;
  data.value = withChatSlots(data.value, list, chatMessageHtml, templateUsesBadgeArt.value ? chatBadgeHtml : undefined);
}

watch(twitchChat.messages, refreshChatSlots);

/**
 * Project the emote buffer into `emotes.*` slots whenever it changes.
 *
 * The occurrences are resolved at ingest, in the composable, so this is a pure
 * projection: no emote parser call here, and nothing to rebuild when the
 * library becomes ready (see the note in useTwitchChat.flush()).
 */
watch(twitchChat.emotes, (list) => {
  if (!data.value || typeof data.value !== 'object') return;
  data.value = withEmoteSlots(data.value, list);
});

// Third-party emotes are matched by token, and only the emote library knows
// the tokens. Twitch's own emotes arrive with ids and need none of this. The
// resolver reads the parser's live state, so it starts answering the moment
// the library is ready without anything being re-registered.
twitchChat.setEmoteResolver((token) => emoteParser.emoteUrl(token));

// The badge manifest is fetched asynchronously, so the first messages of a
// stream can arrive before it lands. Rebuild once it does, exactly as the
// emote library does below, so those messages gain their badges instead of
// staying bare until they scroll out of the window.
watch(
  () => badgeManifest.value,
  () => {
    if (templateUsesBadgeArt.value) refreshChatSlots(twitchChat.messages.value);
  },
);

// The emote library loads asynchronously, so the first messages of a stream can
// arrive before it is ready and would otherwise keep their plain-text rendering
// for as long as they stay in the window. Rebuild once when it becomes ready.
watch(
  () => emoteParser.isReady.value,
  (ready) => {
    if (ready) refreshChatSlots(twitchChat.messages.value);
  },
);

// Phase 1 surgical-patching state. When fastPath is true, the user's CSS was
// rewritten at mount to reference CSS custom properties (`var(--ol-...)`) for
// every [[[tag]]] occurrence. The <style> element is injected once and never
// re-built; tag updates write properties via cssApplier.applyAll(). When
// false, we fall back to the legacy compiledCss computed + injectStyle watcher
// path (CSS contains conditionals or foreach blocks that need text-level
// substitution).
const cssOnFastPath = ref(false);
const cssCompiledStatic = ref<string>('');

// Stream live state — Twitch source controls are muted when offline
const streamLive = ref(false);

// Timer control state — keyed by control key (not c:key)
const timerStates = ref<Record<string, any>>({});
const timerIntervals: Record<string, number> = {};

// Random control state — keyed by control key (not c:key)
const randomConfigs = ref<Record<string, { min: number; max: number }>>({});
const randomIntervals: Record<string, number> = {};

function randomInt(min: number, max: number): number {
  if (min > max) [min, max] = [max, min];
  return Math.floor(Math.random() * (max - min + 1)) + min;
}

function startRandomTick(key: string, config: { min: number; max: number; interval?: number }) {
  stopRandomTick(key);
  randomConfigs.value[key] = config;

  // Write an initial random value immediately
  if (data.value) {
    data.value = { ...data.value, [`c:${key}`]: String(randomInt(config.min, config.max)) };
  }

  const interval = Math.max(100, config.interval ?? 1000);
  randomIntervals[key] = window.setInterval(() => {
    if (!data.value) return;
    const cfg = randomConfigs.value[key];
    if (!cfg) return;
    data.value = { ...data.value, [`c:${key}`]: String(randomInt(cfg.min, cfg.max)) };
  }, interval);
}

function stopRandomTick(key: string) {
  if (randomIntervals[key]) {
    clearInterval(randomIntervals[key]);
    delete randomIntervals[key];
  }
  delete randomConfigs.value[key];
}

function computeTimerSeconds(state: any): number {
  const mode = state.mode ?? 'countup';
  const base = Number(state.base_seconds ?? 0);
  const offset = Number(state.offset_seconds ?? 0);
  const running = Boolean(state.running ?? false);
  const startedAt = state.started_at ? new Date(state.started_at).getTime() : null;

  if (mode === 'countto') {
    const target = state.target_datetime ? new Date(state.target_datetime).getTime() : null;
    if (!target) return 0;
    return Math.max(0, Math.floor((target - Date.now()) / 1000));
  }

  let elapsed = offset;
  if (running && startedAt) {
    elapsed = offset + Math.floor((Date.now() - startedAt) / 1000);
  }

  return mode === 'countdown' ? Math.max(0, base - elapsed) : elapsed;
}

function startTimerTick(key: string, state: any) {
  stopTimerTick(key);
  timerStates.value[key] = state;

  const runningVal = state.running || state.mode === 'countto' ? '1' : '0';

  // Write the current value immediately
  if (data.value) {
    data.value = { ...data.value, [`c:${key}`]: String(computeTimerSeconds(state)), [`c:${key}:running`]: runningVal };
  }

  if (!state.running && state.mode !== 'countto') return;

  // Ticks four times a second so a second boundary lands on time, but writes
  // only when the value moved: every write replaces data.value and re-runs
  // everything that reads it, and three ticks in four change nothing. A
  // countdown to a moment stops once it reaches 0 - it used to keep writing
  // that 0 four times a second for as long as the overlay stayed open, which
  // for a List whose expiry was months ago was forever.
  timerIntervals[key] = window.setInterval(() => {
    if (!data.value) return;
    const seconds = computeTimerSeconds(timerStates.value[key]);
    const value = String(seconds);
    if (data.value[`c:${key}`] !== value || data.value[`c:${key}:running`] !== runningVal) {
      data.value = { ...data.value, [`c:${key}`]: value, [`c:${key}:running`]: runningVal };
    }
    if (timerStates.value[key]?.mode === 'countto' && seconds <= 0) {
      clearInterval(timerIntervals[key]);
      delete timerIntervals[key];
    }
  }, 250);
}

function stopTimerTick(key: string) {
  if (timerIntervals[key]) {
    clearInterval(timerIntervals[key]);
    delete timerIntervals[key];
  }
  if (data.value) {
    data.value = { ...data.value, [`c:${key}:running`]: '0' };
  }
}

// Alert system state
const currentAlert = ref<AlertData | null>(null);

// What an alert needs to reach the screen once its turn comes. The data is
// merged when the alert ARRIVES, so a queued alert shows the event as it was.
interface QueuedAlert {
  alertSlug: string | undefined;
  data: Record<string, any>;
  duration: number;
  timestamp: number;
  soundUrl: unknown;
  alertId: string | null;
}

// Alerts take turns instead of replacing each other. See utils/alertQueue.
const alertQueue = createAlertQueue<QueuedAlert, AlertSource>({
  show: (alert, source) => {
    showAlert({
      head: source.head,
      html: source.html,
      css: source.css,
      // Compiled utility CSS is never inlined on the broadcast - it comes from
      // the preload map by slug (filled by a source fetch too). Read at show
      // time so a fetch that finished while the alert waited still counts.
      compiledCss: alert.alertSlug ? (alertCssPreload.value[alert.alertSlug] ?? '') : '',
      data: alert.data,
      duration: alert.duration,
      timestamp: alert.timestamp,
    });
    // Sound and voice belong to the moment the alert is on screen, not to
    // when it arrived - a queued alert would otherwise talk over another.
    playAlertSound(alert.soundUrl);
    if (alert.alertId) markTtsShown(alert.alertId);
  },
  hide: () => dismissAlert(),
  onDrop: (alert) => {
    if (alert.alertId) markTtsDropped(alert.alertId);
  },
});
const userId = ref<string | null>(null);

/**
 * The ONLY foreach fields rendered without entity-encoding, keyed by iterable.
 *
 * `chat.N.html` is produced by chatMessageHtml() above, which runs the chatter's
 * text through the emote parser's escape-then-markup path, so the only tags in
 * it are `<img>` elements this app generated. Bracket defusing still applies, so
 * a chatter typing a `[[[tag]]]` cannot reach the substitution pass.
 *
 * `chat.N.badge_images` is produced by badgeImages() in badgeRenderer.ts. It
 * echoes NOTHING from chat: every `src` comes from the badge manifest our own
 * server fetched from Twitch and is additionally pinned to Twitch's CDN, the
 * alt text is escaped anyway, and an unknown badge key produces no element at
 * all rather than being interpolated into the output.
 *
 * `emotes.N.html` is produced by emoteHtml() in emoteSlots.ts: one `<img>`
 * whose src this app built from an emote id (or took from the emote library's
 * own CDN link) and whose alt is the emote code, both entity-escaped anyway.
 * The chatter's text never reaches it - the occurrence list is built from
 * Twitch's emote positions and from tokens the library recognised, and the
 * markup is assembled from the emote, not the message.
 *
 * Keep this list tiny and keep every entry's producer honest. Adding a field
 * here without an escaping guarantee on the other end is an XSS hole, and it is
 * the kind that no test notices because the markup only appears when a real
 * stranger sends it.
 */
const HTML_SAFE_FOREACH_FIELDS = { chat: ['html', 'badge_images'], emotes: ['html'] } as const;

// The last HTML pass and the last CSS pass, each reused while nothing it read
// has changed. See utils/templateMemo.
const htmlPass = createTemplateMemo();
const cssPass = createTemplateMemo();

function parseSource(source: string | null | undefined, encode: boolean = true): string {
  if (!source) return '';
  if (!data.value || typeof data.value !== 'object') return source;

  const locale = userLocale.value;
  return (encode ? htmlPass : cssPass)(source, toRaw(data.value), `${locale}|${encode}`, (current) => {
    const result = processTemplate(source, current, { locale, encode, htmlSafeFields: HTML_SAFE_FOREACH_FIELDS });
    return replaceTagsWithFormatting(result, current, locale, encode);
  });
}

// The globe tag is a literal pre-pass over the AUTHORED source, before the
// block engine and tag pass - a data-driven tag cannot emit markup (values
// render HTML-encoded, absent values render ''). See globeTag.ts.
const compiledHtml = computed(() => {
  let source = rawHtml.value;
  if (templateUsesGlobe.value) source = replaceGlobeTags(source);
  if (templateUsesPlinko.value) source = replacePlinkoTags(source);
  if (templateUsesSnow.value) source = replaceSnowTags(source);
  if (templateUsesFireworks.value) source = replaceFireworksTags(source);
  if (templateUsesDuckPond.value) source = replaceDuckPondTags(source);
  if (templateUsesChatArt.value) source = replaceChatArtTags(source);
  return parseSource(source, true);
});
// On the fast path, compiledCss resolves to the statically-rewritten stylesheet
// (no `data.value` dependency), so the computed never re-runs after mount and
// the watcher fires exactly once for the initial inject. Tag updates flow
// through cssApplier.applyAll() via the watch(data, ...) hook below.
const compiledCss = computed(() => {
  if (cssOnFastPath.value) return cssCompiledStatic.value;
  return parseSource(css.value, false);
});
watch(compiledCss, (newCss) => {
  if (cssOnFastPath.value) return;
  injectStyle(newCss);
});

// Phase 1 fast-path runtime: every reassignment of data.value drives a sweep
// of the bound CSS custom properties. The applier's internal cache short-
// circuits writes for unchanged values, so high-frequency expression ticks
// only touch the DOM for properties whose formatted value actually changed.
// On the slow path this is a no-op because cssApplier has no bindings.
watch(
  data,
  (newData) => {
    cssApplier.applyAll(newData);
  },
  { flush: 'post' },
);

// Template ref for the static overlay container. morphdom patches its children
// in place rather than replacing innerHTML wholesale, so any element with a
// stable `data-key` (or `id`) survives re-renders - CSS transitions on those
// elements then have a real from-state to animate from.
const staticContainer = ref<HTMLElement | null>(null);

function getMorphNodeKey(node: Node): string | undefined {
  if (node.nodeType !== 1) return undefined;
  const el = node as Element;
  return el.getAttribute('data-key') || el.id || undefined;
}

watchEffect(
  () => {
    const html = compiledHtml.value;
    const el = staticContainer.value;
    if (!el) return;

    const template = document.createElement('div');
    template.innerHTML = html;

    morphdom(el, template, {
      childrenOnly: true,
      getNodeKey: getMorphNodeKey,
      // The globe mounts a canvas + label layer INSIDE its placeholder, while
      // the compiled HTML always contains the placeholder empty - without
      // this guard every data write would wipe the mounted globe.
      onBeforeElChildrenUpdated: (fromEl) =>
        !fromEl.hasAttribute('data-checkin-globe') &&
        !fromEl.hasAttribute('data-plinko-board') &&
        !fromEl.hasAttribute('data-snow-scene') &&
        !fromEl.hasAttribute('data-fireworks-show') &&
        !fromEl.hasAttribute('data-duck-pond') &&
        !fromEl.hasAttribute('data-chat-art'),
    });

    if (templateUsesGlobe.value) {
      syncGlobes();
    }
    if (templateUsesPlinko.value) {
      syncPlinkos();
    }
    if (templateUsesSnow.value) {
      syncSnows();
    }
    if (templateUsesFireworks.value) {
      syncFireworks();
    }
    if (templateUsesDuckPond.value) {
      syncDuckPonds();
    }
    if (templateUsesChatArt.value) {
      syncChatArts();
    }
  },
  { flush: 'post' },
);

// ── Checkin globe ────────────────────────────────────────────────────────────
// three.js only ever downloads when the template contains the globe tag (the
// emote-library discipline). Instances are keyed by their placeholder element
// so morphdom re-renders (guarded above) and template edits both stay clean.
let globeModule: typeof import('@/globe/checkinGlobe') | null = null;
let globeModuleLoading = false;
const globeInstances = new Map<HTMLElement, GlobeInstance>();

function loadGlobeModule() {
  if (globeModule || globeModuleLoading) return;
  globeModuleLoading = true;
  void import('@/globe/checkinGlobe')
    .then((mod) => {
      globeModule = mod;
      syncGlobes();
    })
    .catch((err) => {
      // A failed chunk degrades to an empty placeholder rather than killing
      // the overlay - same contract as the emote library.
      console.warn('checkin globe failed to load', err);
    })
    .finally(() => {
      globeModuleLoading = false;
    });
}

function syncGlobes() {
  if (!globeModule) {
    loadGlobeModule();
    return;
  }
  const container = staticContainer.value;
  if (!container) return;

  const pins = data.value ? pinsFromData(data.value) : [];
  const present = new Set<HTMLElement>();

  for (const el of container.querySelectorAll<HTMLElement>(GLOBE_SELECTOR)) {
    present.add(el);
    let instance = globeInstances.get(el);
    if (!instance) {
      instance = globeModule.mountCheckinGlobe(el);
      globeInstances.set(el, instance);
    }
    instance.update(pins);
  }

  for (const [el, instance] of globeInstances) {
    if (!present.has(el)) {
      instance.destroy();
      globeInstances.delete(el);
    }
  }
}

function destroyGlobes() {
  for (const instance of globeInstances.values()) {
    instance.destroy();
  }
  globeInstances.clear();
}

// ── Plinko board ─────────────────────────────────────────────────────────────
// Same arrangement as the globe: a lazy chunk, instances keyed by their
// placeholder. Drops come from the chat tap below, not from the render data.
let plinkoModule: typeof import('@/plinko/plinkoBoard') | null = null;
let plinkoModuleLoading = false;
const plinkoInstances = new Map<HTMLElement, PlinkoInstance>();

function loadPlinkoModule() {
  if (plinkoModule || plinkoModuleLoading) return;
  plinkoModuleLoading = true;
  void import('@/plinko/plinkoBoard')
    .then((mod) => {
      plinkoModule = mod;
      syncPlinkos();
    })
    .catch((err) => {
      console.warn('plinko board failed to load', err);
    })
    .finally(() => {
      plinkoModuleLoading = false;
    });
}

function syncPlinkos() {
  if (!plinkoModule) {
    loadPlinkoModule();
    return;
  }
  const container = staticContainer.value;
  if (!container) return;

  const present = new Set<HTMLElement>();
  let mounted = false;
  for (const el of container.querySelectorAll<HTMLElement>(PLINKO_SELECTOR)) {
    present.add(el);
    if (!plinkoInstances.has(el)) {
      plinkoInstances.set(el, plinkoModule.mountPlinkoBoard(el));
      mounted = true;
    }
  }
  // The sample feed's opening burst can land before the lazy board is here to
  // catch it, so a board that mounts into a running preview gets one of its own.
  if (mounted) sampleFeed?.burst(SAMPLE_BURST);
  for (const [el, instance] of plinkoInstances) {
    if (!present.has(el)) {
      instance.destroy();
      plinkoInstances.delete(el);
    }
  }
}

function destroyPlinkos() {
  for (const instance of plinkoInstances.values()) {
    instance.destroy();
  }
  plinkoInstances.clear();
}

// ── Snowfall ─────────────────────────────────────────────────────────────────
// Same arrangement as the globe and the board: a lazy chunk, instances keyed
// by their placeholder. The settings ride CSS custom properties, so nothing
// here feeds it after mount.
let snowModule: typeof import('@/snow/snowScene') | null = null;
let snowModuleLoading = false;
const snowInstances = new Map<HTMLElement, SnowInstance>();

function loadSnowModule() {
  if (snowModule || snowModuleLoading) return;
  snowModuleLoading = true;
  void import('@/snow/snowScene')
    .then((mod) => {
      snowModule = mod;
      syncSnows();
    })
    .catch((err) => {
      console.warn('snow scene failed to load', err);
    })
    .finally(() => {
      snowModuleLoading = false;
    });
}

function syncSnows() {
  if (!snowModule) {
    loadSnowModule();
    return;
  }
  const container = staticContainer.value;
  if (!container) return;

  const present = new Set<HTMLElement>();
  for (const el of container.querySelectorAll<HTMLElement>(SNOW_SELECTOR)) {
    present.add(el);
    if (!snowInstances.has(el)) snowInstances.set(el, snowModule.mountSnowScene(el));
  }
  for (const [el, instance] of snowInstances) {
    if (!present.has(el)) {
      instance.destroy();
      snowInstances.delete(el);
    }
  }
}

function destroySnows() {
  for (const instance of snowInstances.values()) {
    instance.destroy();
  }
  snowInstances.clear();
}

// ── Fireworks ────────────────────────────────────────────────────────────────
// Same arrangement as the snow: a lazy chunk, instances keyed by their
// placeholder, settings on CSS custom properties. A product demo is mounted
// silent; the designer's Midnight scene rehearses the New Year countdown.
let fireworksModule: typeof import('@/fireworks/fireworksShow') | null = null;
let fireworksModuleLoading = false;
const fireworksInstances = new Map<HTMLElement, FireworksInstance>();

function loadFireworksModule() {
  if (fireworksModule || fireworksModuleLoading) return;
  fireworksModuleLoading = true;
  void import('@/fireworks/fireworksShow')
    .then((mod) => {
      fireworksModule = mod;
      syncFireworks();
    })
    .catch((err) => {
      console.warn('fireworks show failed to load', err);
    })
    .finally(() => {
      fireworksModuleLoading = false;
    });
}

function syncFireworks() {
  if (!fireworksModule) {
    loadFireworksModule();
    return;
  }
  const container = staticContainer.value;
  if (!container) return;

  const present = new Set<HTMLElement>();
  for (const el of container.querySelectorAll<HTMLElement>(FIREWORKS_SELECTOR)) {
    present.add(el);
    if (!fireworksInstances.has(el)) fireworksInstances.set(el, fireworksModule.mountFireworksShow(el, { silent: Boolean(props.demo) }));
  }
  for (const [el, instance] of fireworksInstances) {
    if (!present.has(el)) {
      instance.destroy();
      fireworksInstances.delete(el);
    }
  }
}

function rehearseFireworks() {
  for (const instance of fireworksInstances.values()) instance.rehearse();
}

function destroyFireworks() {
  for (const instance of fireworksInstances.values()) {
    instance.destroy();
  }
  fireworksInstances.clear();
}

// ── Duck'n Quack pond ────────────────────────────────────────────────────────
// Same arrangement as the snow: a lazy chunk, instances keyed by their
// placeholder. Unlike the snow it is fed: the pond state comes from the render
// payload and duck.updated deltas, and every instance is handed the latest.
let duckPondModule: typeof import('@/ducks/duckPond') | null = null;
let duckPondModuleLoading = false;
const duckPondInstances = new Map<HTMLElement, DuckPondInstance>();
let duckPond: PondState = EMPTY_POND;

function loadDuckPondModule() {
  if (duckPondModule || duckPondModuleLoading) return;
  duckPondModuleLoading = true;
  void import('@/ducks/duckPond')
    .then((mod) => {
      duckPondModule = mod;
      syncDuckPonds();
    })
    .catch((err) => {
      console.warn('duck pond failed to load', err);
    })
    .finally(() => {
      duckPondModuleLoading = false;
    });
}

function syncDuckPonds() {
  if (!duckPondModule) {
    loadDuckPondModule();
    return;
  }
  const container = staticContainer.value;
  if (!container) return;

  const present = new Set<HTMLElement>();
  for (const el of container.querySelectorAll<HTMLElement>(DUCK_POND_SELECTOR)) {
    present.add(el);
    let instance = duckPondInstances.get(el);
    if (!instance) {
      instance = duckPondModule.mountDuckPond(el);
      duckPondInstances.set(el, instance);
    }
    instance.setPond(duckPond);
  }
  for (const [el, instance] of duckPondInstances) {
    if (!present.has(el)) {
      instance.destroy();
      duckPondInstances.delete(el);
    }
  }
}

function setDuckPond(next: PondState) {
  duckPond = next;
  for (const instance of duckPondInstances.values()) instance.setPond(next);
}

function destroyDuckPonds() {
  for (const instance of duckPondInstances.values()) {
    instance.destroy();
  }
  duckPondInstances.clear();
}

function handleDuckUpdated(event: unknown) {
  // A preview of sample ducks takes no live changes from the real pond.
  if (props.sample) return;
  setDuckPond(applyDuckUpdate(duckPond, event, Date.now() / 1000 + duckPond.clockOffset));
}

// ── Chat Makes Art ───────────────────────────────────────────────────────────
// The duck pond's arrangement: a lazy chunk, instances keyed by placeholder,
// every instance handed the latest round. In sample mode (the designer's
// preview) the instances draw made-up rounds from the clock instead.
let chatArtModule: typeof import('@/chatArt/chatArtStage') | null = null;
let chatArtModuleLoading = false;
const chatArtInstances = new Map<HTMLElement, ChatArtInstance>();
let chatArt: ChatArtState = EMPTY_ART;
let chatArtSample: (now: number) => ReturnType<typeof sampleRound> = (now) => sampleRound(now);

/** A preview scene: made-up rounds from `start`, every one flying into `formation`. */
function playChatArtSample(formation: string, start: number) {
  chatArtSample = (now) => sampleRound(now, { start, formation });
  for (const instance of chatArtInstances.values()) instance.setSample(chatArtSample);
}

function loadChatArtModule() {
  if (chatArtModule || chatArtModuleLoading) return;
  chatArtModuleLoading = true;
  void import('@/chatArt/chatArtStage')
    .then((mod) => {
      chatArtModule = mod;
      syncChatArts();
    })
    .catch((err) => {
      console.warn('chat art failed to load', err);
    })
    .finally(() => {
      chatArtModuleLoading = false;
    });
}

function syncChatArts() {
  if (!chatArtModule) {
    loadChatArtModule();
    return;
  }
  const container = staticContainer.value;
  if (!container) return;

  const present = new Set<HTMLElement>();
  for (const el of container.querySelectorAll<HTMLElement>(CHAT_ART_SELECTOR)) {
    present.add(el);
    let instance = chatArtInstances.get(el);
    if (!instance) {
      instance = chatArtModule.mountChatArt(el);
      // The designer's preview and a product demo draw made-up rounds: there
      // is no server round behind them.
      if (props.sample || props.demo) instance.setSample(chatArtSample);
      chatArtInstances.set(el, instance);
    }
    instance.setState(chatArt);
  }
  for (const [el, instance] of chatArtInstances) {
    if (!present.has(el)) {
      instance.destroy();
      chatArtInstances.delete(el);
    }
  }
}

function setChatArt(next: ChatArtState) {
  chatArt = next;
  for (const instance of chatArtInstances.values()) instance.setState(next);
}

function destroyChatArts() {
  for (const instance of chatArtInstances.values()) instance.destroy();
  chatArtInstances.clear();
}

function handleChatArtUpdated(event: unknown) {
  // The designer's preview draws sample rounds and takes no live ones.
  if (props.sample) return;
  setChatArt(applyArtUpdate(chatArt, event));
}

// The streamer's command word, from the render payload (settings.integrations.plinko).
// The default covers an older server that does not send it yet.
const plinkoCommand = ref(DEFAULT_PLINKO_COMMAND);

// Every `!<command>` in chat becomes a ball, in the order it arrived. A board
// that has not mounted yet simply misses it, like a feed that is not drawn yet.
twitchChat.onMessage((message) => {
  if (plinkoInstances.size === 0 || !isDropCommand(message.text, plinkoCommand.value)) return;
  for (const instance of plinkoInstances.values()) {
    instance.drop({ id: message.id, userId: message.userId, login: message.login, name: message.author || message.login, color: message.color });
  }
});
twitchChat.onModeration((action) => {
  for (const instance of plinkoInstances.values()) instance.moderate(action);
});

// Alert overlay gets the same treatment below, once compiledAlertHtml is
// declared (see after the alert section).
const alertContainer = ref<HTMLElement | null>(null);

/**
 * Defaults for markup the renderer generates itself, rather than the user.
 *
 * These used to be inline `style=""` attributes on every emote `<img>`, which
 * meant a template could only override them with `!important` - inline styles
 * outrank any selector. As a stylesheet rule at plain class specificity, an
 * ordinary `.overlay-emote { height: 1em }` in the template now wins, because
 * this sheet is inserted first in <head>.
 *
 * `1.5em` rather than a pixel value on purpose: it scales with the font-size of
 * whatever the emote sits in, so a feed stays proportional at any overlay
 * scale. Templates that disagree can say so in one line.
 *
 * Badges deliberately have no rule here. They ship class-only (`ol-badge`) and
 * the help page tells authors to size them, which is the same freedom this
 * change gives emotes.
 */
const BASE_OVERLAY_CSS = `.overlay-emote {
  display: inline;
  vertical-align: middle;
  height: 1.5em;
}`;

/**
 * Inserted FIRST in <head> so every later sheet - compiled utilities, and the
 * template's own CSS - beats it at equal specificity. Order is the whole
 * mechanism here, so do not switch this to appendChild.
 */
function injectBaseStyle() {
  if (document.getElementById('overlay-base-style')) return;

  const style = document.createElement('style');
  style.id = 'overlay-base-style';
  style.textContent = BASE_OVERLAY_CSS;
  document.head.insertBefore(style, document.head.firstChild);
}

function injectStyle(styleString: string) {
  const existing = document.getElementById('overlay-style');
  if (existing) existing.remove();

  const style = document.createElement('style');
  style.id = 'overlay-style';
  style.textContent = styleString;
  document.head.appendChild(style);
}

// Utility CSS (Tailwind-compatible, compiled from the template's class usage)
// is injected before the user's own `css` so user-authored rules can override
// the generated utilities when they clash.
function injectCompiledStyle(styleString: string) {
  const existing = document.getElementById('overlay-compiled-style');
  if (existing) existing.remove();
  if (!styleString) return;

  const style = document.createElement('style');
  style.id = 'overlay-compiled-style';
  style.textContent = styleString;
  const userStyle = document.getElementById('overlay-style');
  if (userStyle && userStyle.parentNode) {
    userStyle.parentNode.insertBefore(style, userStyle);
  } else {
    document.head.appendChild(style);
  }
}

function injectHead(headString: string | null) {
  if (!headString) return;

  // Parse the head HTML string to extract individual elements
  const parser = new DOMParser();
  const doc = parser.parseFromString(`<head>${headString}</head>`, 'text/html');
  const headElements = doc.head.children;

  // Remove any previously injected custom head elements
  document.querySelectorAll('[data-overlay-head]').forEach((el) => el.remove());

  // Inject each element from the template head into the actual document head
  Array.from(headElements).forEach((element) => {
    const clonedElement = element.cloneNode(true) as Element;
    clonedElement.setAttribute('data-overlay-head', 'true');
    document.head.appendChild(clonedElement);
  });
}

// Controls whose value is a font family the overlay loads itself, from the
// render payload. See syncWebfontLink().
const webfontControls = ref<string[]>([]);

// Bunny Fonts, not Google: same catalogue, no third-party tracking, and the
// app itself already serves its own type from there.
const WEBFONT_HOST = 'https://fonts.bunny.net';

// Regular and bold. Bunny serves whichever of the two a family has and ignores
// the other, and the catalogue drops the two families that have neither, so
// this pair is valid for every family the picker can offer.
const WEBFONT_WEIGHTS = '400,700';

/**
 * Keep one <link> per font control in step with that control's value.
 *
 * The head is injected once at load and never again, so an overlay whose font
 * is a control cannot get its family from a <link> written into the head - that
 * is what used to cap the chat overlay at the six families it shipped with.
 * This owns a link per control key instead, rewriting it whenever the value
 * changes, which is what makes a font change land in OBS like every other knob.
 *
 * The URL is derived here rather than sent, because the slug is the family name
 * lowercased with spaces hyphenated for every family in the catalogue - a rule
 * `fonts:sync-bunny` refuses to write a catalogue that breaks. So the payload
 * carries keys only and control.updated needs no new field.
 *
 * The value reaching a URL is why the write side validates against the
 * catalogue; belt and braces, anything but letters, digits and single spaces is
 * refused here too, since family names contain nothing else.
 */
function syncWebfontLink(key: string, family: unknown): HTMLLinkElement | null {
  const id = `ol-webfont-${key}`;
  const existing = document.getElementById(id);
  const name = typeof family === 'string' ? family.trim() : '';

  if (!name || !/^[A-Za-z0-9]+(?: [A-Za-z0-9]+)*$/.test(name)) {
    existing?.remove();
    return null;
  }

  const href = `${WEBFONT_HOST}/css?family=${name.toLowerCase().replace(/ /g, '-')}:${WEBFONT_WEIGHTS}&display=swap`;

  if (existing instanceof HTMLLinkElement) {
    // Rewriting href on the existing element rather than swapping elements:
    // the old face stays painted until the new one arrives, so a font change
    // never flashes the fallback on stream.
    if (existing.href === href) return null;
    existing.href = href;
    return existing;
  }

  const link = document.createElement('link');
  link.id = id;
  link.rel = 'stylesheet';
  link.href = href;
  document.head.appendChild(link);
  return link;
}

/**
 * Tell the chat designer a control has landed in the frame.
 *
 * Only in sample mode and only when framed, so an overlay in OBS posts
 * nothing. The designer veils the preview from the moment a write is confirmed
 * until every key it wrote has been reported here: thirteen broadcasts from one
 * preset arrive staggered over a few seconds, and watching a look restructure
 * itself piece by piece reads as broken. A font change is reported once its
 * stylesheet has loaded or failed, because the family name landing in the CSS
 * variable is not the face being painted.
 */
function reportApplied(key: string, fontLink: HTMLLinkElement | null): void {
  if (!props.sample || window.parent === window) return;

  const post = () => window.parent.postMessage({ ol: 'chat-sample', applied: key }, '*');

  if (!fontLink) {
    post();
    return;
  }

  fontLink.addEventListener('load', post, { once: true });
  fontLink.addEventListener('error', post, { once: true });
}

// Fields whose values arrive as already-safe HTML (encoded user text + parser-
// generated <img> emote tags from useEmoteParser). Pre-substituted before the
// regular tag pass so they are NOT re-encoded; the emote parser is responsible
// for encoding any donor-supplied chars before adding emote img markup.
const HTML_SAFE_ALERT_FIELDS = ['event.message.text', 'event.user_input'] as const;

function escapeRegex(s: string): string {
  return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

// Alert rendering system
const compiledAlertHtml = computed(() => {
  if (!currentAlert.value) return '';

  let html = currentAlert.value.html;
  const alertData = currentAlert.value.data;

  if (!alertData || typeof alertData !== 'object') {
    return replaceTagsWithFormatting(html, {}, userLocale.value);
  }

  // Process conditional logic first (operates on raw alertData so [[[if:...]]]
  // can branch on the original values).
  html = processTemplate(html, alertData, { locale: userLocale.value, encode: true });

  // Pre-substitute html-safe fields (emote-parsed) so they bypass encoding,
  // then strip them from the data passed to the encoded substitution pass.
  const dataForEncodedPass: Record<string, any> = { ...alertData };
  for (const field of HTML_SAFE_ALERT_FIELDS) {
    const safeHtml = alertData[field];
    if (typeof safeHtml !== 'string') continue;
    const tagPattern = new RegExp(`\\[\\[\\[${escapeRegex(field)}\\]\\]\\]`, 'g');
    html = html.replace(tagPattern, safeHtml);
    delete dataForEncodedPass[field];
  }

  html = replaceTagsWithFormatting(html, dataForEncodedPass, userLocale.value);

  return html;
});

// Live-updating alert templates (poll progress, hype train) receive repeated
// `alert.triggered` events with the same template + new data while the
// wrapping <transition> stays mounted. Morph the alert content so data-key'd
// children survive those updates - otherwise their CSS transitions have no
// from-state and the DOM console flashes the whole subtree on every tick.
watchEffect(
  () => {
    const html = compiledAlertHtml.value;
    const el = alertContainer.value;
    if (!el) return;

    const template = document.createElement('div');
    template.innerHTML = html;

    morphdom(el, template, {
      childrenOnly: true,
      getNodeKey: getMorphNodeKey,
    });
  },
  { flush: 'post' },
);

// Alert management functions
// Puts an alert on screen. How long it stays is the queue's call.
function showAlert(alertData: AlertData) {
  // The alert's own head (font links, mostly). Before the CSS that uses it.
  injectAlertHead(alertData.head);

  // Inject alert CSS. Compiled (utility) CSS goes first so the author's inline
  // alert CSS can override it when rules collide.
  injectAlertCompiledStyle(alertData.compiledCss);
  if (alertData.css) {
    injectAlertStyle(alertData.css);
  }

  // Show the alert
  currentAlert.value = alertData;
}

function dismissAlert() {
  if (currentAlert.value) {
    currentAlert.value = null;
    eventStore.clearOverlayTriggers();
  }
}

function injectAlertStyle(styleString: string) {
  const existing = document.getElementById('alert-style');
  if (existing) existing.remove();

  const style = document.createElement('style');
  style.id = 'alert-style';
  style.textContent = styleString;
  document.head.appendChild(style);
}

// An alert's head, in one slot that the next alert's head replaces. Left in
// place when the next alert brings the same head, so a font stylesheet is not
// torn out and re-added between two alerts that both use it.
let injectedAlertHead = '';
function injectAlertHead(headString: string) {
  if (headString === injectedAlertHead) return;
  injectedAlertHead = headString;
  document.querySelectorAll('[data-alert-head]').forEach((el) => el.remove());
  if (!headString) return;
  const doc = new DOMParser().parseFromString(`<head>${headString}</head>`, 'text/html');
  for (const element of Array.from(doc.head.children)) {
    const clone = element.cloneNode(true) as Element;
    clone.setAttribute('data-alert-head', 'true');
    document.head.appendChild(clone);
  }
}

// Fetch the stylesheets alert heads link (web fonts) at mount, so the first
// alert of the stream does not paint in a fallback font while they load.
function warmAlertHeadStylesheets(sources: AlertSourceMap) {
  const hrefs = new Set(Object.values(sources).flatMap((s) => headStylesheetHrefs(s.head)));
  for (const href of hrefs) {
    const link = document.createElement('link');
    link.rel = 'preload';
    link.as = 'style';
    link.href = href;
    document.head.appendChild(link);
  }
}

// One alert's source from api.overlay.alert-source, for an alert this overlay
// has no current copy of. A read, like the render call: nothing is written.
async function fetchAlertSource(slug: string): Promise<AlertSource | null> {
  const csrfToken = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  try {
    const response = await fetch('/api/overlay/alert-source', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrfToken || '',
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'include',
      body: JSON.stringify({ slug, token: props.token }),
    });
    if (!response.ok) {
      console.warn(`Alert source for ${slug} could not be loaded (${response.status})`);
      return null;
    }
    const json = await response.json();
    const source = toAlertSource(json);
    if (source) {
      alertSources[slug] = source;
      alertCssPreload.value = { ...alertCssPreload.value, [slug]: typeof json.compiled_css === 'string' ? json.compiled_css : '' };
    }
    return source;
  } catch (err) {
    console.warn(`Alert source for ${slug} could not be loaded`, err);
    return null;
  }
}

// Compiled utility CSS for an alert template, resolved from the preload map
// and injected before the user's inline alert CSS so author-written rules win
// on conflicts. Mirrors `injectCompiledStyle` for the static overlay.
function injectAlertCompiledStyle(styleString: string) {
  const existing = document.getElementById('alert-compiled-style');
  if (existing) existing.remove();
  if (!styleString) return;

  const style = document.createElement('style');
  style.id = 'alert-compiled-style';
  style.textContent = styleString;
  const userAlertStyle = document.getElementById('alert-style');
  if (userAlertStyle && userAlertStyle.parentNode) {
    userAlertStyle.parentNode.insertBefore(style, userAlertStyle);
  } else {
    document.head.appendChild(style);
  }
}

onMounted(async () => {
  data.value = {};

  // Before the payload, so it is already first in <head> when the template's
  // own CSS arrives and lands after it.
  injectBaseStyle();

  // The designer's scene buttons. Sample mode only: an overlay in OBS never
  // listens, so nothing can stage a moment on a real stream.
  if (props.sample) {
    window.addEventListener('message', handlePreviewScene);
    window.addEventListener('message', handleCheckinSample);
    window.addEventListener('message', handleDuckSample);
  }

  // Synthetic chat firehose for load-testing the renderer. The condition is
  // inlined by Vite at build time, so an ordinary production build eliminates
  // this block entirely and the dev module never enters the graph. Build with
  // VITE_CHAT_HOSE=1 to get it.
  if (import.meta.env.VITE_CHAT_HOSE === '1') {
    void import('@/dev/chatHose').then(({ installChatHose }) => installChatHose(twitchChat));
  }

  // Use resilient fetch with retry. A product demo has no token to retry
  // with: one plain fetch of its sample payload, and a failure leaves the
  // demo's poster where it was.
  const result = props.demo ? await fetchDemoPayload(props.demo) : await health.fetchWithRetry(props.slug, props.token);

  if (result.ok) {
    const json = result.data;
    head.value = json.template.head;
    rawHtml.value = json.template.html ?? '';

    // Ensure tags is always an array, even if the server sends something unexpected
    templateTags.value = Array.isArray(json.template.tags) ? json.template.tags : [];

    css.value = json.template.css ?? '';
    compiledCssRaw.value = json.template.compiled_css ?? '';
    alertCssPreload.value = json.alert_css_preload ?? {};
    alertSoundPreload.value = json.alert_sound_preload ?? {};
    installAudioPreloadLinks(alertSoundPreload.value);
    alertSources = toAlertSourceMap(json.alert_sources);
    warmAlertHeadStylesheets(alertSources);
    data.value = json.data ?? {};

    // Mirror every Twitch template-tag value from the initial snapshot into the
    // t:* namespace so expressions can read them as t.followers_total,
    // t.channel_name, t.user_display_name, etc. The server allowlists tags via
    // TemplateDataMapperService + template_tags table, so anything landing here
    // is a legitimate scalar tag value to expose.
    //
    // Excluded: c:* (controls), t:* (already prefixed), user_twitch_id (meta),
    // dotted keys like event.user_name (raw event fields, not tags), and any
    // non-scalar values.
    const tSnapshot: Record<string, any> = {};
    if (data.value && typeof data.value === 'object') {
      for (const [key, val] of Object.entries(data.value)) {
        if (key.startsWith('c:')) continue;
        if (key.startsWith('t:')) continue;
        if (key === 'user_twitch_id') continue;
        if (key.includes('.')) continue;
        if (val === null || typeof val === 'object') continue;
        tSnapshot[`t:${key}`] = val;

        // For tags that EventSub mutates live, also seed the Pinia store so
        // increment-on-follow / increment-on-sub start from the real count.
        if (TWITCH_TAG_NAMES.has(key) && eventStore.tags[key] === undefined) {
          eventStore.tags[key] = val;
        }
      }
    }
    if (Object.keys(tSnapshot).length > 0) {
      data.value = { ...data.value, ...tSnapshot };
    }

    // Keep data.value[`t:*`] in sync with eventStore.tags mutations from EventSub.
    watch(
      () => ({ ...eventStore.tags }),
      (newTags) => {
        if (!data.value) return;
        const patch: Record<string, any> = {};
        for (const [k, v] of Object.entries(newTags)) {
          const prefixedKey = `t:${k}`;
          if (data.value[prefixedKey] !== v) {
            patch[prefixedKey] = v;
          }
        }
        if (Object.keys(patch).length > 0) {
          data.value = { ...data.value, ...patch };
        }
      },
      { deep: true },
    );

    userId.value = json.data?.user_twitch_id || json.data?.user_id || json.data?.channel_id || json.data?.twitch_id || null;

    // Preload the emote library only when something on this overlay can
    // actually use it: a chat feed, or an alert that renders an emote-parsed
    // field and can fire here. `alerts_need_emotes` is computed server-side
    // because only the server knows which alert templates target this overlay -
    // and an untargeted alert fires on EVERY static overlay, so "is this overlay
    // targeted" would have been the wrong question entirely.
    if (userId.value && (templateUsesChat.value || json.alerts_need_emotes)) {
      scheduleEmoteParser();
    }

    // Join Twitch chat, but ONLY when this template actually renders it.
    // Same discipline as the emote library: an overlay that never shows chat
    // should not hold a WebSocket open for hours in an OBS source.
    const chatChannel = String(json.data?.user_login ?? '');
    if ((chatChannel || props.sample) && (templateUsesChat.value || templateUsesPlinko.value)) {
      // Set before connecting, so the first messages through the socket are
      // already filtered rather than flashing on screen and being excluded
      // only from the second batch onward.
      twitchChat.setFilters(toChatFilters(json.chat_filters));
      // The redact word, only sent while the feature is on. Before connecting
      // for the same reason as the filters.
      const redactCommand = toRedactCommand(json.chat_redact_command);
      twitchChat.setRedactCommand(redactCommand);
      if (redactCommand) loadRedactedFont();
      // The chat foreach cap. Set before connecting so the very first messages
      // land in a correctly sized window.
      twitchChat.setWindowSize(Number(json.chat_window));
      // The Plinko word, set before connecting for the same reason.
      if (typeof json.plinko_command === 'string' && json.plinko_command !== '') plinkoCommand.value = json.plinko_command;

      // Sample mode never opens the socket. A streamer choosing a look is
      // often sharing a screen or is mid-stream, and a preview is the last
      // place their real chat should turn up unasked.
      if (props.sample) {
        void startSampleChat();
      } else {
        twitchChat.connect(chatChannel);
      }

      // Badge art is keyed by the numeric broadcaster id, not the login.
      if (templateUsesBadgeArt.value && userId.value) {
        void loadBadgeManifest(String(userId.value));
      }
    }

    // The checkin window cap. clampCheckinsWindow falls back to the default
    // on NaN (an older server not shipping the field), never to 1.
    checkinsWindow.value = clampCheckinsWindow(json.checkins_window);
    towerWindow.value = clampTowerWindow(json.tower_window);

    // The Duck'n Quack pond, with this browser's clock measured against the
    // server's on arrival (see pondFromPayload for why not the round trip's
    // midpoint). null (no pond in the template) is an empty pond.
    if (templateUsesDuckPond.value) {
      // The designer's preview (sample mode) gets made-up sample ducks: a
      // streamer choosing a look has nothing in their pond yet.
      setDuckPond(props.sample ? sampleDuckPond(SAMPLE_DUCKS_DEFAULT, Date.now() / 1000) : pondFromPayload(json.duck_pond, Date.now() / 1000));
    }

    // The Chat Makes Art round, with this browser's clock measured against the
    // server's on arrival, as for the pond. Sample mode draws made-up rounds.
    if (templateUsesChatArt.value && !props.sample && !props.demo) {
      setChatArt(artFromPayload(json.chat_art, Date.now() / 1000));
    }

    // The designer's sample ducks: say the pond is ready, and the designer
    // answers with how many ducks it wants and whether they play.
    if (props.sample && templateUsesDuckPond.value && window.parent !== window) {
      window.parent.postMessage({ ol: 'duck-sample', ready: true }, '*');
    }

    // The designer's sample pins need the payload in place first; say so,
    // and the designer answers with the number it wants shown.
    if (props.sample && window.parent !== window) {
      window.parent.postMessage({ ol: 'checkin-sample', ready: true }, '*');
    }

    // Initialise user locale for pipe formatters
    userLocale.value = json.locale ?? 'en-US';

    // Initialise stream live state
    streamLive.value = json.stream_live ?? false;

    // Start local ticking for any timer controls that are currently running
    if (json.timer_states && typeof json.timer_states === 'object') {
      for (const [key, state] of Object.entries(json.timer_states)) {
        startTimerTick(key, state);
      }
    }

    // Start local ticking for any random-mode controls
    if (Array.isArray(json.random_controls)) {
      for (const rc of json.random_controls) {
        startRandomTick(rc.key, { min: rc.min, max: rc.max, interval: rc.interval });
      }
    }

    // Register expression controls for frontend evaluation
    if (Array.isArray(json.expression_controls)) {
      for (const expr of json.expression_controls) {
        if (expr.key && expr.expression) {
          expressionEngine.registerExpression(expr.key, expr.expression);
        }
      }
    }

    // Phase 1 surgical patching: try to compile the user's CSS source into a
    // single static stylesheet that references CSS custom properties for every
    // [[[tag]]] occurrence. Bails when the CSS contains conditional or foreach
    // blocks - those select between text segments and can't be reduced to a
    // var() reference.
    const compiled = compileCssBindings(css.value);
    if (compiled.fastPath) {
      cssCompiledStatic.value = compiled.css;
      cssApplier.install(compiled.bindings, userLocale.value);
      cssOnFastPath.value = true;
      // Seed every bound property from the current data snapshot, including
      // values just written by the expression engine above.
      cssApplier.applyAll(data.value);
    }

    injectStyle(compiledCss.value);
    injectCompiledStyle(compiledCssRaw.value);
    injectHead(head.value);
    webfontControls.value = Array.isArray(json.webfont_controls) ? json.webfont_controls : [];
    for (const key of webfontControls.value) syncWebfontLink(key, data.value?.[`c:${key}`]);

    document.title = json.meta?.name || 'Overlay';
    document.getElementById('loading')?.remove();

    setupAlertListener();

    if (props.demo) {
      // Tell the framing page the overlay is up, so it starts its scenes.
      if (window.parent !== window) window.parent.postMessage({ ol: 'demo-ready' }, window.location.origin);
    } else {
      // Start health monitoring now that we're connected
      health.startHealthChecks(props.slug, props.token);
      health.startPusherMonitoring();
    }
  } else {
    // fetchWithRetry already set status/message and scheduled auto-reload
    document.getElementById('loading')?.remove();
  }

  useEventSub(userId.value, (event) => {
    if (!data.value || typeof data.value !== 'object') data.value = {};

    const restructuredEvent = {
      subscription: {
        type: event.eventType || event.type,
      },
      event: event.eventData || event.data,
    };

    // First, we normalise the event
    const normalisedEvent = eventHandler.processRawEvent(restructuredEvent);

    // Straight through, gifted subs included. A gift bomb detector used to sit
    // here; it grouped gifted subs by RECIPIENT (the only user a gifted sub
    // names), so it never merged a real bomb, held every gifted sub back 8 s,
    // and invented a "gifted 2" event naming the recipient as gifter when one
    // viewer got two gifts in a row. Twitch's own gift event carries the
    // total, and the server makes one alert per bomb (GiftSubAbsorber).
    // Dispatch the event for notifications
    eventHandler.dispatchEvent(normalisedEvent);
    // Update the store
    eventStore.addEvent(normalisedEvent);
    // Update template data
    data.value = { ...data.value, ...(normalisedEvent.raw?.event || {}) };
    bump();
  });
});

onUnmounted(() => {
  alertQueue.clear();
  health.destroy();
  expressionEngine.destroy();
  cssApplier.teardown();
  // Cancels the globes' animation frames and disposes their WebGL contexts;
  // an OBS source that reloads would otherwise leak a context per reload.
  destroyGlobes();
  destroyPlinkos();
  destroySnows();
  destroyFireworks();
  destroyDuckPonds();
  destroyChatArts();
  // Closes the socket, cancels the reconnect backoff and drops any queued
  // flush. Without this an OBS source that reloads leaks a connection per
  // reload, and the backoff timer keeps reopening one after the component dies.
  twitchChat.disconnect();
  window.removeEventListener('message', handlePreviewScene);
  window.removeEventListener('message', handleCheckinSample);
  window.removeEventListener('message', handleDuckSample);
  stopDuckSampleGame();
  if (sampleFeed) {
    sampleFeed.stop();
    window.removeEventListener('message', handleSampleMessage);
    sampleFeed = null;
  }
  for (const key of Object.keys(timerIntervals)) {
    stopTimerTick(key);
  }
  for (const key of Object.keys(randomIntervals)) {
    stopRandomTick(key);
  }
});

// Set up alert listener for broadcasted alerts
function setupAlertListener() {
  if (!window.Echo) {
    console.error('ERROR: window.Echo is not available');
    return;
  }

  if (!userId.value) {
    console.warn('No user ID available for alert subscription');
    return;
  }

  // Listen for alert broadcasts on the user's private channel. Echo prefixes
  // the wire channel name with `private-`; subscription is gated by the
  // overlay-token broadcasting auth endpoint configured in overlay/app.js.
  const channelName = `alerts.${userId.value}`;

  const channel = window.Echo.private(channelName);

  // Listen for alert broadcasts (Laravel Echo requires dot prefix)
  channel.listen('.alert.triggered', handleAlertTriggered);

  // Duck'n Quack: the OBS pond (never the designer preview or a product demo)
  // joins its own channel and listens to nothing on it. Being there is the
  // signal: the server asks Reverb whether anyone is, and only starts rounds
  // while a pond is on screen. Nothing is sent; see DuckPondGate.
  if (templateUsesDuckPond.value && !props.sample && !props.demo) {
    window.Echo.private(`duck-pond.${userId.value}`);
  }

  // Chat Makes Art's presence signal, the same arrangement (ChatArtGate).
  if (templateUsesChatArt.value && !props.sample && !props.demo) {
    window.Echo.private(`chat-art.${userId.value}`);
  }

  // Pre-synthesized TTS audio for a previously-triggered alert. Arrives
  // asynchronously (synthesis takes ~700ms-2s); we correlate by alert_id
  // and play after the alert's tts_delay_ms relative to when the alert fired.
  channel.listen('.tts.ready', handleTtsAudioReady);

  // Listen for control value updates. Single updates (.control.updated) come
  // from user actions; batched updates (.control.batch) collapse a service
  // tick's many key changes (e.g. a GPS ping) into one event to kill fan-out.
  channel.listen('.control.updated', handleControlUpdated);
  channel.listen('.control.batch', handleControlBatch);

  // Listen for user-managed List saves/deletes (the new Lists feature).
  // Lists ship as c:list:<slug> = JSON array string + c:list:<slug>.N
  // indexed scalars + .count, so both bare-tag usage and foreach loops
  // update without an overlay refresh.
  channel.listen('.list.updated', handleListUpdated);
  channel.listen('.list.deleted', handleListDeleted);

  // Checkin pin deltas: one pin per broadcast plus the authoritative window
  // count, upserted into the checkins.* keys client-side. `cleared` is the
  // go-live wipe for per-stream globes.
  channel.listen('.checkins.updated', handleCheckinsUpdated);

  // Tower block deltas: one block per broadcast plus the authoritative
  // height, appended to the tower.* keys client-side and trimmed from the
  // bottom. `cleared` is a topple, the go-live wipe or the settings reset.
  channel.listen('.tower.updated', handleTowerUpdated);

  // Duck'n Quack: one duck per broadcast, applied to the pond state.
  channel.listen('.duck.updated', handleDuckUpdated);

  // Chat Makes Art: the whole round in every broadcast, in place of the one held.
  channel.listen('.chat_art.updated', handleChatArtUpdated);

  // Listen for stream online/offline status
  channel.listen('.stream.status', (event: any) => {
    streamLive.value = Boolean(event.live);
  });

  // Hard-reload when the template itself is saved
  channel.listen('.template.updated', (event: any) => {
    if (event.overlay_slug === props.slug) {
      window.location.reload();
    }
  });

  channel.subscribed(() => {
    console.log('Successfully subscribed to channel:', channelName);
  });

  channel.error((err: any) => {
    console.error('Channel subscription error:', err);
  });
}

function handleControlUpdated(event: any) {
  applyControlUpdate(event);
}

// A batched broadcast carries many control updates from one service tick under
// a single channel message. Apply each through the same path as a single update;
// the batch's updated_at stamps any element that doesn't carry its own.
function handleControlBatch(event: any) {
  if (!event || !Array.isArray(event.updates)) return;
  for (const u of event.updates) {
    applyControlUpdate({ ...u, updated_at: u.updated_at ?? event.updated_at });
  }
}

function applyControlUpdate(event: any) {
  // User-scoped (service-managed) controls broadcast with an empty overlay_slug — apply to all overlays.
  // Template-scoped controls include the slug and are filtered to match only their overlay.
  const isUserScoped = !event.overlay_slug;
  if (!isUserScoped && event.overlay_slug !== props.slug) return;
  if (!data.value || typeof data.value !== 'object') return;

  // Store companion _at timestamp (Unix epoch seconds) for every control update
  const atKey = `c:${event.key}_at`;
  const timestamp = event.updated_at ? String(event.updated_at) : String(Math.floor(Date.now() / 1000));
  let fontLink: HTMLLinkElement | null = null;

  if (event.type === 'expression' && event.expression) {
    // Re-register the expression with the updated formula
    expressionEngine.registerExpression(event.key, event.expression);
    data.value = { ...data.value, [atKey]: timestamp };
  } else if (event.type === 'timer' && event.timer_state) {
    // For timers, start/update the local tick interval using the broadcast state
    startTimerTick(event.key, event.timer_state);
    data.value = { ...data.value, [atKey]: timestamp };
  } else if (event.random_state) {
    // For random controls, start/update the random tick interval
    startRandomTick(event.key, event.random_state);
    data.value = { ...data.value, [atKey]: timestamp };
  } else {
    // If this key was previously random, stop its interval
    if (randomIntervals[event.key]) {
      stopRandomTick(event.key);
    }
    // event.key may be namespaced (e.g. "kofi:donations_received") — store as "c:kofi:donations_received"
    data.value = {
      ...data.value,
      [`c:${event.key}`]: event.value,
      [atKey]: timestamp,
    };

    // A font control changing means a different family has to be fetched; the
    // CSS variable alone would just name a face nothing has loaded.
    if (webfontControls.value.includes(event.key)) {
      fontLink = syncWebfontLink(event.key, event.value);
    }
  }

  reportApplied(event.key, fontLink);
}

function handleCheckinsUpdated(event: any) {
  if (!data.value || typeof data.value !== 'object') return;

  const count = Number.isFinite(Number(event?.count)) ? Number(event.count) : 0;

  // Drop-then-write via withCheckinSlots, so a cleared window cannot
  // resurrect pins (the withChatSlots rule).
  let pins = event?.cleared ? [] : pinsFromData(data.value);

  const pin = event?.cleared ? null : toPin(event?.pin);
  if (pin) {
    pins = upsertPin(pins, pin, checkinsWindow.value);
  }

  data.value = withCheckinSlots(data.value, pins, count);
  bump();
  // The globe is only re-synced when the compiled HTML changes, and with the
  // HUD and pin list off a checkin changes nothing in it: tell it directly.
  // Without this a real checkin stayed off the globe until the browser source
  // reloaded (OverlayRenderer.dom.test.ts).
  if (templateUsesGlobe.value) syncGlobes();
}

// A topple keeps the fallen blocks in the data for TOPPLE_HOLD_MS with
// `tower.falling` = '1', so a template can tumble them with a CSS
// transition before they vanish. The timer is the hold; anything arriving
// inside it settles the rubble first.
let toppleHold: ReturnType<typeof setTimeout> | null = null;

function handleTowerUpdated(event: any) {
  if (!data.value || typeof data.value !== 'object') return;

  const height = Number.isFinite(Number(event?.height)) ? Number(event.height) : 0;

  if (toppleHold) {
    clearTimeout(toppleHold);
    toppleHold = null;
    data.value = withTowerSlots(data.value, [], 0, { ...toppleSlotsFromData(data.value), falling: '' });
  }

  if (event?.cleared && event?.toppled) {
    // The culprit block lands on top for the hold, so the thing that falls
    // is the tower as chat last saw it plus the block that did it.
    let held = blocksFromData(data.value);
    const culprit = toBlock(event?.block);
    if (culprit) held = appendBlock(held, culprit, towerWindow.value);

    data.value = withTowerSlots(data.value, held, held.length ? Number(held[held.length - 1].position) : 0, toppleSlots(event.toppled, true));
    bump();

    toppleHold = setTimeout(() => {
      toppleHold = null;
      if (!data.value || typeof data.value !== 'object') return;
      data.value = withTowerSlots(data.value, [], 0, toppleSlots(event.toppled, false));
      bump();
    }, TOPPLE_HOLD_MS);
    return;
  }

  // Drop-then-write via withTowerSlots, so a cleared window cannot
  // resurrect blocks (the withChatSlots rule). A plain clear (go-live,
  // settings reset) also drops the last topple's slots.
  let blocks = event?.cleared ? [] : blocksFromData(data.value);

  const block = event?.cleared ? null : toBlock(event?.block);
  if (block) {
    blocks = appendBlock(blocks, block, towerWindow.value);
  }

  data.value = withTowerSlots(data.value, blocks, height);
  bump();
}

/** A product demo's sample payload (see the `demo` prop). */
async function fetchDemoPayload(product: string): Promise<{ ok: true; data: any } | { ok: false; status: number; message: string }> {
  try {
    const response = await fetch(`/api/overlay/demo/${encodeURIComponent(product)}`, { headers: { Accept: 'application/json' } });
    if (!response.ok) return { ok: false, status: response.status, message: 'Demo unavailable' };
    return { ok: true, data: await response.json() };
  } catch {
    return { ok: false, status: 0, message: 'Demo unavailable' };
  }
}

/**
 * The Chat Checkin designer's sample pins (utils/checkinSample.ts): a number
 * of invented checkins written into the same `checkins.*` slots a real one
 * lands in, so the globe, pin list and count react as on stream. 0 puts back
 * whatever the window held before the first sample. Sample mode only, and
 * only the framing page is heard, the same rule as the sample chat.
 */
let pinsBeforeSample: { pins: CheckinPin[]; count: number } | null = null;

/**
 * The designer's sample ducks (ducks/duckSample.ts): a count rebuilds the
 * pond, `playing` runs a little made-up game in it about four times a second.
 * Sample mode only, and only the framing page is heard.
 */
let duckSampleTimer: ReturnType<typeof setInterval> | null = null;

function stopDuckSampleGame(): void {
  if (duckSampleTimer !== null) clearInterval(duckSampleTimer);
  duckSampleTimer = null;
}

function handleDuckSample(event: MessageEvent): void {
  if (!props.sample || event.source !== window.parent) return;
  const payload = event.data as { ol?: string; count?: unknown; playing?: unknown } | null;
  if (!payload || payload.ol !== 'duck-sample' || typeof payload.count !== 'number') return;

  if (payload.count !== duckPond.ducks.length) setDuckPond(sampleDuckPond(payload.count, Date.now() / 1000));

  if (payload.playing === true && duckSampleTimer === null) {
    duckSampleTimer = setInterval(() => setDuckPond(stepSampleGame(duckPond, Date.now() / 1000)), 250);
  } else if (payload.playing !== true) {
    stopDuckSampleGame();
  }
}

async function handleCheckinSample(event: MessageEvent): Promise<void> {
  if (event.source !== window.parent) return;
  const payload = event.data as { ol?: string; count?: unknown } | null;
  if (!payload || payload.ol !== 'checkin-sample' || typeof payload.count !== 'number') return;

  const { sampleCheckinPins } = await import('@/utils/checkinSample');
  if (!data.value || typeof data.value !== 'object') return;

  if (pinsBeforeSample === null) {
    pinsBeforeSample = { pins: pinsFromData(data.value), count: Number(data.value['checkins.count']) || 0 };
  }

  if (payload.count <= 0) {
    data.value = withCheckinSlots(data.value, pinsBeforeSample.pins, pinsBeforeSample.count);
    pinsBeforeSample = null;
  } else {
    const pins = sampleCheckinPins(Math.min(payload.count, checkinsWindow.value), Math.floor(Date.now() / 1000));
    data.value = withCheckinSlots(data.value, pins, pins.length);
  }
  bump();
  // The globe is only re-synced when the compiled HTML changes, and with the
  // HUD and pin list off, pins alone change nothing in it: tell it directly.
  if (templateUsesGlobe.value) syncGlobes();
}

/**
 * A moment of a chat game, sent by the designer (utils/previewScene.ts).
 * Every step goes to the handler its broadcast would have reached, so the
 * preview shows what the overlay really does with that moment. Only the
 * framing page is heard, the same rule as the sample chat.
 */
function handlePreviewScene(event: MessageEvent): void {
  if (event.source !== window.parent) return;
  const payload = event.data as { ol?: string; events?: unknown } | null;
  if (!payload || payload.ol !== 'preview-scene') return;

  for (const step of expandScene(payload.events, Math.floor(Date.now() / 1000))) {
    if (step.kind === 'control') applyControlUpdate(step.payload);
    else if (step.kind === 'tower') handleTowerUpdated(step.payload);
    else if (step.kind === 'chatArt') playChatArtSample(step.payload.formation, step.payload.start);
    else if (step.kind === 'fireworks') rehearseFireworks();
    else handleListUpdated(step.payload);
  }
}

function handleListUpdated(event: any) {
  if (!data.value || typeof data.value !== 'object') return;
  if (!event?.slug) return;

  const baseKey = `c:list:${event.slug}`;
  // Items arrive as objects ({id,value,...}). Every scalar tag projects to
  // the value string (mirroring the server's OverlayTemplateController
  // projection), so the bare tag and .N / :first / :last / :sum stay
  // backward compatible and foreach keeps iterating scalar values. The full
  // objects are exposed separately under :json for richer consumers.
  const items: any[] = Array.isArray(event.items) ? event.items : [];
  const values = listItemValues(items);

  // Recompute the derived read tags (:first, :last, :empty, :sum)
  // alongside the index + count keys so [[[c:list:slug:first]]] and
  // friends update live on broadcast without an overlay refresh.
  // :random is deliberately NOT recomputed - it stays whatever the
  // server picked at overlay mount so it doesn't flicker on every
  // append. If you want a re-roll, reload the overlay.
  const patch: Record<string, any> = {
    [baseKey]: JSON.stringify(values),
    [`${baseKey}:json`]: JSON.stringify(items),
    [`${baseKey}.count`]: String(values.length),
    [`${baseKey}:count`]: String(values.length),
    [`${baseKey}:first`]: values.length > 0 ? values[0] : '',
    [`${baseKey}:last`]: values.length > 0 ? values[values.length - 1] : '',
    [`${baseKey}:empty`]: values.length === 0 ? '1' : '0',
    [`${baseKey}:sum`]: computeListSum(event.slug, values),
    // Who `pop` / `draw` just took out. Shipped with every list broadcast
    // (null until something has been removed) so a removal can be shown on
    // screen even though the removed value is no longer in `items`.
    [`${baseKey}:last_removed`]: typeof event.last_removed === 'string' ? event.last_removed : '',
    [`${baseKey}:last_removed_at`]: typeof event.last_removed_at === 'number' ? String(event.last_removed_at) : '',
  };
  values.forEach((value, i) => {
    patch[`${baseKey}.${i}`] = value;
  });

  // Expiry: server ships expires_at as Unix seconds (or null when the
  // streamer cleared it). Patch the static tag and re-seat the synthetic
  // countdown timer so changes propagate without an overlay reload.
  const expiresAt: number | null = typeof event.expires_at === 'number' ? event.expires_at : null;
  patch[`${baseKey}:expires_at`] = expiresAt !== null ? String(expiresAt) : '';
  const countdownKey = `list:${event.slug}:countdown`;
  // Only an overlay that reads the countdown ticks it: in its own tags, or
  // through an expression the server shipped it for (then it arrived in
  // timer_states at load). The render endpoint applies the same rule.
  const readsCountdown = templateTags.value.includes(`c:${countdownKey}`) || countdownKey in timerStates.value;
  if (expiresAt !== null && readsCountdown) {
    startTimerTick(countdownKey, {
      mode: 'countto',
      base_seconds: 0,
      offset_seconds: 0,
      running: true,
      started_at: null,
      target_datetime: new Date(expiresAt * 1000).toISOString(),
    });
  } else {
    stopTimerTick(countdownKey);
    // Zero out the data slot too so a template referencing the countdown
    // doesn't keep showing the last computed value after expires_at was
    // cleared by the streamer.
    patch[`c:${countdownKey}`] = '';
  }

  // Strip any indexed keys from the prior version of this list that
  // don't exist in the new payload, so shrinking a list to 3 items
  // doesn't leave .3, .4, ... lingering in the data store and visible
  // to foreach materialisation.
  const next = { ...data.value, ...patch };
  const prefix = `${baseKey}.`;
  for (const key of Object.keys(next)) {
    if (!key.startsWith(prefix)) continue;
    if (key === `${baseKey}.count`) continue;
    const tail = key.slice(prefix.length);
    if (!/^\d+$/.test(tail)) continue;
    if (parseInt(tail, 10) >= items.length) {
      delete next[key];
    }
  }

  data.value = next;
}

/**
 * Mirrors the server-side sumListItems in OverlayTemplateController.
 * Whitespace-only / empty entries treated as 0; any other non-numeric
 * content fails loudly with an inline error string. Kept in sync with
 * the PHP version so initial-render and broadcast-update produce
 * identical strings.
 */
function computeListSum(slug: string, items: any[]): string {
  let total = 0;
  let sawNumber = false;

  for (let i = 0; i < items.length; i++) {
    const raw = items[i];
    const trimmed = String(raw ?? '').trim();
    if (trimmed === '') continue;
    if (!/^-?\d+(\.\d+)?$/.test(trimmed)) {
      return `ERR: list '${slug}' has non-numeric item '${raw}' at position ${i}`;
    }
    total += parseFloat(trimmed);
    sawNumber = true;
  }

  if (!sawNumber) return '0';
  return Number.isInteger(total) ? String(Math.trunc(total)) : String(total);
}

function handleListDeleted(event: any) {
  if (!data.value || typeof data.value !== 'object') return;
  if (!event?.slug) return;

  const baseKey = `c:list:${event.slug}`;
  const dotPrefix = `${baseKey}.`;
  const colonPrefix = `${baseKey}:`;
  const next = { ...data.value };
  for (const key of Object.keys(next)) {
    if (key === baseKey || key.startsWith(dotPrefix) || key.startsWith(colonPrefix)) {
      delete next[key];
    }
  }
  data.value = next;
}

function handleAlertTriggered(event: any) {
  const alertData = event.alert;
  if (!alertData) {
    console.error('No alert data in Echo event');
    return;
  }

  // Skip if this overlay is not in the target whitelist
  const targetSlugs: string[] | null = alertData.target_overlay_slugs ?? null;
  if (targetSlugs !== null && !targetSlugs.includes(props.slug)) return;

  // Parse emotes in user-generated text fields before template substitution
  const processedData = { ...alertData.data };

  const EMOTE_TEXT_FIELDS: Array<{ field: string; emotesField?: string }> = [
    { field: 'event.message.text', emotesField: 'event.message.emotes' },
    { field: 'event.user_input' },
  ];

  for (const { field, emotesField } of EMOTE_TEXT_FIELDS) {
    if (typeof processedData[field] === 'string' && processedData[field]) {
      // Safety net for an alert template that started using an emote field
      // after this overlay mounted, so the preload hint missed it. parseEmotes
      // returns the text escaped, with no emotes, while the library is still loading,
      // so this alert renders plain and every later one renders emotes.
      loadEmoteParser();
      processedData[field] = emoteParser.parseEmotes(processedData[field], emotesField ? processedData[emotesField] : undefined);
    }
  }

  const mergedData = {
    ...data.value,
    ...processedData,
  };

  const alertSlug: string | undefined = alertData.alert_template_slug;
  const alertId = typeof alertData.alert_id === 'string' && alertData.alert_id ? alertData.alert_id : null;

  // Record the alert so when its TtsAudioReady broadcast arrives (after
  // server-side ElevenLabs synthesis) we can schedule playback at the right
  // offset from when this alert reaches the screen.
  if (alertId) rememberPendingTts(alertId, alertData.tts_delay_ms);

  // Sound URL comes from the broadcast - it's the canonical "current" value
  // and self-updates when the streamer edits their alert template (no overlay
  // reload needed). alertSoundPreload only exists to inject <link rel="preload">
  // tags on mount that pre-warm the browser's HTTP cache for URLs that haven't
  // changed since the overlay loaded; it must NOT be used as the source of
  // truth for which URL to play, or stale preloads beat fresh broadcasts.
  const soundUrl: unknown = alertData.alert_sound_url;

  // The source rode the broadcast, or the mount-time copy is current, or it
  // has to be fetched. See utils/alertSources.
  const plan = planAlertSource(alertSources, alertData);
  let source: AlertSource | Promise<AlertSource | null>;
  if (plan.kind === 'ready') {
    if (plan.remember && alertSlug) alertSources[alertSlug] = plan.source;
    source = plan.source;
  } else if (plan.kind === 'fetch') {
    // Started now, not at its turn, so it is usually ready by then.
    source = fetchAlertSource(plan.slug);
  } else {
    // Nothing to put on screen (a server that predates slugs sent no html).
    // The sound and voice still play, as they always did.
    playAlertSound(soundUrl);
    if (alertId) markTtsShown(alertId);
    return;
  }

  // Progress events (poll, prediction, hype train, goal, charity) are one
  // ongoing thing told again and again: they update the alert in place. The
  // type rides the broadcast; `data` is pruned to the template's own tags.
  const eventType = alertData.event_type;
  const key = typeof eventType === 'string' && eventType.endsWith('.progress') ? `${eventType}:${alertSlug ?? ''}` : undefined;

  alertQueue.enqueue({
    context: {
      alertSlug,
      data: mergedData,
      duration: alertData.duration,
      timestamp: alertData.timestamp || Date.now(),
      soundUrl,
      alertId,
    },
    timestamp: typeof alertData.timestamp === 'number' ? alertData.timestamp : Math.floor(Date.now() / 1000),
    duration: alertData.duration,
    source,
    key,
  });
}

// Singleton audio element: one shared player for all alert sounds. New alerts
// cancel the previous one (pause + reset currentTime) before playing, so a
// rapid-fire 20x event trigger plays the sound once-per-fire instead of
// stacking 20 overlapping copies into an unlistenable wash of audio.
let alertSoundPlayer: HTMLAudioElement | null = null;

function playAlertSound(url: unknown): void {
  if (typeof url !== 'string' || !url) return;
  if (typeof window === 'undefined' || typeof Audio === 'undefined') return;
  try {
    if (alertSoundPlayer) {
      alertSoundPlayer.pause();
      alertSoundPlayer.currentTime = 0;
    }
    alertSoundPlayer = new Audio(url);
    void alertSoundPlayer.play().catch((err) => {
      // Most common cause: browser autoplay policy on an unactivated page.
      // OBS browser sources don't gate autoplay, so this only bites in
      // regular tabs before any user gesture.
      console.warn('Alert sound playback failed', err);
    });
  } catch (err) {
    console.warn('Alert sound setup failed', err);
  }
}

// Emit <link rel="preconnect"> per unique audio origin and <link rel="preload"
// as="audio"> per URL. Called once after the mount payload arrives. Idempotent
// against the document we just landed in - we don't bother removing old links
// because the renderer's <head> only loads once per overlay session.
function installAudioPreloadLinks(map: Record<string, string>): void {
  if (typeof document === 'undefined') return;
  const urls = Object.values(map).filter((u): u is string => typeof u === 'string' && u !== '');
  if (urls.length === 0) return;

  const origins = new Set<string>();
  for (const url of urls) {
    try {
      origins.add(new URL(url).origin);
    } catch {
      /* malformed URL - skip */
    }
  }
  for (const origin of origins) {
    const preconnect = document.createElement('link');
    preconnect.rel = 'preconnect';
    preconnect.href = origin;
    preconnect.crossOrigin = 'anonymous';
    document.head.appendChild(preconnect);
  }
  for (const url of urls) {
    const preload = document.createElement('link');
    preload.rel = 'preload';
    preload.as = 'audio';
    preload.href = url;
    document.head.appendChild(preload);
  }
}

// TTS is server-rendered: ElevenLabs synthesizes the resolved sentence on the
// queue, then broadcasts TtsAudioReady with a public mp3 URL. The overlay
// records every alert in `pendingTts` and times the voice from the moment the
// alert reaches the screen + tts_delay_ms. Audio that arrives while its alert
// still waits its turn is held until then; audio for an alert that was dropped
// from the queue is thrown away. Synthesis often beats the delay window (so
// audio plays at tts_delay_ms); when it doesn't, it plays as soon as it arrives.
interface PendingTtsEntry {
  createdAt: number;
  // When the alert reached the screen; null while it waits in the queue.
  shownAt: number | null;
  delayMs: number;
  // Audio that arrived before the alert was shown.
  audioUrl: string | null;
  dropped: boolean;
}

const pendingTts = new Map<string, PendingTtsEntry>();
// Longer than the alert queue's maximum wait, so a queued alert keeps its entry.
const PENDING_TTS_MAX_AGE_MS = 300_000;

// Singleton player mirrors playAlertSound's pattern: a rapid second TTS
// cancels the first instead of stacking voices.
let ttsAudioPlayer: HTMLAudioElement | null = null;
let ttsPendingTimer: ReturnType<typeof setTimeout> | null = null;

function rememberPendingTts(alertId: string, delayMsRaw: unknown): void {
  const delayMs = typeof delayMsRaw === 'number' && delayMsRaw > 0 ? Math.min(delayMsRaw, 60_000) : 0;
  pendingTts.set(alertId, { createdAt: Date.now(), shownAt: null, delayMs, audioUrl: null, dropped: false });

  // Evict anything older than the max-age cap. Cheap because the map only
  // ever holds a handful of entries (one per recent alert) - guards against
  // synthesis failures leaving zombie entries.
  const cutoff = Date.now() - PENDING_TTS_MAX_AGE_MS;
  for (const [id, entry] of pendingTts) {
    if (entry.createdAt < cutoff) pendingTts.delete(id);
  }
}

// The alert is on screen: its voice is due tts_delay_ms from now.
function markTtsShown(alertId: string): void {
  const entry = pendingTts.get(alertId);
  if (!entry) return;
  entry.shownAt = Date.now();
  if (entry.audioUrl) {
    pendingTts.delete(alertId);
    scheduleTts(entry.audioUrl, entry.delayMs);
  }
}

// The alert left the queue without being shown: its voice must not play.
function markTtsDropped(alertId: string): void {
  const entry = pendingTts.get(alertId);
  if (!entry) return;
  entry.dropped = true;
  entry.audioUrl = null;
}

function handleTtsAudioReady(event: any): void {
  const alertId = event?.alert_id;
  const audioUrl = event?.audio_url;
  if (typeof alertId !== 'string' || typeof audioUrl !== 'string' || !audioUrl) return;

  // Honor targeting independently of the visual alert. This broadcast reaches
  // every overlay on the user's channel, and the pendingTts map can't gate it:
  // a non-targeted overlay never records an entry, so the "forgotten audio"
  // fallback below would otherwise play it immediately. Mirror the same
  // whitelist check handleAlertTriggered uses.
  const targetSlugs: string[] | null = event?.target_overlay_slugs ?? null;
  if (targetSlugs !== null && !targetSlugs.includes(props.slug)) return;

  const entry = pendingTts.get(alertId);
  if (entry?.dropped) {
    pendingTts.delete(alertId);
    return;
  }
  // Its alert is still waiting its turn: hold the audio until it shows.
  if (entry && entry.shownAt === null) {
    entry.audioUrl = audioUrl;
    return;
  }
  // Late-arriving audio for an alert we've forgotten about: play immediately.
  // No record means no scheduled SFX to wait for either.
  const elapsed = entry && entry.shownAt !== null ? Date.now() - entry.shownAt : Infinity;
  const remaining = entry ? Math.max(0, entry.delayMs - elapsed) : 0;
  pendingTts.delete(alertId);
  scheduleTts(audioUrl, remaining);
}

function scheduleTts(audioUrl: string, remaining: number): void {
  if (ttsPendingTimer !== null) {
    clearTimeout(ttsPendingTimer);
    ttsPendingTimer = null;
  }

  const play = () => {
    ttsPendingTimer = null;
    try {
      if (ttsAudioPlayer) {
        ttsAudioPlayer.pause();
        ttsAudioPlayer.currentTime = 0;
      }
      ttsAudioPlayer = new Audio(audioUrl);
      void ttsAudioPlayer.play().catch((err) => {
        console.warn('TTS playback failed', err);
      });
    } catch (err) {
      console.warn('TTS audio setup failed', err);
    }
  };

  if (remaining === 0) {
    play();
  } else {
    ttsPendingTimer = setTimeout(play, remaining);
  }
}
</script>
