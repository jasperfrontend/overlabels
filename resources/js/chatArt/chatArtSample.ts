import type { OverlayRound } from './chatArtState';
import catalogue from './formations.json';
import palettes from './palettes.json';
import { seededStream } from './random';

/**
 * Made-up rounds for the designer's preview and a product demo: a streamer
 * choosing a look has no chat playing yet. A pure function of the clock, like
 * the reveal itself: rounds follow each other forever, each with its own seed,
 * stack, palette and formation, so the preview needs no timer of its own.
 */

const SHAPES = 8;
/** One fake chatter's shape every this many seconds. */
const EVERY = 0.7;
const LEAD = 1.0;
const REVEAL = catalogue.timeline.end / 1000;
const GAP = 1.0;
const BUILD = SHAPES * EVERY;
export const SAMPLE_CYCLE = BUILD + LEAD + REVEAL + GAP;

const CHATTERS = ['quietfox', 'noodlebyte', 'pixelmoth', 'lumen', 'tinybard', 'mossy', 'ottercake', 'glintz'];

/** The sample round at `now` (Unix seconds). Every formation gets its turn, rare ones included. */
export function sampleRound(now: number): OverlayRound {
  const index = Math.floor(now / SAMPLE_CYCLE);
  const start = index * SAMPLE_CYCLE;
  const into = now - start;
  const palette = palettes.palettes[index % palettes.palettes.length];
  const formations = catalogue.formations;
  const roll = seededStream(index + 1);

  const shapes = CHATTERS.map((chatter, i) => ({
    points: 3 + Math.floor(roll() * 10),
    color: 1 + Math.floor(roll() * palette.colors.length),
    opacity: roll() < 0.2 ? 0.6 : 1,
    chatter,
    at: start + i * EVERY,
  })).filter((s) => s.at <= now);

  const revealAt = start + BUILD + LEAD;
  const revealing = into >= BUILD;
  return {
    state: revealing ? 'revealing' : 'collecting',
    number: index,
    seed: index + 1,
    palette: { id: palette.id, name: palette.name, colors: palette.colors },
    shapes,
    formation: revealing ? formations[index % formations.length].id : null,
    idleUntil: revealing ? null : now + 30,
    idleLeft: null,
    revealAt: revealing ? revealAt : null,
    cooldownUntil: null,
    rules: { maxStack: SHAPES, budget: 200, idleSeconds: 30, command: 'shape' },
  };
}
