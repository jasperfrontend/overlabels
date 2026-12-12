import { TAU } from '../geometry';
import type { Formation } from '../types';

/**
 * Six arms, each a spine of triangles with pairs of side branches at 60
 * degrees, longest halfway out, like a real snowflake. Along an arm the slots
 * go spine, left branch, right branch, spine, ... A round with fewer than six
 * triangles gets one arm per triangle, so it stays symmetric.
 */
const snowflake: Formation = {
  id: 'snowflake',
  target({ j, count, center, radius }) {
    const arms = Math.min(6, count);
    const arm = j % arms;
    const i = Math.floor(j / arms);
    const perArm = Math.ceil(count / arms);
    const spines = Math.max(1, Math.ceil(perArm / 3));
    const segment = Math.floor(i / 3);
    const slot = i % 3;
    const step = radius / spines;
    const theta = (arm * TAU) / arms - Math.PI / 2;

    if (slot === 0) {
      const d = segment * step;
      return { x: center.x + Math.cos(theta) * d, y: center.y + Math.sin(theta) * d, angle: theta, length: step * 1.05 };
    }

    const d = (segment + 0.55) * step;
    const side = slot === 1 ? -1 : 1;
    const length = Math.min(radius * 0.5, step * (0.55 + 0.9 * Math.sin((Math.PI * (segment + 0.5)) / spines)));
    return { x: center.x + Math.cos(theta) * d, y: center.y + Math.sin(theta) * d, angle: theta + (side * Math.PI) / 3, length };
  },
};

export default snowflake;
