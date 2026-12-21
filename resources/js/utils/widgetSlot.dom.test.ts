import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createWidgetSlot, type WidgetDefinition } from './widgetSlot';

interface Fake {
  el: HTMLElement;
  updates: number;
  destroyed: boolean;
  destroy(): void;
}

let root: HTMLElement;
let mounts: Fake[];

beforeEach(() => {
  root = document.createElement('div');
  root.innerHTML = '<div data-thing></div>';
  document.body.appendChild(root);
  mounts = [];
});

afterEach(() => {
  root.remove();
  vi.restoreAllMocks();
});

function definition(overrides: Partial<WidgetDefinition<Fake>> = {}) {
  const mount = (el: HTMLElement): Fake => {
    const fake: Fake = {
      el,
      updates: 0,
      destroyed: false,
      destroy() {
        fake.destroyed = true;
      },
    };
    mounts.push(fake);
    return fake;
  };
  return {
    name: 'thing',
    uses: (source: string) => source.includes('[[[thing]]]'),
    replaceTags: (source: string) => source.replace('[[[thing]]]', '<div data-thing></div>'),
    selector: '[data-thing]',
    load: vi.fn(async () => mount),
    update: (instance: Fake) => void instance.updates++,
    ...overrides,
  };
}

const settle = () => new Promise((r) => setTimeout(r, 0));

describe('createWidgetSlot', () => {
  it('loads nothing until the first sync, then loads once and mounts', async () => {
    const def = definition();
    const slot = createWidgetSlot(def, () => root);
    expect(def.load).not.toHaveBeenCalled();

    slot.sync();
    slot.sync();
    await settle();

    expect(def.load).toHaveBeenCalledTimes(1);
    expect(mounts).toHaveLength(1);
    expect(mounts[0].el).toBe(root.querySelector('[data-thing]'));
  });

  it('keeps an instance across syncs, running onMount once and update every time', async () => {
    const onMount = vi.fn();
    const slot = createWidgetSlot(definition({ onMount }), () => root);
    slot.sync();
    await settle();
    slot.sync();
    slot.sync();

    expect(mounts).toHaveLength(1);
    expect(onMount).toHaveBeenCalledTimes(1);
    expect(onMount).toHaveBeenCalledWith(mounts[0]);
    expect(mounts[0].updates).toBe(3);
    expect(slot.size).toBe(1);
  });

  it('destroys the instance of a placeholder that is gone, and mounts one for a new placeholder', async () => {
    const slot = createWidgetSlot(definition(), () => root);
    slot.sync();
    await settle();

    root.innerHTML = '<p>no thing</p>';
    slot.sync();
    expect(mounts[0].destroyed).toBe(true);
    expect(slot.size).toBe(0);

    root.innerHTML = '<div data-thing></div><div data-thing></div>';
    slot.sync();
    expect(mounts).toHaveLength(3);
    expect([...slot.instances()]).toEqual([mounts[1], mounts[2]]);
  });

  it('destroys every instance on destroy', async () => {
    root.innerHTML = '<div data-thing></div><div data-thing></div>';
    const slot = createWidgetSlot(definition(), () => root);
    slot.sync();
    await settle();

    slot.destroy();

    expect(mounts.every((m) => m.destroyed)).toBe(true);
    expect(slot.size).toBe(0);
  });

  it('warns when the chunk fails to load, mounts nothing, and tries again on the next sync', async () => {
    const warn = vi.spyOn(console, 'warn').mockImplementation(() => {});
    const load = vi.fn().mockRejectedValueOnce(new Error('offline'));
    const def = definition();
    load.mockImplementation(def.load);
    const slot = createWidgetSlot({ ...def, load }, () => root);

    slot.sync();
    await settle();
    expect(warn).toHaveBeenCalledWith('thing failed to load', expect.any(Error));
    expect(mounts).toHaveLength(0);

    slot.sync();
    await settle();
    expect(load).toHaveBeenCalledTimes(2);
    expect(mounts).toHaveLength(1);
  });

  it('does nothing without a container', async () => {
    let container: HTMLElement | null = null;
    const slot = createWidgetSlot(definition(), () => container);
    slot.sync();
    await settle();
    expect(mounts).toHaveLength(0);

    container = root;
    slot.sync();
    expect(mounts).toHaveLength(1);
  });

  it('knows its own placeholders', () => {
    const slot = createWidgetSlot(definition(), () => root);
    expect(slot.holds(root.querySelector('[data-thing]')!)).toBe(true);
    expect(slot.holds(root)).toBe(false);
  });
});
