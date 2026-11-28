/**
 * Where a Duck'n Quack duck is at any moment, and which way it faces.
 *
 * The TypeScript twin of App\Services\Ducks\DuckMotion. The server referees a
 * lob with the PHP one; every pond draws the same path with this one. They MUST
 * agree, so both are pinned by duckMotion.fixtures.json, read by
 * duckMotion.test.ts (Vitest) and DuckMotionTest (Pest). Change the formula
 * here and the PHP suite goes red until the PHP side matches, and vice versa.
 *
 * Positions are pond units along a track from 0 to TRACK_LENGTH; the renderer
 * maps that onto its own width. A duck waddles at a constant speed and turns
 * around at either end. Times are Unix seconds. Before it joined, a duck sits
 * at its starting point.
 */

/** Length of the track a duck waddles along, in pond units. */
export const TRACK_LENGTH = 1000;

export interface DuckPath {
  /** Where the duck joined, 0 to TRACK_LENGTH. */
  startX: number;
  /** Pond units per second, positive. */
  speed: number;
  /** 1 = set off to the right, -1 = to the left. */
  direction: 1 | -1;
  /** Unix seconds it joined. */
  spawnedAt: number;
  /**
   * Unix seconds its leave timer runs out; null or absent = never. From then on
   * it stops bouncing and swims straight off the way it faced (see the PHP twin).
   */
  leavesAt?: number | null;
}

export interface DuckPosition {
  x: number;
  /** 1 = facing right, -1 = facing left. */
  facing: 1 | -1;
}

export function duckAt(path: DuckPath, at: number, trackLength: number = TRACK_LENGTH): DuckPosition {
  const leavesAt = path.leavesAt ?? null;
  if (leavesAt !== null && at > leavesAt) {
    const there = duckAt({ ...path, leavesAt: null }, leavesAt, trackLength);
    return { x: there.x + there.facing * path.speed * (at - leavesAt), facing: there.facing };
  }

  const elapsed = Math.max(0, at - path.spawnedAt);

  // Unfold the bounces: walk a straight line, then fold it back into the
  // track. One lap there and back is twice the track length. `%` is a
  // truncated remainder exactly like PHP's fmod, so the double fold matches.
  const unfolded = path.startX + path.direction * path.speed * elapsed;
  const lap = 2 * trackLength;
  const p = ((unfolded % lap) + lap) % lap;

  // First half of the lap = heading right, second half = heading back. At
  // exactly the far end it has just turned around.
  const outbound = p < trackLength;

  return {
    x: outbound ? p : lap - p,
    facing: (path.direction * (outbound ? 1 : -1)) as 1 | -1,
  };
}
