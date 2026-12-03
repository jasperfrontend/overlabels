import { describe, expect, it } from 'vitest';
import fixtures from './duckPixels.fixtures.json';
import { type DuckDesign, designPixels, SPECIES, speciesDesign } from './duckSprites';

/** FNV-1a of a pixel grid, as DuckPixelsTest (Pest) computes it. */
function fingerprint(px: (string | null)[][]): string {
  const s = JSON.stringify(px);
  let h = 0x811c9dc5;
  for (let i = 0; i < s.length; i++) {
    h ^= s.charCodeAt(i);
    h = Math.imul(h, 0x01000193) >>> 0;
  }
  return h.toString(16).padStart(8, '0');
}

/*
 * The TypeScript half of the share-card parity check: the server's
 * App\Services\Ducks\DuckPixels must draw these same fingerprints.
 */
describe('duck pixel fixtures shared with the server', () => {
  it('draws every fixture design to its fingerprint', () => {
    fixtures.cases.forEach((c, i) => {
      expect(fingerprint(designPixels(c.design as DuckDesign)), `case ${i}`).toBe(c.fingerprint);
    });
  });

  it('opens with the 27 built-ins in species order', () => {
    SPECIES.forEach((_, i) => {
      expect(fixtures.cases[i].design).toEqual(JSON.parse(JSON.stringify(speciesDesign(i))));
    });
  });
});
