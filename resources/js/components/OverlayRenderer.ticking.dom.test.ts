import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App } from 'vue';

/**
 * Timer and random controls through the real OverlayRenderer in happy-dom.
 * They tick in the overlay itself: the server sends a timer's state and a
 * random control's range once, at load or in a broadcast, and the overlay
 * counts and rolls on its own clock. setInterval and Date are faked so the
 * tests can move that clock; the render endpoint and Reverb are faked too.
 */

let handlers: Record<string, (event: unknown) => void> = {};

function inert(): unknown {
  const fn = () => proxy;
  const proxy: unknown = new Proxy(fn, { get: (_target, key) => (key === 'then' ? undefined : proxy), apply: () => proxy });
  return proxy;
}

function fakeEcho() {
  const channel = {
    listen(name: string, handler: (event: unknown) => void) {
      handlers[name] = handler;
      return channel;
    },
    subscribed: () => channel,
    error: () => channel,
    stopListening: () => channel,
    listenForWhisper: () => channel,
    notification: () => channel,
  };
  return { private: () => channel, channel: () => channel, leave: () => {}, leaveChannel: () => {}, connector: inert(), socketId: () => 'test' };
}

const SLUG = 'ticking-test';
const START = new Date('2026-12-22T12:00:00Z').getTime();
const iso = (ms: number) => new Date(ms).toISOString();

const HTML = [
  '<p class="clock">[[[c:clock]]]</p>',
  '<p class="clock-running">[[[c:clock:running]]]</p>',
  '<p class="dice">[[[c:dice]]]</p>',
  '<p class="countdown">[[[c:list:queue:countdown]]]</p>',
].join('');

let payload: Record<string, unknown> = {};

function renderPayload(extra: Record<string, unknown> = {}) {
  return {
    template: { html: HTML, css: '', head: null, tags: ['c:clock', 'c:clock:running', 'c:dice', 'c:list:queue:countdown'], compiled_css: '' },
    data: { user_twitch_id: '1234', 'c:clock': '', 'c:dice': '' },
    timer_states: {},
    random_controls: [],
    ...extra,
  };
}

let app: App | null = null;
let host: HTMLElement | null = null;

beforeEach(() => {
  handlers = {};
  payload = renderPayload();
  vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'], now: START });
  (window as unknown as { Echo: unknown }).Echo = fakeEcho();
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => new Response(JSON.stringify(payload), { status: 200, headers: { 'Content-Type': 'application/json' } })),
  );
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  host = null;
  vi.useRealTimers();
  vi.unstubAllGlobals();
});

async function mountRenderer(): Promise<void> {
  const { default: OverlayRenderer } = await import('@/components/OverlayRenderer.vue');
  host = document.createElement('div');
  document.body.appendChild(host);
  app = createApp(OverlayRenderer, { slug: SLUG, token: 'a'.repeat(64) });
  app.use(createPinia());
  app.mount(host);
  await vi.waitFor(() => expect(host?.querySelector('.clock')).not.toBeNull());
  await vi.waitFor(() => expect(handlers['.control.updated']).toBeTypeOf('function'));
}

const text = (selector: string) => host?.querySelector(selector)?.textContent ?? null;

// Lets Vue render what a write changed, without moving the clock.
async function settle(): Promise<void> {
  for (let i = 0; i < 3; i++) await nextTick();
}

async function advance(ms: number): Promise<void> {
  vi.advanceTimersByTime(ms);
  await Promise.resolve();
}

function timerState(overrides: Record<string, unknown> = {}) {
  return { mode: 'countup', base_seconds: 0, offset_seconds: 0, running: false, started_at: null, target_datetime: null, ...overrides };
}

describe('OverlayRenderer timer controls', () => {
  it('counts a running count-up timer from its start, and marks it running', async () => {
    payload = renderPayload({ timer_states: { clock: timerState({ running: true, offset_seconds: 10, started_at: iso(START - 5000) }) } });
    await mountRenderer();

    await vi.waitFor(() => expect(text('.clock')).toBe('15'));
    expect(text('.clock-running')).toBe('1');

    await advance(2000);
    await vi.waitFor(() => expect(text('.clock')).toBe('17'));
  });

  it('counts a countdown down to 0 and no further', async () => {
    payload = renderPayload({ timer_states: { clock: timerState({ mode: 'countdown', base_seconds: 3, running: true, started_at: iso(START) }) } });
    await mountRenderer();

    await vi.waitFor(() => expect(text('.clock')).toBe('3'));
    await advance(2000);
    await vi.waitFor(() => expect(text('.clock')).toBe('1'));
    await advance(5000);
    await vi.waitFor(() => expect(text('.clock')).toBe('0'));
  });

  it('shows a paused timer at its offset, marked not running, and does not tick it', async () => {
    payload = renderPayload({ timer_states: { clock: timerState({ offset_seconds: 42 }) } });
    const setInterval = vi.spyOn(window, 'setInterval');
    await mountRenderer();

    // A timer ticks every 250 ms; nothing else in the overlay uses that period.
    expect(setInterval.mock.calls.filter(([, ms]) => ms === 250)).toEqual([]);

    await vi.waitFor(() => expect(text('.clock')).toBe('42'));
    expect(text('.clock-running')).toBe('0');
    await advance(3000);
    expect(text('.clock')).toBe('42');
  });

  it('counts to a moment, and stops its interval once it gets there', async () => {
    // Half a second of slack: vi.waitFor moves the faked clock while mount is polled.
    payload = renderPayload({ timer_states: { clock: timerState({ mode: 'countto', target_datetime: iso(START + 2500) }) } });
    await mountRenderer();

    expect(text('.clock')).toBe('2');
    expect(text('.clock-running')).toBe('1');
    const withClock = vi.getTimerCount();
    await advance(3000);
    await settle();
    expect(text('.clock')).toBe('0');
    expect(vi.getTimerCount()).toBe(withClock - 1);
  });

  it('starts, restarts and pauses a timer from a broadcast', async () => {
    await mountRenderer();

    handlers['.control.updated']({
      key: 'clock',
      type: 'timer',
      overlay_slug: '',
      timer_state: timerState({ running: true, started_at: iso(START - 7000) }),
    });
    await vi.waitFor(() => expect(text('.clock')).toBe('7'));
    await advance(1000);
    await vi.waitFor(() => expect(text('.clock')).toBe('8'));

    handlers['.control.updated']({ key: 'clock', type: 'timer', overlay_slug: '', timer_state: timerState({ offset_seconds: 8 }) });
    await vi.waitFor(() => expect(text('.clock-running')).toBe('0'));
    await advance(3000);
    expect(text('.clock')).toBe('8');
  });

  it("follows a List's expiry: counts to it, and blanks the countdown when the expiry is cleared", async () => {
    await mountRenderer();
    vi.setSystemTime(START);

    handlers['.list.updated']({ slug: 'queue', items: [], expires_at: START / 1000 + 4 });
    await settle();
    expect(text('.countdown')).toBe('4');
    await advance(1000);
    await settle();
    expect(text('.countdown')).toBe('3');

    handlers['.list.updated']({ slug: 'queue', items: [], expires_at: null });
    await settle();
    expect(text('.countdown')).toBe('');
    await advance(2000);
    await settle();
    expect(text('.countdown')).toBe('');
  });
});

describe('OverlayRenderer random controls', () => {
  function rolls(): number[] {
    return [Number(text('.dice'))];
  }

  it('rolls a value in its range at load, and rolls again every interval', async () => {
    payload = renderPayload({ random_controls: [{ key: 'dice', min: 1, max: 6, interval: 500 }] });
    const random = vi.spyOn(Math, 'random');
    await mountRenderer();

    await vi.waitFor(() => expect(text('.dice')).toMatch(/^[1-6]$/));
    const before = random.mock.calls.length;
    await advance(1500);
    expect(random.mock.calls.length - before).toBe(3);
    expect(rolls().every((n) => n >= 1 && n <= 6)).toBe(true);
  });

  it('rolls inside a range given upside down', async () => {
    payload = renderPayload({ random_controls: [{ key: 'dice', min: 6, max: 1, interval: 100 }] });
    vi.spyOn(Math, 'random').mockReturnValue(0);
    await mountRenderer();

    await vi.waitFor(() => expect(text('.dice')).toBe('1'));
  });

  it('starts rolling from a broadcast, and stops when a plain value replaces it', async () => {
    await mountRenderer();
    const random = vi.spyOn(Math, 'random').mockReturnValue(0.99);

    handlers['.control.updated']({ key: 'dice', type: 'number', overlay_slug: '', random_state: { min: 10, max: 20, interval: 200 } });
    await vi.waitFor(() => expect(text('.dice')).toBe('20'));

    handlers['.control.updated']({ key: 'dice', type: 'number', overlay_slug: '', value: '7' });
    await vi.waitFor(() => expect(text('.dice')).toBe('7'));
    const calls = random.mock.calls.length;
    await advance(1000);
    expect(random.mock.calls.length).toBe(calls);
    expect(text('.dice')).toBe('7');
  });
});

describe('OverlayRenderer ticking controls on unmount', () => {
  it('stops every timer and random interval', async () => {
    payload = renderPayload({
      timer_states: { clock: timerState({ running: true, started_at: iso(START) }) },
      random_controls: [{ key: 'dice', min: 1, max: 6, interval: 100 }],
    });
    const random = vi.spyOn(Math, 'random');
    const setInterval = vi.spyOn(window, 'setInterval');
    const clearInterval = vi.spyOn(window, 'clearInterval');
    await mountRenderer();
    await vi.waitFor(() => expect(text('.dice')).toMatch(/^[1-6]$/));

    // A timer ticks every 250 ms; nothing else in the overlay uses that period.
    const timerIds = setInterval.mock.results.filter((_, i) => setInterval.mock.calls[i][1] === 250).map((r) => r.value);
    expect(timerIds).toHaveLength(1);

    app?.unmount();
    app = null;

    expect(clearInterval.mock.calls.map(([id]) => id)).toEqual(expect.arrayContaining(timerIds));
    const calls = random.mock.calls.length;
    await advance(2000);
    expect(random.mock.calls.length).toBe(calls);
  });
});
