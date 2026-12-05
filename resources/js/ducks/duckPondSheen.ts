import { outlineCells } from './card/cardGeometry';
import { designPixels, type DuckDesign, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

/**
 * A minted duck's sheen in the pond, the calm strength (Part D, E6): a border
 * in its colour that pulses slowly, and a soft glint that crosses the duck.
 * The card shows the full show; a pond duck is about 60 px wide.
 *
 * The pond's atlas carries it in the alpha byte, so the duck shader needs no
 * per-duck data: a sheened duck's own pixels are SHEEN_DUCK_ALPHA (the glint
 * crosses them), its border is SHEEN_OUTLINE_ALPHA (it pulses), and every
 * other duck stays fully opaque. Anything under half is empty, as before.
 * The border is the one-ring outline of the card, cut where the sprite's
 * 32 x 20 box ends.
 */
export const SHEEN_DUCK_ALPHA = 223;
export const SHEEN_OUTLINE_ALPHA = 159;

export interface SheenPixel {
  x: number;
  y: number;
  rgb: [number, number, number];
  alpha: number;
}

function toRgb(hex: string): [number, number, number] {
  const n = parseInt(hex.slice(1), 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

/** Every pixel of a sheened duck's atlas row: the duck marked for the glint, its border in `color`. Pure. */
export function sheenRowPixels(design: DuckDesign, color: string): SheenPixel[] {
  const grid = designPixels(design);
  const out: SheenPixel[] = [];
  for (let y = 0; y < SPRITE_HEIGHT; y++) {
    for (let x = 0; x < SPRITE_WIDTH; x++) {
      const c = grid[y][x];
      if (c) out.push({ x, y, rgb: toRgb(c), alpha: SHEEN_DUCK_ALPHA });
    }
  }
  const border = toRgb(color);
  for (const [x, y] of outlineCells(grid)) {
    if (x >= 0 && y >= 0 && x < SPRITE_WIDTH && y < SPRITE_HEIGHT) out.push({ x, y, rgb: border, alpha: SHEEN_OUTLINE_ALPHA });
  }
  return out;
}

/** Repaint row `row` of the pond's atlas as a sheened duck. */
export function paintSheenRow(canvas: HTMLCanvasElement, row: number, design: DuckDesign, color: string): void {
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  const image = ctx.createImageData(SPRITE_WIDTH, SPRITE_HEIGHT);
  for (const p of sheenRowPixels(design, color)) {
    const i = (p.y * SPRITE_WIDTH + p.x) * 4;
    image.data[i] = p.rgb[0];
    image.data[i + 1] = p.rgb[1];
    image.data[i + 2] = p.rgb[2];
    image.data[i + 3] = p.alpha;
  }
  ctx.putImageData(image, 0, row * SPRITE_HEIGHT);
}
