import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App } from 'vue';

/**
 * One event, one render. Each handler that writes the overlay's data reaches
 * the screen through a single morphdom pass. These handlers used to follow
 * their write with bump(), a second write of a shallow copy, which changed
 * nothing: Vue had already queued the render. Real renderer in happy-dom;
 * morphdom is the real one, counted.
 */

const probe = vi.hoisted(() => ({ morphs: 0, eventSub: null as null | ((event: unknown) => void) }));

vi.mock('morphdom', async (importOriginal) => {
  const real = (await importOriginal<{ default: (...args: unknown[]) => unknown }>()).default;
  return {
    default: (...args: unknown[]) => {
      probe.morphs++;
      return real(...args);
    },
  };
});

vi.mock('@/composables/useEventSub', () => ({
  useEventSub: (_twitchId: unknown, onMapped: (event: unknown) => void) => {
    probe.eventSub = onMapped;
  },
}));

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

const HTML = [
  '<p class="user">[[[user_name]]]</p>',
  '<p class="tower">[[[tower.count]]]/[[[tower.falling]]]/[[[tower.toppled_by]]]</p>',
  '<p class="checkins">[[[checkins.count]]]</p>',
].join('');

let app: App | null = null;
let host: HTMLElement | null = null;

beforeEach(() => {
  handlers = {};
  probe.morphs = 0;
  probe.eventSub = null;
  vi.resetModules();
  (window as unknown as { Echo: unknown }).Echo = fakeEcho();
  vi.stubGlobal(
    'fetch',
    vi.fn(
      async () =>
        new Response(
          JSON.stringify({
            template: { html: HTML, css: '', head: null, tags: ['user_name', 'tower.count', 'checkins.count'], compiled_css: '' },
            data: { user_twitch_id: '1234', 'tower.count': '0', 'checkins.count': '0' },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
    ),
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

async function mountRenderer(props: Record<string, unknown> = {}): Promise<void> {
  const { default: OverlayRenderer } = await import('@/components/OverlayRenderer.vue');
  host = document.createElement('div');
  document.body.appendChild(host);
  app = createApp(OverlayRenderer, { slug: 'renders-test', token: 'a'.repeat(64), ...props });
  app.use(createPinia());
  app.mount(host);
  await vi.waitFor(() => expect(host?.querySelector('.tower')?.textContent).toBe('0//'));
  await vi.waitFor(() => expect(handlers['.tower.updated']).toBeTypeOf('function'));
}

async function settle(): Promise<void> {
  for (let i = 0; i < 3; i++) await nextTick();
}

const text = (selector: string) => host?.querySelector(selector)?.textContent ?? null;

/** Runs `act`, lets Vue render, and returns how many morphdom passes it took. */
async function renders(act: () => unknown): Promise<number> {
  const before = probe.morphs;
  await act();
  await settle();
  return probe.morphs - before;
}

describe('OverlayRenderer: one event, one render', () => {
  it('a Twitch event', async () => {
    await mountRenderer();
    expect(await renders(() => probe.eventSub?.({ eventType: 'channel.follow', eventData: { user_name: 'ada', user_login: 'ada' } }))).toBe(1);
    expect(text('.user')).toBe('ada');
  });

  it('a tower block, a topple and the end of its hold', async () => {
    await mountRenderer();
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });

    expect(await renders(() => handlers['.tower.updated']({ height: 1, block: { login: 'ada', position: 1, offset: 0.2 } }))).toBe(1);
    expect(text('.tower')).toBe('1//');

    const topple = { height: 0, cleared: true, toppled: { by: 'grace', height: 2 }, block: { login: 'grace', position: 2, offset: 3 } };
    expect(await renders(() => handlers['.tower.updated'](topple))).toBe(1);
    expect(text('.tower')).toBe('2/1/grace');

    expect(await renders(() => vi.advanceTimersByTime(3000))).toBe(1);
    expect(text('.tower')).toBe('0//grace');
  });

  it('a checkin', async () => {
    await mountRenderer();
    expect(await renders(() => handlers['.checkins.updated']({ count: 1, pin: { login: 'ada', city: 'Leiden', lat: '52.1', lng: '4.5' } }))).toBe(1);
    expect(text('.checkins')).toBe('1');
  });

  it("the checkin designer's sample pins, on and off", async () => {
    await mountRenderer({ sample: true });
    const sample = (count: number) =>
      window.dispatchEvent(new MessageEvent('message', { data: { ol: 'checkin-sample', count }, source: window.parent }));

    const on = probe.morphs;
    sample(3);
    await vi.waitFor(() => expect(text('.checkins')).toBe('3'));
    await settle();
    expect(probe.morphs - on).toBe(1);

    const off = probe.morphs;
    sample(0);
    await vi.waitFor(() => expect(text('.checkins')).toBe('0'));
    await settle();
    expect(probe.morphs - off).toBe(1);
  });
});
