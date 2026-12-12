import { TAU } from '../geometry';
import type { Formation } from '../types';

/** The ring triangle j sits in (1-based), with ring k holding 6k triangles. */
function ringOf(j: number): number {
  let k = 1;
  while (3 * k * (k + 1) <= j) k++;
  return k;
}

/**
 * Concentric rings, each smaller and twisted a little further than the one
 * outside it, so it reads as a tunnel seen from the front. Ring k holds 6k
 * triangles; the outermost ring spreads whatever is left evenly. Triangles
 * trail along the ring, which makes the swirl.
 */
const vortex: Formation = {
  id: 'vortex',
  target({ j, count, center, radius, rand }) {
    const rings = ringOf(count - 1);
    const k = ringOf(j);
    const first = 3 * (k - 1) * k;
    const size = k < rings ? 6 * k : count - first;
    const i = j - first;
    const u = k / rings;
    const r = radius * Math.pow(u, 1.5);
    const a = rand(1) * TAU + k * 0.45 + (i * TAU) / size;
    const length = Math.min(radius * 0.45, Math.max(radius * 0.03, ((TAU * r) / size) * 1.3));
    return { x: center.x + Math.cos(a) * r, y: center.y + Math.sin(a) * r, angle: a + Math.PI / 2 + 0.6, length };
  },
};

export default vortex;
