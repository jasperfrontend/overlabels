import { densityScale, slenderScale, TAU } from '../geometry';
import type { Formation } from '../types';

/**
 * Tips on a circle, every triangle pointing outward, each shape taking an
 * equal stretch of the circle however many points it has (`share`). Fat triangles stay short,
 * so they read as teeth on the ring instead of covering a sector, and all of
 * them get shorter past about 60 triangles so they do not merge into a ring.
 */
const starburst: Formation = {
  id: 'starburst',
  target({ count, apex, share, center, radius }) {
    const a = share * TAU;
    const ring = radius * 0.32;
    return {
      x: center.x + Math.cos(a) * ring,
      y: center.y + Math.sin(a) * ring,
      angle: a,
      length: radius * 0.62 * densityScale(count) * slenderScale(apex),
    };
  },
};

export default starburst;
