/**
 * Seeded randomness for Chat Makes Art.
 *
 * The server rolls one seed per round and every copy of the overlay draws the
 * same picture from it, so nothing in the renderer or a formation may call
 * Math.random(). Two tools:
 *
 * - `seededStream()` for preparing a round once, consumed in a fixed order.
 * - `unitHash()` for formations, which must be pure: the same (seed, n) always
 *   gives the same number, whatever was asked before it.
 */

/** mulberry32: a small, fast generator with a 32-bit state. Returns numbers in [0, 1). */
export function seededStream(seed: number): () => number {
  let state = seed >>> 0;
  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let t = state;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}

/** A number in [0, 1) that depends only on the seed and n. */
export function unitHash(seed: number, n: number): number {
  let h = (seed ^ Math.imul((n | 0) + 0x632be5ab, 0x9e3779b1)) >>> 0;
  h = Math.imul(h ^ (h >>> 16), 0x85ebca6b);
  h = Math.imul(h ^ (h >>> 13), 0xc2b2ae35);
  h ^= h >>> 16;
  return (h >>> 0) / 4294967296;
}

/** A second seed derived from the round's seed, so separate concerns never share one stream. */
export function deriveSeed(seed: number, salt: string): number {
  let h = 0x811c9dc5 ^ (seed >>> 0);
  for (let i = 0; i < salt.length; i++) {
    h = Math.imul(h ^ salt.charCodeAt(i), 0x01000193);
  }
  return h >>> 0;
}
