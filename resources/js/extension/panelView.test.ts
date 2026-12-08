import { describe, expect, it } from 'vitest';
import { minutesLeft, type PanelState, parseDuckNumber, savedTitle, savedWhen, screenFor } from './panelView';

const design = { H: '#000000', K: '#000000', N: '#ffffff', R: '#000000', F: '#000000', W: '#000000', S: '#000000', T: '#000000', B: '#ffffff' };

function state(overrides: Partial<PanelState> = {}): PanelState {
  return {
    identity: true,
    viewer: { name: 'Johnny56' },
    products: [{ kind: 'mint', sku: 'duck-mint', bits: 100 }],
    max_saved: 10,
    default_color: '#46e0f0',
    pending: null,
    ducks: [],
    saved: [],
    picks: { number: null, random: false, picks_left: 3 },
    closet: [{ key: 'smooth', name: 'Smooth', pattern: 0 }],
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

describe('the Saved list', () => {
  const saved = { id: 'a', design: { ...design, preset: 'wood' }, active: false, number: null, saved_at: null };

  it('names a duck by its number once owned, else by the duck it started from', () => {
    expect(savedTitle(saved)).toBe('From the Wood Duck');
    expect(savedTitle({ ...saved, design }).startsWith('A duck')).toBe(true);
    expect(savedTitle({ ...saved, number: 1234567 })).toBe('#' + (1234567).toLocaleString());
  });

  it('says when a duck was saved, in days', () => {
    const now = new Date(2026, 11, 8, 21, 0);

    expect(savedWhen(new Date(2026, 11, 8, 0, 5).toISOString(), now)).toBe('Saved today');
    expect(savedWhen(new Date(2026, 11, 7, 23, 59).toISOString(), now)).toBe('Saved yesterday');
    expect(savedWhen(new Date(2026, 11, 2, 12).toISOString(), now)).toBe('Saved Dec 2');
    expect(savedWhen(null, now)).toBe('Saved');
  });
});

describe('parseDuckNumber', () => {
  it('reads a number as people type it, from one to a trillion', () => {
    expect(parseDuckNumber('455')).toBe(455);
    expect(parseDuckNumber(' 1,000 000 ')).toBe(1_000_000);
    expect(parseDuckNumber('1000000000000')).toBe(1_000_000_000_000);
    expect(parseDuckNumber('1000000000001')).toBeNull();
    expect(parseDuckNumber('0')).toBeNull();
    expect(parseDuckNumber('')).toBeNull();
    expect(parseDuckNumber('12a')).toBeNull();
  });
});
