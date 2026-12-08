import { CARD_H, CARD_W, DUCK_PX, DUCK_X, DUCK_Y, formatNumber, type Grid, outlineCells } from './cardGeometry';

/** What the card prints. */
export interface CardFace {
  number: number;
  designedBy: string;
  /** Already formatted, e.g. "5 DEC 2026"; empty when unknown. */
  minted: string;
  /** The word for having it: "MINTED" on the site, "OWNED" in the Twitch panel. */
  verb: string;
  sheenName: string;
  startedFrom: string;
  /** The outline colour around the duck's feet, and the foil's tint. */
  color: string;
  grid: Grid;
}

function roundRect(ctx: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number): void {
  ctx.beginPath();
  ctx.moveTo(x + r, y);
  ctx.lineTo(x + w - r, y);
  ctx.quadraticCurveTo(x + w, y, x + w, y + r);
  ctx.lineTo(x + w, y + h - r);
  ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
  ctx.lineTo(x + r, y + h);
  ctx.quadraticCurveTo(x, y + h, x, y + h - r);
  ctx.lineTo(x, y + r);
  ctx.quadraticCurveTo(x, y, x + r, y);
  ctx.closePath();
}

function fitText(ctx: CanvasRenderingContext2D, text: string, maxW: number): string {
  if (ctx.measureText(text).width <= maxW) return text;
  let t = text;
  while (t.length > 1 && ctx.measureText(t + '...').width > maxW) t = t.slice(0, -1);
  return t + '...';
}

/**
 * Paint the card, CARD_W x CARD_H, twice over: `art` in its colours, `mask`
 * in greys saying how much foil each part gets (text none, the number some,
 * the frame and the picture window most). `flatDuck` paints the duck itself
 * too, for the flat fallback; with WebGL the duck is a raised object instead.
 */
export function drawCard(ctx: CanvasRenderingContext2D, mode: 'art' | 'mask', card: CardFace, flatDuck: boolean): void {
  const P = (color: string, m: number) => (mode === 'art' ? color : `rgb(${(m * 255) | 0},${(m * 255) | 0},${(m * 255) | 0})`);
  const W = CARD_W;
  const H = CARD_H;
  ctx.clearRect(0, 0, W, H);
  ctx.textBaseline = 'alphabetic';

  ctx.fillStyle = P('#17131f', 0.5);
  ctx.fillRect(0, 0, W, H);
  ctx.lineWidth = 4;
  ctx.strokeStyle = P(card.color, 1);
  roundRect(ctx, 20, 20, W - 40, H - 40, 26);
  ctx.stroke();

  ctx.font = '22px Silkscreen';
  ctx.fillStyle = P('#cfc6e6', 0);
  ctx.textAlign = 'left';
  ctx.fillText('OVERLABELS DUCK', 48, 74);
  if (card.minted) {
    ctx.textAlign = 'right';
    ctx.fillText(`${card.verb} ${card.minted}`, W - 48, 74);
  }

  // The window: sky, water, the duck.
  const wx = 46;
  const wy = 100;
  const ww = 658;
  const wh = 520;
  const waterY = 470;
  ctx.save();
  roundRect(ctx, wx, wy, ww, wh, 20);
  ctx.clip();
  ctx.fillStyle = P('#1b2140', 0.7);
  ctx.fillRect(wx, wy, ww, wh);
  ctx.fillStyle = P('#2a3466', 0.7);
  for (const [x, y] of [
    [600, 150],
    [612, 150],
    [600, 162],
    [612, 162],
    [588, 162],
    [624, 162],
    [600, 174],
    [612, 174],
  ])
    ctx.fillRect(x, y, 12, 12);
  ctx.fillStyle = P('#123845', 0.55);
  ctx.fillRect(wx, waterY, ww, wy + wh - waterY);
  ctx.fillStyle = P('#1d5263', 0.55);
  for (let i = 0; i < 14; i++) {
    const x = wx + ((i * 211) % ww);
    const y = waterY + 24 + ((i * 53) % (wh - (waterY - wy) - 36));
    ctx.fillRect(x, y, 36 + ((i * 17) % 48), 6);
  }
  const s = DUCK_PX;
  ctx.fillStyle = P(card.color, 1);
  for (const [x, y] of outlineCells(card.grid)) ctx.fillRect(DUCK_X + x * s, DUCK_Y + y * s, s, s);
  if (flatDuck) {
    for (let y = 0; y < card.grid.length; y++) {
      for (let x = 0; x < card.grid[y].length; x++) {
        const c = card.grid[y][x];
        if (!c) continue;
        ctx.fillStyle = P(c, 0.22);
        ctx.fillRect(DUCK_X + x * s, DUCK_Y + y * s, s, s);
      }
    }
  }
  ctx.restore();
  ctx.lineWidth = 3;
  ctx.strokeStyle = P('#3a3350', 0.3);
  roundRect(ctx, wx, wy, ww, wh, 20);
  ctx.stroke();

  // The number, foil-stamped, as big as fits.
  const num = '#' + formatNumber(card.number);
  let size = 150;
  do {
    ctx.font = `700 ${size}px Unbounded`;
    if (ctx.measureText(num).width <= W - 96) break;
    size -= 4;
  } while (size > 36);
  ctx.textAlign = 'left';
  ctx.fillStyle = P('#f3effa', 0.65);
  ctx.fillText(num, 46, 728 + size * 0.36);

  ctx.fillStyle = P('#3a3350', 0);
  ctx.fillRect(48, 820, W - 96, 2);

  const field = (x: number, y: number, label: string, value: string) => {
    ctx.textAlign = 'left';
    ctx.font = '17px Silkscreen';
    ctx.fillStyle = P('#8f86a8', 0);
    ctx.fillText(label, x, y);
    ctx.font = '600 32px "Inter Tight"';
    ctx.fillStyle = P('#f3effa', 0);
    ctx.fillText(fitText(ctx, value, 300), x, y + 38);
  };
  field(48, 866, `${card.verb} BY`, card.designedBy || ' ');
  field(400, 866, 'SHEEN', card.sheenName);
  field(48, 954, card.startedFrom === 'Own design' ? 'DESIGN' : 'STARTED FROM', card.startedFrom);
  field(400, 954, 'SWIMS IN', 'Every pond');
}

/** The duck's silhouette softened by half a duck pixel: the shadow the raised duck casts. */
export function drawDuckShadow(target: HTMLCanvasElement, grid: Grid): void {
  const sharp = document.createElement('canvas');
  sharp.width = CARD_W;
  sharp.height = CARD_H;
  const c = sharp.getContext('2d');
  const ctx = target.getContext('2d');
  if (!c || !ctx) return;
  c.fillStyle = '#fff';
  for (let y = 0; y < grid.length; y++)
    for (let x = 0; x < grid[y].length; x++) if (grid[y][x]) c.fillRect(DUCK_X + x * DUCK_PX, DUCK_Y + y * DUCK_PX, DUCK_PX, DUCK_PX);
  ctx.filter = 'none';
  ctx.fillStyle = '#000';
  ctx.fillRect(0, 0, CARD_W, CARD_H);
  ctx.filter = `blur(${DUCK_PX / 2}px)`;
  ctx.drawImage(sharp, 0, 0);
  ctx.filter = 'none';
}
