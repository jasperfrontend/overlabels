import { densityScale, TAU } from '../geometry';
import type { Formation } from '../types';

/** Tips on a circle, every triangle pointing outward, shorter past about 60 triangles so they do not merge into a ring. */
const starburst: Formation = {
  id: 'starburst',
  target({ j, count, center, radius }) {
    const a = (j * TAU) / count;
    const ring = radius * 0.32;
    return { x: center.x + Math.cos(a) * ring, y: center.y + Math.sin(a) * ring, angle: a, length: radius * 0.62 * densityScale(count) };
  },
};

export default starburst;
