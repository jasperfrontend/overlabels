import { describe, expect, it } from 'vitest';
import { decodeDesign, encodeDesign } from './duckDesignLink';
import { type DuckDesign, SPECIES, speciesDesign } from './duckSprites';

/** A design the way the designer saves it: lowercase colours, P only with a patch, no false flags. */
function clean(d: DuckDesign): DuckDesign {
  const out: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(d)) {
    if (value === undefined || value === false) continue;
    if (key === 'P' && !d.patch) continue;
    out[key] = typeof value === 'string' && value.startsWith('#') ? value.toLowerCase() : value;
  }
  if (d.patch && !d.P) out.P = '#ffffff';
  return out as unknown as DuckDesign;
}

const EVERYTHING: DuckDesign = {
  H: '#010203',
  K: '#fffefd',
  N: '#000000',
  R: '#ffffff',
  F: '#123456',
  W: '#abcdef',
  S: '#a1b2c3',
  T: '#0f0f0f',
  B: '#e8c83a',
  E: '#222222',
  patch: 'wood',
  P: '#fafafa',
  crest: 'big',
  tail: 'stiff',
  big: true,
  knob: true,
  longbill: true,
  bigbill: true,
  sail: true,
  preset: 'wood',
};

describe('duck design links', () => {
  it('round-trips every one of the 27 built-ins', () => {
    SPECIES.forEach((_, i) => {
      const design = clean(speciesDesign(i));
      expect(decodeDesign(encodeDesign(design))).toEqual(design);
    });
  });

  it('round-trips a design that uses every switch at once', () => {
    expect(decodeDesign(encodeDesign(EVERYTHING))).toEqual(EVERYTHING);
  });

  it('stays short enough to paste anywhere', () => {
    expect(encodeDesign(EVERYTHING).length).toBeLessThanOrEqual(52);
    expect(encodeDesign(EVERYTHING)).toMatch(/^[A-Za-z0-9_-]+$/);
  });

  /*
   * A link someone shared must open the same duck forever. If this fails, a
   * patch, crest, tail or species was inserted or reordered instead of
   * appended (see the format note in duckDesignLink.ts).
   */
  it('still reads a link made with the first format', () => {
    expect(encodeDesign(EVERYTHING)).toBe('Ad4_GwECA__-_QAAAP___xI0VqvN76Gyww8PD-jIOiIiIvr6-g');
    expect(decodeDesign('Ad4_GwECA__-_QAAAP___xI0VqvN76Gyww8PD-jIOiIiIvr6-g')).toEqual(EVERYTHING);
  });

  it('refuses anything that is not exactly a design', () => {
    const good = encodeDesign(clean(speciesDesign(0)));
    for (const bad of [
      null,
      '',
      'not a duck',
      good.slice(0, -2), // cut short
      good + 'AAAA', // trailing bytes
      'Ag' + good.slice(2), // unknown format version
      '<script>',
      'A'.repeat(500),
    ]) {
      expect(decodeDesign(bad)).toBeNull();
    }
  });

  it('refuses an index past the end of a list', () => {
    const bytes = [1, 0, 0, 28, ...new Array(27).fill(0)]; // species 28 of 27
    const text = btoa(String.fromCharCode(...bytes))
      .replace(/\+/g, '-')
      .replace(/\//g, '_')
      .replace(/=+$/, '');
    expect(decodeDesign(text)).toBeNull();
  });
});
