import type { DuckDesign } from './duckSprites';

/**
 * Viewers' own duck designs (Duck Designer) as the pond needs them: fetched
 * once by public id from api.overlay.duck-design and kept for the life of the
 * page. Designs are immutable, so a cached design is never stale. A design
 * that is gone (deleted, or its author banned) is remembered as null, and the
 * pond draws that duck's random species instead.
 *
 * Only the short id rides Reverb (the 10 KB limit); this is the one place the
 * design itself is fetched.
 */

/** id -> design, or null when the server has none. Absent = not asked yet. */
const designs = new Map<string, DuckDesign | null>();
/** id -> what a minted duck wears (Part D, E6); absent for a duck with no sheen. */
const sheens = new Map<string, PondSheen>();

/** A minted duck's sheen as the pond draws it: only the border colour matters there. */
export interface PondSheen {
  color: string;
}
const pending = new Set<string>();

/** After a failed fetch, wait this long before asking again (the pond asks every frame). */
const RETRY_MS = 15_000;
const retryAt = new Map<string, number>();

const ID = /^[a-z0-9]{10}$/;
const COLOUR = /^#[0-9a-f]{6}$/i;
const REQUIRED = ['H', 'K', 'N', 'R', 'F', 'W', 'S', 'T', 'B'] as const;

/** A design id as it appears on a pond duck, or null if it is not one. */
export function designId(value: unknown): string | null {
  return typeof value === 'string' && ID.test(value) ? value : null;
}

/** Whatever the server sent, if it is a design the drawing code can trust. */
export function toDesign(value: unknown): DuckDesign | null {
  const d = value as Record<string, unknown> | null;
  if (!d || typeof d !== 'object') return null;
  for (const region of REQUIRED) if (typeof d[region] !== 'string' || !COLOUR.test(d[region] as string)) return null;
  for (const region of ['P', 'E']) if (d[region] !== undefined && (typeof d[region] !== 'string' || !COLOUR.test(d[region] as string))) return null;
  return d as unknown as DuckDesign;
}

/**
 * The design for an id: the design, null if there is none, or undefined while
 * it is still on its way (the first ask starts the fetch).
 */
export function lookupDesign(id: string, fetcher: typeof fetch = fetch, now: number = Date.now()): DuckDesign | null | undefined {
  if (designs.has(id)) return designs.get(id);
  if (!pending.has(id) && (retryAt.get(id) ?? 0) <= now) {
    pending.add(id);
    const failed = () => retryAt.set(id, Date.now() + RETRY_MS);
    fetcher(`/api/overlay/duck-designs/${id}`, { headers: { Accept: 'application/json' } })
      .then(async (response) => {
        if (response.ok) {
          const body = await response.json();
          const sheen = toSheen(body?.sheen);
          if (sheen) sheens.set(id, sheen);
          designs.set(id, toDesign(body?.design));
        } else if (response.status === 404) designs.set(id, null);
        else failed(); // throttled or a server hiccup: ask again later, never "gone"
      })
      .catch(failed)
      .finally(() => pending.delete(id));
  }
  return undefined;
}

/** Whatever the server sent as a sheen, if its colour is one the drawing code can trust. */
export function toSheen(value: unknown): PondSheen | null {
  const s = value as { color?: unknown } | null;
  return s && typeof s === 'object' && typeof s.color === 'string' && COLOUR.test(s.color) ? { color: s.color } : null;
}

/** The sheen of a design already loaded by lookupDesign, or null when it wears none. */
export function lookupSheen(id: string): PondSheen | null {
  return sheens.get(id) ?? null;
}

/** Test-only: forget everything. */
export function resetDesignStore(): void {
  designs.clear();
  sheens.clear();
  pending.clear();
  retryAt.clear();
}
