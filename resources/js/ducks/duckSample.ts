/**
 * The designer's sample ducks: a pond and a little game of their own, made up
 * in the preview frame so a streamer choosing a look sees ducks waddle, pop,
 * sink, quack and win. Nothing here touches the server or a real pond, and it
 * never runs on stream: the renderer uses it in sample mode only.
 *
 * The real game is refereed by the server (DuckPhysics, DuckService). This is
 * a lookalike, not the rules: a pop picks a target and hits it more often than
 * not, so the preview stays lively. It is driven by the designer's "Play
 * sample ducks" button (the `sample_ducks` designer extra).
 */

import { duckAt } from './duckMotion';
import type { PondDuck, PondPop, PondState } from './duckPondState';
import { CHAMPION_SECONDS, SINK_SECONDS, SPLAT_SECONDS } from './duckPondState';

export const SAMPLE_DUCKS_MIN = 2;
export const SAMPLE_DUCKS_MAX = 30;
export const SAMPLE_DUCKS_DEFAULT = 8;

/** Made-up viewers. Never a real account's name on purpose, and never "ducky". */
const NAMES = [
  'quietfox',
  'noodlebyte',
  'PixelMoth',
  'tea_and_raids',
  'snackwave',
  'mossbank',
  'LoFiLlama',
  'bramblejam',
  'puddlejump',
  'velvetotter',
  'hushhour',
  'crumbtrail',
  'NimbusNap',
  'saltandpine',
  'gigglewick',
  'driftwoodz',
  'paperlantern',
  'tidepoolkid',
  'MarbleMango',
  'fernfrost',
  'quillquest',
  'sunnyside_up',
  'BogBiscuit',
  'reedwhistle',
  'lilypadlarry',
  'cattailcat',
  'mistymarsh',
  'pebblepop',
  'wadingwren',
  'splashdance',
];

/** How often a step may throw, quack or pretend a follow came in (per call, about four a second). */
const POP_CHANCE = 0.18;
const QUACK_CHANCE = 0.05;
const FOLLOW_CHANCE = 0.025;
const HIT_CHANCE = 0.6;

function clampCount(count: number): number {
  return Math.max(SAMPLE_DUCKS_MIN, Math.min(SAMPLE_DUCKS_MAX, Math.round(count) || SAMPLE_DUCKS_DEFAULT));
}

/** A fresh sample pond of `count` ducks in a live round. */
export function sampleDuckPond(count: number, now: number, round = 1, rand: () => number = Math.random): PondState {
  const n = clampCount(count);
  const ducks: PondDuck[] = Array.from({ length: n }, (_, i) => ({
    id: -(i + 1),
    login: NAMES[i % NAMES.length].toLowerCase(),
    name: NAMES[i % NAMES.length],
    species: Math.floor(rand() * 27),
    startX: rand() * 1000,
    speed: 15 + rand() * 70,
    direction: rand() < 0.5 ? 1 : -1,
    spawnedAt: now,
    pops: 1 + Math.floor(rand() * 3),
    hitAt: null,
    leavesAt: now + 1e9, // sample ducks never swim off
    quacksLeft: 3,
    lastQuackAt: null,
  }));
  return { clockOffset: 0, round: { state: 'live', until: null, number: round, championId: null }, ducks, pops: [] };
}

/**
 * One step of the sample game at `now`. Pure: give it the pond, the moment and
 * a random source, get the next pond. Throws a snowball now and then (more
 * often a hit than not), quacks, pretends a follow refilled everyone, crowns
 * the last duck standing, and after the celebration starts a fresh round.
 */
export function stepSampleGame(state: PondState, now: number, rand: () => number = Math.random): PondState {
  // After the champion's celebration, a fresh pond of the same size.
  if (state.round.state === 'champion') {
    if (state.round.until !== null && now >= state.round.until) {
      return sampleDuckPond(state.ducks.length, now, state.round.number + 1, rand);
    }
    return state;
  }

  const ducks = state.ducks.map((d) => ({ ...d }));
  let pops = state.pops.filter((p) => p.landsAt + SPLAT_SECONDS > now);
  const inPlay = ducks.filter((d) => d.hitAt === null || d.hitAt > now);
  const unclaimed = inPlay.filter((d) => d.hitAt === null);

  // The last duck in the water wins, once every ball has landed and sunk.
  const pending = ducks.some((d) => d.hitAt !== null && d.hitAt + SINK_SECONDS > now);
  if (inPlay.length <= 1 && !pending) {
    const champ = inPlay[0];
    if (!champ) return sampleDuckPond(ducks.length, now, state.round.number + 1, rand);
    return { ...state, ducks, pops, round: { state: 'champion', until: now + CHAMPION_SECONDS, number: state.round.number, championId: champ.id } };
  }

  if (rand() < POP_CHANCE) {
    const throwers = unclaimed.filter((d) => d.pops > 0);
    const thrower = throwers[Math.floor(rand() * throwers.length)];
    const targets = unclaimed.filter((d) => d.id !== thrower?.id);
    const target = targets[Math.floor(rand() * targets.length)];
    if (thrower && target) {
      const flight = 0.8 + rand() * 0.7;
      const landsAt = now + flight;
      const fromX = duckAt(thrower, now).x;
      const targetX = duckAt(target, landsAt).x;
      const hit = rand() < HIT_CHANCE;
      const landX = hit ? targetX : targetX + (rand() < 0.5 ? -1 : 1) * (60 + rand() * 80);
      const pop: PondPop = {
        byId: thrower.id,
        angle: 25 + Math.floor(rand() * 40),
        side: landX >= fromX ? 1 : -1,
        poppedAt: now,
        landsAt,
        fromX,
        landX,
        hitId: hit ? target.id : null,
      };
      pops = [...pops, pop];
      thrower.pops -= 1;
      if (hit) target.hitAt = landsAt;
    }
  }

  if (rand() < QUACK_CHANCE) {
    const quackers = unclaimed.filter((d) => d.quacksLeft > 0);
    const quacker = quackers[Math.floor(rand() * quackers.length)];
    if (quacker) {
      quacker.quacksLeft -= 1;
      quacker.lastQuackAt = now;
    }
  }

  // A pretend follow: every duck in the water gets a pop, up to three.
  if (rand() < FOLLOW_CHANCE) {
    for (const d of unclaimed) d.pops = Math.min(3, Math.max(d.pops, d.pops + 1));
  }

  return { ...state, ducks, pops };
}
