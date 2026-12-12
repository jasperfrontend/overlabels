import { TAU } from '../geometry';
import type { Formation } from '../types';

/**
 * Which ray each slot of a cycle of twelve goes to. Rays are numbered
 * clockwise from north; the even ones are the four main directions and get
 * two slots per cycle, the diagonals one, so the main rays come out twice as
 * long in triangles as well as in length.
 */
const CYCLE = [0, 2, 4, 6, 1, 3, 5, 7, 0, 2, 4, 6];

/** How many of the first `count` triangles land on `ray`, and which place triangle j has on its ray. */
function onRay(j: number, count: number): { ray: number; place: number; total: number } {
  const ray = CYCLE[j % CYCLE.length];
  const perCycle = CYCLE.filter((r) => r === ray).length;
  const placeIn = (n: number) => CYCLE.slice(0, n % CYCLE.length).filter((r) => r === ray).length;
  const place = Math.floor(j / CYCLE.length) * perCycle + placeIn(j);
  const total = Math.floor(count / CYCLE.length) * perCycle + placeIn(count);
  return { ray, place, total };
}

/**
 * Eight straight rays of arrows, tips pointing out, the four main directions
 * longer than the diagonals. The only formation built from straight lines.
 * Below eight triangles there are not enough for eight rays, so the triangles
 * spread over up to four even rays instead.
 */
const compassRose: Formation = {
  id: 'compass_rose',
  holdSpin: 0.4,
  target({ j, count, center, radius }) {
    let theta: number;
    let place: number;
    let total: number;
    let reach: number;

    if (count < 8) {
      const rays = Math.min(count, 4);
      theta = ((j % rays) * TAU) / rays - Math.PI / 2;
      place = Math.floor(j / rays);
      total = Math.ceil((count - (j % rays)) / rays);
      reach = radius;
    } else {
      const on = onRay(j, count);
      theta = (on.ray * TAU) / 8 - Math.PI / 2;
      place = on.place;
      total = on.total;
      reach = on.ray % 2 === 0 ? radius : radius * 0.58;
    }

    const step = reach / total;
    const d = (place + 1) * step;
    return { x: center.x + Math.cos(theta) * d, y: center.y + Math.sin(theta) * d, angle: theta + Math.PI, length: Math.min(step * 1.25, reach) };
  },
};

export default compassRose;
