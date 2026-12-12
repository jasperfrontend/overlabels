import { clamp01, easeInOut, rotateAbout, type Point } from './geometry';

/**
 * Act 5, the exit: how the formation leaves the screen. Every preset plays
 * inside the same fixed window (TIMELINE.exitStart to TIMELINE.end, 1500 ms),
 * because the server knows one round length (D3). Each is a pure function of
 * how far into the exit the frame is, like the rest of the reveal.
 *
 * A preset moves one triangle as a rigid piece: a new center, a turn about
 * it, a scale and an opacity. The renderer hands it every mirror copy
 * separately, so a copy falls down too instead of in its mirrored direction.
 */
export type ExitPreset = 'fall_apart' | 'fall_inward' | 'gravity' | 'centrifuge' | 'fade' | 'nothing';

export const EXIT_PRESETS: readonly ExitPreset[] = ['fall_apart', 'fall_inward', 'gravity', 'centrifuge', 'fade', 'nothing'];

export const DEFAULT_EXIT: ExitPreset = 'fall_apart';

export interface ExitPiece {
  /** -1 to 1, fixed per triangle (and copy): which way it turns, how hard it is kicked. */
  wobble: number;
  /** 0 to 1, a second fixed number per piece. */
  kick: number;
}

export interface ExitStage {
  center: Point;
  width: number;
  height: number;
}

/** Duration of the exit window in seconds, for the presets that model real motion. */
const WINDOW_SECONDS = 1.5;

/** Gravity in px/s² at 1080 tall: 520 px down in about 0.6 s, then a bounce. */
const GRAVITY = 2600;
/** A bounce keeps this share of the speed. */
const BOUNCE = 0.45;

export interface ExitResult {
  corners: Point[];
  /** Multiplies the triangle's opacity. */
  alpha: number;
}

function centroid(corners: Point[]): Point {
  return { x: (corners[0].x + corners[1].x + corners[2].x) / 3, y: (corners[0].y + corners[1].y + corners[2].y) / 3 };
}

/** Move a triangle so its center lands on `to`, turned by `turn` and scaled by `scale` about its own center. */
function place(corners: Point[], from: Point, to: Point, turn: number, scale: number): Point[] {
  return corners.map((p) => {
    const scaled = { x: from.x + (p.x - from.x) * scale, y: from.y + (p.y - from.y) * scale };
    const turned = rotateAbout(scaled, from, turn);
    return { x: turned.x - from.x + to.x, y: turned.y - from.y + to.y };
  });
}

/**
 * Where a ball dropped at `y0` with upward speed `vy0` is after `t` seconds,
 * bouncing once off `floor` and resting on it after that.
 */
export function fallY(y0: number, vy0: number, g: number, floor: number, t: number): number {
  if (y0 >= floor) return floor;
  // Solve y0 + vy0 t + g t² / 2 = floor for the first landing.
  const hit = (-vy0 + Math.sqrt(vy0 * vy0 + 2 * g * (floor - y0))) / g;
  if (t <= hit) return y0 + vy0 * t + (g * t * t) / 2;
  const up = -BOUNCE * (vy0 + g * hit);
  const after = t - hit;
  return Math.min(floor, floor + up * after + (g * after * after) / 2);
}

/** The triangle `corners` at exit progress `p` (0 to 1). */
export function exitTriangle(preset: ExitPreset, corners: Point[], p: number, piece: ExitPiece, stage: ExitStage): ExitResult {
  const { center, width, height } = stage;
  const c = centroid(corners);
  const big = Math.max(width, height);
  const u = height / 1080;
  const q = p * p;

  switch (preset) {
    case 'nothing':
      return { corners, alpha: p > 0 ? 0 : 1 };

    case 'fade':
      return { corners, alpha: 1 - p };

    case 'fall_inward': {
      const k = easeInOut(p);
      const to = { x: c.x + (center.x - c.x) * k, y: c.y + (center.y - c.y) * k };
      return { corners: place(corners, c, to, p * 2 * piece.wobble, 1 - k), alpha: 1 - q };
    }

    case 'centrifuge': {
      const angle0 = Math.atan2(c.y - center.y, c.x - center.x);
      const d0 = Math.hypot(c.x - center.x, c.y - center.y);
      const dir = piece.wobble < 0 ? -1 : 1;
      const angle = angle0 + q * 5 * dir;
      const d = d0 + q * big * 0.9;
      const to = { x: center.x + Math.cos(angle) * d, y: center.y + Math.sin(angle) * d };
      return { corners: place(corners, c, to, q * 5 * dir, 1 - 0.7 * p), alpha: 1 - q * q };
    }

    case 'gravity': {
      const t = p * WINDOW_SECONDS;
      const floor = height - 20 * u;
      const vx = piece.wobble * 120 * u;
      const vy0 = -(120 + piece.kick * 120) * u;
      const to = { x: c.x + vx * t, y: fallY(c.y, vy0, GRAVITY * u, floor, t) };
      // Gone by the end of the window: the last quarter fades.
      return { corners: place(corners, c, to, piece.wobble * 3 * p, 1), alpha: 1 - clamp01((p - 0.75) / 0.25) };
    }

    case 'fall_apart':
    default: {
      const dx = c.x - center.x;
      const dy = c.y - center.y;
      const d = Math.hypot(dx, dy) || 1;
      const push = q * big * 0.8;
      const to = { x: c.x + (dx / d) * push, y: c.y + (dy / d) * push };
      return { corners: place(corners, c, to, p * 3 * piece.wobble, 1), alpha: 1 - p };
    }
  }
}
