/**
 * A Chat Makes Art round as the overlay holds it. The server is the referee
 * (ChatArtService): the render payload's `chat_art` brings the round and the
 * server's clock, and every `chat_art.updated` broadcast brings the whole round
 * again, which simply replaces the one held. Nothing here decides anything.
 */

export interface OverlayShape {
  points: number;
  color: number;
  opacity: number;
  chatter: string;
  /** When it landed, Unix seconds on the server's clock: the overlay pops it in from then. */
  at: number;
}

export interface OverlayRound {
  state: 'collecting' | 'revealing' | 'cooldown';
  number: number;
  seed: number;
  palette: { id: string; name: string; colors: string[] };
  shapes: OverlayShape[];
  /** Null until the reveal starts. */
  formation: string | null;
  /** When the idle timer runs out; null while it stands still or before the first shape. */
  idleUntil: number | null;
  /** Seconds the idle timer still had when the gate closed (D1). */
  idleLeft: number | null;
  revealAt: number | null;
  cooldownUntil: number | null;
  rules: { maxStack: number; budget: number; idleSeconds: number; command: string | null };
}

export interface ChatArtState {
  /** Server clock minus this browser's clock, in seconds. */
  clockOffset: number;
  round: OverlayRound | null;
}

export const EMPTY_ART: ChatArtState = { clockOffset: 0, round: null };

const isNum = (v: unknown): v is number => typeof v === 'number' && Number.isFinite(v);
const numOrNull = (v: unknown): number | null => (isNum(v) ? v : null);

function toShape(v: unknown): OverlayShape | null {
  const s = v as Partial<OverlayShape> | null;
  if (!s || !isNum(s.points) || !isNum(s.color) || !isNum(s.opacity) || !isNum(s.at)) return null;
  return { points: s.points, color: s.color, opacity: s.opacity, chatter: String(s.chatter ?? ''), at: s.at };
}

/** A round from the server, or null when it is not one. Malformed shapes are dropped, never thrown on. */
export function toRound(v: unknown): OverlayRound | null {
  const r = v as Record<string, unknown> | null;
  if (!r || typeof r !== 'object') return null;
  if (r.state !== 'collecting' && r.state !== 'revealing' && r.state !== 'cooldown') return null;
  const palette = r.palette as { id?: unknown; name?: unknown; colors?: unknown } | null;
  const colors = Array.isArray(palette?.colors) ? palette.colors.filter((c): c is string => typeof c === 'string') : [];
  const rules = (r.rules ?? {}) as Record<string, unknown>;
  if (!isNum(r.seed) || colors.length === 0) return null;
  return {
    state: r.state,
    number: isNum(r.number) ? r.number : 0,
    seed: r.seed,
    palette: { id: String(palette?.id ?? ''), name: String(palette?.name ?? ''), colors },
    shapes: Array.isArray(r.shapes) ? r.shapes.map(toShape).filter((s): s is OverlayShape => s !== null) : [],
    formation: typeof r.formation === 'string' ? r.formation : null,
    idleUntil: numOrNull(r.idleUntil),
    idleLeft: numOrNull(r.idleLeft),
    revealAt: numOrNull(r.revealAt),
    cooldownUntil: numOrNull(r.cooldownUntil),
    rules: {
      maxStack: isNum(rules.maxStack) ? rules.maxStack : 10,
      budget: isNum(rules.budget) ? rules.budget : 200,
      idleSeconds: isNum(rules.idleSeconds) ? rules.idleSeconds : 30,
      command: typeof rules.command === 'string' && rules.command !== '' ? rules.command : null,
    },
  };
}

/**
 * The render payload's `chat_art` into state. `localNow` is this browser's
 * clock (Unix seconds) when the response arrived; the server stamps
 * `server_now` as the response leaves (see pondFromPayload for why arrival and
 * not the round trip's middle).
 */
export function artFromPayload(payload: unknown, localNow: number): ChatArtState {
  const p = payload as { server_now?: unknown } | null;
  if (!p || typeof p !== 'object' || !isNum(p.server_now)) return EMPTY_ART;
  return { clockOffset: p.server_now - localNow, round: toRound(p) };
}

/** A `chat_art.updated` broadcast: the whole round, in place of the one held. */
export function applyArtUpdate(state: ChatArtState, event: unknown): ChatArtState {
  const round = toRound((event as { round?: unknown } | null)?.round);
  return round ? { ...state, round } : state;
}

/** Points the stack can still take (the server's pointsLeft, the same rule). */
export function pointsLeftIn(round: OverlayRound): number {
  return Math.max(0, round.rules.budget - round.shapes.reduce((sum, s) => sum + s.points, 0));
}
