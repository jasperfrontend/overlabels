import { designPixels, type DuckDesign, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

/**
 * Screen pixels per sprite pixel in the Duck Designer's big preview. The admin
 * page draws every design at exactly this size too, so what the admin judges
 * is what the viewer saw when they made it.
 */
export const DESIGNER_PREVIEW_SCALE = 8;

/**
 * Paint a design onto a canvas, `scale` screen pixels per sprite pixel, crisp
 * (whole pixels, no smoothing). Sizes the canvas to fit.
 */
export function paintDesign(canvas: HTMLCanvasElement, design: DuckDesign, scale: number): void {
  const s = Math.max(1, Math.round(scale));
  canvas.width = SPRITE_WIDTH * s;
  canvas.height = SPRITE_HEIGHT * s;
  const ctx = canvas.getContext('2d');
  if (!ctx) return;
  ctx.clearRect(0, 0, canvas.width, canvas.height);
  const px = designPixels(design);
  for (let y = 0; y < SPRITE_HEIGHT; y++) {
    for (let x = 0; x < SPRITE_WIDTH; x++) {
      const c = px[y][x];
      if (!c) continue;
      ctx.fillStyle = c;
      ctx.fillRect(x * s, y * s, s, s);
    }
  }
}
