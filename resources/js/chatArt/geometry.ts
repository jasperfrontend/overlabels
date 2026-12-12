/**
 * Geometry shared by the Chat Makes Art renderer and its formations.
 *
 * Every shape is drawn as a fan: triangle k of an n-gon has its tip at the
 * polygon's center and its base on the polygon's edge from vertex k to vertex
 * k + 1. Drawing all n triangles of a shape with the same tip reproduces the
 * polygon exactly, which is what lets the split act start without a jump.
 */

export const TAU = Math.PI * 2;

export interface Point {
  x: number;
  y: number;
}

/**
 * Where a triangle is and which way it points.
 *
 * - `x`, `y`: the triangle's tip, in pixels.
 * - `angle`: the direction from the tip to the middle of the base, in radians
 *   (0 points right, PI / 2 points down, as on a canvas).
 * - `length`: the distance from the tip to the base corners, in pixels.
 */
export interface Pose {
  x: number;
  y: number;
  angle: number;
  length: number;
}

export const clamp01 = (t: number): number => Math.max(0, Math.min(1, t));
export const easeOut = (t: number): number => 1 - Math.pow(1 - t, 3);
export const easeInOut = (t: number): number => (t < 0.5 ? 4 * t * t * t : 1 - Math.pow(-2 * t + 2, 3) / 2);

/** Interpolate between two angles the short way round. */
export function lerpAngle(from: number, to: number, q: number): number {
  const delta = ((((to - from) % TAU) + TAU * 1.5) % TAU) - TAU / 2;
  return from + delta * q;
}

/** Half the apex angle of a fan triangle of an n-gon. */
export const fanHalfAngle = (points: number): number => Math.PI / points;

/**
 * The heading of fan triangle k of an n-gon turned by `rotation`. At rotation 0
 * the polygon's first vertex points straight up.
 */
export const fanHeading = (points: number, k: number, rotation: number): number => rotation + ((k + 0.5) * TAU) / points - Math.PI / 2;

/** Vertex i of an n-gon around (cx, cy). The same convention as fanHeading(). */
export function polygonVertex(cx: number, cy: number, radius: number, points: number, i: number, rotation: number): Point {
  const a = rotation + (i * TAU) / points - Math.PI / 2;
  return { x: cx + Math.cos(a) * radius, y: cy + Math.sin(a) * radius };
}

/** The three corners of a triangle at a pose: tip first, then the two base corners. */
export function triangleCorners(pose: Pose, halfAngle: number): [Point, Point, Point] {
  const a1 = pose.angle - halfAngle;
  const a2 = pose.angle + halfAngle;
  return [
    { x: pose.x, y: pose.y },
    { x: pose.x + Math.cos(a1) * pose.length, y: pose.y + Math.sin(a1) * pose.length },
    { x: pose.x + Math.cos(a2) * pose.length, y: pose.y + Math.sin(a2) * pose.length },
  ];
}

/** Rotate a point about a center. */
export function rotateAbout(p: Point, center: Point, angle: number): Point {
  const dx = p.x - center.x;
  const dy = p.y - center.y;
  const c = Math.cos(angle);
  const s = Math.sin(angle);
  return { x: center.x + dx * c - dy * s, y: center.y + dx * s + dy * c };
}

/**
 * How long a triangle may be, by how fat it is: 1 from a 12-gon's slice
 * down, shrinking to a quarter for a triangle's 120-degree slice. For
 * formations that point every triangle the same way at the same length (Bloom,
 * Starburst), where a few fat wedges would otherwise cover a whole sector.
 */
export const slenderScale = (apex: number): number => Math.min(1, TAU / apex / 12);

/**
 * How much smaller triangles get as a formation fills up, so a stack of
 * hundreds of triangles does not turn into one solid blob. 1 up to about 60
 * triangles, then shrinking with the square root, never below a third.
 */
export const densityScale = (count: number): number => Math.max(0.35, Math.min(1, Math.sqrt(60 / Math.max(1, count))));
