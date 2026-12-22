import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, type App } from 'vue';

/**
 * Alerts through the real OverlayRenderer in happy-dom: the queue, the source
 * an alert renders from, its styles and head, its sound and its voice. The
 * render endpoint, the alert-source endpoint, Reverb and Audio are faked.
 */

// ── Reverb ───────────────────────────────────────────────────────────────────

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

// ── Audio ────────────────────────────────────────────────────────────────────

let played: Array<{ src: string; at: number }> = [];
// Every player that was started, and whether it was paused since.
let players: FakeAudio[] = [];

class FakeAudio {
  currentTime = 0;
  paused = true;
  constructor(public src: string) {
    players.push(this);
  }
  play() {
    played.push({ src: this.src, at: Date.now() });
    this.paused = false;
    return Promise.resolve();
  }
  pause() {
    this.paused = true;
  }
}

// ── Endpoints ────────────────────────────────────────────────────────────────

const SLUG = 'alerts-test';
let sourceRequests: Array<Record<string, unknown>> = [];

function renderPayload() {
  return {
    template: { html: '<p class="title">[[[c:title]]]</p>', css: '', head: null, tags: [], compiled_css: '' },
    data: { user_twitch_id: '1234', 'c:title': 'Lane' },
    alert_css_preload: { 'follow-alert': '.shout{color:red}', 'big-alert': '.big{color:blue}' },
    alert_sound_preload: {},
    alert_sources: {},
  };
}

function json(body: unknown) {
  return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
}

let app: App | null = null;
let host: HTMLElement | null = null;

beforeEach(() => {
  handlers = {};
  played = [];
  players = [];
  sourceRequests = [];
  (window as unknown as { Echo: unknown }).Echo = fakeEcho();
  vi.stubGlobal('Audio', FakeAudio);
  vi.stubGlobal(
    'fetch',
    vi.fn(async (url: string, init?: RequestInit) => {
      if (String(url).includes('alert-source')) {
        sourceRequests.push(JSON.parse(String(init?.body ?? '{}')));
        return json({ head: '', html: '<p class="big">[[[event.amount]]] big</p>', css: '', version: 'v9', compiled_css: '.big{color:green}' });
      }
      return json(renderPayload());
    }),
  );
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  host = null;
  for (const el of document.head.querySelectorAll('#alert-style, #alert-compiled-style, [data-alert-head]')) el.remove();
  vi.unstubAllGlobals();
});

async function mountRenderer(): Promise<void> {
  const { default: OverlayRenderer } = await import('@/components/OverlayRenderer.vue');
  host = document.createElement('div');
  document.body.appendChild(host);
  app = createApp(OverlayRenderer, { slug: SLUG, token: 'a'.repeat(64) });
  app.use(createPinia());
  app.mount(host);
  await vi.waitFor(() => expect(host?.querySelector('.title')?.textContent).toBe('Lane'));
  await vi.waitFor(() => expect(handlers['.alert.triggered']).toBeTypeOf('function'));
}

let nextId = 1;
function follow(overrides: Record<string, unknown> = {}) {
  return {
    alert: {
      html: '<p class="shout">[[[event.user_name]]] followed [[[c:title]]]</p>',
      css: '.shout{font-weight:bold}',
      head: '<link rel="stylesheet" href="https://fonts.example/a.css">',
      data: { 'event.user_name': 'ada' },
      duration: 300,
      alert_template_slug: 'follow-alert',
      alert_template_version: 'v1',
      alert_id: `alert-${nextId++}`,
      timestamp: Math.floor(Date.now() / 1000),
      ...overrides,
    },
  };
}

const shown = () => host?.querySelector('.alert-content')?.textContent ?? null;

describe('OverlayRenderer alerts', () => {
  it("renders an alert with the overlay's data, its own CSS after its compiled CSS, and its head", async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow());

    await vi.waitFor(() => expect(shown()).toBe('ada followed Lane'));
    const compiled = document.getElementById('alert-compiled-style');
    const own = document.getElementById('alert-style');
    expect(compiled?.textContent).toBe('.shout{color:red}');
    expect(own?.textContent).toBe('.shout{font-weight:bold}');
    expect(compiled?.compareDocumentPosition(own!)).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
    expect(document.head.querySelector('[data-alert-head]')?.getAttribute('href')).toBe('https://fonts.example/a.css');
  });

  it('encodes an ordinary tag, and does not encode a chat message field a second time', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](
      follow({
        html: '<p class="a">[[[event.user_name]]]</p><p class="b">[[[event.message.text]]]</p>',
        data: { 'event.user_name': '<i>ada</i>', 'event.message.text': 'hi <b>there</b>' },
      }),
    );

    await vi.waitFor(() => expect(host?.querySelector('.alert-content .a')).not.toBeNull());
    expect(host?.querySelector('.alert-content .a')?.textContent).toBe('<i>ada</i>');
    expect(host?.querySelector('.alert-content .b')?.textContent).toBe('hi <b>there</b>');
  });

  it('ignores an alert targeted at other overlays, and shows one targeted at this one', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow({ target_overlay_slugs: ['some-other-overlay'] }));
    await new Promise((r) => setTimeout(r, 100));
    expect(shown()).toBeNull();

    handlers['.alert.triggered'](follow({ target_overlay_slugs: [SLUG] }));
    await vi.waitFor(() => expect(shown()).toBe('ada followed Lane'));
  });

  it('lets alerts take turns: the second shows after the first has gone', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow({ data: { 'event.user_name': 'ada' } }));
    handlers['.alert.triggered'](follow({ data: { 'event.user_name': 'grace' } }));

    await vi.waitFor(() => expect(shown()).toBe('ada followed Lane'));
    await vi.waitFor(() => expect(shown()).toBeNull(), { timeout: 2000 });
    await vi.waitFor(() => expect(shown()).toBe('grace followed Lane'), { timeout: 2000 });
  });

  it('plays the sound when the alert reaches the screen, not when it arrives', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow({ alert_sound_url: 'https://sounds.example/one.mp3' }));
    handlers['.alert.triggered'](follow({ alert_sound_url: 'https://sounds.example/two.mp3' }));

    await vi.waitFor(() => expect(played.map((p) => p.src)).toEqual(['https://sounds.example/one.mp3']));
    await vi.waitFor(() => expect(played.map((p) => p.src)).toEqual(['https://sounds.example/one.mp3', 'https://sounds.example/two.mp3']), {
      timeout: 2000,
    });
  });

  it('holds a voice that arrives while its alert waits, and plays it its delay after the alert shows', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow({ alert_id: 'first' }));
    handlers['.alert.triggered'](follow({ alert_id: 'second', tts_delay_ms: 200, data: { 'event.user_name': 'grace' } }));
    handlers['.tts.ready']({ alert_id: 'second', audio_url: 'https://voice.example/second.mp3' });

    await vi.waitFor(() => expect(shown()).toBe('ada followed Lane'));
    expect(played).toEqual([]);

    await vi.waitFor(() => expect(shown()).toBe('grace followed Lane'), { timeout: 2000, interval: 5 });
    const secondShownAt = Date.now();

    await vi.waitFor(() => expect(played.map((p) => p.src)).toEqual(['https://voice.example/second.mp3']), { timeout: 2500 });
    // The voice waits its 200 ms after the alert shows, less the poll above.
    expect(played[0].at - secondShownAt).toBeGreaterThanOrEqual(150);
  });

  it('ignores a voice targeted at other overlays', async () => {
    await mountRenderer();
    handlers['.tts.ready']({ alert_id: 'stray', audio_url: 'https://voice.example/stray.mp3', target_overlay_slugs: ['some-other-overlay'] });
    handlers['.tts.ready']({ alert_id: 'late', audio_url: 'https://voice.example/late.mp3' });

    await vi.waitFor(() => expect(played.map((p) => p.src)).toEqual(['https://voice.example/late.mp3']));
  });

  it('fetches the source of an alert that arrived without one, and renders it', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](
      follow({
        html: '',
        css: '',
        head: '',
        source_omitted: true,
        alert_template_slug: 'big-alert',
        alert_template_version: 'v9',
        data: { 'event.amount': '500' },
      }),
    );

    await vi.waitFor(() => expect(shown()).toBe('500 big'));
    expect(sourceRequests).toEqual([{ slug: 'big-alert', token: 'a'.repeat(64) }]);
    expect(document.getElementById('alert-compiled-style')?.textContent).toBe('.big{color:green}');
  });

  // An alert with no CSS of its own used to keep the previous alert's: the
  // old style was only replaced when the new alert brought one.
  it("does not carry an alert's CSS over to the next alert that has none", async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow({ css: '.shout{font-weight:bold}' }));
    await vi.waitFor(() => expect(document.getElementById('alert-style')?.textContent).toBe('.shout{font-weight:bold}'));

    handlers['.alert.triggered'](follow({ css: '', data: { 'event.user_name': 'grace' } }));
    await vi.waitFor(() => expect(shown()).toBe('grace followed Lane'), { timeout: 2000 });

    expect(document.getElementById('alert-style')).toBeNull();
  });

  // An OBS browser source that reloads unmounts the overlay. Nothing it
  // scheduled may play after that, and nothing it is playing may go on.
  it('on unmount, stops the sound and the voice and plays no voice still waiting for its delay', async () => {
    await mountRenderer();
    handlers['.alert.triggered'](follow({ alert_id: 'loud', alert_sound_url: 'https://sounds.example/loud.mp3', tts_delay_ms: 300 }));
    await vi.waitFor(() => expect(shown()).toBe('ada followed Lane'));
    // A voice that plays at once, then one that waits for its alert's delay.
    // In this order: a newer voice cancels a waiting one.
    handlers['.tts.ready']({ alert_id: 'other', audio_url: 'https://voice.example/now.mp3' });
    await vi.waitFor(() => expect(played.map((p) => p.src)).toContain('https://voice.example/now.mp3'));
    handlers['.tts.ready']({ alert_id: 'loud', audio_url: 'https://voice.example/loud.mp3' });

    app?.unmount();
    app = null;

    expect(players.filter((p) => !p.paused).map((p) => p.src)).toEqual([]);
    await new Promise((r) => setTimeout(r, 450));
    expect(played.map((p) => p.src)).not.toContain('https://voice.example/loud.mp3');
  });
});
