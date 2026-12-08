/**
 * The Overlabels extension panel's state and its conversation with Twitch and
 * the backend (Part D, E3; moved out of panel.ts for the Vue panel, XP0). The
 * panel's components read `panel` and call the actions below; nothing else
 * talks to Twitch or to the backend.
 */
import { reactive } from 'vue';
import type { PanelState } from './panelView';
import { duckNumber } from './panelView';

interface TwitchAuth {
  token: string;
}

interface TwitchTransaction {
  initiator: 'current_user' | 'other';
  transactionReceipt: string;
}

export interface TwitchExt {
  onAuthorized(callback: (auth: TwitchAuth) => void): void;
  actions: { requestIdShare(): void };
  features: { isBitsEnabled: boolean; onChanged(callback: () => void): void };
  bits: {
    useBits(sku: string): void;
    onTransactionComplete(callback: (transaction: TwitchTransaction) => void): void;
    onTransactionCancelled(callback: () => void): void;
  };
}

declare global {
  interface Window {
    Twitch?: { ext: TwitchExt };
  }
}

const API = (import.meta.env.VITE_EXTENSION_API as string | undefined) ?? 'https://overlabels.com/api/extension/v1';

/** How often an open panel looks for a newly readied duck. */
const REFRESH_MS = 20_000;

export const panel = reactive<{
  state: PanelState | null | 'error';
  /** A line shown above the screen after a purchase: the result, in words. */
  notice: string | null;
  buying: boolean;
  bitsEnabled: boolean;
}>({ state: null, notice: null, buying: false, bitsEnabled: false });

let token: string | null = null;

export async function load(): Promise<void> {
  if (!token) return;
  try {
    const response = await fetch(`${API}/state`, { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } });
    panel.state = response.ok ? ((await response.json()) as PanelState) : 'error';
  } catch {
    panel.state = 'error';
  }
}

async function fulfil(receipt: string): Promise<void> {
  try {
    const response = await fetch(`${API}/mint`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ receipt }),
    });
    const answer = (await response.json()) as { outcome?: string; number?: number | null };
    panel.notice =
      answer.outcome === 'minted' && answer.number
        ? `Minted! Your duck is ${duckNumber(answer.number)} now.`
        : 'Your Bits went through, but there was no duck to mint. Overlabels has a record of it and will put it right.';
  } catch {
    panel.notice = 'Your Bits went through. Overlabels did not answer yet: your duck appears here once it does.';
  }
  panel.buying = false;
  await load();
}

export function shareIdentity(): void {
  window.Twitch?.ext.actions.requestIdShare();
}

export function buy(sku: string): void {
  panel.buying = true;
  panel.notice = null;
  window.Twitch?.ext.bits.useBits(sku);
}

export function start(ext: TwitchExt): void {
  panel.bitsEnabled = ext.features.isBitsEnabled;
  ext.onAuthorized((auth) => {
    token = auth.token;
    void load();
  });
  ext.features.onChanged(() => {
    panel.bitsEnabled = ext.features.isBitsEnabled;
  });
  ext.bits.onTransactionComplete((transaction) => {
    // Only the buyer's own panel fulfils; everyone else's just refreshes.
    if (transaction.initiator === 'current_user') void fulfil(transaction.transactionReceipt);
    else void load();
  });
  ext.bits.onTransactionCancelled(() => {
    panel.buying = false;
  });

  // A duck readied on overlabels.com shows up without a reload: look again
  // whenever the viewer comes back to this tab, and now and then while it is
  // open (overlabels.com in a window beside it never hides this one).
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && !panel.buying) void load();
  });
  setInterval(() => {
    if (document.visibilityState === 'visible' && !panel.buying) void load();
  }, REFRESH_MS);
}
