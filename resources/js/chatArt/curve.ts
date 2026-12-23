/**
 * Spacing triangles evenly along a line. A formation samples its outline once
 * into a Curve, then asks for points by the fraction of the way along it.
 *
 * Lives outside ./formations/, where every file is read as a formation.
 */

import type { Point } from './geometry';

export interface Curve {
  points: Point[];
  /** Running length at each point. */
  along: number[];
  total: number;
}

export function curveFrom(points: Point[]): Curve {
  const along = [0];
  for (let i = 1; i < points.length; i++) {
    along.push(along[i - 1] + Math.hypot(points[i].x - points[i - 1].x, points[i].y - points[i - 1].y));
  }
  return { points, along, total: along[along.length - 1] };
}

/** The point at fraction u (0 to 1) of the way along, and the direction the curve runs there. */
export function pointOnCurve({ points, along, total }: Curve, u: number): { x: number; y: number; dir: number } {
  const target = Math.max(0, Math.min(1, u)) * total;
  let lo = 0;
  let hi = points.length - 1;
  while (hi - lo > 1) {
    const mid = (lo + hi) >> 1;
    if (along[mid] <= target) lo = mid;
    else hi = mid;
  }
  const a = points[lo];
  const b = points[hi];
  const f = (target - along[lo]) / (along[hi] - along[lo] || 1);
  return { x: a.x + (b.x - a.x) * f, y: a.y + (b.y - a.y) * f, dir: Math.atan2(b.y - a.y, b.x - a.x) };
}

/** A smooth line through the knots (Catmull-Rom). `closed` joins the last knot back to the first. */
export function smoothThrough(knots: Point[], closed: boolean, perSpan = 24): Point[] {
  const n = knots.length;
  const at = (i: number): Point => knots[closed ? (i + n) % n : Math.max(0, Math.min(n - 1, i))];
  const spans = closed ? n : n - 1;
  const out: Point[] = [];
  for (let s = 0; s < spans; s++) {
    const [p0, p1, p2, p3] = [at(s - 1), at(s), at(s + 1), at(s + 2)];
    for (let i = 0; i < perSpan; i++) {
      const t = i / perSpan;
      const blend = (a: number, b: number, c: number, d: number): number =>
        0.5 * (2 * b + (c - a) * t + (2 * a - 5 * b + 4 * c - d) * t * t + (3 * b - a - 3 * c + d) * t * t * t);
      out.push({ x: blend(p0.x, p1.x, p2.x, p3.x), y: blend(p0.y, p1.y, p2.y, p3.y) });
    }
  }
  out.push(at(spans));
  return out;
}
