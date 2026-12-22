import { describe, expect, it } from 'vitest';
import { parseOverlayHead, parseOverlayMarkup } from './overlayMarkup';

describe('overlay markup', () => {
  it('removes handlers, script links and elements an overlay may not contain', () => {
    const root = parseOverlayMarkup(
      '<p class="a" onclick="a()">x<img src="x.png" onerror="a()"></p><a href="java&#x09;script:a()">y</a><script>a()</script><iframe src="/"></iframe>',
    );
    expect(root.innerHTML).toBe('<p class="a">x<img src="x.png"></p><a>y</a>');
  });

  it('leaves everything else as the parser made it', () => {
    const html = '<div data-key="k" style="--w: 10%"><span>a</span></div><dotlottie-wc src="x.lottie" autoplay=""></dotlottie-wc>';
    expect(parseOverlayMarkup(html).innerHTML).toBe(html);
  });

  it('parses in a document of its own', () => {
    expect(parseOverlayMarkup('<b>x</b>').ownerDocument).not.toBe(document);
  });

  it('cleans a head field the same way', () => {
    const elements = parseOverlayHead('<link rel="stylesheet" href="a.css" onload="a()"><script src="x.js"></script><meta charset="utf-8">');
    expect(elements.map((element) => element.outerHTML)).toEqual(['<link rel="stylesheet" href="a.css">', '<meta charset="utf-8">']);
  });
});
