import { describe, expect, it } from 'vitest';
import cases from '../../../tests/fixtures/html-sanitizer.json';
import { sanitizeHtml, sanitizeHtmlFields } from './sanitize';

// The same cases run against the server's twin in HtmlSanitizationTest.php.
describe('sanitizeHtml', () => {
  it.each(cases.removed)('removes only the forbidden piece: $name', ({ in: source, out }) => {
    const result = sanitizeHtml(source);
    expect(result.value).toBe(out);
    expect(result.removed).toBeGreaterThan(0);
  });

  it.each(cases.kept)('leaves overlay source exactly as typed: %s', (source) => {
    expect(sanitizeHtml(source)).toEqual({ value: source, removed: 0 });
  });

  it('adds up what it removed across fields', () => {
    const { sanitized, removed } = sanitizeHtmlFields({ html: '<b onclick="a()">x</b>', head: '<script>a()</script>', name: 'n', size: 3 });
    expect(sanitized).toEqual({ html: '<b>x</b>', head: '', name: 'n', size: 3 });
    expect(removed).toBe(2);
  });
});
