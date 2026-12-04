import { designPixels, speciesDesign } from '@/ducks/duckSprites';
import { describe, expect, it } from 'vitest';
import { buildCardGeometry, buildDuckBlocks, formatNumber, type Motion, outlineCells, rotation, settle } from './cardGeometry';

describe('the card', () => {
  it('is 1.4 times as tall as it is wide, and half a duck pixel thick', () => {
    const geo = buildCardGeometry(375);
    expect(geo.hh / geo.hw).toBeCloseTo(1.4, 9);
    expect(geo.T).toBeCloseTo(4.5, 9); // 9 of 750 units on a 375 wide card
    // A fan of 52 triangles for the face, two per edge segment for the rim.
    expect(geo.face.length).toBe(52 * 3 * 5);
    expect(geo.solid.length).toBe(52 * 6 * 7);
  });

  it('prints any number with thousands separators', () => {
    expect(formatNumber(1)).toBe('1');
    expect(formatNumber(455)).toBe('455');
    expect(formatNumber(1_000_000_000_000)).toBe('1,000,000,000,000');
  });
});

describe('the raised duck', () => {
  const grid = designPixels(speciesDesign(0));
  const filled = grid.flat().filter(Boolean).length;

  it('gives every sprite pixel a top, and walls only where a neighbour is empty', () => {
    const blocks = buildDuckBlocks(grid, 375);
    const quads = blocks.length / 9 / 6;
    // At least one top per pixel, far fewer than five faces per pixel.
    expect(quads).toBeGreaterThan(filled);
    expect(quads).toBeLessThan(filled * 3);
    // Every top faces the viewer.
    let tops = 0;
    for (let i = 0; i < blocks.length; i += 9) if (blocks[i + 5] === 1) tops++;
    expect(tops).toBe(filled * 6);
  });

  it('draws the outline one ring wide around the duck, never on it', () => {
    const ring = outlineCells(grid);
    expect(ring.length).toBeGreaterThan(0);
    for (const [x, y] of ring) expect(grid[y]?.[x] ?? null).toBeNull();
  });
});

describe('turning', () => {
  it('is the identity at rest and keeps lengths when turned', () => {
    expect(Array.from(rotation(0, 0), (v) => v + 0)).toEqual([1, 0, 0, 0, 1, 0, 0, 0, 1]); // + 0 turns -0 into 0
    const m = rotation(30, -50);
    for (let c = 0; c < 3; c++) expect(Math.hypot(m[c * 3], m[c * 3 + 1], m[c * 3 + 2])).toBeCloseTo(1, 6); // Float32
  });

  it('settles on the nearest side: a flipped card stays flipped, an upside-down one rights itself', () => {
    const run = (x: number, y: number) => {
      const m: Motion = { a: { x, y }, v: { x: 0, y: 0 } };
      for (let i = 0; i < 2000; i++) settle(m, i / 60, 1, false);
      return m.a;
    };
    expect(run(10, 20).x).toBeCloseTo(0, 3);
    expect(run(10, 20).y).toBeCloseTo(0, 3);
    expect(run(0, 160).y).toBeCloseTo(180, 3);
    expect(run(200, 0).x).toBeCloseTo(360, 3);
  });
});
