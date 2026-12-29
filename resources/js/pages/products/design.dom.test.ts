import { afterEach, describe, expect, it, vi } from 'vitest';
import { createApp, defineComponent, h, nextTick, type App } from 'vue';
import Design from './design.vue';

vi.mock('@inertiajs/vue3', () => ({
  Head: { render: () => null },
  Link: { render: () => null },
  router: { reload: vi.fn(), replaceProp: vi.fn() },
  usePage: () => ({ props: { auth: { user: {} } } }),
}));

vi.mock('axios', () => ({
  default: { post: vi.fn(async (_url: string, body: { value: string }) => ({ data: { value: body.value } })), isAxiosError: () => false },
}));

vi.mock('@/layouts/AppLayout.vue', () => ({
  default: defineComponent(
    (_, { slots }) =>
      () =>
        h('div', slots.default?.()),
  ),
}));

// What each Add to OBS button on the page would hand to OBS.
vi.mock('@/components/AddToObsButton.vue', () => ({
  default: defineComponent({
    props: ['template', 'size', 'variant', 'hint'],
    setup: (props) => () => h('i', { class: 'obs-button' }, props.size ? `${props.size.w}x${props.size.h}` : 'canvas'),
  }),
}));

let app: App | null = null;

afterEach(() => {
  app?.unmount();
  document.body.innerHTML = '';
});

const overlay = { id: 7, name: 'Twitch Chat', slug: 'twitch-chat' };

/** The page as the server sends it for a stacked chat feed. */
function mount(stripOverlay = overlay): void {
  app = createApp(Design, {
    product: { slug: 'twitch-chat-overlay', name: 'Twitch Chat' },
    nav: {
      slug: 'twitch-chat-overlay',
      name: 'Twitch Chat',
      category: 'product',
      service: null,
      tabs: [],
      obs: { template: stripOverlay, loaded: false, hint: null, size: { w: 500, h: 800 } },
    },
    overlay,
    preview_url: '',
    presets: [],
    skins: [],
    skin_key: null,
    groups: [{ title: 'Layout', keys: ['layout'] }],
    controls: {
      layout: {
        id: 1,
        key: 'layout',
        label: 'Layout',
        type: 'text',
        value: 'stacked',
        config: { choices: ['stacked', 'ticker'] },
      },
    },
    suggested_fonts: [],
    fonts_url: '',
    saved_presets: [],
    saved_presets_max: 20,
    extras: [],
    stage: [
      { w: 500, h: 800 },
      { w: 1920, h: 80, when: { layout: 'ticker' } },
    ],
    scenes: [],
  });
  app.mount(document.body.appendChild(document.createElement('div')));
}

function sizes(): string[] {
  return Array.from(document.querySelectorAll('.obs-button')).map((button) => button.textContent ?? '');
}

async function pickLayout(value: string): Promise<void> {
  const select = document.querySelector<HTMLSelectElement>('#knob-layout')!;
  select.value = value;
  select.dispatchEvent(new Event('change'));
  await nextTick();
}

describe('Add to OBS on the Design page', () => {
  it('gives both buttons the size of the layout picked just now', async () => {
    mount();
    expect(sizes()).toEqual(['500x800', '500x800']);

    await pickLayout('ticker');
    expect(sizes()).toEqual(['1920x80', '1920x80']);
  });

  it('leaves the size alone when the strip adds another overlay', async () => {
    mount({ id: 8, name: 'Another', slug: 'another' });

    await pickLayout('ticker');
    expect(sizes()).toEqual(['500x800', '1920x80']);
  });
});
