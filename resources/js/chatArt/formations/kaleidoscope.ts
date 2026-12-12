import { densityScale, TAU } from '../geometry';
import type { Formation } from '../types';

const MIRROR_CHOICES = [6, 8, 10, 12];
/** Every triangle is drawn once per mirror, so a huge stack rolls from the low choices only. */
const MANY_TRIANGLES = 300;

/** How many mirrors this round has. Rolled from the round, so every copy of the overlay agrees. */
function mirrorsFor(count: number, rand: (n: number) => number): number {
  const choices = count > MANY_TRIANGLES ? MIRROR_CHOICES.slice(0, 2) : MIRROR_CHOICES;
  return choices[Math.floor(rand(0) * choices.length)];
}

/**
 * Keeps each triangle where the split act left it, folded into one wedge of
 * 360 / mirrors degrees, then draws mirrored copies around the center. The
 * only formation where chat's own layout survives, so no two look alike.
 */
const kaleidoscope: Formation = {
  id: 'kaleidoscope',
  target({ start, count, center, rand }) {
    const wedge = TAU / mirrorsFor(count, rand);
    const dx = start.x - center.x;
    const dy = start.y - center.y;
    const rho = Math.hypot(dx, dy) * 0.9;
    const theta = Math.atan2(dy, dx);
    const folded = ((theta % wedge) + wedge) % wedge;
    return {
      x: center.x + Math.cos(folded) * rho,
      y: center.y + Math.sin(folded) * rho,
      angle: start.angle + (folded - theta),
      // Shorter past about 60 triangles: every triangle is drawn once per mirror.
      length: start.length * 0.55 * densityScale(count),
    };
  },
  copies({ count, rand }) {
    const mirrors = mirrorsFor(count, rand);
    const wedge = TAU / mirrors;
    const copies = [];
    for (let m = 1; m < mirrors; m++) {
      // Odd copies are reflections, so neighboring wedges meet edge to edge.
      copies.push(m % 2 ? { rotate: (m + 1) * wedge, mirror: true } : { rotate: m * wedge, mirror: false });
    }
    return copies;
  },
};

export default kaleidoscope;
