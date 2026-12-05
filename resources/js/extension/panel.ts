/**
 * The Overlabels extension panel, "Duck'n Quack by Overlabels" (Part D, E3).
 * Three screens: "share your identity", "your duck is ready, mint it for 100
 * Bits", and "nothing waiting: design yours". Built on its own (npm run
 * build:extension) into extension/dist, which is the zip Twitch reviews: every
 * script ships inside it, and Twitch's own helper is the only thing loaded
 * from elsewhere.
 *
 * Every text from the backend goes in through textContent, never innerHTML.
 */
import { paintDesign } from '@/ducks/duckDesignCanvas';
import type { DuckDesign } from '@/ducks/duckSprites';
import { duckNumber, minutesLeft, type PanelDuck, type PanelState, type Screen, screenFor } from './panelView';

interface TwitchAuth {
  token: string;
}

interface TwitchTransaction {
  initiator: 'current_user' | 'other';
  transactionReceipt: string;
}

interface TwitchExt {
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

const root = document.getElementById('panel') as HTMLElement;
let token: string | null = null;
let state: PanelState | null | 'error' = null;
/** A line shown above the screen after a purchase: the result, in words. */
let notice: string | null = null;
let buying = false;

function el<K extends keyof HTMLElementTagNameMap>(tag: K, className = '', text = ''): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text) node.textContent = text;
  return node;
}

function duckCanvas(design: DuckDesign, scale: number, label: string): HTMLCanvasElement {
  const canvas = el('canvas', 'duck');
  canvas.setAttribute('role', 'img');
  canvas.setAttribute('aria-label', label);
  paintDesign(canvas, design, scale);
  return canvas;
}

function ducksList(ducks: PanelDuck[]): HTMLElement | null {
  if (!ducks.length) return null;
  const section = el('section', 'ducks');
  section.append(el('h2', '', 'Your ducks'));
  const list = el('ul');
  for (const duck of ducks) {
    const item = el('li');
    // The whole row opens the duck's card, in a new tab as Twitch requires.
    const card = el('a');
    card.href = duck.card_url;
    card.target = '_blank';
    card.rel = 'noopener';
    card.append(
      duckCanvas(duck.design, 2, `Duck ${duckNumber(duck.number)}`),
      el('span', '', duckNumber(duck.number) + (duck.swimming ? ' - swimming' : '')),
    );
    item.append(card);
    list.append(item);
  }
  section.append(list);
  return section;
}

function render(): void {
  const screen: Screen = screenFor(state);
  const view = el('div', 'screen');

  if (notice) view.append(el('p', 'notice', notice));

  switch (screen.kind) {
    case 'loading':
      view.append(el('p', 'muted', 'Looking for your duck...'));
      break;
    case 'error':
      view.append(el('p', '', 'Overlabels did not answer. Try again in a moment.'));
      break;
    case 'identity': {
      view.append(
        el('h1', '', "Duck'n Quack"),
        el('p', '', 'Designed a duck on overlabels.com? Let Overlabels see who you are on Twitch, and it shows up here, ready to mint.'),
      );
      const share = el('button', 'primary', 'Show my duck');
      share.addEventListener('click', () => window.Twitch?.ext.actions.requestIdShare());
      view.append(share);
      break;
    }
    case 'mint': {
      const bitsEnabled = window.Twitch?.ext.features.isBitsEnabled ?? false;
      view.append(
        el('h1', '', 'Your duck is ready'),
        duckCanvas(screen.design, 5, `Your duck, ${duckNumber(screen.number)}`),
        el('p', 'number', duckNumber(screen.number)),
        el(
          'p',
          'muted',
          'Minting gives it this number for good, prints its card with your Twitch name, and makes it the duck that swims when you type !duck.',
        ),
      );
      const pending = (state as PanelState).pending;
      if (pending) view.append(el('p', 'muted', `Your number is held for ${minutesLeft(pending.expires_at)} more minutes.`));
      if (bitsEnabled) {
        const mint = el('button', 'primary', `Mint it for ${screen.product.bits} Bits`);
        mint.disabled = buying;
        mint.addEventListener('click', () => {
          buying = true;
          notice = null;
          render();
          window.Twitch?.ext.bits.useBits(screen.product.sku);
        });
        view.append(mint);
      } else {
        view.append(el('p', '', 'Bits are not available here, so minting is not either. Try another channel, or the Twitch website.'));
      }
      const owned = ducksList(screen.ducks);
      if (owned) view.append(owned);
      break;
    }
    case 'nothing': {
      view.append(el('h1', '', "Duck'n Quack"), el('p', '', 'Nothing waiting to be minted. Design your own duck, then press "Mint it" there.'));
      const link = el('a', 'primary', 'Design yours at overlabels.com');
      link.href = screen.designerUrl;
      link.target = '_blank';
      link.rel = 'noopener';
      view.append(link);
      const owned = ducksList(screen.ducks);
      if (owned) view.append(owned);
      break;
    }
  }

  root.replaceChildren(view);
}

async function load(): Promise<void> {
  if (!token) return;
  try {
    const response = await fetch(`${API}/state`, { headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' } });
    state = response.ok ? ((await response.json()) as PanelState) : 'error';
  } catch {
    state = 'error';
  }
  render();
}

async function fulfil(receipt: string): Promise<void> {
  try {
    const response = await fetch(`${API}/mint`, {
      method: 'POST',
      headers: { Authorization: `Bearer ${token}`, Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify({ receipt }),
    });
    const answer = (await response.json()) as { outcome?: string; number?: number | null };
    notice =
      answer.outcome === 'minted' && answer.number
        ? `Minted! Your duck is ${duckNumber(answer.number)} now.`
        : 'Your Bits went through, but there was no duck to mint. Overlabels has a record of it and will put it right.';
  } catch {
    notice = 'Your Bits went through. Overlabels did not answer yet: your duck appears here once it does.';
  }
  buying = false;
  await load();
}

function start(ext: TwitchExt): void {
  ext.onAuthorized((auth) => {
    token = auth.token;
    void load();
  });
  ext.features.onChanged(render);
  ext.bits.onTransactionComplete((transaction) => {
    // Only the buyer's own panel fulfils; everyone else's just refreshes.
    if (transaction.initiator === 'current_user') void fulfil(transaction.transactionReceipt);
    else void load();
  });
  ext.bits.onTransactionCancelled(() => {
    buying = false;
    render();
  });

  // A duck readied on overlabels.com shows up without a reload: look again
  // whenever the viewer comes back to this tab, and now and then while it is
  // open (overlabels.com in a window beside it never hides this one).
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && !buying) void load();
  });
  setInterval(() => {
    if (document.visibilityState === 'visible' && !buying) void load();
  }, REFRESH_MS);
}

render();
if (window.Twitch) start(window.Twitch.ext);
