import { curveFrom, pointOnCurve, smoothThrough, type Curve } from '../curve';
import { slenderScale, type Point } from '../geometry';
import type { Formation } from '../types';

/** The right half only, x to the right of the body, y down. The mirror copy draws the left half. */
const FOREWING: Point[] = [
  { x: 0.06, y: -0.14 },
  { x: 0.34, y: -0.58 },
  { x: 0.7, y: -0.78 },
  { x: 0.96, y: -0.72 },
  { x: 0.88, y: -0.4 },
  { x: 0.66, y: -0.08 },
  { x: 0.34, y: -0.03 },
];
const HINDWING: Point[] = [
  { x: 0.07, y: 0.06 },
  { x: 0.42, y: 0.08 },
  { x: 0.68, y: 0.28 },
  { x: 0.62, y: 0.58 },
  { x: 0.42, y: 0.74 },
  { x: 0.24, y: 0.6 },
  { x: 0.1, y: 0.28 },
];
const ANTENNA: Point[] = [
  { x: 0.04, y: -0.24 },
  { x: 0.1, y: -0.58 },
  { x: 0.24, y: -0.84 },
  { x: 0.36, y: -0.84 },
];

/** A wing outline shrunk toward its own middle, for the markings inside it. */
function inner(wing: Point[], scale: number): Point[] {
  const mx = wing.reduce((sum, p) => sum + p.x, 0) / wing.length;
  const my = wing.reduce((sum, p) => sum + p.y, 0) / wing.length;
  return wing.map((p) => ({ x: mx + (p.x - mx) * scale, y: my + (p.y - my) * scale }));
}

const ring = (knots: Point[]): Curve => curveFrom(smoothThrough(knots, true));

const OUTLINE: Curve[] = [ring(FOREWING), ring(HINDWING), curveFrom(smoothThrough(ANTENNA, false))];
const MARKINGS: Curve[] = [ring(inner(FOREWING, 0.6)), ring(inner(HINDWING, 0.55))];
const SPOTS: Curve[] = [ring(inner(FOREWING, 0.25)), ring(inner(HINDWING, 0.22))];

/** More triangles get the markings inside the wings, then the spots inside those. */
function lines(count: number): Curve[] {
  if (count < 40) return OUTLINE;
  if (count < 100) return [...OUTLINE, ...MARKINGS];
  return [...OUTLINE, ...MARKINGS, ...SPOTS];
}

/** The wings are wider than the formation area is tall, so they use a little more than its radius. */
const SPREAD = 1.1;

/**
 * Triangles chained along the outline of half a butterfly and mirrored left to
 * right, so it is symmetrical whatever chat sent. Lines share the triangles in
 * proportion to their length. Stands still while it holds, like the heart.
 */
const butterfly: Formation = {
  id: 'butterfly',
  holdSpin: 0,
  target({ j, count, apex, center, radius }) {
    const curves = lines(count);
    const weight = curves.reduce((sum, c) => sum + c.total, 0);
    let before = 0;
    let curve = curves[0];
    let first = 0;
    let size = count;
    for (let c = 0; c < curves.length; c++) {
      const from = Math.round((count * before) / weight);
      const to = Math.round((count * (before + curves[c].total)) / weight);
      before += curves[c].total;
      if (j < to || c === curves.length - 1) {
        curve = curves[c];
        first = from;
        size = Math.max(1, to - from);
        break;
      }
    }

    const unit = radius * SPREAD;
    const p = pointOnCurve(curve, (j - first + 0.5) / size);
    const spacing = (curve.total * unit) / size;
    const length = Math.min(radius * 0.28, spacing * 1.6) * (0.55 + 0.45 * slenderScale(apex));
    return { x: center.x + p.x * unit, y: center.y + p.y * unit, angle: p.dir, length };
  },
  // Flipped top to bottom, then turned half way round: a left to right mirror.
  copies() {
    return [{ rotate: Math.PI, mirror: true }];
  },
};

export default butterfly;
