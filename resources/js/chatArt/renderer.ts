import { exitTriangle } from './exits';
import { formationFor } from './formations';
import {
  clamp01,
  easeInOut,
  easeOut,
  fanHalfAngle,
  fanHeading,
  lerpAngle,
  polygonVertex,
  rotateAbout,
  TAU,
  triangleCorners,
  type Point,
  type Pose,
} from './geometry';
import { deriveSeed, seededStream, unitHash } from './random';
import { TIMELINE } from './timeline';
import type { ArtLook, ArtRound, BlendMode, Formation, MirrorCopy } from './types';

/**
 * The Chat Makes Art reveal, as a pure function of time.
 *
 * `createArtRenderer(round).draw(ctx, t, look, width, height)` paints the frame
 * at t milliseconds after the reveal started. Nothing in a frame depends on the
 * frame before it, so any t can be drawn in any order: that is what makes the
 * scrubber work, and what lets an overlay that loads mid-reveal join at the
 * right moment. Every random number comes from the round's seed.
 *
 * The acts and their times are in TIMELINE (formations.json). The exit is the
 * look's preset (exits.ts), inside the same fixed window whichever it is.
 */

/** The subset of a 2D canvas context the renderer uses, so tests can record a frame. */
export interface ArtCanvas {
  clearRect(x: number, y: number, w: number, h: number): void;
  beginPath(): void;
  moveTo(x: number, y: number): void;
  lineTo(x: number, y: number): void;
  closePath(): void;
  fill(fillRule?: CanvasFillRule): void;
  fillStyle: string | CanvasGradient | CanvasPattern;
  globalAlpha: number;
  globalCompositeOperation: GlobalCompositeOperation;
}

export const BLEND_OPS: Record<BlendMode, GlobalCompositeOperation> = {
  difference: 'difference',
  screen: 'screen',
  exclusion: 'exclusion',
  add: 'lighter',
  none: 'source-over',
};

/** How far the triangles of one shape pull apart in the split act, as a share of its radius. */
const SPLIT_GAP = 0.22;
/** How fast a formation turns while it holds, radians per second at speed 1. */
const HOLD_TURN = 0.12;
/** How much a formation grows and shrinks while it holds. */
const BREATH_DEPTH = 0.04;
const BREATH_PERIOD_MS = 700;
/** How far into its flight a triangle is before its mirror copies start to appear. */
const COPIES_FROM = 0.6;
/**
 * Batched drawing groups triangles by opacity, so opacity is rounded to this
 * many steps; otherwise every mirror copy fading in would be its own group.
 */
const ALPHA_STEPS = 32;
/** Triangles per batched path. One huge self-overlapping path costs more to fill than a few smaller ones. */
const BATCH_SIZE = 128;
/** Below this the triangle is invisible and is not drawn. */
const MIN_ALPHA = 0.01;

interface PreparedShape {
  points: number;
  color: string;
  opacity: number;
  /** Where act 1 scatters it to, in units of the stack radius. */
  scatterX: number;
  scatterY: number;
  rotation0: number;
  spinSpeed: number;
  /** -1 or 1, used when the look's direction is `random`. */
  randomDirection: number;
  size: number;
}

interface PreparedTriangle {
  shape: number;
  /** Which fan triangle of its shape, 0 to points - 1. */
  k: number;
  shuffleKey: number;
  /** -1 to 1: how this triangle tumbles in the exit. */
  tumble: number;
}

export interface Stage {
  center: Point;
  /** Radius of a shape in the stack. */
  stackRadius: number;
  /** Radius of the formation area. */
  formationRadius: number;
}

export function stageFor(width: number, height: number): Stage {
  const min = Math.min(width, height);
  return { center: { x: width / 2, y: height / 2 }, stackRadius: min * 0.25, formationRadius: min * 0.44 };
}

/** Every per-shape and per-triangle random number of a round, rolled once from its seed in a fixed order. */
function prepare(round: ArtRound): { shapes: PreparedShape[]; triangles: PreparedTriangle[] } {
  const roll = seededStream(deriveSeed(round.seed, 'shapes'));
  const count = round.shapes.length;
  const shapes = round.shapes.map((s, i): PreparedShape => {
    const a = (i / count) * TAU + roll() * 0.8;
    const d = 0.6 * (0.45 + 0.55 * ((i * 0.618) % 1));
    const palette = round.palette.length ? round.palette : ['#ffffff'];
    return {
      points: Math.max(3, Math.min(30, Math.round(s.points))),
      color: palette[(((Math.round(s.color) - 1) % palette.length) + palette.length) % palette.length],
      opacity: Math.max(0.05, Math.min(1, s.opacity)),
      scatterX: Math.cos(a) * d,
      scatterY: Math.sin(a) * d,
      rotation0: roll() * TAU,
      spinSpeed: 0.4 + roll() * 0.9,
      randomDirection: roll() < 0.5 ? -1 : 1,
      size: 0.85 + roll() * 0.3,
    };
  });

  const triRoll = seededStream(deriveSeed(round.seed, 'triangles'));
  const triangles: PreparedTriangle[] = [];
  shapes.forEach((s, shape) => {
    for (let k = 0; k < s.points; k++) triangles.push({ shape, k, shuffleKey: triRoll(), tumble: triRoll() * 2 - 1 });
  });
  return { shapes, triangles };
}

/** One shape of the stack as it stands before the reveal: where act 1 starts from. */
export interface StackShape {
  points: number;
  color: string;
  opacity: number;
  /** Rotation at the start of act 1, radians. */
  rotation: number;
  /** Radius as a share of the stage's stack radius. */
  size: number;
}

/**
 * The stack as the overlay draws it while chat builds it. The same numbers the
 * reveal starts from, so the stack does not jump when act 1 begins. A shape's
 * numbers depend only on its place in the stack, never on how many follow it,
 * so a shape keeps its look as more arrive.
 */
export function stackShapes(round: ArtRound): StackShape[] {
  return prepare(round).shapes.map((s) => ({ points: s.points, color: s.color, opacity: s.opacity, rotation: s.rotation0, size: s.size }));
}

export interface ArtRenderer {
  draw(ctx: ArtCanvas, t: number, look: ArtLook, width: number, height: number): void;
  /** Total triangles in the round. */
  readonly triangleCount: number;
  readonly formation: Formation;
}

export interface ArtRendererOptions {
  /**
   * Fill every triangle of one color and opacity as one path (even-odd), a few
   * dozen fills a frame instead of thousands. Chromium, which OBS runs, pays a
   * lot per fill under a blend mode. Same-color overlaps differ slightly from
   * one fill per triangle: an even number of overlapping same-color triangles
   * leaves a hole instead of blending again.
   */
  batched?: boolean;
}

export function createArtRenderer(round: ArtRound, { batched = false }: ArtRendererOptions = {}): ArtRenderer {
  const { shapes, triangles } = prepare(round);
  const formation = formationFor(round.formation);
  const formationSeed = deriveSeed(round.seed, 'formation');
  const rand = (n: number) => unitHash(formationSeed, n);
  const copies: MirrorCopy[] = formation.copies?.({ count: triangles.length, rand }) ?? [];
  const holdSpin = formation.holdSpin ?? 1;
  const T = TIMELINE;

  // Triangle order (j) and flight targets depend on the look and the canvas
  // size, not on time, so they are worked out once per change, not per frame.
  let orderKey = '';
  let order: number[] = [];
  let targetKey = '';
  let starts: Pose[] = [];
  let targets: Pose[] = [];

  function directionOf(shape: number, look: ArtLook): number {
    if (look.direction === 'same') return 1;
    if (look.direction === 'alternating') return shape % 2 ? -1 : 1;
    return shapes[shape].randomDirection;
  }

  /** Where a shape is in acts 1 and 2: its center, radius and rotation. */
  function shapeAt(index: number, t: number, look: ArtLook, stage: Stage) {
    const s = shapes[index];
    const k = easeOut(clamp01(t / T.scatterEnd));
    return {
      x: stage.center.x + s.scatterX * stage.stackRadius * k,
      y: stage.center.y + s.scatterY * stage.stackRadius * k,
      r: stage.stackRadius * s.size,
      rotation: s.rotation0 + (directionOf(index, look) * s.spinSpeed * look.speed * Math.min(t, T.flyStart)) / 1000,
    };
  }

  /** Where a triangle is in acts 1 and 2. */
  function stackPose(tri: PreparedTriangle, t: number, look: ArtLook, stage: Stage): Pose {
    const s = shapeAt(tri.shape, t, look, stage);
    const heading = fanHeading(shapes[tri.shape].points, tri.k, s.rotation);
    const gap = t < T.splitStart ? 0 : easeOut(clamp01((t - T.splitStart) / (T.flyStart - T.splitStart))) * s.r * SPLIT_GAP;
    return { x: s.x + Math.cos(heading) * gap, y: s.y + Math.sin(heading) * gap, angle: heading, length: s.r };
  }

  function ensureOrder(look: ArtLook): void {
    if (orderKey === look.order) return;
    orderKey = look.order;
    const indexes = triangles.map((_, i) => i);
    if (look.order === 'shuffle') {
      indexes.sort((a, b) => triangles[a].shuffleKey - triangles[b].shuffleKey);
    } else if (look.order === 'color') {
      const colorOf = (i: number) => round.shapes[triangles[i].shape].color;
      indexes.sort((a, b) => colorOf(a) - colorOf(b) || a - b);
    }
    // `chatter` is the order the shapes arrived in, which is already the index order.
    order = new Array(triangles.length);
    indexes.forEach((tri, j) => (order[tri] = j));
    targetKey = '';
  }

  function ensureTargets(look: ArtLook, stage: Stage, width: number, height: number): void {
    const key = `${width}x${height}:${look.speed}:${look.direction}:${orderKey}`;
    if (key === targetKey) return;
    targetKey = key;
    starts = triangles.map((tri) => stackPose(tri, T.flyStart, look, stage));

    // Each triangle's share of the circle by width, walking the triangles in order.
    const byOrder = triangles.map((_, i) => i).sort((a, b) => order[a] - order[b]);
    const share = new Array<number>(triangles.length);
    let before = 0;
    for (const i of byOrder) {
      const width = 1 / shapes[triangles[i].shape].points;
      share[i] = (before + width / 2) / shapes.length;
      before += width;
    }

    targets = triangles.map((tri, i) =>
      formation.target({
        j: order[i],
        count: triangles.length,
        start: starts[i],
        apex: TAU / shapes[tri.shape].points,
        share: share[i],
        center: stage.center,
        radius: stage.formationRadius,
        rand,
      }),
    );
  }

  function fillTriangle(ctx: ArtCanvas, corners: Point[]): void {
    ctx.beginPath();
    ctx.moveTo(corners[0].x, corners[0].y);
    ctx.lineTo(corners[1].x, corners[1].y);
    ctx.lineTo(corners[2].x, corners[2].y);
    ctx.closePath();
    ctx.fill();
  }

  function draw(ctx: ArtCanvas, t: number, look: ArtLook, width: number, height: number): void {
    ctx.clearRect(0, 0, width, height);
    if (t >= T.end || triangles.length === 0) return;

    const stage = stageFor(width, height);
    ctx.globalCompositeOperation = BLEND_OPS[look.blend] ?? 'difference';

    // Act 1: whole polygons. Same corners as the fan triangles, drawn as one
    // path per shape so a blend mode cannot show the seams between them.
    if (t < T.splitStart) {
      shapes.forEach((s, i) => {
        const at = shapeAt(i, t, look, stage);
        ctx.globalAlpha = s.opacity;
        ctx.fillStyle = s.color;
        ctx.beginPath();
        for (let v = 0; v < s.points; v++) {
          const p = polygonVertex(at.x, at.y, at.r, s.points, v, at.rotation);
          if (v === 0) ctx.moveTo(p.x, p.y);
          else ctx.lineTo(p.x, p.y);
        }
        ctx.closePath();
        ctx.fill();
      });
      restore(ctx);
      return;
    }

    ensureOrder(look);
    if (t >= T.flyStart) ensureTargets(look, stage, width, height);

    const count = triangles.length;
    const turn = t > T.flyStart ? ((t - T.flyStart) / 1000) * HOLD_TURN * look.speed * holdSpin : 0;
    const breath = t > T.holdStart ? Math.sin((t - T.holdStart) / BREATH_PERIOD_MS) * BREATH_DEPTH : 0;
    const exit = t > T.exitStart ? clamp01((t - T.exitStart) / (T.end - T.exitStart)) : 0;
    const { center } = stage;

    // Batched: every triangle of one color and opacity becomes part of one
    // path, filled once with the even-odd rule. Unbatched: one fill per
    // triangle, as the prototype drew it.
    const buckets = new Map<string, { color: string; alpha: number; corners: Point[][] }>();
    const paint = (color: string, alpha: number, corners: Point[]) => {
      if (!batched) {
        ctx.fillStyle = color;
        ctx.globalAlpha = alpha;
        fillTriangle(ctx, corners);
        return;
      }
      const stepped = Math.round(alpha * ALPHA_STEPS) / ALPHA_STEPS;
      if (stepped <= MIN_ALPHA) return;
      const key = `${color}|${stepped}`;
      const bucket = buckets.get(key) ?? { color, alpha: stepped, corners: [] };
      bucket.corners.push(corners);
      buckets.set(key, bucket);
    };

    triangles.forEach((tri, i) => {
      const s = shapes[tri.shape];
      let pose: Pose;
      let landed = 0;

      if (t < T.flyStart) {
        pose = stackPose(tri, t, look, stage);
      } else {
        const start = starts[i];
        const goal = targets[i];
        const delay = (order[i] / count) * T.flyStagger;
        landed = easeInOut(clamp01((t - T.flyStart - delay) / T.flyPerTriangle));
        const spin = turn * landed;
        const to = rotateAbout({ x: center.x + (goal.x - center.x) * (1 + breath), y: center.y + (goal.y - center.y) * (1 + breath) }, center, spin);
        pose = {
          x: start.x + (to.x - start.x) * landed,
          y: start.y + (to.y - start.y) * landed,
          angle: lerpAngle(start.angle, goal.angle + spin, landed),
          length: start.length + (goal.length * (1 + breath) - start.length) * landed,
        };
      }

      const alpha = s.opacity;
      const corners = triangleCorners(pose, fanHalfAngle(s.points));

      // Mirror copies unfold over the last part of a triangle's flight, once it
      // has shrunk: drawn from the start they were thousands of full-size
      // triangles at once, the most expensive frames of the whole round.
      const unfolded = clamp01((landed - COPIES_FROM) / (1 - COPIES_FROM));
      const pieces: { corners: Point[]; alpha: number }[] = [{ corners, alpha }];
      if (unfolded > 0 && copies.length) {
        copies.forEach((copy) => {
          pieces.push({
            alpha: alpha * unfolded,
            corners: corners.map((p) => rotateAbout(copy.mirror ? { x: p.x, y: 2 * center.y - p.y } : p, center, copy.rotate)),
          });
        });
      }

      // The exit moves every piece on its own, copies included, so a preset
      // like gravity sends a mirrored copy down too, not up.
      pieces.forEach((piece, k) => {
        if (exit > 0) {
          const wobble = k === 0 ? tri.tumble : rand(i * 64 + k) * 2 - 1;
          const moved = exitTriangle(look.exit, piece.corners, exit, { wobble, kick: (wobble + 1) / 2 }, { center, width, height });
          if (piece.alpha * moved.alpha > MIN_ALPHA) paint(s.color, piece.alpha * moved.alpha, moved.corners);
          return;
        }
        if (piece.alpha > MIN_ALPHA) paint(s.color, piece.alpha, piece.corners);
      });
    });

    for (const bucket of buckets.values()) {
      ctx.fillStyle = bucket.color;
      ctx.globalAlpha = bucket.alpha;
      for (let from = 0; from < bucket.corners.length; from += BATCH_SIZE) {
        ctx.beginPath();
        for (const c of bucket.corners.slice(from, from + BATCH_SIZE)) {
          ctx.moveTo(c[0].x, c[0].y);
          ctx.lineTo(c[1].x, c[1].y);
          ctx.lineTo(c[2].x, c[2].y);
          ctx.closePath();
        }
        ctx.fill('evenodd');
      }
    }

    restore(ctx);
  }

  return { draw, triangleCount: triangles.length, formation };
}

function restore(ctx: ArtCanvas): void {
  ctx.globalAlpha = 1;
  ctx.globalCompositeOperation = 'source-over';
}
