import { describe, expect, it } from 'vitest';
import { TRACK_LENGTH } from './duckMotion';
import type { PondDuck, PondPop, PondState } from './duckPondState';
import {
  applyDuckUpdate,
  ballAt,
  ballHeight,
  BLINK_SECONDS,
  BLINKS,
  CONFETTI_SECONDS,
  confettiNow,
  confettiProgress,
  DIVE_MOVE_SECONDS,
  DIVE_SECONDS,
  diveDepth,
  DROP_SECONDS,
  DROP_STEPS,
  EMPTY_POND,
  FACE_THROW_SECONDS,
  FAREWELL_SECONDS,
  FAREWELLS,
  farewellText,
  flightProgress,
  hitLook,
  isQuacking,
  LEAVE_ALPHA,
  LEAVE_FADE_SECONDS,
  leaveLook,
  pondFromPayload,
  QUACK_HOLD_SECONDS,
  QUACK_IN_SECONDS,
  QUACK_SHOW_SECONDS,
  quackPhase,
  roundBanner,
  SINK_SECONDS,
  SPLAT_SECONDS,
  stackBubbles,
  stormCountdown,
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
    expect(live.round).toEqual({ state: 'live', until: null, number: 3, championId: null, stormAt: null });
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

describe('being hit, old-pixel-game style', () => {
  it('is nothing before the ball lands', () => {
    expect(hitLook(null, 1000)).toBeNull();
    expect(hitLook(1000, 999.9)).toBeNull();
  });

  it('blinks three times in place, then drops in whole steps, then is gone', () => {
    const blinks = Array.from({ length: BLINKS * 2 }, (_, half) => hitLook(1000, 1000 + ((half + 0.5) / (BLINKS * 2)) * BLINK_SECONDS)!.visible);
    expect(blinks).toEqual([false, true, false, true, false, true]);
    expect(hitLook(1000, 1000 + BLINK_SECONDS / 2)!.drop).toBe(0); // in place while blinking

    const firstDrop = hitLook(1000, 1000 + BLINK_SECONDS + 0.01)!;
    expect(firstDrop.visible).toBe(true);
    expect(firstDrop.drop).toBe(1 / DROP_STEPS);
    const drops = Array.from({ length: 20 }, (_, i) => hitLook(1000, 1000 + BLINK_SECONDS + (i / 20) * DROP_SECONDS)!.drop);
    for (const d of drops) expect(Number.isInteger(d * DROP_STEPS)).toBe(true); // stepped, never smooth

    expect(hitLook(1000, 1000 + SINK_SECONDS)).toEqual({ visible: false, drop: 1, gone: true });
  });
});

describe('the quack', () => {
  it('springs in, holds for 3 seconds, springs back out, then is over', () => {
    const d = duck(1, { lastQuackAt: 1000 });
    expect(quackPhase(d, 999)).toBe('none');
    expect(quackPhase(d, 1000.1)).toBe('in');
    expect(quackPhase(d, 1000 + QUACK_IN_SECONDS + 2.9)).toBe('hold');
    expect(QUACK_HOLD_SECONDS).toBe(3);
    expect(quackPhase(d, 1000 + QUACK_IN_SECONDS + QUACK_HOLD_SECONDS + 0.1)).toBe('out');
    expect(quackPhase(d, 1000 + QUACK_SHOW_SECONDS)).toBe('none');
  });
});

describe('confetti', () => {
  it('falls for 2 seconds from the moment a duck wins, and never otherwise', () => {
    const won = { state: 'champion' as const, until: 1010, number: 1, championId: 1 }; // the win was at 1000
    expect(confettiProgress(won, 999.9)).toBeNull();
    expect(confettiProgress(won, 1001)).toBeCloseTo(0.5, 9);
    expect(confettiProgress(won, 1000 + CONFETTI_SECONDS)).toBeNull();
    expect(confettiProgress({ state: 'live', until: null, number: 1, championId: null }, 1001)).toBeNull();
  });

  it('plays a mint splash from the moment a duck.updated says one was minted here', () => {
    const minted = applyDuckUpdate(EMPTY_POND, { ducks: [], mint: { number: 455, at: 2000 } }, 2000);

    expect(minted.mint).toEqual({ number: 455, at: 2000 });
    expect(confettiNow(minted, 1999.9)).toBeNull();
    expect(confettiNow(minted, 2001)).toEqual({ progress: 0.5, seed: 455 });
    expect(confettiNow(minted, 2000 + CONFETTI_SECONDS)).toBeNull();
    // A later delta without a mint keeps it; a malformed one is ignored.
    expect(applyDuckUpdate(minted, { ducks: [duck(1)] }, 2000.5).mint).toEqual({ number: 455, at: 2000 });
    expect(applyDuckUpdate(EMPTY_POND, { mint: { number: 'x', at: 2000 } }, 2000)).toBe(EMPTY_POND);
  });

  it('still plays the winner confetti when no mint is playing', () => {
    const pond = { ...EMPTY_POND, round: { state: 'champion' as const, until: 1010, number: 7, championId: 1 } };

    expect(confettiNow(pond, 1001)).toEqual({ progress: 0.5, seed: 7 });
  });
});

describe('where a ball is', () => {
  const toPx = (x: number) => x;

  it('flies from the popper to the landing spot, arcing above the launch height', () => {
    const p = pop({ angle: 45, poppedAt: 1000, landsAt: 1002, fromX: 100, landX: 500 });
    const mid = ballAt(p, 1001, toPx, 50, 300, null)!;
    expect(mid.px).toBe(300);
    expect(mid.py).toBeGreaterThan(50);
    expect(mid.landed).toBe(false);
  });

  it('lies splatted after a miss for a moment, and is gone after a hit', () => {
    expect(ballAt(pop({ landsAt: 1001 }), 1001.1, toPx, 50, 300, null)!.landed).toBe(true);
    expect(ballAt(pop({ landsAt: 1001 }), 1001 + SPLAT_SECONDS, toPx, 50, 300, null)).toBeNull();
    expect(ballAt(pop({ landsAt: 1001, hitId: 2 }), 1001.1, toPx, 50, 300, null)).toBeNull();
  });

  it('follows the popper for a straight-up pop', () => {
    expect(ballAt(pop({ angle: 0, fromX: 100 }), 1000.5, toPx, 50, 300, 640)!.px).toBe(640);
  });

  it('drops a hailstone straight down from the top onto its spot', () => {
    const stone = pop({ hail: true, byId: 0, angle: 0, poppedAt: 1000, landsAt: 1001, fromX: 400, landX: 400 });
    expect(ballAt(stone, 1000, toPx, 50, 300, null)).toEqual({ px: 400, py: 350, landed: false });
    const mid = ballAt(stone, 1000.5, toPx, 50, 300, 999)!;
    expect(mid.px).toBe(400); // never follows anybody
    expect(mid.py).toBeLessThan(350);
    expect(mid.py).toBeGreaterThan(50);
    expect(ballAt(stone, 1001.1, toPx, 50, 300, null)).toEqual({ px: 400, py: 50, landed: true });
  });
});

describe('a duck swimming off', () => {
  const leaver = duck(1, { leavesAt: 1000 });

  it('is in play, untouched, until its leave timer runs out', () => {
    expect(leaveLook(leaver, 999.9)).toBeNull();
  });

  it('drops to half see-through at once and fades to nothing', () => {
    expect(leaveLook(leaver, 1000)).toEqual({ alpha: LEAVE_ALPHA, farewell: true, gone: false });
    const mid = leaveLook(leaver, 1000 + LEAVE_FADE_SECONDS / 2)!;
    expect(mid.alpha).toBeCloseTo(LEAVE_ALPHA / 2, 9);
    expect(leaveLook(leaver, 1000 + LEAVE_FADE_SECONDS)).toEqual({ alpha: 0, farewell: false, gone: true });
  });

  it('says goodbye for two seconds, then its tag goes', () => {
    expect(FAREWELL_SECONDS).toBe(2);
    expect(leaveLook(leaver, 1000 + 1.9)!.farewell).toBe(true);
    expect(leaveLook(leaver, 1000 + 2)!.farewell).toBe(false);
  });

  it('a duck a ball took out sinks instead, it does not swim off', () => {
    expect(leaveLook(duck(1, { leavesAt: 1000, hitAt: 990 }), 1001)).toBeNull();
  });

  it('says one of the goodbyes, the same one on every pond, and not always the same one', () => {
    expect(FAREWELLS).toContain(farewellText(leaver));
    expect(farewellText(leaver)).toBe(farewellText(duck(1, { leavesAt: 1000 })));
    const said = new Set(Array.from({ length: 30 }, (_, i) => farewellText(duck(i + 1, { leavesAt: 1000 + i * 1.37 }))));
    expect(said.size).toBe(FAREWELLS.length);
  });
});

describe('the hailstorm', () => {
  const live = { state: 'live' as const, until: null, number: 4, championId: null };

  it('warns before it starts, then tells chat to dive', () => {
    expect(roundBanner({ ...live, stormAt: 1005 }, [], 1000.2)).toBe('Hailstorm in 5 - !quack to dive');
    expect(roundBanner({ ...live, stormAt: 1005 }, [], 1004.9)).toBe('Hailstorm in 1 - !quack to dive');
    expect(roundBanner({ ...live, stormAt: 1005 }, [], 1006)).toBe('Hailstorm! !quack to dive');
    expect(roundBanner({ ...live, stormAt: null }, [], 1006)).toBe('Round 4');
  });

  it('counts the freeze down in big numbers, and only the freeze', () => {
    expect(stormCountdown({ ...live, stormAt: 1005 }, 1000.2)).toBe(5);
    expect(stormCountdown({ ...live, stormAt: 1005 }, 1004.9)).toBe(1);
    expect(stormCountdown({ ...live, stormAt: 1005 }, 1005)).toBeNull();
    expect(stormCountdown({ ...live, stormAt: null }, 1000)).toBeNull();
    expect(stormCountdown({ state: 'champion', until: 1010, number: 4, championId: 1, stormAt: 1005 }, 1000)).toBeNull();
  });

  it('a quack in the storm dives under in steps, stays down, and comes back up', () => {
    const round = { ...live, stormAt: 1000 };
    const d = duck(1, { lastQuackAt: 1010 });
    expect(diveDepth(d, round, 1009.9)).toBe(0);
    expect(diveDepth(d, round, 1010.01)).toBeGreaterThan(0);
    expect(diveDepth(d, round, 1010.01)).toBeLessThan(1);
    expect(diveDepth(d, round, 1010 + DIVE_MOVE_SECONDS)).toBe(1);
    expect(diveDepth(d, round, 1010 + DIVE_SECONDS - 0.01)).toBeLessThan(1);
    expect(diveDepth(d, round, 1010 + DIVE_SECONDS)).toBe(0);
  });

  it('a quack before the storm, or with no storm, is no dive', () => {
    expect(diveDepth(duck(1, { lastQuackAt: 999 }), { ...live, stormAt: 1000 }, 1000.5)).toBe(0);
    expect(diveDepth(duck(1, { lastQuackAt: 1000 }), live, 1000.5)).toBe(0);
  });

  it('a ball the duck dived under misses after all', () => {
    let pond = { ...EMPTY_POND, ducks: [duck(1)] } as PondState;
    const stone = pop({ hail: true, byId: 0, angle: 0, landsAt: 1001.2, hitId: 1 });
    pond = applyDuckUpdate(pond, { ducks: [duck(1, { hitAt: 1001.2 })], pop: stone }, 1000);
    expect(pond.pops[0].hitId).toBe(1);
    // The dive: the duck comes back with no hitAt.
    pond = applyDuckUpdate(pond, { ducks: [duck(1, { hitAt: null, lastQuackAt: 1000.5 })] }, 1000.5);
    expect(pond.pops[0].hitId).toBeNull();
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

describe('name bubbles of crossing ducks', () => {
  const span = (id: number, left: number, lane = 0) => ({ id, left, right: left + 80, lane });

  it('leaves bubbles that do not touch on their ducks', () => {
    const lanes = stackBubbles([span(1, 0), span(2, 200), span(3, 400)]);
    expect([...lanes.values()]).toEqual([0, 0, 0]);
  });

  it('lifts an overlapping bubble one lane, and a third one two', () => {
    const lanes = stackBubbles([span(1, 0), span(2, 40), span(3, 60)]);
    expect([lanes.get(1), lanes.get(2), lanes.get(3)]).toEqual([0, 1, 2]);
  });

  it('keeps the bubble that already sat lower where it is as two ducks cross', () => {
    // Duck 2 sat on its duck, duck 1 was lifted: they keep that while they overlap.
    const lanes = stackBubbles([span(1, 30, 1), span(2, 0, 0)]);
    expect([lanes.get(1), lanes.get(2)]).toEqual([1, 0]);
  });

  it('drops a lifted bubble back down once it has room', () => {
    expect(stackBubbles([span(1, 300, 1), span(2, 0, 0)]).get(1)).toBe(0);
  });

  it('never climbs past the top lane', () => {
    const lanes = stackBubbles(
      Array.from({ length: 10 }, (_, i) => span(i + 1, i * 5)),
      4,
      4,
    );
    expect(Math.max(...lanes.values())).toBe(3);
  });
});
