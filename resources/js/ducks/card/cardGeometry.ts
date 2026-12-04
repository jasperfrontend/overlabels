/**
 * The minted duck card's geometry and motion, pure (Part D, E5). Ported from
 * the card prototype (docs/private/overlabels-extension-duck-minting-plan.md,
 * "Card prototype"): no canvas and no WebGL here, so it is unit-testable.
 *
 * Card art units: the art is 750 x 1050 (CARD_W x CARD_H). The duck sits in
 * the picture window at DUCK_PX art units per sprite pixel, the same place in
 * the flat art, the raised 3D duck and its shadow.
 */

export type Grid = (string | null)[][];

export const CARD_W = 750;
export const CARD_H = 1050;

/** Art units per sprite pixel, and where the sprite's top-left corner lands on the card. */
export const DUCK_PX = 18;
export const DUCK_X = 46 + (658 - 32 * DUCK_PX) / 2;
export const DUCK_Y = 470 - 15 * DUCK_PX;

/** The empty cells around a sprite, one ring wide (diagonals included): the sheen's outline. */
export function outlineCells(g: Grid): [number, number][] {
  const h = g.length;
  const w = g[0]?.length ?? 0;
  const filled = (x: number, y: number) => x >= 0 && y >= 0 && x < w && y < h && !!g[y][x];
  const out: [number, number][] = [];
  for (let y = -1; y <= h; y++) {
    for (let x = -1; x <= w; x++) {
      if (filled(x, y)) continue;
      let near = false;
      for (let j = -1; j <= 1 && !near; j++) for (let i = -1; i <= 1; i++) if (filled(x + i, y + j)) near = true;
      if (near) out.push([x, y]);
    }
  }
  return out;
}

export function rgb(hex: string): [number, number, number] {
  const n = parseInt(hex.slice(1), 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

/** 1234567 -> "1,234,567", for any size of number. */
export function formatNumber(n: number | string): string {
  return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

export interface CardGeometry {
  /** Face fan: x, y, z, u, v per vertex. */
  face: Float32Array;
  /** Edge band: x, y, z, nx, ny, nz, back (0 front rim, 1 back rim) per vertex. */
  solid: Float32Array;
  hw: number;
  hh: number;
  r: number;
  /** Thickness: half a duck pixel. */
  T: number;
}

/** A rounded rectangle `cardW` wide, 1.4 times as tall, centred on 0, y up: face, edge and thickness. */
export function buildCardGeometry(cardW: number): CardGeometry {
  const hw = cardW / 2;
  const hh = cardW * 0.7;
  const r = (cardW * 40) / CARD_W;
  const T = (cardW * 9) / CARD_W;
  const SEG = 12;
  const ring: [number, number, number, number][] = [];
  (
    [
      [hw - r, hh - r, 0],
      [-hw + r, hh - r, 90],
      [-hw + r, -hh + r, 180],
      [hw - r, -hh + r, 270],
    ] as const
  ).forEach(([cx, cy, a0]) => {
    for (let i = 0; i <= SEG; i++) {
      const ang = ((a0 + (90 * i) / SEG) * Math.PI) / 180;
      ring.push([cx + r * Math.cos(ang), cy + r * Math.sin(ang), Math.cos(ang), Math.sin(ang)]);
    }
  });
  const uv = (x: number, y: number) => [x / (2 * hw) + 0.5, y / (2 * hh) + 0.5];
  const face: number[] = [];
  const solid: number[] = [];
  for (let i = 0; i < ring.length; i++) {
    const p = ring[i];
    const q = ring[(i + 1) % ring.length];
    face.push(0, 0, 0, 0.5, 0.5, p[0], p[1], 0, ...uv(p[0], p[1]), q[0], q[1], 0, ...uv(q[0], q[1]));
    const A = [p[0], p[1], 0, p[2], p[3], 0, 0];
    const B = [p[0], p[1], -T, p[2], p[3], 0, 1];
    const C = [q[0], q[1], 0, q[2], q[3], 0, 0];
    const D = [q[0], q[1], -T, q[2], q[3], 0, 1];
    solid.push(...A, ...B, ...C, ...C, ...B, ...D);
  }
  return { face: new Float32Array(face), solid: new Float32Array(solid), hw, hh, r, T };
}

/**
 * The duck as raised pixels: each sprite pixel a block one duck pixel tall,
 * standing on a card `cardW` wide. A side wall only where the neighbour is
 * empty, so the inside of the duck has no hidden walls. Per vertex: x, y, z,
 * nx, ny, nz, r, g, b (colour 0..1).
 */
export function buildDuckBlocks(g: Grid, cardW: number): Float32Array {
  const cardH = cardW * 1.4;
  const depth = (DUCK_PX / CARD_W) * cardW;
  const X = (ax: number) => (ax / CARD_W - 0.5) * cardW;
  const Y = (ay: number) => (0.5 - ay / CARD_H) * cardH;
  const filled = (x: number, y: number) => y >= 0 && y < g.length && x >= 0 && x < g[0].length && !!g[y][x];
  const out: number[] = [];
  type V = [number, number, number];
  const quad = (a: V, b: V, c: V, d: V, n: V, col: V) => {
    for (const v of [a, b, c, c, b, d]) out.push(v[0], v[1], v[2], n[0], n[1], n[2], col[0], col[1], col[2]);
  };
  for (let y = 0; y < g.length; y++) {
    for (let x = 0; x < g[y].length; x++) {
      const hex = g[y][x];
      if (!hex) continue;
      const col = rgb(hex).map((v) => v / 255) as V;
      const x0 = X(DUCK_X + x * DUCK_PX);
      const x1 = X(DUCK_X + (x + 1) * DUCK_PX);
      const y0 = Y(DUCK_Y + y * DUCK_PX);
      const y1 = Y(DUCK_Y + (y + 1) * DUCK_PX);
      quad([x0, y0, depth], [x0, y1, depth], [x1, y0, depth], [x1, y1, depth], [0, 0, 1], col);
      if (!filled(x - 1, y)) quad([x0, y0, 0], [x0, y1, 0], [x0, y0, depth], [x0, y1, depth], [-1, 0, 0], col);
      if (!filled(x + 1, y)) quad([x1, y0, 0], [x1, y1, 0], [x1, y0, depth], [x1, y1, depth], [1, 0, 0], col);
      if (!filled(x, y - 1)) quad([x0, y0, 0], [x1, y0, 0], [x0, y0, depth], [x1, y0, depth], [0, 1, 0], col);
      if (!filled(x, y + 1)) quad([x0, y1, 0], [x1, y1, 0], [x0, y1, depth], [x1, y1, depth], [0, -1, 0], col);
    }
  }
  return new Float32Array(out);
}

/**
 * CSS `rotateX(ax) rotateY(ay)` in degrees, rewritten for y up: the top leans
 * away for positive ax, the right side for positive ay. Column-major, as
 * WebGL's uniformMatrix3fv wants it.
 */
export function rotation(ax: number, ay: number): Float32Array {
  const x = (-ax * Math.PI) / 180;
  const y = (ay * Math.PI) / 180;
  const cx = Math.cos(x);
  const sx = Math.sin(x);
  const cy = Math.cos(y);
  const sy = Math.sin(y);
  const m = [
    [cy, 0, sy],
    [sx * sy, cx, -sx * cy],
    [-cx * sy, sx, cx * cy],
  ];
  return new Float32Array([m[0][0], m[1][0], m[2][0], m[0][1], m[1][1], m[2][1], m[0][2], m[1][2], m[2][2]]);
}

export interface Motion {
  a: { x: number; y: number };
  v: { x: number; y: number };
}

/**
 * One step of the card at rest: it springs to the nearest side (a card flipped
 * to its back stays there, one upside down rights itself), drifting on a slow
 * Lissajous path when `auto`. `dt` is in 60 fps frames.
 */
export function settle(m: Motion, t: number, dt: number, auto: boolean): void {
  const restX = 360 * Math.round(m.a.x / 360);
  const restY = 180 * Math.round(m.a.y / 180);
  const tx = restX + (auto ? 12 * Math.sin(t * 0.61) : 0);
  const ty = restY + (auto ? 22 * Math.sin(t * 0.43 + 0.8) : 0);
  m.v.x = (m.v.x + (tx - m.a.x) * 0.012 * dt) * Math.pow(0.93, dt);
  m.v.y = (m.v.y + (ty - m.a.y) * 0.012 * dt) * Math.pow(0.93, dt);
  m.a.x += m.v.x * dt;
  m.a.y += m.v.y * dt;
}
