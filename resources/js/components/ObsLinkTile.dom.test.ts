import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp, nextTick, type App } from 'vue';
import ObsLinkTile from './ObsLinkTile.vue';

const TOKEN = 'f'.repeat(64);
const LINK = `https://overlabels.net/overlay/my-tower/#${TOKEN}`;

let app: App | null = null;
let host: HTMLElement;
const writeText = vi.fn(async () => {});

function mount(size: { w: number; h: number } | null = null): HTMLElement {
  app = createApp(ObsLinkTile, { url: LINK, name: 'Chat Tower', size, icon: '<svg></svg>' });
  app.mount(host);
  return host.querySelector<HTMLElement>('[draggable="true"]')!;
}

beforeEach(() => {
  host = document.body.appendChild(document.createElement('div'));
  writeText.mockClear();
  vi.stubGlobal('navigator', { clipboard: { writeText } });
});

afterEach(() => {
  app?.unmount();
  host.remove();
  vi.unstubAllGlobals();
});

describe('ObsLinkTile', () => {
  it('never puts the token on the page, before or after a click', async () => {
    const tile = mount();
    expect(document.body.innerHTML).not.toContain(TOKEN);

    tile.click();
    await nextTick();
    await nextTick();
    expect(tile.textContent).toContain('Link copied');
    expect(document.body.innerHTML).not.toContain(TOKEN);
  });

  it('hands OBS a link that carries the name', () => {
    const data: Record<string, string> = {};
    const event = new Event('dragstart', { bubbles: true });
    Object.assign(event, { dataTransfer: { setData: (type: string, value: string) => (data[type] = value) } });
    mount().dispatchEvent(event);

    const link = `https://overlabels.net/overlay/my-tower/?layer-name=Chat%20Tower#${TOKEN}`;
    expect(data['text/uri-list']).toBe(link);
    expect(data['text/x-moz-url']).toBe(`${link}\nChat Tower`);
  });

  it.each([
    [null, 'Width 1920', 'Height 1080'],
    [{ w: 500, h: 800 }, 'Width 500', 'Height 800'],
  ])('copies the plain link on a click and says the size to type', async (size, width, height) => {
    const tile = mount(size);
    tile.click();
    await nextTick();
    await nextTick();

    expect(writeText).toHaveBeenCalledWith(LINK);
    expect(tile.textContent).toContain(width);
    expect(tile.textContent).toContain(height);
  });
});
