import { duckPixels, SPECIES, SPRITE_HEIGHT, SPRITE_WIDTH } from '../ducks/duckSprites';

/**
 * The "All 27 ducks" page (products/extras/duckn-quack/ducks.blade.php): one
 * tile per species, drawn by the pond's own sprite code so the page can never
 * show a duck the game does not. Size, facing and bobbing are three toggle
 * groups; a pressed button is the blue outline, the rest slate.
 */

function drawDuck(index: number): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = SPRITE_WIDTH;
  canvas.height = SPRITE_HEIGHT;
  const ctx = canvas.getContext('2d');
  if (ctx) {
    const px = duckPixels(index);
    for (let y = 0; y < SPRITE_HEIGHT; y++) {
      for (let x = 0; x < SPRITE_WIDTH; x++) {
        const c = px[y][x];
        if (!c) continue;
        ctx.fillStyle = c;
        ctx.fillRect(x, y, 1, 1);
      }
    }
  }
  return canvas;
}

function wireToggle(root: HTMLElement, attr: string, onPick: (value: string) => void): void {
  const buttons = Array.from(root.querySelectorAll<HTMLButtonElement>(`[${attr}]`));
  for (const button of buttons) {
    button.addEventListener('click', () => {
      for (const b of buttons) {
        const on = b === button;
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        b.classList.toggle('btn-secondary', on);
        b.classList.toggle('btn-cancel', !on);
      }
      onPick(button.getAttribute(attr) ?? '');
    });
  }
}

export function initDuckGallery(root: HTMLElement): void {
  const grid = root.querySelector<HTMLElement>('[data-duck-grid]');
  if (!grid) return;

  SPECIES.forEach((species, i) => {
    const tile = document.createElement('li');
    tile.className = 'dg-tile';
    const pond = document.createElement('div');
    pond.className = 'dg-pond';
    const canvas = drawDuck(i);
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', `${species.name}, pixel sprite`);
    // Every duck bobs on its own beat, as in the pond.
    canvas.style.animationDelay = `${-((i * 0.37) % 1.6)}s`;
    pond.appendChild(canvas);
    const name = document.createElement('p');
    name.className = 'dg-name';
    name.textContent = species.name;
    // Every tile is a way into the designer, starting from this duck.
    const make = document.createElement('a');
    make.className = 'dg-make';
    make.href = `/ducks?from=${encodeURIComponent(species.key)}`;
    make.textContent = 'Make this one yours';
    tile.append(pond, name, make);
    grid.appendChild(tile);
  });

  const setScale = (scale: number) => {
    grid.style.setProperty('--dg-scale', String(scale));
  };
  setScale(4);

  wireToggle(root, 'data-duck-size', (v) => setScale(Number(v) || 4));
  wireToggle(root, 'data-duck-face', (v) => grid.classList.toggle('dg-left', v === 'left'));
  wireToggle(root, 'data-duck-bob', (v) => grid.classList.toggle('dg-bob', v === 'on'));
}
