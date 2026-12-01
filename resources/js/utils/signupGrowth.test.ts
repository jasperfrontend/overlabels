import { describe, expect, it } from 'vitest';
import { axisTicks, bucketSignups } from './signupGrowth';

// Local-time timestamps, so the tests hold in any timezone the runner is in.
const at = (y: number, m: number, d: number, h = 0) => new Date(y, m - 1, d, h).getTime() / 1000;

describe('bucketSignups', () => {
  it('gives every local day a bucket, empty days included', () => {
    const buckets = bucketSignups([[at(2026, 12, 1, 10), 2]], at(2026, 11, 28, 12), at(2026, 12, 1, 15), 0, 'day', 1, true);

    expect(buckets.map((b) => b.start)).toEqual([at(2026, 11, 29), at(2026, 11, 30), at(2026, 12, 1)]);
    expect(buckets.map((b) => b.count)).toEqual([0, 0, 2]);
  });

  it('drops the first bucket the window cuts into and counts its hours as earlier accounts', () => {
    const buckets = bucketSignups(
      [
        [at(2026, 11, 28, 14), 3],
        [at(2026, 11, 29, 9), 1],
      ],
      at(2026, 11, 28, 12),
      at(2026, 11, 29, 20),
      10,
      'day',
      1,
      true,
    );

    expect(buckets).toHaveLength(1);
    expect(buckets[0].count).toBe(1);
    expect(buckets[0].cumulative).toBe(14);
  });

  it('keeps the first bucket whole for all time, where the range starts at the first account', () => {
    const buckets = bucketSignups([[at(2026, 11, 28, 14), 1]], at(2026, 11, 28, 14), at(2026, 11, 29, 1), 0, 'day', 1, false);

    expect(buckets[0].start).toBe(at(2026, 11, 28));
    expect(buckets[0].count).toBe(1);
  });

  it('starts weeks on Monday', () => {
    // 2026-12-02 is a Wednesday.
    const buckets = bucketSignups([[at(2026, 12, 2, 8), 4]], at(2026, 12, 2, 8), at(2026, 12, 3), 0, 'week', 1, false);

    expect(buckets).toHaveLength(1);
    expect(buckets[0].start).toBe(at(2026, 11, 30));
    expect(buckets[0].end).toBe(at(2026, 12, 7));
    expect(buckets[0].count).toBe(4);
  });

  it('averages over the trailing buckets once there are enough, and marks the running bucket', () => {
    const buckets = bucketSignups(
      [
        [at(2026, 11, 29, 1), 3],
        [at(2026, 11, 30, 1), 6],
        [at(2026, 12, 1, 1), 0],
      ],
      at(2026, 11, 29),
      at(2026, 12, 1, 12),
      0,
      'day',
      2,
      true,
    );

    expect(buckets.map((b) => b.average)).toEqual([null, 4.5, 3]);
    expect(buckets.map((b) => b.cumulative)).toEqual([3, 9, 9]);
    expect(buckets.map((b) => b.partial)).toEqual([false, false, true]);
  });
});

describe('axisTicks', () => {
  it('steps in whole, clean numbers up to a ceiling at or above the maximum', () => {
    expect(axisTicks(7)).toEqual([0, 2, 4, 6, 8]);
    expect(axisTicks(13)).toEqual([0, 5, 10, 15]);
    expect(axisTicks(0)).toEqual([0, 1]);
    expect(axisTicks(1)).toEqual([0, 1]);
    expect(axisTicks(70)).toEqual([0, 20, 40, 60, 80]);
  });
});
