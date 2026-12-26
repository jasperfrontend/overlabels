import labels from './journeyLabels.json';

/**
 * The void-user tracker: what a brand new account does in the dashboard
 * before it installs anything (App\Support\SignupJourneys on the server).
 *
 * Runs only while the server says so (the shared `journey` prop): a
 * logged-in account in its first 48 hours with no install. Reports to our
 * own /journey endpoint and nowhere else, with navigator.sendBeacon, which
 * is built to survive the tab being closed.
 *
 * Coarse on purpose: a page view (by route name), a click on something
 * clickable (its label and, for a link, the path it points at), how far a
 * page was scrolled, the tab hidden or back, the page closed. Never mouse
 * movement, never what anyone types, never a form field's value.
 *
 * A label is only ever one of our own fixed button texts, journeyLabels.json.
 * What is on screen can be an overlay token, a viewer's name or something the
 * streamer typed, so anything not on that list is a click without a name. The
 * server holds every beacon to the same list. A button missing its name in
 * the timeline goes on the list; never loosen the rule instead.
 */

export type JourneyKind = 'view' | 'click' | 'scroll' | 'hidden' | 'visible' | 'leave';

export interface JourneyEvent {
  kind: JourneyKind;
  /** When it happened, in the tracker's clock (ms). */
  at: number;
  route: string | null;
  target?: string | null;
  href?: string | null;
  value?: number | null;
}

export interface JourneyTarget {
  target: string | null;
  href: string | null;
}

/** What counts as "something clickable". Everything else is a click on nothing. */
const CLICKABLE =
  'a, button, summary, select, label, [role="button"], [role="tab"], [role="menuitem"], [role="option"], [role="switch"], [role="checkbox"], input[type="checkbox"], input[type="radio"], input[type="submit"], [data-journey]';

const LABELS = new Set<string>(labels);

/** Most events one beacon carries; the server refuses more (SignupJourneys::MAX_BATCH). */
export const BATCH_MAX = 100;

/** The text when it is one of our own labels, else null. */
function ownLabel(text: string | null): string | null {
  const clean = (text ?? '').replace(/\s+/g, ' ').trim();

  return LABELS.has(clean) ? clean : null;
}

/**
 * Name the clickable thing a click landed on, or null when it landed on
 * nothing clickable. The first of these that is one of our own labels wins:
 * a `data-journey` attribute, aria-label, title, the visible text.
 */
export function describeTarget(element: Element | null, origin: string): JourneyTarget | null {
  const hit = element?.closest(CLICKABLE);
  if (!hit) return null;

  const target =
    ownLabel(hit.getAttribute('data-journey')) ??
    ownLabel(hit.getAttribute('aria-label')) ??
    ownLabel(hit.getAttribute('title')) ??
    ownLabel(hit.textContent);

  let href: string | null = null;
  const raw = hit.tagName === 'A' ? hit.getAttribute('href') : null;
  if (raw !== null && raw !== '' && !raw.startsWith('#') && !raw.startsWith('javascript:')) {
    try {
      const url = new URL(raw, origin);
      // A path is enough to say where they went; a query string can carry anything.
      href = url.origin === origin ? url.pathname : `external:${url.hostname}`;
    } catch {
      href = null;
    }
  }

  return { target, href };
}

/** How far down the page the bottom of the viewport is, 0-100. */
export function scrollDepth(scrollY: number, viewportHeight: number, pageHeight: number): number {
  if (pageHeight <= viewportHeight) return 100;

  return Math.max(0, Math.min(100, Math.round(((scrollY + viewportHeight) / pageHeight) * 100)));
}

/**
 * The tracker's memory between beacons: queued events, visible time not yet
 * reported, and the deepest scroll on the current page. Pure: the caller
 * owns the clock and the sending, so it can be tested without a browser.
 */
export class JourneyRecorder {
  private queue: JourneyEvent[] = [];
  private visibleSince: number | null;
  private pendingActiveMs = 0;
  private deepest = 0;

  constructor(
    private readonly now: () => number,
    visible: boolean,
  ) {
    this.visibleSince = visible ? now() : null;
  }

  get size(): number {
    return this.queue.length;
  }

  push(event: Omit<JourneyEvent, 'at'>): void {
    this.queue.push({ ...event, at: this.now() });
  }

  scrolled(depth: number): void {
    this.deepest = Math.max(this.deepest, depth);
  }

  /** Close the current page's scroll record, if it scrolled at all. */
  endPage(route: string | null): void {
    if (this.deepest > 0) {
      this.push({ kind: 'scroll', route, value: this.deepest });
    }
    this.deepest = 0;
  }

  hidden(route: string | null): void {
    this.settleVisible();
    this.visibleSince = null;
    this.push({ kind: 'hidden', route });
  }

  visible(route: string | null): void {
    this.visibleSince = this.now();
    this.push({ kind: 'visible', route });
  }

  /**
   * Everything not yet sent, as the server wants it: each event's age
   * instead of a clock time, and the visible time since the last beacon.
   * Null when there is nothing worth a request. Drains what it returns.
   */
  drain(): { events: Array<Omit<JourneyEvent, 'at'> & { ago_ms: number }>; activeMs: number } | null {
    this.settleVisible();

    if (this.queue.length === 0 && this.pendingActiveMs === 0) return null;

    // Whole milliseconds: the clock is performance.now(), which has fractions,
    // and the server only takes integers.
    const now = this.now();
    const batch = this.queue.splice(0, BATCH_MAX).map(({ at, ...event }) => ({ ...event, ago_ms: Math.max(0, Math.round(now - at)) }));
    const activeMs = Math.round(this.pendingActiveMs);
    this.pendingActiveMs = 0;

    return { events: batch, activeMs };
  }

  private settleVisible(): void {
    if (this.visibleSince === null) return;

    const now = this.now();
    this.pendingActiveMs += now - this.visibleSince;
    this.visibleSince = now;
  }
}
