import { curveFrom, pointOnCurve, type Curve } from '../curve';
import { slenderScale, TAU } from '../geometry';
import type { Formation } from '../types';

/** [outer circle, rolling circle]: the first number is how many loops the figure has. Never a shared divisor. */
const SIMPLE: [number, number][] = [
  [3, 1],
  [4, 1],
  [5, 2],
];
const RICH: [number, number][] = [
  [5, 2],
  [7, 2],
  [7, 3],
  [8, 3],
  [9, 4],
];

let cached: { key: string; curve: Curve } | null = null;

/** The curve a pen in a rolling circle draws, scaled so its furthest point is 1 from the middle. */
function figure(big: number, small: number, pen: number): Curve {
  const key = `${big}:${small}:${pen}`;
  if (cached?.key === key) return cached.curve;

  const gap = big - small;
  const hole = gap * pen;
  const samples = 240 * small;
  const points = [];
  for (let i = 0; i <= samples; i++) {
    const t = (i / samples) * TAU * small;
    points.push({
      x: (gap * Math.cos(t) + hole * Math.cos((gap / small) * t)) / (gap + hole),
      y: (gap * Math.sin(t) - hole * Math.sin((gap / small) * t)) / (gap + hole),
    });
  }
  cached = { key, curve: curveFrom(points) };
  return cached.curve;
}

/**
 * Triangles chained along a looping curve, pointing the way it runs. The number
 * of loops and how deep they cut are rolled per round, so the figure is new
 * every time. A small stack gets a simple figure: there are not enough
 * triangles to draw a busy one.
 */
const spirograph: Formation = {
  id: 'spirograph',
  holdSpin: 0.7,
  target({ j, count, apex, center, radius, rand }) {
    const choices = count < 140 ? SIMPLE : RICH;
    const [big, small] = choices[Math.floor(rand(0) * choices.length)];
    // A pen over 1 draws round loops. Just under 1 the loops thin into spikes.
    const curve = figure(big, small, 1.2 + rand(1) * 0.6);
    const p = pointOnCurve(curve, (j + 0.5) / count);
    const spacing = (curve.total * radius) / count;
    const length = Math.min(radius * 0.3, spacing * 2.4) * (0.55 + 0.45 * slenderScale(apex));
    return { x: center.x + p.x * radius, y: center.y + p.y * radius, angle: p.dir, length };
  },
};

export default spirograph;
