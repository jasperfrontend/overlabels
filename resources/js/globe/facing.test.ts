import { describe, expect, it } from 'vitest';
import { nameAlpha, spinToFace } from './facing';
import { latLngToUnitVector } from './landmask';

/** Where a point on the equator ends up after spinning the globe by `spin`. */
function spun(lng: number, spin: number): { x: number; z: number } {
  const [x, , z] = latLngToUnitVector(0, lng);

  return { x: x * Math.cos(spin) + z * Math.sin(spin), z: -x * Math.sin(spin) + z * Math.cos(spin) };
}

describe('spinToFace', () => {
  it.each([4.48, -74, 139.65, -159.78, 179.9, -179.9, 0])('brings longitude %s to the front from any start', (lng) => {
    for (const current of [0, 1, -2.5, 12.6, 400]) {
      const turn = spinToFace(current, lng);
      const point = spun(lng, current + turn);

      expect(point.x).toBeCloseTo(0, 6);
      expect(point.z).toBeGreaterThan(0);
      expect(Math.abs(turn)).toBeLessThanOrEqual(Math.PI + 1e-9);
    }
  });
});

describe('nameAlpha', () => {
  it('leaves a full-size or enlarged globe as it was: only the turn counts', () => {
    for (const zoom of [100, 125, 150]) {
      expect(nameAlpha(0.3, 1, zoom)).toBe(0);
      expect(nameAlpha(0.7, -0.2, zoom)).toBe(1);
    }
  });

  it('names every pin in sight at 70 and below', () => {
    for (const zoom of [70, 50]) {
      expect(nameAlpha(-0.5, 0.3, zoom)).toBe(1);
      expect(nameAlpha(-0.5, 0.04, zoom)).toBe(0);
    }
  });

  it('grows the named circle outward on the way there', () => {
    expect(nameAlpha(0, 0.9, 85)).toBe(1);
    expect(nameAlpha(0, 0.3, 85)).toBe(0);
    expect(nameAlpha(0, 0.4, 75)).toBe(1);
  });
});
