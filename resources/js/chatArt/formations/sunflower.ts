import type { Formation } from '../types';

/** The golden angle, about 137.5 degrees. */
const GOLDEN_ANGLE = Math.PI * (3 - Math.sqrt(5));

/** A seed head: triangle j at j times the golden angle, sqrt(j) from the center, pointing outward. */
const sunflower: Formation = {
  id: 'sunflower',
  target({ j, count, center, radius }) {
    const c = radius / Math.sqrt(count + 1);
    const rho = c * Math.sqrt(j + 0.6);
    const a = j * GOLDEN_ANGLE;
    return { x: center.x + Math.cos(a) * rho, y: center.y + Math.sin(a) * rho, angle: a, length: c * 1.9 };
  },
};

export default sunflower;
