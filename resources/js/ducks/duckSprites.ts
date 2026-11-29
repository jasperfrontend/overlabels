/**
 * The 27 Duck'n Quack ducks, drawn as 32 x 20 pixel sprites facing right.
 *
 * Ported unchanged from the "SnowDuck sprites" design artifact: one shared body
 * template (a body ellipse, a round head, a neck, tail and bill), coloured per
 * species by a palette of regions plus a few signature details (patches, crests,
 * long tails, wide or long bills, marks). Reuse this, never redraw a duck by hand.
 *
 * Species are numbered by their position in SPECIES; the server stores that
 * number (DuckService::SPECIES_COUNT = 27), so NEVER reorder or remove an entry.
 * A new species goes on the end, and the server's count moves with it.
 *
 * Region letters: H head, K crown, P head patch, N neck ring, R breast, F flank,
 * W back, S speculum/side mark, T tail, B bill, E eye.
 */

export const SPRITE_WIDTH = 32;
export const SPRITE_HEIGHT = 20;

const OUTLINE = '#120c09';

type Region = 'H' | 'K' | 'P' | 'N' | 'R' | 'F' | 'W' | 'S' | 'T' | 'B' | 'E';
export type Patch = keyof typeof PATCH;

/**
 * What a duck looks like: a colour per region and the template's switches.
 * This is everything a viewer's own duck is made of (Duck Designer). It has
 * no pixels of its own on purpose: colours and switches cannot draw a symbol.
 *
 * `preset` names one of the 27 built-ins the design started from. Only a
 * preset brings single-pixel marks and a non-standard outline (a Mallard's
 * neck ring, the Pekin's soft edge): a design can name them, never author them.
 * App\Services\Ducks\DuckDesignRules validates the same shape on the server.
 */
export interface DuckDesign {
  H: string;
  K: string;
  N: string;
  R: string;
  F: string;
  W: string;
  S: string;
  T: string;
  B: string;
  P?: string;
  E?: string;
  patch?: Patch;
  crest?: 'tuft' | 'slick' | 'big';
  tail?: 'long' | 'stiff';
  big?: boolean;
  knob?: boolean;
  longbill?: boolean;
  bigbill?: boolean;
  sail?: boolean;
  preset?: string;
}

/** A built-in: a design plus its name, and the marks and outline only a preset may carry. */
interface Species extends DuckDesign {
  key: string;
  name: string;
  out?: string;
  marks?: [number, number, string][];
}

const PATCH = {
  eyeband: (x: number, y: number) => x >= 21 && x <= 26 && y >= 6 && y <= 7,
  crescent: (x: number, y: number) => (x === 26 || x === 27) && y >= 8 && y <= 9,
  bigwhite: (x: number, y: number) => x >= 20 && x <= 24 && y >= 4 && y <= 8,
  spot: (x: number, y: number) => ((x === 26 || x === 27) && y === 8) || (x === 26 && y === 9),
  nape: (x: number, y: number) => x <= 22 && y >= 7 && y <= 9,
  harlequin: (x: number, y: number) => (x === 27 && y === 8) || (x === 22 && (y === 6 || y === 7)) || (x === 24 && y === 4),
  hood: (x: number, y: number) => x >= 18 && x <= 23 && y >= 3 && y <= 7,
  cheekdark: (x: number, y: number) => x >= 21 && x <= 24 && y >= 7 && y <= 9,
  mandarin: (x: number, y: number) => x >= 20 && x <= 25 && y >= 4 && y <= 5,
  face: (x: number, y: number) => x >= 24 && y >= 5 && y <= 9,
  neckstripe: (x: number, y: number) => x === 21 && y >= 6 && y <= 10,
  whitecheek: (x: number, y: number) => x >= 21 && x <= 27 && y >= 7 && y <= 9,
  wood: (x: number, y: number) => (y === 4 && x >= 21) || (y === 8 && x >= 21 && x <= 24),
};

/** The head patches a design may pick, in the template's order (the designer's list). */
export const DESIGN_PATCHES = Object.keys(PATCH) as Patch[];

const CREST: Record<'tuft' | 'slick', [number, number][]> = {
  tuft: [
    [19, 5],
    [19, 6],
    [18, 6],
    [20, 4],
    [18, 7],
  ],
  slick: [
    [19, 6],
    [18, 7],
    [19, 7],
    [17, 7],
    [20, 5],
    [18, 8],
  ],
};

const TAIL: Record<'base' | 'long' | 'stiff', [number, number][]> = {
  base: [
    [1, 11],
    [2, 11],
    [1, 12],
    [2, 12],
    [3, 12],
    [3, 13],
    [4, 13],
  ],
  long: [
    [0, 9],
    [0, 10],
    [1, 10],
    [0, 8],
  ],
  stiff: [
    [2, 9],
    [3, 9],
    [2, 10],
    [3, 10],
    [3, 11],
    [4, 11],
  ],
};

/** Order is the species number. Append only. */
export const SPECIES: readonly Species[] = [
  {
    key: 'american_black',
    name: 'American Black Duck',
    H: '#8a7a62',
    K: '#5a4a38',
    N: '#6b5844',
    R: '#4a382a',
    F: '#3e2e22',
    W: '#2e221a',
    S: '#3a5fd0',
    T: '#2e221a',
    B: '#c9b23a',
  },
  {
    key: 'american_wigeon',
    name: 'American Wigeon',
    H: '#d8d0c2',
    K: '#f7f7f2',
    P: '#2f8a5a',
    patch: 'eyeband',
    N: '#cfc5b8',
    R: '#c99a8c',
    F: '#c99a8c',
    W: '#8a7a6a',
    S: '#2f8a5a',
    T: '#1d1d1d',
    B: '#a8b8c8',
    marks: [
      [6, 15, '#f7f7f2'],
      [6, 16, '#f7f7f2'],
    ],
  },
  {
    key: 'whistling',
    name: 'Black-bellied Whistling Duck',
    H: '#9a8f86',
    K: '#7a5038',
    N: '#b06a3a',
    R: '#8a4a2a',
    F: '#262020',
    W: '#8a4a2a',
    S: '#f2f2ee',
    T: '#262020',
    B: '#ff6a5a',
  },
  {
    key: 'black_scoter',
    name: 'Black Scoter',
    H: '#262626',
    K: '#262626',
    N: '#262626',
    R: '#262626',
    F: '#222222',
    W: '#1e1e1e',
    S: '#2c2c2c',
    T: '#1e1e1e',
    B: '#f2b51c',
    knob: true,
  },
  {
    key: 'bw_teal',
    name: 'Blue-winged Teal',
    H: '#6a7a9a',
    K: '#3a3a4a',
    P: '#f7f7f2',
    patch: 'crescent',
    N: '#b88a5a',
    R: '#b88a5a',
    F: '#a87a4c',
    W: '#6a5a48',
    S: '#6aa0e0',
    T: '#2a2a2a',
    B: '#262626',
    marks: [[6, 15, '#f7f7f2']],
  },
  {
    key: 'bufflehead',
    name: 'Bufflehead',
    big: true,
    H: '#2c2c44',
    K: '#2c2c44',
    P: '#ffffff',
    patch: 'bigwhite',
    N: '#ffffff',
    R: '#ffffff',
    F: '#f4f4f0',
    W: '#1d1d1d',
    S: '#ffffff',
    T: '#555555',
    B: '#8a8aa0',
  },
  {
    key: 'canvasback',
    name: 'Canvasback',
    H: '#8a3a1e',
    K: '#6a2a14',
    N: '#1d1d1d',
    R: '#1d1d1d',
    F: '#e8e8e2',
    W: '#dcdcd6',
    S: '#cfcfc8',
    T: '#1d1d1d',
    B: '#1d1d1d',
    longbill: true,
    E: '#d83a2a',
  },
  {
    key: 'cinnamon',
    name: 'Cinnamon Teal',
    H: '#a8401e',
    K: '#7a2a12',
    N: '#a8401e',
    R: '#a8401e',
    F: '#9c3a1c',
    W: '#6a4a30',
    S: '#6aa0e0',
    T: '#3a2a20',
    B: '#262626',
    E: '#e03a2a',
  },
  {
    key: 'eider',
    name: 'Common Eider',
    H: '#ffffff',
    K: '#1d1d1d',
    P: '#a8d8a0',
    patch: 'nape',
    N: '#ffffff',
    R: '#f2d0b8',
    F: '#1d1d1d',
    W: '#ffffff',
    S: '#ffffff',
    T: '#1d1d1d',
    B: '#c8c060',
    longbill: true,
  },
  {
    key: 'goldeneye',
    name: 'Common Goldeneye',
    H: '#1f4a3a',
    K: '#1f4a3a',
    P: '#ffffff',
    patch: 'spot',
    N: '#ffffff',
    R: '#ffffff',
    F: '#f4f4f0',
    W: '#1d1d1d',
    S: '#ffffff',
    T: '#1d1d1d',
    B: '#1d1d1d',
    E: '#f2d02a',
    marks: [
      [10, 14, '#ffffff'],
      [12, 14, '#ffffff'],
    ],
  },
  {
    key: 'eurasian_wigeon',
    name: 'Eurasian Wigeon',
    H: '#8a3a20',
    K: '#e8d070',
    N: '#c99a90',
    R: '#c99a90',
    F: '#a8a8a8',
    W: '#8a8a8a',
    S: '#2f8a5a',
    T: '#1d1d1d',
    B: '#a8b8c8',
    marks: [[6, 15, '#f7f7f2']],
  },
  {
    key: 'gadwall',
    name: 'Gadwall',
    H: '#9a9088',
    K: '#7a7068',
    N: '#8a8278',
    R: '#6a6258',
    F: '#8a8480',
    W: '#7a7068',
    S: '#ffffff',
    T: '#1d1d1d',
    B: '#2a2a2a',
  },
  {
    key: 'scaup',
    name: 'Greater Scaup',
    H: '#1a3a2a',
    K: '#1a3a2a',
    N: '#1d1d1d',
    R: '#1d1d1d',
    F: '#f2f2ee',
    W: '#b0b0b0',
    S: '#ffffff',
    T: '#1d1d1d',
    B: '#9ab0d0',
    E: '#f2d02a',
  },
  {
    key: 'gw_teal',
    name: 'Green-winged Teal',
    H: '#8a4020',
    K: '#7a3418',
    P: '#2a7a4a',
    patch: 'eyeband',
    N: '#a8a098',
    R: '#c8b8a0',
    F: '#a8a8a0',
    W: '#8a8478',
    S: '#2a8a4a',
    T: '#c8b060',
    B: '#262626',
    marks: [
      [19, 13, '#ffffff'],
      [19, 14, '#ffffff'],
    ],
  },
  {
    key: 'harlequin',
    name: 'Harlequin Duck',
    H: '#2a3050',
    K: '#2a3050',
    P: '#ffffff',
    patch: 'harlequin',
    N: '#ffffff',
    R: '#2a3050',
    F: '#8a4a2a',
    W: '#2a3050',
    S: '#ffffff',
    T: '#1a1a2a',
    B: '#3a3a4a',
    marks: [
      [21, 13, '#ffffff'],
      [21, 14, '#ffffff'],
      [9, 13, '#ffffff'],
      [16, 12, '#ffffff'],
    ],
  },
  {
    key: 'hooded',
    name: 'Hooded Merganser',
    crest: 'big',
    H: '#1d1d1d',
    K: '#1d1d1d',
    P: '#ffffff',
    patch: 'hood',
    N: '#1d1d1d',
    R: '#ffffff',
    F: '#a86a3a',
    W: '#1d1d1d',
    S: '#ffffff',
    T: '#3a2a20',
    B: '#1d1d1d',
    E: '#f2d02a',
    marks: [
      [20, 14, '#1d1d1d'],
      [20, 15, '#1d1d1d'],
    ],
  },
  {
    key: 'longtailed',
    name: 'Long-tailed Duck',
    tail: 'long',
    H: '#f7f7f2',
    K: '#f2f2ee',
    P: '#6a4a3a',
    patch: 'cheekdark',
    N: '#4a3020',
    R: '#4a3020',
    F: '#f2f2ee',
    W: '#6a4a30',
    S: '#6a4a30',
    T: '#4a3020',
    B: '#e89aa0',
  },
  {
    key: 'mallard',
    name: 'Mallard Duck',
    H: '#1f6a3a',
    K: '#1f5a30',
    N: '#ffffff',
    R: '#6a3a24',
    F: '#c8c8c4',
    W: '#8a8478',
    S: '#3a5fd0',
    T: '#1d1d1d',
    B: '#e8c83a',
    marks: [[4, 11, '#1d1d1d']],
  },
  {
    key: 'mandarin',
    name: 'Mandarin Duck',
    crest: 'tuft',
    H: '#e88a3a',
    K: '#2a5a6a',
    P: '#f2f2ee',
    patch: 'mandarin',
    N: '#e88a3a',
    R: '#5a2a4a',
    F: '#c8803a',
    W: '#3a3050',
    S: '#e8902a',
    T: '#3a3a3a',
    B: '#e05050',
    sail: true,
  },
  {
    key: 'muscovy',
    name: 'Muscovy Duck',
    H: '#f2f2ee',
    K: '#f2f2ee',
    P: '#d83a3a',
    patch: 'face',
    N: '#ffffff',
    R: '#f2f2ee',
    F: '#262626',
    W: '#1d1d1d',
    S: '#2a5a4a',
    T: '#1d1d1d',
    B: '#e8a0a0',
    marks: [
      [14, 15, '#f2f2ee'],
      [15, 15, '#f2f2ee'],
      [16, 16, '#f2f2ee'],
      [9, 13, '#f2f2ee'],
    ],
  },
  {
    key: 'pintail',
    name: 'Northern Pintail',
    tail: 'long',
    H: '#6a4a30',
    K: '#5a3a24',
    P: '#ffffff',
    patch: 'neckstripe',
    N: '#ffffff',
    R: '#ffffff',
    F: '#a8a8a8',
    W: '#6a6a6a',
    S: '#2a5a3a',
    T: '#1d1d1d',
    B: '#6a7a8a',
  },
  {
    key: 'shoveler',
    name: 'Northern Shoveler',
    H: '#1f5a3a',
    K: '#1f5a30',
    N: '#ffffff',
    R: '#ffffff',
    F: '#b0502a',
    W: '#3a3a3a',
    S: '#6aa0e0',
    T: '#1d1d1d',
    B: '#1d1d1d',
    E: '#f2d02a',
    bigbill: true,
  },
  {
    key: 'pekin',
    name: 'Pekin Duck',
    H: '#fbf9f2',
    K: '#fbf9f2',
    N: '#fbf9f2',
    R: '#fbf9f2',
    F: '#f2eee2',
    W: '#ebe6d8',
    S: '#ebe6d8',
    T: '#f2eee2',
    B: '#f2a030',
    out: '#7a6e5e',
  },
  {
    key: 'redhead',
    name: 'Redhead Duck',
    H: '#c0401e',
    K: '#a0341a',
    N: '#1d1d1d',
    R: '#1d1d1d',
    F: '#a8a8a8',
    W: '#8a8a8a',
    S: '#b0b0b0',
    T: '#1d1d1d',
    B: '#8aa8d0',
    E: '#f2c02a',
  },
  {
    key: 'ruddy',
    name: 'Ruddy Duck',
    tail: 'stiff',
    H: '#1d1d1d',
    K: '#1d1d1d',
    P: '#ffffff',
    patch: 'whitecheek',
    N: '#8a3a1e',
    R: '#8a3a1e',
    F: '#8a3a1e',
    W: '#6a2a14',
    S: '#6a2a14',
    T: '#2a2a2a',
    B: '#4a9ad8',
  },
  {
    key: 'tufted',
    name: 'Tufted Duck',
    crest: 'tuft',
    H: '#2a1f3a',
    K: '#2a1f3a',
    N: '#1d1d1d',
    R: '#1d1d1d',
    F: '#ffffff',
    W: '#1d1d1d',
    S: '#ffffff',
    T: '#1d1d1d',
    B: '#8a9ab0',
    E: '#f2d02a',
  },
  {
    key: 'wood',
    name: 'Wood Duck',
    crest: 'slick',
    H: '#2a6a4a',
    K: '#4a2a6a',
    P: '#ffffff',
    patch: 'wood',
    N: '#ffffff',
    R: '#7a3a3a',
    F: '#c8a870',
    W: '#2a3040',
    S: '#3a5fd0',
    T: '#1d1d1d',
    B: '#d84a3a',
    E: '#d83a2a',
    marks: [
      [20, 14, '#ffffff'],
      [20, 15, '#1d1d1d'],
    ],
  },
];

function shade(hex: string, f: number): string {
  const n = parseInt(hex.slice(1), 16);
  const clamp = (v: number) => Math.max(0, Math.min(255, Math.round(v * f)));
  const r = clamp(n >> 16);
  const g = clamp((n >> 8) & 255);
  const b = clamp(n & 255);
  return '#' + ((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1);
}

/** The built-in species with this key, if any. */
export function speciesByKey(key: string | undefined): Species | undefined {
  return key === undefined ? undefined : SPECIES.find((s) => s.key === key);
}

/** A built-in species as a design: its colours and switches, naming itself as the preset. */
export function speciesDesign(speciesIndex: number): DuckDesign {
  const sp = SPECIES[((speciesIndex % SPECIES.length) + SPECIES.length) % SPECIES.length];
  // eslint-disable-next-line @typescript-eslint/no-unused-vars
  const { key, name, out, marks, ...design } = sp;
  return { ...design, preset: key };
}

/**
 * One species as a 20-row by 32-column grid of CSS colours (null = transparent),
 * facing right. Pure: no canvas, so it is unit-testable.
 */
export function duckPixels(speciesIndex: number): (string | null)[][] {
  return designPixels(speciesDesign(speciesIndex));
}

/**
 * Any design as a 20-row by 32-column grid of CSS colours (null = transparent),
 * facing right: the one drawing path for the 27 built-ins and every viewer's
 * own duck. Marks and a non-standard outline come from the named preset only.
 */
export function designPixels(sp: DuckDesign): (string | null)[][] {
  const preset = speciesByKey(sp.preset);
  const W = SPRITE_WIDTH;
  const H = SPRITE_HEIGHT;
  const g: (Region | null)[][] = Array.from({ length: H }, () => Array<Region | null>(W).fill(null));
  const hr = sp.big ? 4.4 : 3.8;
  const hx = 24;
  const hy = 7;
  const crestSet = new Set((sp.crest && sp.crest !== 'big' ? CREST[sp.crest] : []).map((p) => p.join(',')));

  for (let y = 0; y < H; y++) {
    for (let x = 0; x < W; x++) {
      const body = (x - 14) ** 2 / 11.5 ** 2 + (y - 16) ** 2 / 25 <= 1 && y <= 18;
      const head = (x - hx) ** 2 + (y - hy) ** 2 <= hr * hr;
      const neck = x >= 21 && x <= 25 && y >= 9 && y <= 13;
      let crest = crestSet.has(x + ',' + y);
      if (sp.crest === 'big') crest = crest || ((x - 21) ** 2 / 25 + (y - 5) ** 2 / 12.25 <= 1 && y <= 9);
      let r: Region | null = null;
      if (head || crest || (neck && y <= 10)) r = y <= hy - 2 ? 'K' : 'H';
      else if (neck && y === 11) r = 'N';
      else if (body || neck) {
        if (x >= 20) r = 'R';
        else if (x <= 5) r = 'T';
        else if (y <= 14) r = y === 14 && x >= 12 && x <= 15 ? 'S' : 'W';
        else r = 'F';
      }
      if ((r === 'H' || r === 'K') && sp.patch && PATCH[sp.patch](x, y)) r = 'P';
      g[y][x] = r;
    }
  }

  const tail = TAIL.base.concat(sp.tail ? TAIL[sp.tail] : []);
  for (const [x, y] of tail) if (!g[y][x]) g[y][x] = 'T';

  const bill: [number, number][] = sp.bigbill
    ? [
        [28, 7],
        [29, 7],
        [30, 7],
        [28, 8],
        [29, 8],
        [30, 8],
        [31, 8],
        [28, 9],
        [29, 9],
        [30, 9],
        [31, 9],
      ]
    : [
        [28, 7],
        [29, 7],
        [30, 7],
        [28, 8],
        [29, 8],
        [30, 8],
        [31, 8],
      ];
  if (sp.longbill) bill.push([28, 6], [31, 7]);
  if (sp.knob) bill.push([28, 6], [29, 6]);
  for (const [x, y] of bill) g[y][x] = 'B';
  if (sp.sail) {
    for (const [x, y] of [
      [15, 11],
      [16, 11],
      [16, 10],
      [15, 12],
      [16, 12],
      [17, 12],
    ] as [number, number][])
      g[y][x] = 'S';
  }
  g[6][25] = 'E';

  const px: (string | null)[][] = Array.from({ length: H }, () => Array<string | null>(W).fill(null));
  for (let y = 0; y < H; y++) {
    for (let x = 0; x < W; x++) {
      const r = g[y][x];
      if (!r) continue;
      let c = r === 'E' ? (sp.E ?? '#111111') : (sp[r] ?? sp.F);
      if (r === 'F' && y >= 18) c = shade(c, 0.82);
      if (r === 'W' && y === 12) c = shade(c, 1.12);
      px[y][x] = c;
    }
  }
  for (const [x, y, c] of preset?.marks ?? []) if (g[y]?.[x]) px[y][x] = c;

  const out = preset?.out ?? OUTLINE;
  for (let y = 0; y < H; y++) {
    for (let x = 0; x < W; x++) {
      if (g[y][x]) continue;
      const touches = (
        [
          [1, 0],
          [-1, 0],
          [0, 1],
          [0, -1],
        ] as [number, number][]
      ).some(([dx, dy]) => {
        const yy = y + dy;
        const xx = x + dx;
        return yy >= 0 && yy < H && xx >= 0 && xx < W && g[yy][xx];
      });
      if (touches && y <= 18) px[y][x] = out;
    }
  }
  return px;
}

/**
 * Every species stacked into one canvas, species 0 on the top row, 32 wide and
 * 20 x (27 + extraRows) tall. The pond samples it with NearestFilter as one
 * texture. The extra rows start empty: the pond paints a viewer's own duck
 * (Duck Designer) into one with paintAtlasRow once its design has loaded.
 */
export function drawDuckAtlas(extraRows = 0): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = SPRITE_WIDTH;
  canvas.height = SPRITE_HEIGHT * (SPECIES.length + Math.max(0, extraRows));
  SPECIES.forEach((_, i) => paintAtlasRow(canvas, i, speciesDesign(i)));
  return canvas;
}

/** Draw one design into row `row` of an atlas canvas, clearing the row first. */
export function paintAtlasRow(canvas: HTMLCanvasElement, row: number, design: DuckDesign): void {
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  ctx.clearRect(0, row * SPRITE_HEIGHT, SPRITE_WIDTH, SPRITE_HEIGHT);
  const px = designPixels(design);
  for (let y = 0; y < SPRITE_HEIGHT; y++) {
    for (let x = 0; x < SPRITE_WIDTH; x++) {
      const c = px[y][x];
      if (!c) continue;
      ctx.fillStyle = c;
      ctx.fillRect(x, row * SPRITE_HEIGHT + y, 1, 1);
    }
  }
}
