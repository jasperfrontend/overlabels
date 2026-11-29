import { describe, expect, it } from 'vitest';
import { CHAMPION_SECONDS, SINK_SECONDS } from './duckPondState';
import { SAMPLE_DUCKS_MAX, SAMPLE_DUCKS_MIN, sampleDuckPond, stepSampleGame } from './duckSample';

/** A repeatable random source, so the game is the same every run. */
function seeded(seed: number): () => number {
  let s = seed;
  return () => {
    s = (s * 1664525 + 1013904223) % 4294967296;
    return s / 4294967296;
  };
}

describe('sample ducks for the designer', () => {
  it('makes as many ducks as asked, within 2 to 30, in a live round, never swimming off', () => {
    expect(sampleDuckPond(8, 1000).ducks).toHaveLength(8);
    expect(sampleDuckPond(1, 1000).ducks).toHaveLength(SAMPLE_DUCKS_MIN);
    expect(sampleDuckPond(500, 1000).ducks).toHaveLength(SAMPLE_DUCKS_MAX);
    const pond = sampleDuckPond(5, 1000);
    expect(pond.round.state).toBe('live');
    expect(pond.ducks.every((d) => d.leavesAt > 1000 + 3600)).toBe(true);
    expect(pond.ducks.some((d) => d.name.toLowerCase() === 'ducky')).toBe(false);
  });

  it('plays a whole round to a champion, then starts a fresh one', () => {
    const rand = seeded(7);
    let pond = sampleDuckPond(6, 1000, 1, rand);
    let now = 1000;
    let crowned = false;
    for (let i = 0; i < 4000 && !crowned; i++) {
      now += 0.25;
      pond = stepSampleGame(pond, now, rand);
      crowned = pond.round.state === 'champion';
    }
    expect(crowned).toBe(true);
    const champion = pond.ducks.find((d) => d.id === pond.round.championId);
    expect(champion).toBeDefined();
    expect(pond.ducks.filter((d) => d.hitAt === null || d.hitAt > now)).toHaveLength(1);

    // The celebration ends in a new round of the same size.
    const next = stepSampleGame(pond, now + CHAMPION_SECONDS + 0.1, rand);
    expect(next.round.state).toBe('live');
    expect(next.round.number).toBe(pond.round.number + 1);
    expect(next.ducks).toHaveLength(6);
  });

  it('only throws from a duck that has a pop, and spends it', () => {
    const rand = seeded(3);
    let pond = sampleDuckPond(4, 1000, 1, rand);
    pond = { ...pond, ducks: pond.ducks.map((d) => ({ ...d, pops: 0 })) };
    for (let i = 0; i < 200; i++) pond = { ...stepSampleGame(pond, 1000 + i * 0.25, () => 0.01), ducks: pond.ducks };
    expect(pond.pops).toHaveLength(0);
  });

  it('waits for the last ball to land and sink before crowning anyone', () => {
    const pond = sampleDuckPond(2, 1000);
    const [a, b] = pond.ducks;
    const sinking = { ...pond, ducks: [a, { ...b, hitAt: 1001 }] };
    expect(stepSampleGame(sinking, 1001 + SINK_SECONDS / 2, () => 0.99).round.state).toBe('live');
    expect(stepSampleGame(sinking, 1001 + SINK_SECONDS + 0.1, () => 0.99).round.state).toBe('champion');
  });
});
