import { densityScale, TAU } from '../geometry';
import type { Formation } from '../types';

/** Distance and angle along one spiral arm at u (0 = core, 1 = rim), before the arm's own turn. */
function armPoint(u: number, radius: number): { r: number; th: number } {
  return { r: radius * (0.06 + 0.94 * u), th: 2.6 * Math.log(1 + 5 * u) };
}

/**
 * Two or three logarithmic spiral arms (rolled per round), triangles pointing
 * along the arm and growing toward the rim, scattered a little sideways so an
 * arm has some thickness. Sparser and wider than Sunflower: a few long arms
 * instead of a dense, even seed head.
 */
const galaxy: Formation = {
  id: 'galaxy',
  target({ j, count, center, radius, rand }) {
    const arms = rand(1) < 0.5 ? 2 : 3;
    const arm = j % arms;
    const i = Math.floor(j / arms);
    const perArm = Math.ceil(count / arms);
    const u = (i + 0.5) / perArm;
    const turn = rand(2) * TAU + (arm * TAU) / arms;

    const here = armPoint(u, radius);
    const ahead = armPoint(u + 0.01, radius);
    const hx = Math.cos(here.th + turn) * here.r;
    const hy = Math.sin(here.th + turn) * here.r;
    const along = Math.atan2(Math.sin(ahead.th + turn) * ahead.r - hy, Math.cos(ahead.th + turn) * ahead.r - hx);

    const spread = (rand(100 + j) - 0.5) * radius * 0.14 * u;
    return {
      x: center.x + hx + Math.cos(along + Math.PI / 2) * spread,
      y: center.y + hy + Math.sin(along + Math.PI / 2) * spread,
      angle: along,
      length: radius * (0.07 + 0.2 * u) * densityScale(count),
    };
  },
};

export default galaxy;
