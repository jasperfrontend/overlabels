import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, type App } from 'vue';
import Show from './show.vue';

const inertia = vi.hoisted(() => ({
  reload: vi.fn(),
  listeners: new Set<(event: unknown) => void>(),
}));

vi.mock('@inertiajs/vue3', () => ({
  Head: { render: () => null },
  Link: { render: () => null },
  router: {
    reload: inertia.reload,
    replaceProp: vi.fn(),
    on: (type: string, listener: (event: unknown) => void) => {
      if (type !== 'navigate') return () => {};
      inertia.listeners.add(listener);
      return () => inertia.listeners.delete(listener);
    },
  },
  usePage: () => ({ props: { auth: { user: {} }, errors: {} } }),
}));

vi.mock('@/layouts/ProductsLayout.vue', () => ({
  default: defineComponent(
    (_, { slots }) =>
      () =>
        h('div', slots.default?.()),
  ),
}));

vi.mock('@/components/AddToObsButton.vue', () => ({ default: { render: () => null } }));

let app: App | null = null;

beforeEach(() => {
  inertia.reload.mockClear();
  inertia.listeners.clear();
  vi.stubGlobal('route', (name: string) => `/${name}`);

  app = createApp(Show, {
    product: {
      slug: 'twitch-chat-overlay',
      name: 'Twitch Chat Overlay',
      description: '',
      category: 'product',
      requires_bot: false,
      hero: null,
      ingredients: [],
      integrations: [],
      notes: [],
      settings: null,
      ready_message: null,
      obs_hint: null,
      designer: null,
      version: 1,
      installed_version: null,
      newer: [],
    },
    installed: null,
    nav: null,
    arrived: false,
    categories: [],
    installed_count: null,
    not_installed_count: null,
    upgrade: null,
    back: null,
  });
  app.config.globalProperties.route = ((name: string) => `/${name}`) as never;
  app.mount(document.body.appendChild(document.createElement('div')));
});

afterEach(() => {
  app?.unmount();
  document.body.innerHTML = '';
  vi.unstubAllGlobals();
});

/** Inertia's own event for a page being shown, and how it got there. */
function navigated(type: 'initial' | 'visit' | 'history'): void {
  inertia.listeners.forEach((listener) => listener({ detail: { page: {}, type } }));
}

describe('the Overview page after browser Back', () => {
  it('asks the server again, because Back shows the page as it was left', () => {
    navigated('history');

    expect(inertia.reload).toHaveBeenCalledTimes(1);
    expect(inertia.reload).toHaveBeenCalledWith({ only: ['installed', 'nav'] });
  });

  it('does not ask twice for a page that just came from the server', () => {
    navigated('initial');
    navigated('visit');

    expect(inertia.reload).not.toHaveBeenCalled();
  });

  it('stops listening once the page is gone', () => {
    expect(inertia.listeners.size).toBe(1);

    app?.unmount();
    app = null;

    expect(inertia.listeners.size).toBe(0);
  });
});
