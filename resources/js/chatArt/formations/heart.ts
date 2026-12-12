import { TAU } from '../geometry';
import type { Formation } from '../types';

const SAMPLES = 480;

/**
 * The classic heart curve, sampled once with its running arc length, so
 * triangles can be spaced evenly along it. Centered on (0, 0), x from -16 to
 * 16, y from -14.5 (top of the lobes) to 14.5 (the point, canvas y grows down).
 */
const CURVE = (() => {
  const points: { x: number; y: number }[] = [];
  const along: number[] = [0];
  for (let i = 0; i <= SAMPLES; i++) {
    const t = (i / SAMPLES) * TAU;
    points.push({
      x: 16 * Math.pow(Math.sin(t), 3),
      y: -(13 * Math.cos(t) - 5 * Math.cos(2 * t) - 2 * Math.cos(3 * t) - Math.cos(4 * t)) - 2.5,
    });
    if (i > 0) along.push(along[i - 1] + Math.hypot(points[i].x - points[i - 1].x, points[i].y - points[i - 1].y));
  }
  return { points, along, total: along[SAMPLES] };
})();

/** The point at fraction u of the way round the curve, and the direction the curve runs there. */
function pointAt(u: number): { x: number; y: number; dir: number } {
  const target = (((u % 1) + 1) % 1) * CURVE.total;
  let lo = 0;
  let hi = SAMPLES;
  while (hi - lo > 1) {
    const mid = (lo + hi) >> 1;
    if (CURVE.along[mid] <= target) lo = mid;
    else hi = mid;
  }
  const a = CURVE.points[lo];
  const b = CURVE.points[hi];
  const span = CURVE.along[hi] - CURVE.along[lo] || 1;
  const f = (target - CURVE.along[lo]) / span;
  return { x: a.x + (b.x - a.x) * f, y: a.y + (b.y - a.y) * f, dir: Math.atan2(b.y - a.y, b.x - a.x) };
}

/** Nested hearts, outermost first. More triangles get more rows. */
const ROW_SCALES = [1, 0.7, 0.42, 0.18];
const rowsFor = (count: number): number => (count < 24 ? 1 : count < 60 ? 2 : count < 140 ? 3 : 4);

/**
 * Triangles chained along the outline of a heart, pointing along the curve,
 * with smaller hearts inside once there are enough triangles. Rows share the
 * triangles in proportion to their length. Stands still while it holds: a
 * heart on its side is no longer a heart.
 */
const heart: Formation = {
  id: 'heart',
  holdSpin: 0,
  target({ j, count, center, radius }) {
    const scales = ROW_SCALES.slice(0, rowsFor(count));
    const weight = scales.reduce((sum, s) => sum + s, 0);
    let before = 0;
    let row = 0;
    let firstOfRow = 0;
    let rowCount = count;
    for (let r = 0; r < scales.length; r++) {
      const from = Math.round((count * before) / weight);
      const to = Math.round((count * (before + scales[r])) / weight);
      before += scales[r];
      if (j < to || r === scales.length - 1) {
        row = r;
        firstOfRow = from;
        rowCount = to - from;
        break;
      }
    }

    const unit = (radius / 16) * scales[row];
    const p = pointAt((j - firstOfRow + 0.5) / Math.max(1, rowCount));
    const length = Math.min(radius * 0.35, ((CURVE.total * unit) / Math.max(1, rowCount)) * 1.5);
    return { x: center.x + p.x * unit, y: center.y + p.y * unit, angle: p.dir, length };
  },
};

export default heart;
