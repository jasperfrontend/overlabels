import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import WelcomeDialog from './WelcomeDialog.vue';

vi.mock('@inertiajs/vue3', () => ({
  Link: defineComponent({
    props: { href: { type: String, required: true } },
    setup:
      (props, { slots }) =>
      () =>
        h('a', { href: props.href, onClick: (event: Event) => event.preventDefault() }, slots.default?.()),
  }),
}));

const products = [
  { slug: 'twitch-chat-overlay', name: 'Twitch Chat Overlay', hero: '/a.jpg', line: 'Your chat.' },
  { slug: 'chat-plinko', name: 'Chat Plinko', hero: '/b.jpg', line: 'A chip falls.' },
  { slug: 'snow-overlay', name: 'Snow Overlay for OBS', hero: '/c.jpg', line: 'Snow.' },
];

let app: App | null = null;
let host: HTMLElement;
const post = vi.fn(async () => new Response(null, { status: 204 }));

// Ziggy's plugin puts `route` on every template; the script reads the global.
const routeStub = (name: string, params: Record<string, string> = {}) => `/${name}?${new URLSearchParams(params)}`;

const dialog = () => document.querySelector<HTMLElement>('[role="dialog"]');
const links = () => [...dialog()!.querySelectorAll<HTMLAnchorElement>('a')];

async function mount(show = true): Promise<void> {
  app = createApp(WelcomeDialog, { show, products });
  Object.assign(app.config.globalProperties, { route: routeStub });
  app.mount(host);
  await nextTick();
  await nextTick();
}

beforeEach(() => {
  host = document.body.appendChild(document.createElement('div'));
  post.mockClear();
  vi.stubGlobal('fetch', post);
  vi.stubGlobal('route', routeStub);
});

afterEach(() => {
  app?.unmount();
  host.remove();
  vi.unstubAllGlobals();
});

describe('WelcomeDialog', () => {
  it('links each card to its own install page, and the last link to all products', async () => {
    await mount();

    expect(links().map((link) => link.getAttribute('href'))).toEqual([
      ...products.map((product) => `/products.manage?slug=${product.slug}&from=welcome-dialog`),
      '/products.index?from=welcome-dialog',
    ]);
    products.forEach((product, i) => {
      expect(links()[i].textContent).toContain(product.name);
      expect(links()[i].textContent).toContain(product.line);
    });
  });

  it('reports closing with the button, once', async () => {
    await mount();
    [...dialog()!.querySelectorAll('button')].find((button) => button.textContent?.includes('Maybe later'))!.click();
    await nextTick();

    expect(post).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledWith('/dashboard.welcome-dialog.dismiss?', expect.objectContaining({ method: 'POST', keepalive: true }));
  });

  it('reports closing with Escape', async () => {
    await mount();
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await nextTick();

    expect(post).toHaveBeenCalledTimes(1);
  });

  it('does not report a pick, or going on to all products, as closing', async () => {
    await mount();
    links().forEach((link) => link.click());
    await nextTick();
    app!.unmount();
    app = null;
    await nextTick();

    expect(post).not.toHaveBeenCalled();
  });

  it('stays shut, and reports nothing, when the server says so', async () => {
    await mount(false);

    expect(dialog()).toBeNull();
    expect(post).not.toHaveBeenCalled();
  });
});
