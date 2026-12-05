import { wireToggle } from './galleryToggles';

/**
 * The "All bubbles" page of Chat Emote Bubbles
 * (products/extras/chat-emote-bubbles/bubbles.blade.php). The tiles are drawn
 * server-side with the overlay's own rules (App\Support\BubbleGallery); the
 * toggles only change the overlay's custom properties on the grid, the same
 * ones the overlay's controls write: the size, the two colors and the angle.
 */

/** White, Ice and Pink are the designer's Soap, Winter and Valentine colors. */
const COLORS: Record<string, [string, string, number]> = {
  white: ['#ffffff', '#ffffff', 0],
  ice: ['#bfe3ff', '#bfe3ff', 0],
  pink: ['#ff7eb6', '#ff7eb6', 0],
  gradient: ['#ff7eb6', '#7dd3fc', 0],
};

export function initBubbleGallery(root: HTMLElement): void {
  const grid = root.querySelector<HTMLElement>('[data-bubble-grid]');
  if (!grid) return;

  wireToggle(root, 'data-bubble-size', (v) => {
    const size = Number(v) || 96;
    grid.style.setProperty('--size', `${size}px`);
    grid.style.setProperty('--size-n', String(size));
  });
  wireToggle(root, 'data-bubble-color', (v) => {
    const [tint, tint2, angle] = COLORS[v] ?? COLORS.white;
    grid.style.setProperty('--tint', tint);
    grid.style.setProperty('--tint2', tint2);
    grid.style.setProperty('--flow', `calc(180deg + ${angle}deg)`);
  });
  wireToggle(root, 'data-bubble-wobble', (v) => grid.classList.toggle('eb-still', v === 'off'));
}
