/**
 * Which screen the Overlabels extension panel shows (Part D, E3), as a pure
 * function of what the backend answered and what Twitch says about the viewer.
 * The panel draws everything itself from this: the backend sends data, never
 * markup, so new products and Bits amounts need no new extension version.
 */
import { type DuckDesign, speciesByKey } from '@/ducks/duckSprites';

export interface PanelProduct {
  kind: string;
  sku: string;
  bits: number;
}

/** What an owned duck wears (DuckSheens::worn). */
export interface PanelSheen {
  key: string;
  name: string;
  pattern: number;
  color: string;
}

/** An owned duck, carrying its card in the shape the card page draws (XP3). */
export interface PanelDuck {
  id: string;
  number: number;
  design: DuckDesign;
  designedBy: string;
  mintedAt: string | null;
  sheen: PanelSheen | null;
  swimming: boolean;
}

/** A saved duck (DuckDesigns::saved), newest first. */
export interface PanelSaved {
  id: string;
  design: DuckDesign;
  active: boolean;
  number: number | null;
  saved_at: string | null;
}

/** GET /api/extension/v1/state, as ExtensionController::payload() sends it. Every write answers with it too. */
export interface PanelState {
  identity: boolean;
  viewer: { name: string } | null;
  products: PanelProduct[];
  max_saved: number;
  default_color: string;
  pending: {
    design_id?: string;
    number: number;
    design: DuckDesign;
    sheen?: string | null;
    outline_color?: string | null;
    expires_at: string;
  } | null;
  ducks: PanelDuck[];
  saved: PanelSaved[];
  picks: { number: number | null; random: boolean; picks_left: number } | null;
  closet: { key: string; name: string; pattern: number }[];
  left_today: number;
}

export type Screen =
  | { kind: 'loading' }
  | { kind: 'error' }
  | { kind: 'identity' }
  | { kind: 'mint'; number: number; design: DuckDesign; product: PanelProduct; bitsEnabled: boolean; ducks: PanelDuck[] }
  | { kind: 'nothing'; ducks: PanelDuck[] };

/**
 * - No answer yet: loading. A failed answer: error.
 * - The viewer has not shared their Twitch identity: ask for it, since a
 *   duck readied on the website is found by that id alone.
 * - A duck waiting and a mint product for sale: the mint screen.
 * - Otherwise: "nothing waiting", with the viewer's minted ducks if any.
 */
export function screenFor(state: PanelState | null | 'error'): Screen {
  if (state === 'error') return { kind: 'error' };
  if (state === null) return { kind: 'loading' };
  if (!state.identity) return { kind: 'identity' };

  const product = state.products.find((p) => p.kind === 'mint');
  if (state.pending && product) {
    return { kind: 'mint', number: state.pending.number, design: state.pending.design, product, bitsEnabled: true, ducks: state.ducks };
  }

  return { kind: 'nothing', ducks: state.ducks };
}

/** "#1,000,000" in the viewer's own grouping. */
export function duckNumber(n: number): string {
  return '#' + n.toLocaleString();
}

/** How long the hold has left, in whole minutes, never below zero. */
export function minutesLeft(expiresAt: string, now: number = Date.now()): number {
  const left = Date.parse(expiresAt) - now;
  return Number.isFinite(left) ? Math.max(0, Math.ceil(left / 60000)) : 0;
}

/** A saved duck's name in the Saved list: its number once owned, else the duck it started from. */
export function savedTitle(saved: PanelSaved): string {
  if (saved.number !== null) return duckNumber(saved.number);
  const species = speciesByKey(saved.design.preset);
  return species ? `From the ${species.name}` : 'A duck of your own';
}

/** "Saved today", "Saved yesterday", else the day: "Saved Dec 2". */
export function savedWhen(savedAt: string | null, now: Date = new Date()): string {
  const at = savedAt ? new Date(savedAt) : null;
  if (!at || Number.isNaN(at.getTime())) return 'Saved';
  const day = (d: Date) => new Date(d.getFullYear(), d.getMonth(), d.getDate()).getTime();
  const daysAgo = Math.round((day(now) - day(at)) / 86_400_000);
  if (daysAgo <= 0) return 'Saved today';
  if (daysAgo === 1) return 'Saved yesterday';
  return 'Saved ' + at.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
}

/** The biggest number a duck can have: a trillion (DuckNumbers::MAX). */
export const MAX_DUCK_NUMBER = 1_000_000_000_000;

/** A number as typed in the Own screen ("1,000 000" too), or null when it is not one a duck can have. */
export function parseDuckNumber(text: string): number | null {
  const digits = text.replace(/[\s,.]/g, '');
  if (!/^\d{1,13}$/.test(digits)) return null;
  const n = Number(digits);
  return n >= 1 && n <= MAX_DUCK_NUMBER ? n : null;
}
