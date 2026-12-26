import { latLngToUnitVector } from './landmask';

/**
 * How far to spin from `current` (radians about the axis) so the meridian at
 * `lng` faces the viewer, the short way round. Latitude is the tilt's job.
 */
export function spinToFace(current: number, lng: number): number {
  const [x, , z] = latLngToUnitVector(0, lng);
  const turn = Math.atan2(-x, z) - current;

  return Math.atan2(Math.sin(turn), Math.cos(turn));
}
