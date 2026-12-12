import { TAU } from '../geometry';
import type { Formation } from '../types';

/** How many rings: as many complete rings of 6, 12, 18, ... triangles as the round fills, at least one. */
function ringCount(count: number): number {
  let rings = 1;
  while (3 * (rings + 1) * (rings + 2) <= count) rings++;
  return rings;
}

/**
 * Concentric rings, each smaller and twisted a little further than the one
 * outside it, so it reads as a tunnel seen from the front. Ring k gets a share
 * of the triangles in proportion to k, so every ring is full: leftovers never
 * end up as a nearly empty outer ring of a few stretched triangles.
 * Triangles trail along their ring, which makes the swirl.
 */
const vortex: Formation = {
  id: 'vortex',
  target({ j, count, center, radius, rand }) {
    const rings = ringCount(count);
    const weight = (rings * (rings + 1)) / 2;
    const startOf = (k: number) => Math.round((count * ((k - 1) * k)) / 2 / weight);

    let k = 1;
    while (k < rings && j >= startOf(k + 1)) k++;
    const first = startOf(k);
    const size = startOf(k + 1) - first;

    const u = k / rings;
    const r = radius * Math.pow(u, 1.5);
    const a = rand(1) * TAU + k * 0.45 + ((j - first) * TAU) / size;
    const length = Math.min(radius * 0.45, Math.max(radius * 0.03, ((TAU * r) / size) * 1.3));
    return { x: center.x + Math.cos(a) * r, y: center.y + Math.sin(a) * r, angle: a + Math.PI / 2 + 0.6, length };
  },
};

export default vortex;
