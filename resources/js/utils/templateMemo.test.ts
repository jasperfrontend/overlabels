import { useConditionalTemplates } from '@/composables/useConditionalTemplates';
import { describe, expect, it, vi } from 'vitest';
import { replaceTagsWithFormatting } from './tagParser';
import { createTemplateMemo } from './templateMemo';

const { processTemplate } = useConditionalTemplates();

/** The overlay's own pass, as OverlayRenderer.parseSource() runs it. */
function render(source: string, data: Record<string, unknown>, locale = 'en-US'): string {
  return replaceTagsWithFormatting(processTemplate(source, data, { locale, encode: true }), data, locale, true);
}

const TEMPLATE = [
  '<h1>[[[c:title]]]</h1>',
  '[[[if:c:score > 5]]]<b>high</b>[[[else]]]<i>low</i>[[[endif]]]',
  '<ul>[[[foreach:chat as msg]]]<li>[[[msg.author]]]: [[[msg.text]]] [[[if:c:show_count]]]([[[loop.count]]])[[[endif]]]</li>[[[endforeach]]]</ul>',
  '<p>[[[c:goal ?? no goal]]] [[[c:amount|number]]]</p>',
].join('\n');

function start(data: Record<string, unknown>) {
  const memo = createTemplateMemo();
  const passes = vi.fn((d: Record<string, unknown>, locale: string) => render(TEMPLATE, d, locale));
  let current = data;
  return {
    get data() {
      return current;
    },
    write(patch: Record<string, unknown>) {
      current = { ...current, ...patch };
    },
    replace(next: Record<string, unknown>) {
      current = next;
    },
    html: (locale = 'en-US') => memo(TEMPLATE, current, locale, (d) => passes(d, locale)),
    passes,
  };
}

const base = {
  'c:title': 'Lane',
  'c:score': '3',
  'c:show_count': '',
  'c:amount': '1234.5',
  'c:clock': '0',
  'chat.0.author': 'ada',
  'chat.0.text': 'hello',
  'chat.count': '1',
};

describe('createTemplateMemo: what a write to the overlay data re-renders', () => {
  it('renders the first time and returns that result again for the same data', () => {
    const t = start(base);
    expect(t.html()).toBe(render(TEMPLATE, base));
    t.html();
    expect(t.passes).toHaveBeenCalledTimes(1);
  });

  // A now_ms() expression rewrites its output 60 times a second. The template
  // never names it, so none of those writes may cost a pass.
  it('skips the pass when only a key the template never reads changes', () => {
    const t = start(base);
    t.html();
    for (let i = 1; i <= 60; i++) {
      t.write({ 'c:clock': String(i) });
      t.html();
    }
    expect(t.passes).toHaveBeenCalledTimes(1);
  });

  it('re-renders when a tag the template shows changes', () => {
    const t = start(base);
    t.html();
    t.write({ 'c:title': 'Strike lane' });
    expect(t.html()).toContain('<h1>Strike lane</h1>');
  });

  it('re-renders when a key only a condition reads changes', () => {
    const t = start(base);
    expect(t.html()).toContain('<i>low</i>');
    t.write({ 'c:score': '9' });
    expect(t.html()).toContain('<b>high</b>');
  });

  it('re-renders when a condition inside a loop reads an outer key', () => {
    const t = start(base);
    expect(t.html()).not.toContain('(1)');
    t.write({ 'c:show_count': '1' });
    expect(t.html()).toContain('(1)');
  });

  // Without a count key the loop learns of a new item only by enumerating
  // the keys, so this is the one that needs the key set recorded.
  it('re-renders when a loop gains an item, with no count key to tell it', () => {
    const withoutCount: Record<string, unknown> = { ...base };
    delete withoutCount['chat.count'];
    const t = start(withoutCount);
    t.html();
    t.write({ 'chat.1.author': 'grace', 'chat.1.text': 'hi' });
    expect(t.html()).toContain('grace: hi');
  });

  it('re-renders when an item already in a loop changes', () => {
    const t = start(base);
    t.html();
    t.write({ 'chat.0.text': 'edited' });
    expect(t.html()).toContain('ada: edited');
  });

  it('re-renders when a key it shows is removed', () => {
    const t = start(base);
    t.html();
    const next = { ...t.data };
    delete next['c:title'];
    t.replace(next);
    expect(t.html()).toContain('<h1></h1>');
  });

  it('re-renders when a key behind a ?? default appears', () => {
    const t = start(base);
    expect(t.html()).toContain('no goal');
    t.write({ 'c:goal': '500 subs' });
    expect(t.html()).toContain('500 subs');
  });

  it('re-renders when the cache key changes (the locale)', () => {
    const t = start(base);
    expect(t.html('en-US')).toContain('1,234.5');
    expect(t.html('de-DE')).toContain('1.234,5');
  });

  // The guarantee, checked directly: across a long run of writes of every
  // kind, the memo never returns anything a fresh pass would not.
  it('always returns what a fresh pass returns', () => {
    const t = start(base);
    let seed = 7;
    const next = () => (seed = (seed * 1103515245 + 12345) % 2147483648) / 2147483648;
    const keys = ['c:title', 'c:score', 'c:show_count', 'c:amount', 'c:clock', 'c:goal', 'chat.0.text', 'chat.1.author', 'chat.1.text', 'chat.count'];

    for (let i = 0; i < 500; i++) {
      const key = keys[Math.floor(next() * keys.length)];
      if (next() < 0.15) {
        const without = { ...t.data };
        delete without[key];
        t.replace(without);
      } else {
        t.write({ [key]: String(Math.floor(next() * 12)) });
      }
      expect(t.html()).toBe(render(TEMPLATE, t.data));
    }
    expect(t.passes.mock.calls.length).toBeLessThan(500);
  });
});
