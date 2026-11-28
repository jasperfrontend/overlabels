import { describe, expect, it } from 'vitest';
import { TRACK_LENGTH } from './duckMotion';
import { applyDuckUpdate, EMPTY_POND, pondFromPayload, trackToPixels } from './duckPondState';
import { DUCK_POND_TAG, replaceDuckPondTags, sourceUsesDuckPond } from './duckPondTag';
import { duckPixels, SPECIES, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

const duck = (id: number, extra: Record<string, unknown> = {}) => ({
  id,
  login: `duck${id}`,
  name: `Duck${id}`,
  species: id % 27,
  startX: 100,
  speed: 40,
  direction: 1,
  spawnedAt: 1795900000,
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
    let pond = { ...EMPTY_POND, ducks: [duck(1)] } as ReturnType<typeof pondFromPayload>;
    pond = applyDuckUpdate(pond, { duck: duck(2) });
    pond = applyDuckUpdate(pond, { duck: duck(1, { name: 'Renamed' }) });
    expect(pond.ducks.map((d) => [d.id, d.name])).toEqual([
      [1, 'Renamed'],
      [2, 'Duck2'],
    ]);
  });

  it('ignores a malformed delta', () => {
    const pond = { ...EMPTY_POND, ducks: [duck(1)] } as ReturnType<typeof pondFromPayload>;
    expect(applyDuckUpdate(pond, { duck: { id: 3 } })).toBe(pond);
    expect(applyDuckUpdate(pond, null)).toBe(pond);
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
