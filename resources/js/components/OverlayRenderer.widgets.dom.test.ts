import { createPinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App } from 'vue';

/**
 * The six drawn widgets an overlay can hold (checkin globe, Plinko board,
 * snow, fireworks, duck pond, Chat Makes Art), mounted through the real
 * OverlayRenderer in happy-dom. Each widget's own module is replaced by a fake
 * that records what the renderer asks of it, so what is tested is the
 * renderer's wiring: when a widget loads, mounts, is fed, survives a re-render
 * and is destroyed. The render endpoint, Reverb and the Twitch chat socket are
 * faked too.
 */

interface FakeWidget {
  kind: string;
  el: HTMLElement;
  calls: Array<[string, unknown[]]>;
  destroyed: boolean;
}

const fakes = vi.hoisted(() => ({
  widgets: [] as FakeWidget[],
  loaded: new Set<string>(),
}));

function fakeMount(kind: string, methods: string[]) {
  return (el: HTMLElement, ...args: unknown[]) => {
    // Something inside the placeholder, as a real widget's canvas would be:
    // a re-render that wiped it would be wiping a live widget.
    const inner = document.createElement('i');
    inner.setAttribute('data-fake-widget', kind);
    el.appendChild(inner);

    const widget: FakeWidget = { kind, el, calls: [['mount', args]], destroyed: false };
    fakes.widgets.push(widget);
    const instance: Record<string, (...a: unknown[]) => void> = {
      destroy: () => {
        widget.destroyed = true;
      },
    };
    for (const m of methods) instance[m] = (...a: unknown[]) => void widget.calls.push([m, a]);
    return instance;
  };
}

vi.mock('@/globe/checkinGlobe', () => {
  fakes.loaded.add('globe');
  return { mountCheckinGlobe: fakeMount('globe', ['update', 'setPaused']) };
});
vi.mock('@/plinko/plinkoBoard', () => {
  fakes.loaded.add('plinko');
  return { mountPlinkoBoard: fakeMount('plinko', ['drop', 'moderate']) };
});
vi.mock('@/snow/snowScene', () => {
  fakes.loaded.add('snow');
  return { mountSnowScene: fakeMount('snow', []) };
});
vi.mock('@/fireworks/fireworksShow', () => {
  fakes.loaded.add('fireworks');
  return { mountFireworksShow: fakeMount('fireworks', ['rehearse']) };
});
vi.mock('@/ducks/duckPond', () => {
  fakes.loaded.add('duckPond');
  return { mountDuckPond: fakeMount('duckPond', ['setPond']) };
});
vi.mock('@/chatArt/chatArtStage', () => {
  fakes.loaded.add('chatArt');
  return { mountChatArt: fakeMount('chatArt', ['setState', 'setSample']) };
});

const KINDS = ['globe', 'plinko', 'snow', 'fireworks', 'duckPond', 'chatArt'] as const;
const ALL_WIDGETS =
  '<p class="title">[[[c:title]]]</p>[[[checkin_globe]]][[[plinko_board]]][[[snow_scene]]][[[fireworks_show]]][[[duck_pond]]][[[chat_art]]]';

// ── Reverb ───────────────────────────────────────────────────────────────────

let handlers: Record<string, (event: unknown) => void> = {};
let joined: string[] = [];
// Every Echo listener still registered, and every channel left.
let listening: Array<{ channel: string; event: string; handler: unknown }> = [];
let left: string[] = [];

/** A stand-in for whatever Echo is asked for that this test does not care about. */
function inert(): unknown {
  const fn = () => proxy;
  const proxy: unknown = new Proxy(fn, { get: (_target, key) => (key === 'then' ? undefined : proxy), apply: () => proxy });
  return proxy;
}

function fakeEcho() {
  // One channel object per name, so a listener is known by the channel it is on.
  const channels = new Map<string, unknown>();
  function channelFor(channelName: string) {
    if (channels.has(channelName)) return channels.get(channelName);
    const channel = {
      listen(name: string, handler: (event: unknown) => void) {
        handlers[name] = handler;
        listening.push({ channel: channelName, event: name, handler });
        return channel;
      },
      stopListening(name: string, handler?: (event: unknown) => void) {
        listening = listening.filter((l) => !(l.channel === channelName && l.event === name && (!handler || l.handler === handler)));
        return channel;
      },
      subscribed: () => channel,
      error: () => channel,
      listenForWhisper: () => channel,
      notification: () => channel,
    };
    channels.set(channelName, channel);
    return channel;
  }
  return {
    private: (name: string) => {
      joined.push(name);
      return channelFor(name);
    },
    channel: (name: string) => channelFor(name),
    leave: (name: string) => {
      left.push(name);
    },
    leaveChannel: () => {},
    connector: inert(),
    socketId: () => 'test',
  };
}

// ── Twitch chat ──────────────────────────────────────────────────────────────

let sockets: FakeSocket[] = [];

class FakeSocket {
  onopen: (() => void) | null = null;
  onmessage: ((event: { data: string }) => void) | null = null;
  onerror: (() => void) | null = null;
  onclose: (() => void) | null = null;
  readyState = 1;
  constructor(public url: string) {
    sockets.push(this);
    queueMicrotask(() => this.onopen?.());
  }
  send() {}
  close() {
    this.readyState = 3;
  }
}

function chatLine(login: string, id: string, text: string): string {
  return (
    `@badge-info=;badges=;color=#33AAFF;display-name=${login};emotes=;id=${id};mod=0;room-id=1234;subscriber=0;` +
    `tmi-sent-ts=1700000000000;user-id=${login.length}42;user-type= :${login}!${login}@${login}.tmi.twitch.tv PRIVMSG #streamer :${text}`
  );
}

// ── Mounting ─────────────────────────────────────────────────────────────────

function payload(html: string) {
  return {
    template: { html, css: '', head: null, tags: [], compiled_css: '' },
    data: { user_twitch_id: '1234', user_login: 'streamer', 'c:title': 'Lane', 'c:show': '1' },
    checkins_window: 50,
  };
}

let app: App | null = null;
let host: HTMLElement | null = null;

beforeEach(() => {
  vi.resetModules();
  fakes.widgets.length = 0;
  fakes.loaded.clear();
  handlers = {};
  joined = [];
  listening = [];
  left = [];
  sockets = [];
  (window as unknown as { Echo: unknown }).Echo = fakeEcho();
  vi.stubGlobal('WebSocket', FakeSocket);
});

afterEach(() => {
  app?.unmount();
  app = null;
  host?.remove();
  host = null;
  vi.unstubAllGlobals();
});

async function mountRenderer(html: string, extraProps: Record<string, unknown> = {}): Promise<void> {
  vi.stubGlobal(
    'fetch',
    vi.fn(async () => new Response(JSON.stringify(payload(html)), { status: 200, headers: { 'Content-Type': 'application/json' } })),
  );
  const { default: OverlayRenderer } = await import('@/components/OverlayRenderer.vue');
  host = document.createElement('div');
  document.body.appendChild(host);
  app = createApp(OverlayRenderer, { slug: 'widgets-test', token: 'a'.repeat(64), ...extraProps });
  app.use(createPinia());
  app.mount(host);

  await vi.waitFor(() => expect(host?.querySelector('.title')?.textContent).toBe('Lane'));
}

const mounted = (kind: string) => fakes.widgets.filter((w) => w.kind === kind);
const live = (kind: string) => mounted(kind).filter((w) => !w.destroyed);
const calls = (kind: string, method: string) => mounted(kind).flatMap((w) => w.calls.filter(([m]) => m === method));

async function allSixMounted(): Promise<void> {
  await vi.waitFor(() => {
    for (const kind of KINDS) expect(live(kind), kind).toHaveLength(1);
  });
}

const control = (key: string, value: string) => handlers['.control.updated']({ key, value, overlay_slug: '', updated_at: 1 });

describe('OverlayRenderer widgets', () => {
  it('mounts each widget once, into its own placeholder', async () => {
    await mountRenderer(ALL_WIDGETS);
    await allSixMounted();

    const placeholders: Record<string, string> = {
      globe: 'data-checkin-globe',
      plinko: 'data-plinko-board',
      snow: 'data-snow-scene',
      fireworks: 'data-fireworks-show',
      duckPond: 'data-duck-pond',
      chatArt: 'data-chat-art',
    };
    for (const kind of KINDS) {
      const el = mounted(kind)[0].el;
      expect(el.hasAttribute(placeholders[kind]), kind).toBe(true);
      expect(host?.contains(el), kind).toBe(true);
    }
  });

  it('loads no widget module for a template that has none of their tags', async () => {
    await mountRenderer('<p class="title">[[[c:title]]]</p>');
    await new Promise((r) => setTimeout(r, 50));

    expect([...fakes.loaded]).toEqual([]);
    expect(fakes.widgets).toEqual([]);
  });

  // A re-render rebuilds the HTML around the placeholders. Without the guard
  // that skips their children, every write would wipe the drawn widget.
  it('keeps every widget, and what it drew, across re-renders', async () => {
    await mountRenderer(ALL_WIDGETS);
    await allSixMounted();

    for (let i = 1; i <= 20; i++) {
      control('title', `Lane ${i}`);
      await nextTick();
    }
    await vi.waitFor(() => expect(host?.querySelector('.title')?.textContent).toBe('Lane 20'));

    for (const kind of KINDS) {
      expect(mounted(kind), kind).toHaveLength(1);
      expect(live(kind), kind).toHaveLength(1);
      expect(mounted(kind)[0].el.querySelector(`[data-fake-widget="${kind}"]`), kind).not.toBeNull();
      expect(host?.contains(mounted(kind)[0].el), kind).toBe(true);
    }
  });

  it('destroys every widget when the overlay unmounts', async () => {
    await mountRenderer(ALL_WIDGETS);
    await allSixMounted();

    app?.unmount();
    app = null;

    for (const kind of KINDS) expect(live(kind), kind).toHaveLength(0);
  });

  it('destroys a widget whose placeholder a condition removes, and mounts a new one when it returns', async () => {
    await mountRenderer('<p class="title">[[[c:title]]]</p>[[[if:c:show]]][[[snow_scene]]][[[endif]]]');
    await vi.waitFor(() => expect(live('snow')).toHaveLength(1));

    control('show', '');
    await vi.waitFor(() => expect(live('snow')).toHaveLength(0));

    control('show', '1');
    await vi.waitFor(() => expect(live('snow')).toHaveLength(1));
    expect(mounted('snow')).toHaveLength(2);
  });

  it('hands the fed widgets their live state', async () => {
    await mountRenderer(ALL_WIDGETS);
    await allSixMounted();

    // The globe is handed the checkin pins on every render.
    expect(calls('globe', 'update').length).toBeGreaterThan(0);

    const ponds = calls('duckPond', 'setPond').length;
    handlers['.duck.updated']({});
    expect(calls('duckPond', 'setPond').length).toBeGreaterThan(ponds);

    const rounds = calls('chatArt', 'setState').length;
    handlers['.chat_art.updated']({});
    expect(calls('chatArt', 'setState').length).toBeGreaterThan(rounds);

    // A real overlay draws real rounds, never sample ones.
    expect(calls('chatArt', 'setSample')).toHaveLength(0);
  });

  it('drops a Plinko ball for each drop command in chat, and passes moderation on', async () => {
    await mountRenderer(ALL_WIDGETS);
    await allSixMounted();
    await vi.waitFor(() => expect(sockets.length).toBeGreaterThan(0));
    const socket = sockets[0];

    socket.onmessage?.({ data: chatLine('ada', 'm-1', '!drop') });
    socket.onmessage?.({ data: chatLine('grace', 'm-2', 'hello there') });
    socket.onmessage?.({ data: '@room-id=1234;target-msg-id=m-1;tmi-sent-ts=1700000000001 :tmi.twitch.tv CLEARMSG #streamer :!drop' });

    await vi.waitFor(() => expect(calls('plinko', 'moderate')).toHaveLength(1));
    const drops = calls('plinko', 'drop');
    expect(drops).toHaveLength(1);
    expect(drops[0][1][0]).toMatchObject({ id: 'm-1', login: 'ada' });
  });

  it('joins the duck pond and chat art presence channels in a real overlay', async () => {
    await mountRenderer(ALL_WIDGETS);
    await vi.waitFor(() => expect(handlers['.alert.triggered']).toBeTypeOf('function'));

    expect(joined).toContain('duck-pond.1234');
    expect(joined).toContain('chat-art.1234');
  });

  // An overlay that is unmounted must leave nothing listening: the handlers
  // would keep writing into a dead component, and a presence channel kept
  // joined tells the server a pond or an art stage is still on screen.
  it('on unmount, stops every Echo listener it added and leaves the presence channels', async () => {
    await mountRenderer(ALL_WIDGETS);
    await vi.waitFor(() => expect(handlers['.alert.triggered']).toBeTypeOf('function'));
    expect(listening.filter((l) => l.channel === 'alerts.1234').length).toBeGreaterThan(10);
    expect(listening.some((l) => l.channel === 'twitch-events.1234')).toBe(true);

    app?.unmount();
    app = null;

    expect(listening).toEqual([]);
    expect(left).toEqual(expect.arrayContaining(['duck-pond.1234', 'chat-art.1234']));
    // The alerts channel is shared with whatever else on the page listens on
    // it, so only this overlay's own listeners come off; the channel stays.
    expect(left).not.toContain('alerts.1234');
  });

  it('in a product demo: joins no presence channel, mounts fireworks silent, draws sample art, plays preview scenes', async () => {
    await mountRenderer(ALL_WIDGETS, { sample: true, demo: 'some-product' });
    await allSixMounted();

    expect(joined.filter((name) => name.startsWith('duck-pond.') || name.startsWith('chat-art.'))).toEqual([]);
    expect(calls('fireworks', 'mount')[0][1][0]).toMatchObject({ silent: true });
    expect(calls('chatArt', 'setSample').length).toBeGreaterThan(0);

    const samples = calls('chatArt', 'setSample').length;
    const scene = { ol: 'preview-scene', events: [{ event: 'fireworks.countdown' }, { event: 'chat_art.round', formation: 'heart' }] };
    window.dispatchEvent(new MessageEvent('message', { data: scene, source: window.parent }));

    expect(calls('fireworks', 'rehearse')).toHaveLength(1);
    expect(calls('chatArt', 'setSample').length).toBeGreaterThan(samples);
  });
});

describe('OverlayRenderer alerts', () => {
  it('shows an alert broadcast in the alert layer, with its data', async () => {
    await mountRenderer('<p class="title">[[[c:title]]]</p>');
    await vi.waitFor(() => expect(handlers['.alert.triggered']).toBeTypeOf('function'));

    handlers['.alert.triggered']({
      alert: {
        html: '<p class="shout">[[[event.user_name]]] followed</p>',
        css: '',
        head: '',
        data: { 'event.user_name': 'ada' },
        duration: 5000,
        alert_template_slug: 'follow-alert',
        alert_template_version: 'v1',
        timestamp: Math.floor(Date.now() / 1000),
      },
    });

    await vi.waitFor(() => expect(host?.querySelector('.alert-content .shout')?.textContent).toBe('ada followed'));
  });
});
