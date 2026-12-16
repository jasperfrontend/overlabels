import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ownNow, panel, start, type TwitchExt } from './panelStore';
import type { PanelState } from './panelView';

const design = { H: '#000000', K: '#000000', N: '#ffffff', R: '#000000', F: '#000000', W: '#000000', S: '#000000', T: '#000000', B: '#ffffff' };

function state(overrides: Partial<PanelState> = {}): PanelState {
  return {
    identity: true,
    viewer: { name: 'Johnny56' },
    products: [{ kind: 'mint', sku: 'duck-mint', bits: 100 }],
    max_saved: 10,
    default_color: '#46e0f0',
    pending: null,
    ducks: [],
    saved: [{ id: 'abc', design, active: false, number: null, saved_at: null }],
    picks: { number: 455, random: false, picks_left: 1 },
    closet: [{ key: 'smooth', name: 'Smooth', pattern: 0 }],
    left_today: 5,
    ...overrides,
  };
}

const useBits = vi.fn();
const sent: string[] = [];
/** What the fake backend answers to each path. */
let answers: Record<string, () => PanelState>;

beforeEach(async () => {
  useBits.mockReset();
  sent.length = 0;
  answers = {};
  vi.stubGlobal('fetch', async (url: string, init: RequestInit = {}) => {
    const path = url.replace(/^.*\/extension\/v1/, '');
    sent.push(`${init.method ?? 'GET'} ${path}`);
    const body = (answers[path] ?? (() => state()))();
    return new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } });
  });
  const ext: TwitchExt = {
    onAuthorized: (callback) => callback({ token: 't' }),
    actions: { requestIdShare: () => undefined },
    features: { isBitsEnabled: true, onChanged: () => undefined },
    bits: { useBits, onTransactionComplete: () => undefined, onTransactionCancelled: () => undefined },
  };
  start(ext);
  await vi.waitFor(() => expect(panel.state).not.toBeNull());
  panel.state = state();
  panel.usingBits = false;
  panel.notice = null;
});

describe('ownNow', () => {
  it('picks the typed number, holds it with what the duck wears, then asks Twitch for the Bits', async () => {
    answers['/pick'] = () => state({ picks: { number: 777, random: false, picks_left: 0 } });
    panel.own = { id: 'abc', typed: '777', sheen: 'smooth', color: '#be185d' };

    await ownNow('duck-mint');

    expect(sent.filter((s) => s.startsWith('POST'))).toEqual(['POST /pick', 'POST /hold']);
    expect(useBits).toHaveBeenCalledWith('duck-mint');
  });

  it('stops before the Bits when the last pick drew a number at random, and shows the drawn one', async () => {
    answers['/pick'] = () => state({ picks: { number: 31337, random: true, picks_left: 0 } });
    panel.own = { id: 'abc', typed: '777', sheen: 'smooth', color: '#be185d' };

    await ownNow('duck-mint');

    expect(sent).not.toContain('POST /hold');
    expect(useBits).not.toHaveBeenCalled();
    expect(panel.own?.typed).toBe('31337');
    expect(panel.notice).toContain('drawn for you');
  });

  it('does not pick again when the typed number is the picked one', async () => {
    panel.own = { id: 'abc', typed: '455', sheen: 'smooth', color: '#46e0f0' };

    await ownNow('duck-mint');

    expect(sent.filter((s) => s.startsWith('POST'))).toEqual(['POST /hold']);
    expect(useBits).toHaveBeenCalledOnce();
  });
});
