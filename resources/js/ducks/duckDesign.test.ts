import { describe, expect, it } from 'vitest';
import { designPixels, duckPixels, SPECIES, speciesDesign } from './duckSprites';

/** FNV-1a of a pixel grid: a short fingerprint that changes if any pixel does. */
function fingerprint(px: (string | null)[][]): string {
  const s = JSON.stringify(px);
  let h = 0x811c9dc5;
  for (let i = 0; i < s.length; i++) {
    h ^= s.charCodeAt(i);
    h = Math.imul(h, 0x01000193) >>> 0;
  }
  return h.toString(16).padStart(8, '0');
}

/**
 * Every built-in duck as it was drawn BEFORE designs became the input
 * (recorded 2026-11-29, Duck Designer D1). Any change to the drawing code
 * that moves a single pixel of a built-in fails here. Species order is the
 * server's species number, so this list is append-only too.
 */
const BUILT_IN_FINGERPRINTS = [
  '50917e3b',
  '8c090e4e',
  '64d4fd42',
  'a8130f61',
  'e01768a3',
  'e8cb8ffd',
  '28fdeebf',
  'a48fb2a5',
  'f49dc027',
  '5856b318',
  'c508269e',
  'be1e8e77',
  'e452e1a3',
  'ff27fdc5',
  '95766a7b',
  'f0ae37f1',
  '3fb3bfea',
  '045b762a',
  '522e0216',
  '740a5487',
  '262cca77',
  '3825cce1',
  '7ab5fd32',
  '0a758ffd',
  '54c5318b',
  '62f1ddbf',
  '7f258abc',
];

describe('duck designs', () => {
  it('draws all 27 built-ins pixel for pixel as before', () => {
    expect(SPECIES.map((_, i) => fingerprint(duckPixels(i)))).toEqual(BUILT_IN_FINGERPRINTS);
  });

  it('draws a built-in the same through its design as through its species number', () => {
    for (let i = 0; i < SPECIES.length; i++) {
      expect(designPixels(speciesDesign(i))).toEqual(duckPixels(i));
    }
  });

  it('a design carries colours, switches and its preset, never pixels', () => {
    const mallard = speciesDesign(17);
    expect(mallard.preset).toBe('mallard');
    expect(mallard).not.toHaveProperty('marks');
    expect(mallard).not.toHaveProperty('out');
    expect(mallard).not.toHaveProperty('name');
  });

  it('marks and the soft outline come from the preset only', () => {
    // Every mark that lands on the duck shows with its preset; with marks
    // to show, dropping the preset changes the drawing.
    let landed = 0;
    SPECIES.forEach((species, i) => {
      const design = speciesDesign(i);
      const withPreset = designPixels(design);
      const without = designPixels({ ...design, preset: undefined });
      const shown = (species.marks ?? []).filter(([x, y, c]) => withPreset[y]?.[x] === c && without[y]?.[x] !== c);
      landed += shown.length;
      if (shown.length > 0) expect(without).not.toEqual(withPreset);
    });
    expect(landed).toBeGreaterThan(5);

    // The Pekin's soft brown outline is the preset's, not the design's.
    const pekin = speciesDesign(SPECIES.findIndex((s) => s.key === 'pekin'));
    const withPreset = designPixels(pekin).flat();
    const without = designPixels({ ...pekin, preset: undefined }).flat();
    expect(withPreset).toContain('#7a6e5e');
    expect(without).not.toContain('#7a6e5e');
  });

  it('a recoloured preset keeps its shape and takes the new colours', () => {
    const mallard = speciesDesign(17);
    const blue = designPixels({ ...mallard, H: '#2255ff' });
    const original = duckPixels(17);
    // Same silhouette: every pixel that is drawn in one is drawn in the other.
    expect(blue.map((row) => row.map((c) => c !== null))).toEqual(original.map((row) => row.map((c) => c !== null)));
    expect(blue.flat()).toContain('#2255ff');
  });
});
