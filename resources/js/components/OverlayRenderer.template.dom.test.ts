import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, isReactive, nextTick, type App } from 'vue';

/**
 * OverlayRenderer mounted for real in happy-dom, with its edges faked (the
 * render endpoint and Reverb), counting the tag passes it makes over its own
 * template. The tag pass is the last step of every template render, so one
 * pass over the template's source is one render of it.
 */

const MARKER = 'data-template-under-test';
let templatePasses = 0;

vi.mock('@/utils/tagParser', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/utils/tagParser')>();
  return {
    ...actual,
    replaceTagsWithFormatting: (...args: Parameters<typeof actual.replaceTagsWithFormatting>) => {
      if (args[0].includes(MARKER)) templatePasses++;
      return actual.replaceTagsWithFormatting(...args);
    },
  };
});

// Handlers the renderer registers on its private channel, by event name.
let handlers: Record<string, (event: unknown) => void> = {};

/** A stand-in for whatever Echo is asked for that this test does not care about. */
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

function renderPayload() {
  return {
    template: { html: `<p class="title" ${MARKER}>[[[c:title]]]</p>`, css: '', head: null, tags: ['c:title'], compiled_css: '' },
    data: { user_twitch_id: '1234', 'c:title': 'Lane', 'c:clock': '0' },
  };
}

let app: App | null = null;
let host: HTMLElement | null = null;

beforeEach(() => {
  templatePasses = 0;
  handlers = {};
  (window as unknown as { Echo: unknown }).Echo = fakeEcho();
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => new Response(JSON.stringify(renderPayload()), { status: 200, headers: { 'Content-Type': 'application/json' } })),
  );
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  host = null;
  vi.unstubAllGlobals();
});

async function mountRenderer(): Promise<void> {
  const { default: OverlayRenderer } = await import('@/components/OverlayRenderer.vue');
  host = document.createElement('div');
  document.body.appendChild(host);
  app = createApp(OverlayRenderer, { slug: 'template-test', token: 'a'.repeat(64) });
  app.use(createPinia());
  app.mount(host);

  await vi.waitFor(() => expect(host?.querySelector('.title')?.textContent).toBe('Lane'));
  await vi.waitFor(() => expect(handlers['.control.updated']).toBeTypeOf('function'));
}

const control = (key: string, value: string) => handlers['.control.updated']({ key, value, overlay_slug: '', updated_at: 1 });

describe('OverlayRenderer template renders', () => {
  // A now_ms() expression or a timer rewrites one control many times a
  // second; a template that never shows it must not be rendered again for it.
  it('does not render the template again for a control the template never reads', async () => {
    await mountRenderer();
    const before = templatePasses;

    for (let i = 1; i <= 60; i++) {
      control('clock', String(i));
      await nextTick();
    }

    expect(templatePasses).toBe(before);
  });

  // Every write copies the whole data object. Through Vue's deep proxy that
  // copy read each key through a tracking trap: 0.70 ms of a 0.73 ms write
  // with a 50-message chat window, against 0.21 ms for a plain copy.
  it('keeps the overlay data a plain object, not a deep reactive proxy', async () => {
    await mountRenderer();
    control('title', 'Strike lane');
    await nextTick();

    const state = (app as unknown as { _instance: { setupState: { data: unknown } } })._instance.setupState;
    expect(state.data).toBeTypeOf('object');
    expect(isReactive(state.data)).toBe(false);
  });

  it('renders the new value when a control the template shows changes', async () => {
    await mountRenderer();

    control('title', 'Strike lane');

    await vi.waitFor(() => expect(host?.querySelector('.title')?.textContent).toBe('Strike lane'));
  });
});
