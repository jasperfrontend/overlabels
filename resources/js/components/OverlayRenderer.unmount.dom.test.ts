import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, ref, watch, type App } from 'vue';

/**
 * Nothing the overlay scheduled may run after it unmounts. An OBS browser
 * source that reloads unmounts it, and so does a designer preview frame.
 * Real renderer in happy-dom; Reverb, the render endpoint and the emote
 * library are faked.
 */

const emotes = vi.hoisted(() => ({ initialize: null as null | ReturnType<typeof vi.fn> }));

vi.mock('@/composables/useEmoteParser', () => ({
  useEmoteParser: () => ({
    initialize: (emotes.initialize = emotes.initialize ?? vi.fn(async () => {})),
    parseEmotes: (text: string) => text,
    emoteUrl: () => null,
    isReady: ref(false),
  }),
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

let payload: Record<string, unknown> = {};
let app: App | null = null;
let host: HTMLElement | null = null;

beforeEach(() => {
  handlers = {};
  emotes.initialize = null;
  vi.resetModules();
  payload = {
    template: { html: '<p class="tower">[[[tower.count]]]/[[[tower.falling]]]</p>', css: '', head: null, tags: ['tower.count'], compiled_css: '' },
    data: { user_twitch_id: '1234', 'tower.count': '0' },
  };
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

async function mountRenderer() {
  const { default: OverlayRenderer } = await import('@/components/OverlayRenderer.vue');
  host = document.createElement('div');
  document.body.appendChild(host);
  app = createApp(OverlayRenderer, { slug: 'unmount-test', token: 'a'.repeat(64) });
  app.use(createPinia());
  app.mount(host);
  await vi.waitFor(() => expect(host?.querySelector('.tower')?.textContent).toBe('0/'));
  await vi.waitFor(() => expect(handlers['.tower.updated']).toBeTypeOf('function'));
  return (app as unknown as { _instance: { setupState: Record<string, unknown> } })._instance.setupState;
}

function unmount() {
  app?.unmount();
  app = null;
}

describe('OverlayRenderer after unmount', () => {
  it("does not end a topple's hold", async () => {
    const setup = await mountRenderer();
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    handlers['.tower.updated']({ height: 0, cleared: true, toppled: { by: 'grace', height: 2 }, block: { login: 'grace', position: 2, offset: 3 } });

    let writes = 0;
    watch(
      () => setup.data,
      () => writes++,
      { flush: 'sync' },
    );
    unmount();
    const afterUnmount = writes;

    vi.advanceTimersByTime(3000);
    expect(writes).toBe(afterUnmount);
  });

  it('does not start loading the emote library it scheduled, through the idle callback', async () => {
    payload = { ...payload, alerts_need_emotes: true };
    const idle: Array<{ id: number; cb: () => void; cancelled: boolean }> = [];
    vi.stubGlobal('requestIdleCallback', (cb: () => void) => {
      idle.push({ id: idle.length + 1, cb, cancelled: false });
      return idle.length;
    });
    vi.stubGlobal('cancelIdleCallback', (id: number) => {
      const entry = idle.find((i) => i.id === id);
      if (entry) entry.cancelled = true;
    });
    await mountRenderer();
    await vi.waitFor(() => expect(idle).toHaveLength(1));

    unmount();

    for (const entry of idle) if (!entry.cancelled) entry.cb();
    expect(emotes.initialize).not.toHaveBeenCalled();
  });

  it('does not start loading the emote library it scheduled, where there is no idle callback', async () => {
    payload = { ...payload, alerts_need_emotes: true };
    vi.stubGlobal('requestIdleCallback', undefined);
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    await mountRenderer();

    unmount();

    vi.advanceTimersByTime(1000);
    expect(emotes.initialize).not.toHaveBeenCalled();
  });

  it('still loads the emote library when it stays mounted (control)', async () => {
    payload = { ...payload, alerts_need_emotes: true };
    vi.stubGlobal('requestIdleCallback', undefined);
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    await mountRenderer();

    vi.advanceTimersByTime(1000);
    expect(emotes.initialize).toHaveBeenCalledTimes(1);
  });
});
