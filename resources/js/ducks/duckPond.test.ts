import { describe, expect, it } from 'vitest';
import { TRACK_LENGTH } from './duckMotion';
import type { PondDuck, PondPop, PondState } from './duckPondState';
import {
  applyDuckUpdate,
  ballHeight,
  EMPTY_POND,
  FACE_THROW_SECONDS,
  flightProgress,
  isQuacking,
  pondFromPayload,
  QUACK_SHOW_SECONDS,
  roundBanner,
  throwFacing,
  trackToPixels,
} from './duckPondState';
import { DUCK_POND_TAG, replaceDuckPondTags, sourceUsesDuckPond } from './duckPondTag';
import { duckPixels, SPECIES, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

// Record rather than Partial<PondDuck>: some tests hand in deliberately malformed values.
const duck = (id: number, extra: Record<string, unknown> = {}): PondDuck =>
  ({
    id,
    login: `duck${id}`,
    name: `Duck${id}`,
    species: id % 27,
    startX: 100,
    speed: 40,
    direction: 1,
    spawnedAt: 1795900000,
    pops: 1,
    hitAt: null,
    leavesAt: 1795900030,
    quacksLeft: 3,
    lastQuackAt: null,
    ...extra,
  }) as unknown as PondDuck;

const pop = (extra: Partial<PondPop> = {}): PondPop => ({
  byId: 1,
  angle: 45,
  side: 1,
  poppedAt: 1000,
  landsAt: 1001,
  fromX: 100,
  landX: 500,
  hitId: null,
  ...extra,
});

describe('duck sprites', () => {
  it('has the 27 species the server counts on, in a fixed order', () => {
    // DuckService::SPECIES_COUNT = 27. The server stores the index, so the
    // order is a contract: these three anchor it.
    expect(SPECIES).toHaveLength(27);
    expect(SPECIES[0].key).toBe('american_black');
    expect(SPECIES[17].key).toBe('mallard');
    expect(SPECIES[26].key).toBe('wood');
  });

  it('draws every species on the 32 x 20 grid', () => {
    for (let i = 0; i < SPECIES.length; i++) {
      const px = duckPixels(i);
      expect(px).toHaveLength(SPRITE_HEIGHT);
      for (const row of px) expect(row).toHaveLength(SPRITE_WIDTH);
    }
  });

  it('matches the design artifact on the details that make a duck', () => {
    const mallard = duckPixels(17);
    expect(mallard[6][25]).toBe('#111111'); // the eye, default colour
    expect(mallard[8][29]).toBe('#e8c83a'); // the yellow bill
    expect(mallard[16][14]).toBe('#c8c8c4'); // a grey flank
    expect(mallard[0][0]).toBeNull(); // transparent corner
    expect(duckPixels(6)[6][25]).toBe('#d83a2a'); // the canvasback's red eye
    expect(duckPixels(22)[16][1]).toBeNull(); // nothing drawn below the tail
  });

  it('wraps an out-of-range species instead of crashing', () => {
    expect(duckPixels(27)).toEqual(duckPixels(0));
    expect(duckPixels(-1)).toEqual(duckPixels(26));
  });
});

describe('the duck_pond tag', () => {
  it('is replaced by its placeholder, every occurrence', () => {
    const source = `<div>${DUCK_POND_TAG}</div><p>${DUCK_POND_TAG}</p>`;
    expect(sourceUsesDuckPond(source)).toBe(true);
    expect(replaceDuckPondTags(source)).toBe(
      '<div><div class="ol-duck-pond" data-duck-pond></div></div><p><div class="ol-duck-pond" data-duck-pond></div></p>',
    );
  });

  it('leaves a template without it alone', () => {
    expect(sourceUsesDuckPond('<div>[[[channel_name]]]</div>')).toBe(false);
  });
});

describe('pond state', () => {
  it('reads the render payload and measures the clock against the server', () => {
    const pond = pondFromPayload({ server_now: 1795900010.5, ducks: [duck(1), duck(2)] }, 1795900008);
    expect(pond.clockOffset).toBeCloseTo(2.5, 6);
    expect(pond.ducks.map((d) => d.id)).toEqual([1, 2]);
  });

  it('turns a missing or malformed pond into an empty one, never a throw', () => {
    expect(pondFromPayload(null, 1).ducks).toEqual([]);
    expect(pondFromPayload({ ducks: [duck(1)] }, 1).ducks).toEqual([]); // no server clock
    const pond = pondFromPayload({ server_now: 5, ducks: [duck(1), { id: 'x' }, duck(2, { direction: 0 })] }, 5);
    expect(pond.ducks.map((d) => d.id)).toEqual([1]);
  });

  it('adds a duck that joined and replaces one it already has', () => {
    let pond = { ...EMPTY_POND, ducks: [duck(1)] } as PondState;
    pond = applyDuckUpdate(pond, { ducks: [duck(2)], pop: null }, 0);
    pond = applyDuckUpdate(pond, { ducks: [duck(1, { name: 'Renamed' })], pop: null }, 0);
    expect(pond.ducks.map((d) => [d.id, d.name])).toEqual([
      [1, 'Renamed'],
      [2, 'Duck2'],
    ]);
  });

  it('takes a pop: the popper and the hit duck updated, the ball in the air', () => {
    let pond = { ...EMPTY_POND, ducks: [duck(1, { pops: 2 }), duck(2)] } as PondState;
    pond = applyDuckUpdate(pond, { ducks: [duck(1, { pops: 1 }), duck(2, { hitAt: 1001 })], pop: pop({ hitId: 2 }) }, 1000);
    expect(pond.ducks.map((d) => [d.id, d.pops, d.hitAt])).toEqual([
      [1, 1, null],
      [2, 1, 1001],
    ]);
    expect(pond.pops).toHaveLength(1);
  });

  it('drops balls that landed a while ago when the next delta arrives', () => {
    let pond = { ...EMPTY_POND, pops: [pop({ landsAt: 1000 })] } as PondState;
    pond = applyDuckUpdate(pond, { ducks: [], pop: pop({ poppedAt: 1010, landsAt: 1011 }) }, 1010);
    expect(pond.pops.map((p) => p.landsAt)).toEqual([1011]);
  });

  it('ignores a malformed delta', () => {
    const pond = { ...EMPTY_POND, ducks: [duck(1)] } as PondState;
    expect(applyDuckUpdate(pond, { ducks: [{ id: 3 }], pop: { byId: 'x' } }, 0)).toBe(pond);
    expect(applyDuckUpdate(pond, null, 0)).toBe(pond);
  });

  it('keeps a duck fully inside the pond at both ends of the track', () => {
    const width = 1920;
    const scale = 3;
    const half = (SPRITE_WIDTH * scale) / 2;
    expect(trackToPixels(0, width, scale)).toBe(half);
    expect(trackToPixels(TRACK_LENGTH, width, scale)).toBe(width - half);
    expect(Number.isInteger(trackToPixels(333.3, width, scale))).toBe(true);
  });
});

describe('rounds', () => {
  it('reads the round from the payload, resting when it is missing', () => {
    const live = pondFromPayload({ server_now: 5, round: { state: 'live', until: null, number: 3, championId: null }, ducks: [] }, 5);
    expect(live.round).toEqual({ state: 'live', until: null, number: 3, championId: null });
    expect(pondFromPayload({ server_now: 5, ducks: [] }, 5).round.state).toBe('resting');
  });

  it('takes a round change and clears the ducks it names as removed', () => {
    let pond = { ...EMPTY_POND, ducks: [duck(1), duck(2)] } as PondState;
    pond = applyDuckUpdate(pond, { ducks: [], pop: null, round: { state: 'resting', until: null, number: 4, championId: 1 }, removed: [2] }, 0);
    expect(pond.round.number).toBe(4);
    expect(pond.ducks.map((d) => d.id)).toEqual([1]);
  });

  it('says what the round is doing, and nothing while resting', () => {
    const ducks = [duck(1, { name: 'QuietFox' })];
    expect(roundBanner({ state: 'starting', until: 1012.2, number: 2, championId: null }, ducks, 1000)).toBe('Round 3 starts in 13');
    expect(roundBanner({ state: 'live', until: null, number: 3, championId: null }, ducks, 1000)).toBe('Round 3');
    expect(roundBanner({ state: 'champion', until: 1010, number: 3, championId: 1 }, ducks, 1000)).toBe('QuietFox wins round 3!');
    expect(roundBanner({ state: 'resting', until: null, number: 3, championId: 1 }, ducks, 1000)).toBeNull();
  });

  it('shows QUACK for a moment after a quack', () => {
    const d = duck(1, { lastQuackAt: 1000 });
    expect(isQuacking(d, 999)).toBe(false);
    expect(isQuacking(d, 1000.5)).toBe(true);
    expect(isQuacking(d, 1000 + QUACK_SHOW_SECONDS)).toBe(false);
    expect(isQuacking(duck(2), 1000)).toBe(false);
  });
});

describe('facing a throw', () => {
  it('faces the way it popped for a moment, then back to its waddle', () => {
    const pops = [pop({ byId: 7, side: -1, poppedAt: 1000 })];
    expect(throwFacing(pops, 999.9).get(7)).toBeUndefined();
    expect(throwFacing(pops, 1000.3).get(7)).toBe(-1);
    expect(throwFacing(pops, 1000 + FACE_THROW_SECONDS).get(7)).toBeUndefined();
  });

  it('follows the latest of two quick pops', () => {
    const pops = [pop({ byId: 7, side: 1, poppedAt: 1000.2 }), pop({ byId: 7, side: -1, poppedAt: 1000 })];
    expect(throwFacing(pops, 1000.3).get(7)).toBe(1);
  });
});

describe('balls in flight', () => {
  it('runs from 0 at the pop to 1 at landing, below 0 before', () => {
    const p = pop({ poppedAt: 1000, landsAt: 1002 });
    expect(flightProgress(p, 999)).toBeLessThan(0);
    expect(flightProgress(p, 1001)).toBeCloseTo(0.5, 9);
    expect(flightProgress(p, 1005)).toBe(1);
  });

  it('arcs a lob, highest for straight up, level for a flat pop, and stays inside the pond', () => {
    const straightUp = ballHeight(pop({ angle: 0 }), 0.5, 300);
    const lob = ballHeight(pop({ angle: 60 }), 0.5, 300);
    expect(straightUp).toBeCloseTo(300, 6);
    expect(lob).toBeGreaterThan(0);
    expect(lob).toBeLessThan(straightUp);
    expect(ballHeight(pop({ angle: 90 }), 0.5, 300)).toBe(0);
    expect(ballHeight(pop({ angle: 45 }), 0, 300)).toBe(0);
    expect(ballHeight(pop({ angle: 45 }), 1, 300)).toBe(0);
  });
});
