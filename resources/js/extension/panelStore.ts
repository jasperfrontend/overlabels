/**
 * The Overlabels extension panel's state and its conversation with Twitch and
 * the backend (Part D, E3; moved out of panel.ts for the Vue panel, XP0). The
 * panel's components read `panel` and call the actions below; nothing else
 * talks to Twitch or to the backend.
 */
import { cleanDesign } from '@/ducks/duckDesignEditing';
import { encodeDesign, readDraft, writeDraft } from '@/ducks/duckDesignLink';
import { type DuckDesign, SPECIES, speciesDesign } from '@/ducks/duckSprites';
import { reactive, watch } from 'vue';
import type { PanelSaved, PanelState } from './panelView';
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

export type Tab = 'design' | 'saved' | 'owned';

/** What fills the panel: the tabs, or one screen opened from them. */
export type View = { kind: 'tabs' } | { kind: 'own'; id: string } | { kind: 'card'; number: number };

export const panel = reactive<{
  state: PanelState | null | 'error';
  /** A line shown above the screen: the result of a purchase or a refused write, in words. */
  notice: string | null;
  buying: boolean;
  bitsEnabled: boolean;
  tab: Tab;
  view: View;
  /** "Just look around first": the viewer passed on sharing their identity, for now. */
  lookingAround: boolean;
  /** The duck on the bench in the Design tab. Kept in this browser, as on /ducks. */
  draft: DuckDesign;
  /** A write is on its way to the backend. */
  busy: boolean;
  /** Save was pressed before the viewer shared who they are: save once they have. */
  saveAfterShare: boolean;
}>({
  state: null,
  notice: null,
  buying: false,
  bitsEnabled: false,
  tab: 'design',
  view: { kind: 'tabs' },
  lookingAround: false,
  draft: readDraft() ?? speciesDesign(SPECIES.findIndex((s) => s.key === 'mallard')),
  busy: false,
  saveAfterShare: false,
});

watch(
  () => panel.draft,
  (design) => writeDraft(encodeDesign(cleanDesign(design))),
  { deep: true },
);

let token: string | null = null;

/** Whether the backend knows who this viewer is on Twitch. */
export function hasIdentity(): boolean {
  return !!panel.state && panel.state !== 'error' && panel.state.identity;
}

/**
 * One write to the backend. Every write answers with the whole panel state
 * (ExtensionController), so a success simply replaces it. A refusal puts the
 * backend's own sentence in the notice; a viewer who has not shared their
 * identity is asked for it.
 */
export async function send(method: 'POST' | 'DELETE', path: string, body?: unknown): Promise<boolean> {
  if (!token) return false;
  panel.busy = true;
  panel.notice = null;
  try {
    const response = await fetch(`${API}${path}`, {
      method,
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    const answer = (await response.json().catch(() => null)) as (PanelState & { errors?: Record<string, string[]>; error?: string }) | null;
    if (response.ok && answer) {
      panel.state = answer;
      return true;
    }
    if (response.status === 403 && answer?.error === 'identity') {
      shareIdentity();
    } else {
      panel.notice = Object.values(answer?.errors ?? {})[0]?.[0] ?? "Duck'n Quack did not answer. Try again in a moment.";
    }
    return false;
  } catch {
    panel.notice = "Duck'n Quack did not answer. Try again in a moment.";
    return false;
  } finally {
    panel.busy = false;
  }
}

/** Put a saved duck on the bench. Saving it again makes a new duck; an owned one never changes. */
export function editSaved(saved: PanelSaved): void {
  panel.draft = { ...saved.design };
  panel.view = { kind: 'tabs' };
  panel.tab = 'design';
}

export function deleteSaved(id: string): Promise<boolean> {
  return send('DELETE', `/designs/${encodeURIComponent(id)}`);
}

/**
 * Own a saved duck: hold its number with what it wears (the same hold /ducks
 * makes), then ask Twitch for the Bits. The receipt mints the hold (fulfil).
 */
export async function own(id: string, sku: string, wear: { sheen?: string; outline_color?: string } = {}): Promise<void> {
  if (await send('POST', '/hold', { id, ...wear })) buy(sku);
}

/** Save the duck on the bench. Without an identity, ask for it first and save once it arrives. */
export async function saveDraft(): Promise<boolean> {
  if (!hasIdentity()) {
    panel.saveAfterShare = true;
    shareIdentity();
    return false;
  }
  return send('POST', '/designs', { design: cleanDesign(panel.draft) });
}

export async function load(): Promise<void> {
  if (!token) return;
  try {
    const response = await fetch(`${API}/state`, { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } });
    panel.state = response.ok ? ((await response.json()) as PanelState) : 'error';
  } catch {
    panel.state = 'error';
  }
  if (panel.saveAfterShare && hasIdentity()) {
    panel.saveAfterShare = false;
    if (await saveDraft()) panel.notice = 'Saved. Your duck is in Saved now.';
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
