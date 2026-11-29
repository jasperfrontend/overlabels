import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { BALL_SIZE, ballKind, BALLS, DEFAULT_BALL } from './duckBalls';

describe('the season ball', () => {
  it('draws every ball as a 7 by 7 sprite using only colours it declares', () => {
    for (const [kind, look] of Object.entries(BALLS)) {
      expect(look.rows, kind).toHaveLength(BALL_SIZE);
      for (const row of look.rows) {
        expect(row, kind).toHaveLength(BALL_SIZE);
        for (const ch of row) if (ch !== '.') expect(look.colors[ch], `${kind} uses "${ch}"`).toBeDefined();
      }
      expect(look.trail, kind).toMatch(/^#[0-9a-f]{6}$/);
    }
  });

  it('falls back to the snowball for an empty or unknown value', () => {
    expect(ballKind('')).toBe(DEFAULT_BALL);
    expect(ballKind('grenade')).toBe('snowball');
    expect(ballKind(' Pepernoot ')).toBe('pepernoot');
  });

  it('offers exactly the balls the pond control lists as choices', () => {
    const pond = readFileSync('resources/recipes/duckn-quack/pond.md', 'utf8');
    const line = pond.split('\n').find((l) => l.includes('choices=') && l.includes('snowball'));
    const choices = JSON.parse(line!.split('choices=')[1]) as { value: string }[];
    expect(choices.map((c) => c.value).sort()).toEqual(Object.keys(BALLS).sort());
  });
});
