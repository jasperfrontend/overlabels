import { beforeEach, describe, expect, it, vi } from 'vitest';
import { designId, lookupDesign, lookupSheen, resetDesignStore, toDesign, toSheen } from './duckDesignStore';
import { speciesDesign } from './duckSprites';

const MALLARD = speciesDesign(17);

function respond(status: number, body: unknown = {}): typeof fetch {
  return vi.fn(async () => new Response(JSON.stringify(body), { status })) as unknown as typeof fetch;
}

/** Let the fetch's promise chain settle. */
async function settle(): Promise<void> {
  for (let i = 0; i < 5; i++) await Promise.resolve();
  await new Promise((r) => setTimeout(r, 0));
}

describe('the pond fetches a viewer duck once by its id', () => {
  beforeEach(() => resetDesignStore());

  it('only accepts a design id the server could have made', () => {
    expect(designId('abc123def0')).toBe('abc123def0');
    expect(designId('ABC123DEF0')).toBeNull();
    expect(designId('../../etc')).toBeNull();
    expect(designId(null)).toBeNull();
    expect(designId(42)).toBeNull();
  });

  it('only trusts a design with every colour as #rrggbb', () => {
    expect(toDesign(MALLARD)).not.toBeNull();
    expect(toDesign({ ...MALLARD, H: 'red' })).toBeNull();
    expect(toDesign({ ...MALLARD, E: 'url(x)' })).toBeNull();
    expect(toDesign({ H: '#000000' })).toBeNull();
    expect(toDesign('nope')).toBeNull();
  });

  it('fetches once, then answers from memory', async () => {
    const fetcher = respond(200, { id: 'abc123def0', design: MALLARD });

    expect(lookupDesign('abc123def0', fetcher)).toBeUndefined();
    expect(lookupDesign('abc123def0', fetcher)).toBeUndefined(); // still on its way: no second fetch
    await settle();

    expect(lookupDesign('abc123def0', fetcher)).toEqual(MALLARD);
    expect(fetcher).toHaveBeenCalledTimes(1);
    expect((fetcher as unknown as ReturnType<typeof vi.fn>).mock.calls[0][0]).toBe('/api/overlay/duck-designs/abc123def0');
  });

  it('keeps the sheen a minted duck wears, and only a colour it can trust', async () => {
    const fetcher = respond(200, { id: 'mint000000', design: MALLARD, sheen: { key: 'cat_eye', name: 'Cat eye', pattern: 6, color: '#a78bfa' } });

    lookupDesign('mint000000', fetcher);
    await settle();

    expect(lookupSheen('mint000000')).toEqual({ color: '#a78bfa' });
    expect(lookupSheen('abc123def0')).toBeNull();
    expect(toSheen(null)).toBeNull();
    expect(toSheen({ color: 'red' })).toBeNull();
    expect(toSheen({ color: '#46e0f0;background:url(x)' })).toBeNull();
  });

  it('remembers a gone design (404) as null and never asks again', async () => {
    const fetcher = respond(404);

    lookupDesign('gone000000', fetcher);
    await settle();

    expect(lookupDesign('gone000000', fetcher)).toBeNull();
    expect(fetcher).toHaveBeenCalledTimes(1);
  });

  it('a throttled or failed fetch is asked again later, never marked gone', async () => {
    const fetcher = respond(429);
    const t = Date.now();

    lookupDesign('slow000000', fetcher, t);
    await settle();

    expect(lookupDesign('slow000000', fetcher, t + 1000)).toBeUndefined();
    expect(fetcher).toHaveBeenCalledTimes(1); // backing off
    lookupDesign('slow000000', fetcher, t + 60_000);
    expect(fetcher).toHaveBeenCalledTimes(2);
  });
});
