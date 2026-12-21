/**
 * One drawn widget kind in an overlay (the checkin globe, the Plinko board,
 * snow, fireworks, the duck pond, Chat Makes Art), and its live instances.
 *
 * Every one of them works the same way. A template tag becomes an empty
 * placeholder element in the compiled HTML; the widget's code is a lazy chunk,
 * downloaded only once a template that uses it is on screen; an instance is
 * mounted into each placeholder and keyed by that element, so a re-render
 * (whose guard leaves the placeholder's children alone) keeps it, and a
 * placeholder that is gone, say behind an `[[[if]]]`, takes its instance with
 * it. A chunk that fails to load leaves the placeholder empty and warns, and
 * the next sync tries again: the overlay itself keeps running.
 */

export interface WidgetInstance {
  destroy(): void;
}

export interface WidgetDefinition<I extends WidgetInstance> {
  /** Named in the warning when the chunk fails to load. */
  name: string;
  /** Does this template source use the widget? */
  uses(source: string): boolean;
  /** The template source with the widget's tags turned into placeholders. */
  replaceTags(source: string): string;
  /** Matches the placeholders. */
  selector: string;
  /** Loads the chunk; resolves to how to mount an instance into a placeholder. */
  load(): Promise<(el: HTMLElement) => I>;
  /** Once, right after an instance is mounted. */
  onMount?(instance: I): void;
  /** On every sync, for every instance: hand it the latest state. */
  update?(instance: I): void;
}

export interface WidgetSlot<I extends WidgetInstance> {
  readonly definition: WidgetDefinition<I>;
  /** Is this element one of the slot's placeholders? */
  holds(el: Element): boolean;
  /** Mounts, updates and removes instances to match the placeholders on screen. */
  sync(): void;
  instances(): IterableIterator<I>;
  readonly size: number;
  destroy(): void;
}

export function createWidgetSlot<I extends WidgetInstance>(definition: WidgetDefinition<I>, container: () => HTMLElement | null): WidgetSlot<I> {
  const instances = new Map<HTMLElement, I>();
  let mount: ((el: HTMLElement) => I) | null = null;
  let loading = false;

  function load(): void {
    if (mount || loading) return;
    loading = true;
    definition
      .load()
      .then((fn) => {
        mount = fn;
        sync();
      })
      .catch((err) => {
        console.warn(`${definition.name} failed to load`, err);
      })
      .finally(() => {
        loading = false;
      });
  }

  function sync(): void {
    if (!mount) {
      load();
      return;
    }
    const root = container();
    if (!root) return;

    const present = new Set<HTMLElement>();
    for (const el of root.querySelectorAll<HTMLElement>(definition.selector)) {
      present.add(el);
      let instance = instances.get(el);
      if (!instance) {
        instance = mount(el);
        instances.set(el, instance);
        definition.onMount?.(instance);
      }
      definition.update?.(instance);
    }

    for (const [el, instance] of instances) {
      if (!present.has(el)) {
        instance.destroy();
        instances.delete(el);
      }
    }
  }

  function destroy(): void {
    for (const instance of instances.values()) instance.destroy();
    instances.clear();
  }

  return {
    definition,
    holds: (el) => el.matches(definition.selector),
    sync,
    instances: () => instances.values(),
    get size() {
      return instances.size;
    },
    destroy,
  };
}
