/**
 * The season ball: what the ducks throw. A look, nothing else - every ball
 * flies, lands and hits exactly the same. Chosen with the pond's `ball`
 * control (`--duck-ball` on `.ol-duck-pond`), snowball when unset.
 *
 * Each ball is a 7 x 7 pixel sprite drawn on a canvas at mount and whenever
 * the choice changes, plus the colour of the light squares in its trail.
 * Sprite characters: `.` transparent, `#` outline, `o` body, `h` highlight,
 * `s` shade, `c` cap.
 */

export type BallKind = 'snowball' | 'egg' | 'bauble' | 'pepernoot';

export const BALL_SIZE = 7;
export const DEFAULT_BALL: BallKind = 'snowball';

export interface BallLook {
  rows: string[];
  colors: Record<string, string>;
  /** The light square of the trail behind it. */
  trail: string;
}

const OUTLINE = '#120c09';

export const BALLS: Record<BallKind, BallLook> = {
  // The original: white with a dark outline and one grey-blue shading pixel.
  snowball: {
    rows: ['..###..', '.#ooo#.', '#ooooo#', '#ooooo#', '#ooos.#', '.#ooo#.', '..###..'],
    colors: { '#': OUTLINE, o: '#ffffff', s: '#c9dbe6' },
    trail: '#ffffff',
  },
  // Easter: a cream egg, narrower at the top.
  egg: {
    rows: ['..###..', '.#hoo#.', '.#ooo#.', '#oooos#', '#oooos#', '.#oss#.', '..###..'],
    colors: { '#': OUTLINE, o: '#fff4dc', h: '#ffffff', s: '#e8c98f' },
    trail: '#fff4dc',
  },
  // Christmas: a red bauble with a silver cap.
  bauble: {
    rows: ['..ccc..', '.#####.', '#hoooo#', '#ooooo#', '#oooos#', '.#oss#.', '..###..'],
    colors: { '#': OUTLINE, o: '#e11d48', h: '#fda4af', s: '#9f1239', c: '#cbd5e1' },
    trail: '#e11d48',
  },
  // Sinterklaas: a pepernoot, a little domed spiced biscuit with a flat bottom.
  pepernoot: {
    rows: ['.......', '..###..', '.#hoo#.', '#ooooo#', '#oosoo#', '#sooos#', '.#####.'],
    colors: { '#': OUTLINE, o: '#b7713f', h: '#d99a62', s: '#7a4420' },
    trail: '#b7713f',
  },
};

/** The ball a `--duck-ball` value names; anything unknown or empty is the snowball. */
export function ballKind(value: string): BallKind {
  const v = value.trim().toLowerCase();
  return v in BALLS ? (v as BallKind) : DEFAULT_BALL;
}

/** Paint a ball's sprite onto a 7 x 7 canvas, clearing what was there. */
export function paintBall(canvas: HTMLCanvasElement, kind: BallKind): void {
  canvas.width = canvas.height = BALL_SIZE;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  ctx.clearRect(0, 0, BALL_SIZE, BALL_SIZE);
  const look = BALLS[kind];
  look.rows.forEach((row, y) =>
    [...row].forEach((ch, x) => {
      const color = look.colors[ch];
      if (ch === '.' || !color) return;
      ctx.fillStyle = color;
      ctx.fillRect(x, y, 1, 1);
    }),
  );
}
