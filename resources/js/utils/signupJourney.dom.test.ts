import { describe, expect, it } from 'vitest';
import { describeTarget } from './signupJourney';

const ORIGIN = 'https://overlabels.test';

function mount(html: string): HTMLElement {
  document.body.innerHTML = html;
  return document.body;
}

describe('describeTarget', () => {
  it('names a link by its text and keeps only the path it points at', () => {
    mount('<a id="x" href="/products?from=welcome-banner#top"><span>Browse   products</span></a>');

    expect(describeTarget(document.querySelector('span'), ORIGIN)).toEqual({ target: 'Browse products', href: '/products' });
  });

  it('records only the host of a link off the site', () => {
    mount('<a href="https://example.org/docs">Docs</a>');

    expect(describeTarget(document.querySelector('a'), ORIGIN)).toEqual({ target: 'Docs', href: 'external:example.org' });
  });

  it('prefers data-journey, then aria-label, over the visible text', () => {
    mount('<button data-journey="Install" aria-label="Close">Save</button><button aria-label="Close">Save</button>');
    const [first, second] = Array.from(document.querySelectorAll('button'));

    expect(describeTarget(first, ORIGIN)?.target).toBe('Install');
    expect(describeTarget(second, ORIGIN)?.target).toBe('Close');
  });

  // What leaked on 2026-12-25: the link dragged into OBS shows the whole address, token included.
  it('never names the overlay link, whose text holds the access token', () => {
    const url = `https://overlabels.net/overlay/some-slug/#${'0123456789abcdef'.repeat(4)}`;
    mount(`<a href="${url}">${url}</a>`);

    expect(describeTarget(document.querySelector('a'), ORIGIN)).toEqual({ target: null, href: 'external:overlabels.net' });
  });

  it('never names a click by a viewer or by something the streamer typed', () => {
    mount(`
      <div role="button">Donation SomeViewer donated 5 EUR</div>
      <input type="checkbox" aria-label="Select SomeViewer Follow" />
      <a href="/templates/7">My secret project</a>
      <label>My control</label>
      <select name="my_field"><option>My option</option></select>`);

    for (const element of Array.from(document.querySelectorAll('div, input, a, label, select'))) {
      expect(describeTarget(element, ORIGIN)?.target).toBeNull();
    }
  });

  it('falls back to a known text when the aria-label holds a name', () => {
    mount('<button aria-label="Add My secret project to your OBS">Add to OBS</button>');

    expect(describeTarget(document.querySelector('button'), ORIGIN)?.target).toBe('Add to OBS');
  });

  it('ignores a click on nothing clickable', () => {
    mount('<p>Just some text</p><input type="text" name="search" />');

    expect(describeTarget(document.querySelector('p'), ORIGIN)).toBeNull();
    expect(describeTarget(document.querySelector('input'), ORIGIN)).toBeNull();
  });
});
