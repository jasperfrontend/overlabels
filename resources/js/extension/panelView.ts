/**
 * Which screen the Overlabels extension panel shows (Part D, E3), as a pure
 * function of what the backend answered and what Twitch says about the viewer.
 * The panel draws everything itself from this: the backend sends data, never
 * markup, so new products and prices need no new extension version.
 */
import type { DuckDesign } from '@/ducks/duckSprites';

export interface PanelProduct {
  kind: string;
  sku: string;
  bits: number;
}

export interface PanelDuck {
  number: number;
  design: DuckDesign;
  swimming: boolean;
  /** Its public card on overlabels.com. */
  card_url: string;
}

/** GET /api/extension/v1/state, as ExtensionController::state() sends it. */
export interface PanelState {
  identity: boolean;
  designer_url: string;
  products: PanelProduct[];
  pending: { number: number; design: DuckDesign; expires_at: string } | null;
  ducks: PanelDuck[];
}

export type Screen =
  | { kind: 'loading' }
  | { kind: 'error' }
  | { kind: 'identity' }
  | { kind: 'mint'; number: number; design: DuckDesign; product: PanelProduct; bitsEnabled: boolean; ducks: PanelDuck[] }
  | { kind: 'nothing'; designerUrl: string; ducks: PanelDuck[] };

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

  return { kind: 'nothing', designerUrl: state.designer_url, ducks: state.ducks };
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
