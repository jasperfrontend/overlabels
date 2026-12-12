import { seededStream } from './random';
import type { ArtShape } from './types';

/**
 * Sample stacks for the scrubber, tests and (later) the designer preview.
 * Seeded, so a sample is the same every time it is asked for. Chatter names
 * are plainly made up, so a sample can never be mistaken for a real viewer.
 */
export function fakeStack(seed: number, size: number, paletteLength: number): ArtShape[] {
  const roll = seededStream(seed);
  const shapes: ArtShape[] = [];
  for (let i = 0; i < size; i++) {
    // Most chatters pick a small shape; a few go big.
    const points = roll() < 0.8 ? 3 + Math.floor(roll() * 6) : 9 + Math.floor(roll() * 22);
    const color = 1 + Math.floor(roll() * paletteLength);
    const opacity = roll() < 0.7 ? 1 : 0.4 + Math.round(roll() * 60) / 100;
    shapes.push({ points, color, opacity, chatter: `sample_chatter_${i + 1}` });
  }
  return shapes;
}

/** The heaviest stack the game allows: 20 shapes of 30 points, 600 triangles. */
export function worstCaseStack(paletteLength: number): ArtShape[] {
  return Array.from({ length: 20 }, (_, i) => ({ points: 30, color: 1 + (i % paletteLength), opacity: 1, chatter: `sample_chatter_${i + 1}` }));
}
