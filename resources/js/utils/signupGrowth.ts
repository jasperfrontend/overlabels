/**
 * Sign-ups per local day or week, for the admin growth page.
 *
 * The server sends counts per UTC hour (Unix seconds of the hour's start), so the
 * buckets can be cut in the reader's own timezone. Every bucket in the range is
 * present, zero included: a run of empty days is the flat stretch the chart exists
 * to show.
 */

export type GrowthUnit = 'day' | 'week';

export interface GrowthBucket {
  /** Unix seconds of the bucket's local start. */
  start: number;
  /** Unix seconds of the next bucket's local start. */
  end: number;
  count: number;
  /** Mean of this bucket and the ones before it, `averageOver` buckets in all. Null until there are enough. */
  average: number | null;
  /** Every account up to the end of this bucket, the ones before the range included. */
  cumulative: number;
  /** The bucket is still running (it holds now). */
  partial: boolean;
}

function startOf(date: Date, unit: GrowthUnit): Date {
  const d = new Date(date.getFullYear(), date.getMonth(), date.getDate());
  if (unit === 'week') {
    // Weeks start on Monday.
    const offset = (d.getDay() + 6) % 7;
    d.setDate(d.getDate() - offset);
  }
  return d;
}

function next(date: Date, unit: GrowthUnit): Date {
  const d = new Date(date);
  d.setDate(d.getDate() + (unit === 'week' ? 7 : 1));
  return d;
}

/**
 * @param hours    [hourStart, count] pairs, Unix seconds
 * @param since    the start of the range, Unix seconds
 * @param now      Unix seconds
 * @param before   accounts made before `since`
 * @param wholeFirst  true drops a first bucket that `since` cuts into, so a window
 *                    never opens on a bucket that only counts part of its time.
 *                    Its hours go to the running total instead.
 */
export function bucketSignups(
  hours: [number, number][],
  since: number,
  now: number,
  before: number,
  unit: GrowthUnit,
  averageOver: number,
  wholeFirst: boolean,
): GrowthBucket[] {
  let first = startOf(new Date(since * 1000), unit);
  if (wholeFirst && first.getTime() < since * 1000) first = next(first, unit);
  const firstStart = first.getTime() / 1000;

  const buckets: GrowthBucket[] = [];
  for (let at = first; at.getTime() <= now * 1000; at = next(at, unit)) {
    const end = next(at, unit);
    buckets.push({
      start: at.getTime() / 1000,
      end: end.getTime() / 1000,
      count: 0,
      average: null,
      cumulative: 0,
      partial: end.getTime() > now * 1000,
    });
  }

  let running = before;
  for (const [hour, count] of hours) {
    if (hour < firstStart) {
      running += count;
      continue;
    }
    // Hours arrive in UTC; a bucket edge always falls on a local hour boundary,
    // which is a UTC hour boundary except in half-hour timezones.
    const bucket = buckets.find((b) => hour >= b.start && hour < b.end);
    if (bucket) bucket.count += count;
  }

  buckets.forEach((bucket, i) => {
    running += bucket.count;
    bucket.cumulative = running;
    if (i + 1 >= averageOver) {
      const window = buckets.slice(i + 1 - averageOver, i + 1);
      bucket.average = window.reduce((sum, b) => sum + b.count, 0) / averageOver;
    }
  });

  return buckets;
}

/**
 * Whole-number axis ticks from 0 to a clean ceiling at or above `max`, about
 * `target` steps apart (1, 2 or 5 times a power of ten, never below 1).
 */
export function axisTicks(max: number, target = 4): number[] {
  const rawStep = Math.max(1, max) / target;
  const magnitude = 10 ** Math.floor(Math.log10(rawStep));
  const step = Math.max(1, [1, 2, 5, 10].map((m) => m * magnitude).find((s) => s >= rawStep) ?? 10 * magnitude);
  const ceiling = Math.max(step, Math.ceil(Math.max(1, max) / step) * step);
  const ticks: number[] = [];
  for (let tick = 0; tick <= ceiling; tick += step) ticks.push(tick);
  return ticks;
}
