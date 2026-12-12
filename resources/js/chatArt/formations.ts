import catalogue from './formations.json';
import type { Formation } from './types';

/**
 * The formation registry.
 *
 * Geometry: every file in ./formations/ default-exports one Formation and is
 * picked up here without being listed. Name, rarity and odds: formations.json,
 * which the server reads too, because it picks the formation and names it in
 * chat. A test fails when the two disagree, in either direction.
 *
 * Adding a formation is one file in ./formations/ plus one entry in
 * formations.json. Nothing else.
 */

export type Rarity = 'common' | 'rare' | 'candidate';

export interface FormationEntry {
  id: string;
  name: string;
  /** `candidate`: drawn in the scrubber only, never picked for a round. */
  rarity: Rarity;
  /** For a rare formation: 200 means 1 in 200. */
  odds?: number;
}

export const FORMATION_CATALOGUE: FormationEntry[] = catalogue.formations as FormationEntry[];

const modules = import.meta.glob<{ default: Formation }>('./formations/*.ts', { eager: true });

export const FORMATIONS: Record<string, Formation> = Object.fromEntries(Object.values(modules).map((m) => [m.default.id, m.default]));

/**
 * The formation for an id. An id this overlay does not know (a newer server
 * than the loaded overlay) falls back to the first catalogue entry, so a
 * round always draws something.
 */
export function formationFor(id: string): Formation {
  return FORMATIONS[id] ?? FORMATIONS[FORMATION_CATALOGUE[0].id];
}

export function formationName(id: string): string {
  return FORMATION_CATALOGUE.find((f) => f.id === id)?.name ?? id;
}
