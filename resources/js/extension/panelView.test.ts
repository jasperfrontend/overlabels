import { describe, expect, it } from 'vitest';
import { minutesLeft, type PanelState, screenFor } from './panelView';

const design = { H: '#000000', K: '#000000', N: '#ffffff', R: '#000000', F: '#000000', W: '#000000', S: '#000000', T: '#000000', B: '#ffffff' };

function state(overrides: Partial<PanelState> = {}): PanelState {
  return {
    identity: true,
    products: [{ kind: 'mint', sku: 'duck-mint', bits: 100 }],
    max_saved: 10,
    default_color: '#46e0f0',
    pending: null,
    ducks: [],
    saved: [],
    picks: { number: null, random: false, picks_left: 3 },
    closet: [{ key: 'smooth', name: 'Smooth' }],
    left_today: 5,
    ...overrides,
  };
}

describe('screenFor', () => {
  it('waits, then reports a failed answer', () => {
    expect(screenFor(null).kind).toBe('loading');
    expect(screenFor('error').kind).toBe('error');
  });

  it('asks for the identity before anything else', () => {
    expect(screenFor(state({ identity: false, pending: { number: 455, design, expires_at: '' } })).kind).toBe('identity');
  });

  it('offers the mint for a waiting duck, at the price the backend sends', () => {
    const screen = screenFor(state({ pending: { number: 455, design, expires_at: '2026-12-05T01:00:00Z' } }));

    expect(screen).toMatchObject({ kind: 'mint', number: 455, product: { sku: 'duck-mint', bits: 100 } });
  });

  it('says nothing is waiting when there is no duck, or nothing to sell it with', () => {
    expect(screenFor(state()).kind).toBe('nothing');
    expect(screenFor(state({ products: [], pending: { number: 455, design, expires_at: '' } })).kind).toBe('nothing');
  });
});

describe('minutesLeft', () => {
  it('rounds up, and never goes below zero', () => {
    const now = Date.parse('2026-12-05T00:00:00Z');
    expect(minutesLeft('2026-12-05T00:59:01Z', now)).toBe(60);
    expect(minutesLeft('2026-12-04T23:00:00Z', now)).toBe(0);
    expect(minutesLeft('nonsense', now)).toBe(0);
  });
});
