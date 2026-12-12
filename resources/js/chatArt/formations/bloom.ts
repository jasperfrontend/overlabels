import { densityScale, TAU } from '../geometry';
import type { Formation } from '../types';

const PETAL_LENGTHS = [1, 0.62, 0.82];

/**
 * Every tip at the center, spread evenly like petals, in three lengths.
 * Petals get shorter past about 60 triangles, or hundreds of full-length
 * petals pile up into one solid disc.
 */
const bloom: Formation = {
  id: 'bloom',
  target({ j, count, center, radius }) {
    return { x: center.x, y: center.y, angle: (j * TAU) / count, length: radius * PETAL_LENGTHS[j % 3] * densityScale(count) };
  },
};

export default bloom;
