import { describe, expect, it } from 'vitest';
import { SHEEN_DUCK_ALPHA, SHEEN_OUTLINE_ALPHA, sheenRowPixels } from './duckPondSheen';
import { designPixels, speciesDesign, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

describe("a minted duck's calm sheen in the pond", () => {
  const design = speciesDesign(0);
  const grid = designPixels(design);
  const pixels = sheenRowPixels(design, '#a78bfa');

  it('marks every duck pixel for the glint, in its own colour', () => {
    const duck = pixels.filter((p) => p.alpha === SHEEN_DUCK_ALPHA);
    expect(duck).toHaveLength(grid.flat().filter(Boolean).length);
    for (const p of duck) expect(grid[p.y][p.x]).not.toBeNull();
  });

  it('draws the border in the sheen colour, on empty pixels, inside the sprite box', () => {
    const border = pixels.filter((p) => p.alpha === SHEEN_OUTLINE_ALPHA);
    expect(border.length).toBeGreaterThan(0);
    for (const p of border) {
      expect(grid[p.y][p.x]).toBeNull();
      expect(p.rgb).toEqual([0xa7, 0x8b, 0xfa]);
      expect(p.x >= 0 && p.y >= 0 && p.x < SPRITE_WIDTH && p.y < SPRITE_HEIGHT).toBe(true);
    }
  });

  it('keeps both marks apart from an empty pixel and a plain duck pixel, as the shader reads them', () => {
    // < 128 empty, < 191 border, < 242 sheened duck, else a plain duck.
    expect(SHEEN_OUTLINE_ALPHA).toBeGreaterThan(128);
    expect(SHEEN_OUTLINE_ALPHA).toBeLessThan(0.75 * 255);
    expect(SHEEN_DUCK_ALPHA).toBeGreaterThan(0.75 * 255);
    expect(SHEEN_DUCK_ALPHA).toBeLessThan(0.95 * 255);
  });
});
