/**
 * Skip a template pass whose inputs did not change.
 *
 * Every product writes the one overlay `data` object, and every write used to
 * re-run the block engine and the tag pass over the whole template, even when
 * the write touched nothing the template shows: a now_ms() expression ticking
 * 60 times a second re-rendered Follower Bowling's lane on every frame
 * (0.27 ms of a 0.40 ms write, measured 2026-12-21).
 *
 * A pass is a pure function of the source, the data and the cache key the
 * caller gives (locale and encoding): the block engine and the tag pass read
 * no clock and roll no dice. So a pass records what it read of `data`, through
 * a proxy, and the next call returns the last result when none of it moved.
 *
 * What a pass can read, and how each is recorded:
 *  - A lookup (`data[key]`) records that key's value and whether it exists.
 *  - An `in` check records whether the key exists. Loop scopes are
 *    prototype-linked to `data`, so their lookups and `in` checks reach the
 *    proxy through the prototype chain and are recorded the same way.
 *  - Enumeration (`for...in` in a foreach, Object.keys, a spread) records the
 *    whole key set: a key appearing or disappearing re-renders. The values it
 *    then reads are lookups, recorded as above, so a value change elsewhere in
 *    the set does not.
 *  - A symbol lookup records the key set too, to stay on the safe side.
 */

interface TemplateReads {
  keys: Map<string, { present: boolean; value: unknown }>;
  keySet: string[] | null;
}

function readsChanged(reads: TemplateReads, raw: Record<string, unknown>): boolean {
  for (const [key, before] of reads.keys) {
    if (key in raw !== before.present || raw[key] !== before.value) return true;
  }

  if (reads.keySet !== null) {
    const now = Object.keys(raw);
    if (now.length !== reads.keySet.length) return true;
    for (let i = 0; i < now.length; i++) {
      if (now[i] !== reads.keySet[i]) return true;
    }
  }

  return false;
}

function recordingData(raw: Record<string, unknown>) {
  const reads: TemplateReads = { keys: new Map(), keySet: null };

  const key = (k: string) => {
    if (!reads.keys.has(k)) reads.keys.set(k, { present: k in raw, value: raw[k] });
  };
  const keySet = () => {
    if (reads.keySet === null) reads.keySet = Object.keys(raw);
  };

  const data = new Proxy(raw, {
    get(target, prop) {
      if (typeof prop === 'string') key(prop);
      else keySet();
      return Reflect.get(target, prop);
    },
    has(target, prop) {
      if (typeof prop === 'string') key(prop);
      else keySet();
      return Reflect.has(target, prop);
    },
    ownKeys(target) {
      keySet();
      return Reflect.ownKeys(target);
    },
    getOwnPropertyDescriptor(target, prop) {
      keySet();
      return Reflect.getOwnPropertyDescriptor(target, prop);
    },
  });

  return { data, reads };
}

export type TemplateMemo = (
  source: string,
  raw: Record<string, unknown>,
  cacheKey: string,
  render: (data: Record<string, unknown>) => string,
) => string;

/**
 * One memo per template slot (the overlay HTML, the overlay CSS): it holds the
 * last pass only. `raw` must be the plain object, never Vue's reactive proxy,
 * and it must be replaced rather than edited in place, which every writer of
 * the overlay data does.
 */
export function createTemplateMemo(): TemplateMemo {
  let last: { source: string; cacheKey: string; reads: TemplateReads; result: string } | null = null;

  return (source, raw, cacheKey, render) => {
    if (last !== null && last.source === source && last.cacheKey === cacheKey && !readsChanged(last.reads, raw)) {
      return last.result;
    }

    const recorder = recordingData(raw);
    const result = render(recorder.data);
    last = { source, cacheKey, reads: recorder.reads, result };
    return result;
  };
}
