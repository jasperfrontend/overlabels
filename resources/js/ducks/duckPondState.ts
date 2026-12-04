/**
 * The pond as a consumer holds it: the ducks and balls the server sent, and how
 * far this browser's clock is from the server's. Pure, so it is unit-testable;
 * the three.js scene (duckPond.ts) only draws what this says.
 *
 * The server is the referee. Nothing here decides anything: ducks arrive in the
 * render payload (`duck_pond`) and in `duck.updated` deltas, a pop arrives fully
 * decided (angle, landing spot and time, who it hits), and every duck's position
 * comes from duckMotion.ts on the SERVER's clock, so two ponds open at once show
 * the same ducks, the same balls and the same hits.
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
  pops: number;
  /** When a ball lands on it (server Unix seconds); null = in play. */
  hitAt: number | null;
  /** When its leave timer runs out and it swims off (server Unix seconds). */
  leavesAt: number;
  quacksLeft: number;
  lastQuackAt: number | null;
  /** A fake duck (`!ol duck spawn`), drawn with a marker so it never passes for a viewer. */
  fake?: boolean;
  /** The public id of a viewer's own duck (Duck Designer); null/absent = draw `species`. */
  design?: string | null;
}

/** Where the round is (DuckPond::toPond). */
export interface PondRound {
  state: 'resting' | 'starting' | 'live' | 'champion';
  /** When the countdown or the celebration ends; null otherwise. */
  until: number | null;
  number: number;
  championId: number | null;
  /** When the hailstorm starts or started (server Unix seconds); null or absent = no storm. */
  stormAt?: number | null;
}

/** A ball in the air, exactly as the server decided it. Track units, server Unix seconds. */
export interface PondPop {
  byId: number;
  angle: number;
  side: 1 | -1;
  poppedAt: number;
  landsAt: number;
  fromX: number;
  landX: number;
  hitId: number | null;
  /** A hailstone: it falls straight down onto landX, thrown by nobody (byId 0). */
  hail?: boolean;
}

export interface PondState {
  /** Seconds to add to this browser's clock to get the server's. */
  clockOffset: number;
  round: PondRound;
  ducks: PondDuck[];
  pops: PondPop[];
  /** The latest duck minted in this channel (Part D, E4): its splash plays from `at`. */
  mint?: PondMint | null;
}

/** A duck just minted in this channel, as the server sent it. Server Unix seconds. */
export interface PondMint {
  number: number;
  at: number;
}

/** The quack: the bubble's contents bounce out and QUACK! springs in, holds, then the same back. Seconds. */
export const QUACK_IN_SECONDS = 0.45;
export const QUACK_HOLD_SECONDS = 3;
export const QUACK_OUT_SECONDS = 0.45;
export const QUACK_SHOW_SECONDS = QUACK_IN_SECONDS + QUACK_HOLD_SECONDS + QUACK_OUT_SECONDS;

/** Confetti over the pond when a duck wins, for this long. Seconds. */
export const CONFETTI_SECONDS = 2;

/** Mirrors DuckService::CHAMPION_SECONDS: when a celebration began is its end minus this. */
export const CHAMPION_SECONDS = 10;

const RESTING: PondRound = { state: 'resting', until: null, number: 0, championId: null };

/**
 * A hit duck, old-pixel-game style: it blinks three times where it was hit,
 * then drops to the bottom in whole-pixel steps. Seconds.
 */
export const BLINK_SECONDS = 0.9;
export const BLINKS = 3;
export const DROP_SECONDS = 0.8;
export const DROP_STEPS = 8;
export const SINK_SECONDS = BLINK_SECONDS + DROP_SECONDS;

/** How long a missed ball lies splatted before it vanishes, in seconds. */
export const SPLAT_SECONDS = 0.35;

/** How long a duck keeps facing the way it popped, in seconds. */
export const FACE_THROW_SECONDS = 0.6;

export const EMPTY_POND: PondState = { clockOffset: 0, round: RESTING, ducks: [], pops: [] };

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
    Number.isFinite(d.spawnedAt) &&
    Number.isFinite(d.pops) &&
    (d.hitAt === null || Number.isFinite(d.hitAt)) &&
    Number.isFinite(d.leavesAt) &&
    Number.isFinite(d.quacksLeft) &&
    (d.lastQuackAt === null || Number.isFinite(d.lastQuackAt))
  );
}

function toRound(value: unknown): PondRound | null {
  const r = value as PondRound | null;
  if (!r || typeof r !== 'object' || !['resting', 'starting', 'live', 'champion'].includes(r.state)) return null;
  return {
    state: r.state,
    until: Number.isFinite(r.until) ? (r.until as number) : null,
    number: Number.isFinite(r.number) ? r.number : 0,
    championId: Number.isFinite(r.championId) ? (r.championId as number) : null,
    stormAt: Number.isFinite(r.stormAt) ? (r.stormAt as number) : null,
  };
}

function isPop(value: unknown): value is PondPop {
  const p = value as PondPop;
  return (
    !!p &&
    typeof p === 'object' &&
    Number.isFinite(p.byId) &&
    Number.isFinite(p.angle) &&
    (p.side === 1 || p.side === -1) &&
    Number.isFinite(p.poppedAt) &&
    Number.isFinite(p.landsAt) &&
    Number.isFinite(p.fromX) &&
    Number.isFinite(p.landX) &&
    (p.hitId === null || Number.isFinite(p.hitId))
  );
}

/**
 * The render payload's `duck_pond` into pond state. `localNow` is this
 * browser's clock (Unix seconds) when the response ARRIVED. The server stamps
 * `server_now` as the response leaves, so arrival is the closest local moment.
 *
 * Do not use the middle of the round trip instead. Tried in M4 and measured:
 * the round trip is mostly the server building the render response, not the
 * network, so the midpoint put every duck about 0.3 s AHEAD of the referee.
 * Arrival measured a few pixels behind (Duck'n Quack milestones, M3 and M4).
 *
 * Anything malformed comes out as an empty pond rather than throwing inside the
 * renderer.
 */
export function pondFromPayload(payload: unknown, localNow: number): PondState {
  const p = payload as { server_now?: unknown; round?: unknown; ducks?: unknown } | null;
  if (!p || typeof p !== 'object' || !Number.isFinite(p.server_now)) return { ...EMPTY_POND, ducks: [], pops: [] };
  const ducks = Array.isArray(p.ducks) ? p.ducks.filter(isDuck) : [];
  return { clockOffset: (p.server_now as number) - localNow, round: toRound(p.round) ?? RESTING, ducks, pops: [] };
}

/**
 * A `duck.updated` delta applied: every duck in it is replaced by id (or added),
 * ducks it names as removed leave, the round is replaced when it moved, and its
 * pop, if any, joins the balls in the air. Balls long since landed are dropped
 * on the way, measured on the server's clock.
 */
export function applyDuckUpdate(state: PondState, event: unknown, serverNow: number): PondState {
  const e = event as { ducks?: unknown; pop?: unknown; round?: unknown; removed?: unknown; mint?: unknown } | null;
  const incoming = Array.isArray(e?.ducks) ? e.ducks.filter(isDuck) : [];
  const pop = isPop(e?.pop) ? e.pop : null;
  const round = toRound(e?.round);
  const removed = new Set(Array.isArray(e?.removed) ? e.removed.filter((id): id is number => Number.isFinite(id)) : []);
  const mint = toMint(e?.mint);
  if (incoming.length === 0 && !pop && !round && removed.size === 0 && !mint) return state;

  const byId = new Map(incoming.map((d) => [d.id, d]));
  const ducks = state.ducks.filter((d) => !removed.has(d.id)).map((d) => byId.get(d.id) ?? d);
  for (const d of incoming) if (!state.ducks.some((s) => s.id === d.id)) ducks.push(d);

  const pops = state.pops.filter((p) => p.landsAt + SPLAT_SECONDS > serverNow);
  if (pop) pops.push(pop);

  // A duck that dived under a ball already on its way (a quack in a hailstorm)
  // arrives with no hitAt: that ball misses after all and splats.
  const dodged = pops.map((p) => {
    if (p.hitId === null) return p;
    const target = ducks.find((d) => d.id === p.hitId);
    return target && target.hitAt !== p.landsAt ? { ...p, hitId: null } : p;
  });

  return { ...state, round: round ?? state.round, ducks, pops: dodged, mint: mint ?? state.mint ?? null };
}

function toMint(value: unknown): PondMint | null {
  const m = value as { number?: unknown; at?: unknown } | null;
  return m && typeof m === 'object' && Number.isFinite(m.number) && Number.isFinite(m.at) ? { number: m.number as number, at: m.at as number } : null;
}

/** A dive: the duck drops under in a few steps, stays down, and comes back up. Seconds; DIVE_SECONDS mirrors DuckService::DIVE_SECONDS. */
export const DIVE_SECONDS = 3;
export const DIVE_MOVE_SECONDS = 0.25;
export const DIVE_STEPS = 4;

/**
 * How far under a diving duck is, 0 (on the surface) to 1 (all the way down),
 * in whole steps. In a hailstorm a quack is a dive (Duck::divingAt on the
 * server, which decides; this only draws it). 0 outside a dive.
 */
export function diveDepth(duck: PondDuck, round: PondRound, serverNow: number): number {
  const stormAt = round.stormAt ?? null;
  if (stormAt === null || duck.lastQuackAt === null || duck.lastQuackAt < stormAt) return 0;
  const t = serverNow - duck.lastQuackAt;
  if (t < 0 || t >= DIVE_SECONDS) return 0;
  const edge = Math.min(t, DIVE_SECONDS - t);
  if (edge >= DIVE_MOVE_SECONDS) return 1;
  return Math.ceil((edge / DIVE_MOVE_SECONDS) * DIVE_STEPS) / DIVE_STEPS;
}

/** Whether a duck is showing QUACK right now. */
export function isQuacking(duck: PondDuck, serverNow: number): boolean {
  return duck.lastQuackAt !== null && serverNow >= duck.lastQuackAt && serverNow < duck.lastQuackAt + QUACK_SHOW_SECONDS;
}

/** Where a quack is: springing in, holding, springing back out, or not quacking. */
export function quackPhase(duck: PondDuck, serverNow: number): 'none' | 'in' | 'hold' | 'out' {
  if (!isQuacking(duck, serverNow)) return 'none';
  const t = serverNow - duck.lastQuackAt!;
  if (t < QUACK_IN_SECONDS) return 'in';
  if (t < QUACK_IN_SECONDS + QUACK_HOLD_SECONDS) return 'hold';
  return 'out';
}

/**
 * How a hit duck looks at a moment: blinking in place (visible on alternate
 * halves of each blink), then dropping `drop` of the way down in whole steps,
 * then gone. Null before the ball lands.
 */
export function hitLook(hitAt: number | null, serverNow: number): { visible: boolean; drop: number; gone: boolean } | null {
  if (hitAt === null || serverNow < hitAt) return null;
  const t = serverNow - hitAt;
  if (t >= SINK_SECONDS) return { visible: false, drop: 1, gone: true };
  if (t < BLINK_SECONDS) {
    const half = Math.floor((t / BLINK_SECONDS) * BLINKS * 2);
    return { visible: half % 2 === 1, drop: 0, gone: false };
  }
  const step = Math.min(DROP_STEPS, Math.floor(((t - BLINK_SECONDS) / DROP_SECONDS) * DROP_STEPS) + 1);
  return { visible: true, drop: step / DROP_STEPS, gone: false };
}

/**
 * A duck whose leave timer ran out is out of the round (it cannot quack, pop
 * or be hit) but still swims off the screen. So it reads as gone at once: it
 * drops to LEAVE_ALPHA and fades to nothing over LEAVE_FADE_SECONDS, and its
 * name tag says goodbye for FAREWELL_SECONDS, then goes. Seconds.
 */
export const LEAVE_ALPHA = 0.5;
export const LEAVE_FADE_SECONDS = 3;
export const FAREWELL_SECONDS = 2;
export const FAREWELLS = ['BYEEEE', "I'M OUT!", 'CYA LATER!'] as const;

/**
 * How a leaving duck looks at a moment, or null while it is still in play (or
 * when a ball took it out before its timer ran out: then it sinks instead).
 */
export function leaveLook(duck: PondDuck, serverNow: number): { alpha: number; farewell: boolean; gone: boolean } | null {
  if (duck.hitAt !== null && duck.hitAt <= duck.leavesAt) return null;
  const t = serverNow - duck.leavesAt;
  if (t < 0) return null;
  if (t >= LEAVE_FADE_SECONDS) return { alpha: 0, farewell: false, gone: true };
  return { alpha: LEAVE_ALPHA * (1 - t / LEAVE_FADE_SECONDS), farewell: t < FAREWELL_SECONDS, gone: false };
}

/**
 * Which goodbye a leaving duck says. Picked from the duck and the moment it
 * left rather than Math.random(), so every pond on screen shows the same one
 * and it never flickers between frames.
 */
export function farewellText(duck: PondDuck): string {
  const seed = Math.abs(Math.floor(duck.id * 7919 + duck.leavesAt * 1000));
  return FAREWELLS[seed % FAREWELLS.length];
}

/** How far into the winner's confetti we are, 0 to 1, or null when there is none to show. */
export function confettiProgress(round: PondRound, serverNow: number): number | null {
  if (round.state !== 'champion' || round.until === null) return null;
  const t = serverNow - (round.until - CHAMPION_SECONDS);
  return t >= 0 && t < CONFETTI_SECONDS ? t / CONFETTI_SECONDS : null;
}

/**
 * The confetti to draw right now: a fresh mint's splash (Part D, E4) or a
 * winner's, whichever is playing, the mint first. `seed` scatters the pieces
 * the same way on every pond. Null when neither is.
 */
export function confettiNow(state: PondState, serverNow: number): { progress: number; seed: number } | null {
  const mint = state.mint ?? null;
  if (mint) {
    const t = serverNow - mint.at;
    if (t >= 0 && t < CONFETTI_SECONDS) return { progress: t / CONFETTI_SECONDS, seed: mint.number };
  }
  const progress = confettiProgress(state.round, serverNow);
  return progress === null ? null : { progress, seed: state.round.number };
}

/**
 * Where a ball is in pixels at a server moment, or null when there is nothing
 * to draw (not thrown yet, or landed and done). `popperPx` places a 0 degree
 * ball, which comes down on the popper wherever it waddled. Used for the ball
 * itself and, a moment earlier, for each square of its trail.
 */
export function ballAt(
  pop: PondPop,
  serverNow: number,
  toPx: (x: number) => number,
  launchY: number,
  maxArc: number,
  popperPx: number | null,
): { px: number; py: number; landed: boolean } | null {
  const progress = flightProgress(pop, serverNow);
  if (progress < 0) return null;
  const landed = progress >= 1;
  if (landed && (pop.hitId !== null || serverNow >= pop.landsAt + SPLAT_SECONDS)) return null;
  if (pop.hail) {
    // Straight down from the top of the pond, speeding up as it falls.
    const p = Math.min(1, progress);
    return { px: toPx(pop.landX), py: Math.round(launchY + maxArc * (1 - p * p)), landed };
  }
  const from = toPx(pop.fromX);
  const px = pop.angle === 0 ? (popperPx ?? from) : Math.round(from + (toPx(pop.landX) - from) * Math.min(1, progress));
  return { px, py: Math.round(launchY + ballHeight(pop, progress, maxArc)), landed };
}

/**
 * The big number in the middle of the pond while the game is frozen before a
 * hailstorm (DuckPond::frozenAt), counting down to the first stone; null the
 * rest of the time. Large on purpose: viewers on a phone must read it.
 */
export function stormCountdown(round: PondRound, serverNow: number): number | null {
  const stormAt = round.stormAt ?? null;
  if (round.state !== 'live' || stormAt === null || serverNow >= stormAt) return null;
  return Math.max(1, Math.ceil(stormAt - serverNow));
}

/**
 * The line above the pond for where the round is, or null when there is
 * nothing to say (resting). Never the banned words: pop, hit, gone, waddled off.
 */
export function roundBanner(round: PondRound, ducks: PondDuck[], serverNow: number): string | null {
  if (round.state === 'starting' && round.until !== null) {
    const seconds = Math.max(0, Math.ceil(round.until - serverNow));
    return `Round ${round.number + 1} starts in ${seconds}`;
  }
  if (round.state === 'live') {
    const stormAt = round.stormAt ?? null;
    if (stormAt === null) return `Round ${round.number}`;
    if (serverNow < stormAt) return `Hailstorm in ${Math.max(1, Math.ceil(stormAt - serverNow))}`;
    return `Round ${round.number} - Hailstorm! Quack to dive`;
  }
  if (round.state === 'champion') {
    const champ = ducks.find((d) => d.id === round.championId);
    return champ ? `${champ.name} wins round ${round.number}!` : `Round ${round.number} is over`;
  }
  return null;
}

/**
 * A track position (0 to TRACK_LENGTH) as the duck's centre in pixels, for a
 * pond `width` pixels wide drawing ducks `scale` times their 32 px size. The
 * ends of the track are where a duck's edge touches the pond's edge, so a duck
 * turns around without poking out. Rounded to whole pixels, so pixel art does
 * not shimmer as it waddles. A ball flying past the ends extrapolates.
 */
export function trackToPixels(x: number, width: number, scale: number): number {
  const duckWidth = SPRITE_WIDTH * scale;
  const usable = Math.max(0, width - duckWidth);
  return Math.round(duckWidth / 2 + (x / TRACK_LENGTH) * usable);
}

/**
 * Which way each duck that just popped is facing: the side it threw, for
 * FACE_THROW_SECONDS after the pop, then back to its waddle. Ducks not in the
 * map face the way they waddle. The latest pop wins.
 */
export function throwFacing(pops: PondPop[], serverNow: number): Map<number, 1 | -1> {
  const facing = new Map<number, 1 | -1>();
  const latest = new Map<number, number>();
  for (const pop of pops) {
    if (serverNow < pop.poppedAt || serverNow >= pop.poppedAt + FACE_THROW_SECONDS) continue;
    if ((latest.get(pop.byId) ?? -Infinity) > pop.poppedAt) continue;
    latest.set(pop.byId, pop.poppedAt);
    facing.set(pop.byId, pop.side);
  }
  return facing;
}

/**
 * How far into its flight a ball is, 0 at the pop and 1 at landing; below 0 it
 * has not been thrown yet. Clamped above at 1.
 */
export function flightProgress(pop: PondPop, serverNow: number): number {
  const span = pop.landsAt - pop.poppedAt;
  if (span <= 0) return serverNow >= pop.landsAt ? 1 : -1;
  return Math.min(1, (serverNow - pop.poppedAt) / span);
}

/**
 * A ball's height above its launch point, in pixels, at a point in its flight.
 * A lob arcs (higher the steeper it was thrown, straight up highest); a flat
 * pop stays level. `maxHeight` keeps a straight-up ball inside the pond.
 */
export function ballHeight(pop: PondPop, progress: number, maxHeight: number): number {
  if (pop.angle >= 90 || progress <= 0 || progress >= 1) return 0;
  const steepness = Math.cos((pop.angle * Math.PI) / 180);
  const peak = Math.max(24, maxHeight * (0.25 + 0.75 * steepness));
  return 4 * peak * progress * (1 - progress);
}

/** A name bubble's span on screen this frame, and the lane it sat in last frame. */
export interface BubbleSpan {
  id: number;
  left: number;
  right: number;
  lane: number;
}

/**
 * Stack name bubbles that would overlap into lanes above each other, so two
 * ducks crossing never print one name over the other. Lane 0 sits on the
 * duck; each lane up is one bubble higher.
 *
 * Sticky, so a pond full of crossing ducks does not shuffle: bubbles are
 * placed in order of the lane they held last frame (then by id), and each
 * takes the LOWEST lane where it fits, so one that has room again drops back
 * down. Past `maxLanes` a bubble shares the top lane rather than climbing out
 * of the pond. Pure: the pond animates the move between lanes itself.
 */
export function stackBubbles(spans: BubbleSpan[], gap = 4, maxLanes = 4): Map<number, number> {
  const order = [...spans].sort((a, b) => a.lane - b.lane || a.id - b.id);
  const lanes: { left: number; right: number }[][] = [];
  const result = new Map<number, number>();
  for (const span of order) {
    let lane = 0;
    while (lane < maxLanes - 1 && (lanes[lane] ?? []).some((o) => span.left < o.right + gap && span.right + gap > o.left)) lane++;
    (lanes[lane] ??= []).push({ left: span.left, right: span.right });
    result.set(span.id, lane);
  }
  return result;
}
