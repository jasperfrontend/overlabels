/**
 * The pond as a consumer holds it: the ducks the server sent, and how far this
 * browser's clock is from the server's. Pure, so it is unit-testable; the
 * three.js scene (duckPond.ts) only draws what this says.
 *
 * The server is the referee. Nothing here decides anything: ducks arrive in
 * the render payload (`duck_pond`) and in `duck.updated` deltas, and every
 * duck's position comes from duckMotion.ts on the SERVER's clock, so two ponds
 * open at once show the same ducks in the same places.
 */

import { TRACK_LENGTH } from './duckMotion';
import { SPRITE_WIDTH } from './duckSprites';

export interface PondDuck {
  id: number;
  login: string;
  name: string;
  species: number;
  startX: number;
  speed: number;
  direction: 1 | -1;
  spawnedAt: number;
}

export interface PondState {
  /** Seconds to add to this browser's clock to get the server's. */
  clockOffset: number;
  ducks: PondDuck[];
}

export const EMPTY_POND: PondState = { clockOffset: 0, ducks: [] };

function isDuck(value: unknown): value is PondDuck {
  const d = value as PondDuck;
  return (
    !!d &&
    typeof d === 'object' &&
    Number.isFinite(d.id) &&
    typeof d.login === 'string' &&
    typeof d.name === 'string' &&
    Number.isFinite(d.species) &&
    Number.isFinite(d.startX) &&
    Number.isFinite(d.speed) &&
    (d.direction === 1 || d.direction === -1) &&
    Number.isFinite(d.spawnedAt)
  );
}

/**
 * The render payload's `duck_pond` into pond state. `localNow` is this browser's
 * clock in Unix seconds when the response arrived; the difference from the
 * server's clock is the offset every formula runs on. Anything malformed comes
 * out as an empty pond rather than throwing inside the renderer.
 */
export function pondFromPayload(payload: unknown, localNow: number): PondState {
  const p = payload as { server_now?: unknown; ducks?: unknown } | null;
  if (!p || typeof p !== 'object' || !Number.isFinite(p.server_now)) return { ...EMPTY_POND, ducks: [] };
  const ducks = Array.isArray(p.ducks) ? p.ducks.filter(isDuck) : [];
  return { clockOffset: (p.server_now as number) - localNow, ducks };
}

/** A `duck.updated` delta applied: a duck that joined is added, or replaced if its id is already in the pond. */
export function applyDuckUpdate(state: PondState, event: unknown): PondState {
  const duck = (event as { duck?: unknown } | null)?.duck;
  if (!isDuck(duck)) return state;
  const ducks = state.ducks.some((d) => d.id === duck.id) ? state.ducks.map((d) => (d.id === duck.id ? duck : d)) : [...state.ducks, duck];
  return { ...state, ducks };
}

/**
 * A track position (0 to TRACK_LENGTH) as the duck's centre in pixels, for a
 * pond `width` pixels wide drawing ducks `scale` times their 32 px size. The
 * ends of the track are where a duck's edge touches the pond's edge, so a duck
 * turns around without poking out. Rounded to whole pixels, so pixel art does
 * not shimmer as it waddles.
 */
export function trackToPixels(x: number, width: number, scale: number): number {
  const duckWidth = SPRITE_WIDTH * scale;
  const usable = Math.max(0, width - duckWidth);
  return Math.round(duckWidth / 2 + (x / TRACK_LENGTH) * usable);
}
