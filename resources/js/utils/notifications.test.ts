import { describe, expect, it } from 'vitest';
import { relativeTime, toneLook, TONES, unreadBadge } from './notifications';

describe('notification tones', () => {
  it('gives every tone its own shape and its own word', () => {
    const icons = Object.values(TONES).map((t) => t.icon);
    const words = Object.values(TONES).map((t) => t.word);
    expect(new Set(icons).size).toBe(icons.length);
    expect(new Set(words).size).toBe(words.length);
  });

  it('keeps red for the removal tone alone', () => {
    const red = Object.entries(TONES).filter(([, look]) => look.colorClass.includes('red'));
    expect(red.map(([tone]) => tone)).toEqual(['removal']);
  });

  it('never uses amber', () => {
    expect(Object.values(TONES).some((t) => t.colorClass.includes('amber'))).toBe(false);
  });

  it('falls back to neutral for an unknown or missing tone', () => {
    expect(toneLook('pink')).toBe(TONES.neutral);
    expect(toneLook(null)).toBe(TONES.neutral);
  });
});

describe('unreadBadge', () => {
  it('says nothing at zero and caps at 99+', () => {
    expect(unreadBadge(0)).toBeNull();
    expect(unreadBadge(-1)).toBeNull();
    expect(unreadBadge(NaN)).toBeNull();
    expect(unreadBadge(7)).toBe('7');
    expect(unreadBadge(100)).toBe('99+');
  });
});

describe('relativeTime', () => {
  it('reads a past time in the largest whole unit', () => {
    const now = Date.parse('2026-12-05T12:00:00Z');
    expect(relativeTime('2026-12-05T11:57:00Z', now)).toMatch(/3/);
    expect(relativeTime(null, now)).toBe('');
    expect(relativeTime('nonsense', now)).toBe('');
  });
});
