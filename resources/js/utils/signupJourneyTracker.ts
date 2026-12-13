import { router } from '@inertiajs/vue3';
import { describeTarget, JourneyRecorder, scrollDepth } from './signupJourney';

/**
 * Wires JourneyRecorder (utils/signupJourney.ts) to the page: clicks,
 * scrolling, the tab hidden or back, the page closed, and every Inertia
 * page change. Installed once from app.ts. Does nothing at all unless the
 * server's shared `journey` prop is true, and stops for good the moment a
 * page arrives with it false (the account installed something, or its
 * window ran out).
 */

const ENDPOINT = '/journey';

/** A visible, quiet tab still reports its time this often, so "last seen" stays honest. */
const FLUSH_MS = 30_000;

/** Send early once this many events are waiting. */
const EARLY_FLUSH_AT = 50;

let installed = false;

function routeName(): string | null {
  try {
    return (route().current() as string | undefined) ?? null;
  } catch {
    return null;
  }
}

export function installSignupJourney(initialPage: { url: string; props: Record<string, unknown> }): void {
  if (installed || typeof window === 'undefined') return;
  installed = true;

  let recorder: JourneyRecorder | null = null;
  let timer: number | undefined;
  let currentRoute: string | null = null;
  let lastViewUrl: string | null = null;
  let scrollQueued = false;

  function send(): void {
    const batch = recorder?.drain();
    if (!batch) return;

    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const body = new URLSearchParams({ _token: token, events: JSON.stringify(batch.events), active_ms: String(batch.activeMs) });

    // sendBeacon is the one request a closing tab still lets out. It answers
    // false when the browser will not queue it; fetch with keepalive is the
    // nearest thing.
    if (!navigator.sendBeacon?.(ENDPOINT, body)) {
      void fetch(ENDPOINT, { method: 'POST', body, credentials: 'same-origin', keepalive: true }).catch(() => {});
    }
  }

  function sendIfFull(): void {
    if (recorder && recorder.size >= EARLY_FLUSH_AT) send();
  }

  function view(url: string): void {
    if (!recorder || url === lastViewUrl) return;

    recorder.endPage(currentRoute);
    currentRoute = routeName();
    lastViewUrl = url;
    recorder.push({ kind: 'view', route: currentRoute });
    sendIfFull();
  }

  function start(url: string): void {
    if (recorder) return;

    recorder = new JourneyRecorder(() => performance.now(), document.visibilityState === 'visible');
    timer = window.setInterval(send, FLUSH_MS);
    view(url);
  }

  function stop(): void {
    if (!recorder) return;

    recorder.endPage(currentRoute);
    send();
    window.clearInterval(timer);
    recorder = null;
  }

  document.addEventListener(
    'click',
    (event) => {
      if (!recorder || !(event.target instanceof Element)) return;

      const hit = describeTarget(event.target, window.location.origin);
      if (hit) {
        recorder.push({ kind: 'click', route: currentRoute, ...hit });
        sendIfFull();
      }
    },
    true,
  );

  window.addEventListener(
    'scroll',
    () => {
      if (!recorder || scrollQueued) return;
      scrollQueued = true;
      requestAnimationFrame(() => {
        scrollQueued = false;
        recorder?.scrolled(scrollDepth(window.scrollY, window.innerHeight, document.documentElement.scrollHeight));
      });
    },
    { passive: true },
  );

  document.addEventListener('visibilitychange', () => {
    if (!recorder) return;

    if (document.visibilityState === 'hidden') {
      recorder.hidden(currentRoute);
      // Hidden is the last moment a phone reliably lets a page talk, so the
      // batch goes now rather than waiting for a pagehide that may never come.
      send();
    } else {
      recorder.visible(currentRoute);
    }
  });

  window.addEventListener('pagehide', () => {
    if (!recorder) return;

    recorder.endPage(currentRoute);
    recorder.push({ kind: 'leave', route: currentRoute });
    send();
  });

  // Fires for every page change, and also for the first page; view()
  // ignores a page it has already recorded.
  router.on('navigate', (event) => {
    const page = event.detail.page;

    if (page.props.journey === true) {
      start(page.url);
      view(page.url);
    } else {
      stop();
    }
  });

  if (initialPage.props.journey === true) {
    start(initialPage.url);
  }
}
