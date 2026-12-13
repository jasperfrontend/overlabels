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
    mount('<a href="https://example.org/docs">Example docs</a>');

    expect(describeTarget(document.querySelector('a'), ORIGIN)).toEqual({ target: 'Example docs', href: 'external:example.org' });
  });

  it('prefers data-journey, then aria-label, over the visible text', () => {
    mount('<button data-journey="welcome close" aria-label="Close">X</button><button aria-label="Open menu">≡</button>');
    const [first, second] = Array.from(document.querySelectorAll('button'));

    expect(describeTarget(first, ORIGIN)?.target).toBe('welcome close');
    expect(describeTarget(second, ORIGIN)?.target).toBe('Open menu');
  });

  it('never reads a form field or select by its contents', () => {
    mount('<select name="locale"><option>en-US</option><option>nl-NL</option></select><input type="checkbox" name="hide_commands" />');

    expect(describeTarget(document.querySelector('select'), ORIGIN)?.target).toBe('locale');
    expect(describeTarget(document.querySelector('input'), ORIGIN)?.target).toBe('hide_commands');
  });

  it('ignores a click on nothing clickable', () => {
    mount('<p>Just some text</p><input type="text" name="search" />');

    expect(describeTarget(document.querySelector('p'), ORIGIN)).toBeNull();
    expect(describeTarget(document.querySelector('input'), ORIGIN)).toBeNull();
  });

  it('clips a long label', () => {
    mount(`<button>${'a'.repeat(200)}</button>`);

    expect(describeTarget(document.querySelector('button'), ORIGIN)?.target).toHaveLength(80);
  });
});
