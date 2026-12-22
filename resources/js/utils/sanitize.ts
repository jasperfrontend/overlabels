/**
 * The editor's half of the overlay sanitizer: removes what an overlay may not
 * contain and counts it, so the page can say so. The server does the same on
 * save and has the last word.
 *
 * The rules and the cutting are the twin of App\Services\HtmlSanitizationService,
 * where the reasoning is written down. Both are held to
 * tests/fixtures/html-sanitizer.json; change them together.
 */

/** Removed together with everything inside them. */
const ELEMENTS = new Set(['script', 'form', 'button', 'textarea', 'select', 'object', 'iframe', 'audio', 'video']);

/** Only the tag itself is removed. */
const TAGS = new Set(['input', 'embed', 'source', 'base', 'noscript', 'frame', 'frameset', 'applet']);

const SMIL = new Set(['animate', 'set', 'animatemotion', 'animatetransform']);

const MAX_PASSES = 25;

const NAMED_ENTITIES: Record<string, string> = { tab: '\t', newline: '\n', colon: ':' };

/** A value as a browser compares it: entities decoded, no whitespace or control characters. */
function plain(value: string): string {
  return value
    .replace(/&#(?:x([0-9a-f]+)|([0-9]+));?/gi, (_, hex, dec) => {
      const code = hex ? parseInt(hex, 16) : parseInt(dec, 10);
      return code <= 0x10ffff ? String.fromCodePoint(code) : '';
    })
    .replace(/&(tab|newline|colon);/gi, (_, name) => NAMED_ENTITIES[name.toLowerCase()])
    .replace(/[\x00-\x20]+/g, '')
    .toLowerCase();
}

/** Both names lowercase. `attribute` reads one of the element's own attributes. */
export function forbidsElement(name: string, attribute: (name: string) => string | null | undefined): boolean {
  if (ELEMENTS.has(name) || TAGS.has(name)) return true;
  if (name === 'meta') return plain(attribute('http-equiv') ?? '') === 'refresh';
  // An SVG animation can write a link or a handler after the fact.
  return SMIL.has(name) && /^(?:(?:xlink:)?href$|on)/.test(plain(attribute('attributename') ?? ''));
}

export function forbidsAttribute(name: string, value: string): boolean {
  if (/^on./s.test(name) || name === 'srcdoc') return true;
  // Overlays redraw often and nearly no value starts like this, so most skip the decoding.
  return /^[\x00-\x20]*[jv&]/i.test(value) && /^(?:javascript|vbscript):/.test(plain(value));
}

/** `attribute`: the space before it goes too. */
interface Cut {
  start: number;
  end: number;
  attribute: boolean;
}

function findCuts(value: string): Cut[] {
  const cuts: Cut[] = [];
  const closings = new Map<string, { start: number; end: number } | null>();
  let budget = 200_000 + 4 * value.length;

  const closingTagEnd = (name: string, from: number): number | null => {
    let known = closings.get(name);
    if (known === undefined || (known !== null && known.start < from)) {
      const closing = new RegExp(`</${name}(?=[\\t\\n\\f\\r />])[^>]*>`, 'gi');
      closing.lastIndex = from;
      const match = closing.exec(value);
      known = match ? { start: match.index, end: closing.lastIndex } : null;
      closings.set(name, known);
    }
    return known?.end ?? null;
  };

  for (const tag of value.matchAll(/<(?=(\/?)([a-z][^\t\n\f\r />]*))/gi)) {
    const name = tag[2].toLowerCase();
    const attributes = new Map<string, string>();
    const found: { name: string; value: string; start: number; end: number; smuggles: boolean }[] = [];
    const next =
      /[\t\n\f\r /]*(?:(>)|(=?[^\t\n\f\r />=]+|=)(?:[\t\n\f\r ]*=[\t\n\f\r ]*(?:"([^"]*)"|'([^']*)'|([^\t\n\f\r >"'][^\t\n\f\r >]*))?)?)/dy;
    next.lastIndex = tag.index + 1 + tag[1].length + tag[2].length;
    let end: number | null = null;

    for (let match = next.exec(value); match; match = next.exec(value)) {
      if (--budget < 0) return cuts;
      if (match[1]) {
        end = next.lastIndex;
        break;
      }
      const attribute = match[2].toLowerCase();
      const content = match[3] ?? match[4] ?? match[5] ?? '';
      if (!attributes.has(attribute)) attributes.set(attribute, content);
      // `src=x/onerror=y` is one harmless value to a browser, but nobody writes it by accident.
      const smuggles = /\/on[a-z]+=/i.test(match[5] ?? '');
      found.push({ name: attribute, value: content, start: match.indices![2]![0], end: next.lastIndex, smuggles });
    }

    if (end === null) continue; // never closed, so a browser drops it

    if (forbidsElement(name, (key) => attributes.get(key))) {
      if (!tag[1] && ELEMENTS.has(name)) end = closingTagEnd(name, end) ?? end;
      cuts.push({ start: tag.index, end, attribute: false });
      continue;
    }

    for (const item of found) {
      if (item.smuggles || forbidsAttribute(item.name, item.value)) cuts.push({ start: item.start, end: item.end, attribute: true });
    }
  }

  return cuts;
}

/** The same search with every [[[...]]] taken out first, so a tag of ours in the middle of a word does not hide the word. */
function findCutsBetweenTags(value: string): Cut[] {
  const starts: [bare: number, original: number][] = [];
  let bare = '';
  let from = 0;
  for (const tag of value.matchAll(/\[\[\[[^\r\n[\]]{1,500}]]]/g)) {
    starts.push([bare.length, from]);
    bare += value.slice(from, tag.index);
    from = tag.index + tag[0].length;
  }
  if (starts.length === 0) return [];
  starts.push([bare.length, from]);
  bare += value.slice(from);

  const original = (offset: number): number => {
    const [bareStart, start] = starts.findLast(([at]) => at <= offset)!;
    return start + offset - bareStart;
  };
  return findCuts(bare).map((cut) => ({ ...cut, start: original(cut.start), end: original(cut.end - 1) + 1 }));
}

/** Cuts can overlap (a script and its closing tag), and then count as one. */
function applyCuts(value: string, cuts: Cut[]): { value: string; removed: number } {
  const ranges = cuts.map(({ start, end, attribute }) => {
    while (attribute && start > 0 && '\t\n\f\r /'.includes(value[start - 1])) start--;
    return { start, end };
  });
  ranges.sort((a, b) => a.start - b.start || a.end - b.end);

  let kept = '';
  let from = 0;
  let removed = 0;
  for (const { start, end } of ranges) {
    if (end > from) removed++;
    if (start > from) kept += value.slice(from, start);
    from = Math.max(from, end);
  }
  return { value: kept + value.slice(from), removed };
}

/**
 * Returns the string without what an overlay may not contain, every other
 * character as typed, and how many pieces were removed.
 */
export function sanitizeHtml(value: string): { value: string; removed: number } {
  let removed = 0;

  for (let pass = 0; pass < MAX_PASSES; pass++) {
    value = value.replace(/url\s*\(\s*["']?\s*javascript\s*:[^)]*["']?\s*\)/gi, () => {
      removed++;
      return 'url(about:blank)';
    });

    let cuts = findCuts(value);
    if (cuts.length === 0) cuts = findCutsBetweenTags(value);
    if (cuts.length === 0) return { value, removed };
    const result = applyCuts(value, cuts);
    value = result.value;
    removed += result.removed;
  }

  // Forbidden pieces wrapped in forbidden pieces, dozens deep: not an overlay.
  return { value: '', removed };
}

/**
 * Applies sanitizeHtml to every string field in a plain object.
 * Returns the sanitized fields and the total number of dangerous
 * constructs removed.
 */
export function sanitizeHtmlFields<T extends Record<string, unknown>>(fields: T): { sanitized: T; removed: number } {
  let removed = 0;

  const sanitized = Object.fromEntries(
    Object.entries(fields).map(([key, value]) => {
      if (typeof value !== 'string') return [key, value];
      const result = sanitizeHtml(value);
      removed += result.removed;
      return [key, result.value];
    }),
  ) as T;

  return { sanitized, removed };
}
