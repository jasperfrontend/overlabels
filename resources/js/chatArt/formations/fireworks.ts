import { densityScale, slenderScale, TAU } from '../geometry';
import type { Formation } from '../types';

/** How far out each ring of sparks reaches, as a share of its burst. */
const RINGS = [1, 0.62, 0.34];

/** A round with few triangles gets fewer bursts, so each one still reads as a burst. */
function burstCount(count: number, rand: (n: number) => number): number {
  if (count < 8) return 1;
  if (count < 18) return 2;
  return Math.min(3 + Math.floor(rand(0) * 3), Math.floor(count / 7));
}

/**
 * One to five bursts in different spots, each a spray of sparks pointing away
 * from its own middle. Where they are and how big is rolled per round. Bigger
 * bursts get more of the triangles, and each burst takes a run of them in
 * order, so the bursts go off one after another and flying by color gives
 * each burst its own colors. Stands still while it holds: fireworks do not
 * circle each other.
 */
const fireworks: Formation = {
  id: 'fireworks',
  holdSpin: 0,
  target({ j, count, apex, center, radius, rand }) {
    const bursts = burstCount(count, rand);
    const sizes = Array.from({ length: bursts }, (_, b) => (bursts === 1 ? 0.95 : 0.36 + rand(10 + b) * 0.2));
    const weight = sizes.reduce((sum, s) => sum + s, 0);

    let before = 0;
    let burst = 0;
    let first = 0;
    let size = count;
    for (let b = 0; b < bursts; b++) {
      const from = Math.round((count * before) / weight);
      const to = Math.round((count * (before + sizes[b])) / weight);
      before += sizes[b];
      if (j < to || b === bursts - 1) {
        burst = b;
        first = from;
        size = Math.max(1, to - from);
        break;
      }
    }

    // Spread around the middle, wider than tall, each nudged off its spot.
    const spot = rand(1) * TAU + (burst * TAU) / bursts + (rand(20 + burst) - 0.5) * 0.5;
    const away = bursts === 1 ? 0 : 0.55 + rand(30 + burst) * 0.15;
    const cx = center.x + Math.cos(spot) * away * radius;
    const cy = center.y + Math.sin(spot) * away * radius * 0.85;

    const i = j - first;
    const rings = size <= 8 ? 1 : size <= 30 ? 2 : 3;
    const theta = (i / size) * TAU + rand(40 + burst) * TAU;
    const r = sizes[burst] * radius;
    const reach = r * RINGS[i % rings];
    // Long streaks: only the fattest wedges are cut back much.
    const length = Math.max(radius * 0.025, r * 0.7 * densityScale(count) * (0.45 + 0.55 * slenderScale(apex)));
    const d = Math.max(r * 0.08, reach - length);
    return { x: cx + Math.cos(theta) * d, y: cy + Math.sin(theta) * d, angle: theta, length };
  },
};

export default fireworks;
