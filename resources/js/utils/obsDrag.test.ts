import { describe, expect, it } from 'vitest';
import { obsDragUrl } from './obsDrag';

const LINK = 'https://overlabels.net/overlay/my-tower/#abc123';

describe('obsDragUrl', () => {
  it('names the source and leaves its size to the streamer canvas', () => {
    expect(obsDragUrl(LINK, 'Chat Tower')).toBe('https://overlabels.net/overlay/my-tower/?layer-name=Chat%20Tower#abc123');
  });

  it('passes a size for an overlay that is not full screen', () => {
    expect(obsDragUrl(LINK, 'Chat', { w: 500, h: 800 })).toBe(
      'https://overlabels.net/overlay/my-tower/?layer-name=Chat&layer-width=500&layer-height=800#abc123',
    );
  });

  it('keeps the token in the fragment, whatever the overlay is called', () => {
    const url = new URL(obsDragUrl(LINK, 'Q&A #1 = 100%?'));

    expect(url.hash).toBe('#abc123');
    expect(url.searchParams.get('layer-name')).toBe('Q&A #1 = 100%?');
    expect(url.search).not.toContain('abc123');
  });
});
