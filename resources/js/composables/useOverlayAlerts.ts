import { useConditionalTemplates } from '@/composables/useConditionalTemplates';
import { createAlertQueue } from '@/utils/alertQueue';
import { headStylesheetHrefs, planAlertSource, toAlertSource, toAlertSourceMap, type AlertSource, type AlertSourceMap } from '@/utils/alertSources';
import { replaceTagsWithFormatting } from '@/utils/tagParser';
import morphdom from 'morphdom';
import { computed, ref, watchEffect, type Ref } from 'vue';

/**
 * An overlay's alerts: the queue they take turns in, the source each renders
 * from, its styles and head, its sound and its voice. OverlayRenderer listens
 * on the channel and hands the two broadcasts to `handleAlertTriggered` and
 * `handleTtsAudioReady`; everything after that happens here.
 */

interface AlertData {
  head: string;
  html: string;
  css: string;
  compiledCss: string;
  data: Record<string, any>;
  duration: number;
  timestamp: number;
}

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

// Fields whose values arrive as already-safe HTML (encoded user text + parser-
// generated <img> emote tags from useEmoteParser). Pre-substituted before the
// regular tag pass so they are NOT re-encoded; the emote parser is responsible
// for encoding any donor-supplied chars before adding emote img markup.
const HTML_SAFE_ALERT_FIELDS = ['event.message.text', 'event.user_input'] as const;

function escapeRegex(s: string): string {
  return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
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

// Longer than the alert queue's maximum wait, so a queued alert keeps its entry.
const PENDING_TTS_MAX_AGE_MS = 300_000;

export interface OverlayAlertsOptions {
  /** This overlay's slug: a targeted alert or voice for another overlay is ignored. */
  slug: string;
  /** The overlay token, sent when an alert's source has to be fetched. */
  token: string;
  locale: Ref<string>;
  /** The overlay's data, merged under each alert's own data when it arrives. */
  data: Ref<Record<string, any> | undefined>;
  /** The element the alert on screen is morphed into. */
  container: Ref<HTMLElement | null>;
  /** The same node key the static overlay's morphdom uses. */
  getNodeKey: (node: Node) => string | undefined;
  /** The emote parser, for the chat message and user input fields. */
  emotes: { load(): void; parse(text: string, twitchEmotesJson?: string): string };
  /** Called when an alert leaves the screen. */
  onDismiss: () => void;
}

export function useOverlayAlerts(options: OverlayAlertsOptions) {
  const { slug, token, locale, data, container, getNodeKey, emotes, onDismiss } = options;
  const { processTemplate } = useConditionalTemplates();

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

  // Alert system state
  const currentAlert = ref<AlertData | null>(null);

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

  // Alert rendering system
  const compiledAlertHtml = computed(() => {
    if (!currentAlert.value) return '';

    let html = currentAlert.value.html;
    const alertData = currentAlert.value.data;

    if (!alertData || typeof alertData !== 'object') {
      return replaceTagsWithFormatting(html, {}, locale.value);
    }

    // Process conditional logic first (operates on raw alertData so [[[if:...]]]
    // can branch on the original values).
    html = processTemplate(html, alertData, { locale: locale.value, encode: true });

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

    html = replaceTagsWithFormatting(html, dataForEncodedPass, locale.value);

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
      const el = container.value;
      if (!el) return;

      const template = document.createElement('div');
      template.innerHTML = html;

      morphdom(el, template, {
        childrenOnly: true,
        getNodeKey,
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
    // Always, so an alert without CSS of its own does not wear the last one's.
    injectAlertStyle(alertData.css);

    // Show the alert
    currentAlert.value = alertData;
  }

  function dismissAlert() {
    if (currentAlert.value) {
      currentAlert.value = null;
      onDismiss();
    }
  }

  function injectAlertStyle(styleString: string) {
    const existing = document.getElementById('alert-style');
    if (existing) existing.remove();
    if (!styleString) return;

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
        body: JSON.stringify({ slug, token: token }),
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

  function handleAlertTriggered(event: any) {
    const alertData = event.alert;
    if (!alertData) {
      console.error('No alert data in Echo event');
      return;
    }

    // Skip if this overlay is not in the target whitelist
    const targetSlugs: string[] | null = alertData.target_overlay_slugs ?? null;
    if (targetSlugs !== null && !targetSlugs.includes(slug)) return;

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
        emotes.load();
        processedData[field] = emotes.parse(processedData[field], emotesField ? processedData[emotesField] : undefined);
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

  const pendingTts = new Map<string, PendingTtsEntry>();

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
    if (targetSlugs !== null && !targetSlugs.includes(slug)) return;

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

  /**
   * On unmount. Drops every waiting alert, cancels a voice still waiting for
   * its delay and stops what is playing, so an OBS browser source that
   * reloads cannot keep talking from the overlay it replaced.
   */
  function destroy(): void {
    alertQueue.clear();
    pendingTts.clear();
    if (ttsPendingTimer !== null) {
      clearTimeout(ttsPendingTimer);
      ttsPendingTimer = null;
    }
    alertSoundPlayer?.pause();
    alertSoundPlayer = null;
    ttsAudioPlayer?.pause();
    ttsAudioPlayer = null;
  }

  /** The render payload's alert parts, once at mount. */
  function loadPayload(json: {
    alert_css_preload?: Record<string, string>;
    alert_sound_preload?: Record<string, string>;
    alert_sources?: unknown;
  }): void {
    alertCssPreload.value = json.alert_css_preload ?? {};
    alertSoundPreload.value = json.alert_sound_preload ?? {};
    installAudioPreloadLinks(alertSoundPreload.value);
    alertSources = toAlertSourceMap(json.alert_sources);
    warmAlertHeadStylesheets(alertSources);
  }

  return {
    currentAlert,
    loadPayload,
    handleAlertTriggered,
    handleTtsAudioReady,
    destroy,
  };
}
