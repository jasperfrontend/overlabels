import { densityScale, slenderScale, TAU } from '../geometry';
import type { Formation } from '../types';

const PETAL_LENGTHS = [1, 0.62, 0.82];

/**
 * Every tip at the center, spread like petals, in three lengths. Each shape
 * gets an equal slice of the flower however many points it has (`share`).
 * Fat triangles (from shapes with few points) stay short and make the heart
 * of the flower, thin ones make the petals. Petals also get shorter past
 * about 60 triangles, or hundreds of them pile up into one solid disc.
 */
const bloom: Formation = {
  id: 'bloom',
  target({ j, count, apex, share, center, radius }) {
    return {
      x: center.x,
      y: center.y,
      angle: share * TAU,
      length: radius * PETAL_LENGTHS[j % 3] * densityScale(count) * slenderScale(apex),
    };
  },
};

export default bloom;
