import { describe, expect, it } from 'vitest';
import { billOf, cleanDesign, colourOf, normalHex, withBill } from './duckDesignEditing';
import { type DuckDesign, SPECIES, speciesDesign } from './duckSprites';

const mallard = speciesDesign(SPECIES.findIndex((s) => s.key === 'mallard'));

describe('cleanDesign', () => {
  it('leaves out unset switches and false flags, and keeps the patch colour only with a patch', () => {
    const bench: DuckDesign = { ...mallard, crest: undefined, big: false, sail: true, P: '#123456' };

    const clean = cleanDesign(bench);

    expect(clean).not.toHaveProperty('crest');
    expect(clean).not.toHaveProperty('big');
    expect(clean).not.toHaveProperty('P');
    expect(clean.sail).toBe(true);
    expect(clean.preset).toBe('mallard');
  });

  it('gives a patch a white colour when none was picked', () => {
    expect(cleanDesign({ ...mallard, patch: 'hood', P: undefined }).P).toBe('#ffffff');
  });
});

describe('colours', () => {
  it('reads the eye and patch defaults when they are unset', () => {
    expect(colourOf({ ...mallard, E: undefined }, 'E')).toBe('#111111');
    expect(colourOf({ ...mallard, P: undefined }, 'P')).toBe('#ffffff');
  });

  it('takes a colour typed with or without #, in any case, and nothing else', () => {
    expect(normalHex(' 1D1D1D ')).toBe('#1d1d1d');
    expect(normalHex('#be185d')).toBe('#be185d');
    expect(normalHex('#be18')).toBeNull();
    expect(normalHex('green')).toBeNull();
  });
});

describe('bill', () => {
  it('is one choice of four, never two flags at once', () => {
    const wide = withBill({ ...mallard, longbill: true }, 'bigbill');

    expect(billOf(wide)).toBe('bigbill');
    expect(wide.longbill).toBe(false);
    expect(billOf(withBill(wide, 'normal'))).toBe('normal');
  });
});
