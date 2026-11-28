import { describe, expect, it } from 'vitest';
import { duckAt, TRACK_LENGTH } from './duckMotion';
import fixtures from './duckMotion.fixtures.json';

// The same file pins App\Services\Ducks\DuckMotion in DuckMotionTest (Pest).
// A case that fails here and passes there means the two languages disagree on
// where a duck is, which would make the server referee a hit the ponds never
// show.
describe('duckAt matches the shared fixture', () => {
  it.each(fixtures.cases as Array<(typeof fixtures.cases)[number] & { leavesAt?: number }>)('$name', (c) => {
    const got = duckAt(
      { startX: c.startX, speed: c.speed, direction: c.direction as 1 | -1, spawnedAt: c.spawnedAt, leavesAt: c.leavesAt ?? null },
      c.at,
      c.trackLength ?? TRACK_LENGTH,
    );

    expect(Math.abs(got.x - c.x)).toBeLessThanOrEqual(fixtures.tolerance);
    expect(got.facing).toBe(c.facing);
  });
});

describe('duckAt stays on the track', () => {
  it('never leaves 0 to TRACK_LENGTH, whatever the speed or time', () => {
    for (let i = 0; i < 2000; i++) {
      const at = i * 7.31;
      const { x } = duckAt({ startX: (i * 37) % TRACK_LENGTH, speed: 5 + (i % 200), direction: i % 2 ? 1 : -1, spawnedAt: 0 }, at);

      expect(x).toBeGreaterThanOrEqual(0);
      expect(x).toBeLessThanOrEqual(TRACK_LENGTH);
    }
  });
});
