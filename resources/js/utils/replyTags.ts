/**
 * The tag menu of the reply crafter (`ReplyCrafterDialog.vue`): what a chat
 * message can say, grouped the way a streamer thinks about it, with one line
 * of plain-language help per item, and how a click lands in the editor.
 *
 * Pure on purpose, like tagCompletions.ts: the groups are data, the insert is
 * a text edit, and both are pinned by replyTags.test.ts. The tag names come
 * from the same lists the autocomplete uses (BOT_TAGS, CHAT_LIST_SUFFIXES),
 * so the menu and the `[[[` completion can never disagree about what exists.
 */

import { DSL } from '@/utils/dsl';
import { BOT_TAGS, CHAT_LIST_SUFFIXES, type CatalogueTag } from '@/utils/tagCompletions';

export type ReplyTagKind = 'tag' | 'pipe' | 'snippet';

export interface ReplyTag {
  /** Plain-language name, the first thing the streamer reads. */
  label: string;
  /** What lands in the editor. */
  insert: string;
  description: string;
  /**
   * `tag` inserts at the cursor. `pipe` is a formatter: it goes inside the
   * tag the cursor is in or just after. `snippet` inserts at the cursor and
   * puts the cursor at `cursor` (an offset into `insert`), or at the end.
   */
  kind: ReplyTagKind;
  cursor?: number;
}

export interface ReplyTagGroup {
  key: string;
  title: string;
  items: ReplyTag[];
}

export interface ReplyTagSources {
  /** The List this command adds to, offered first. Null outside a list. */
  listSlug: string | null;
  /** Every List slug of the account (this one is skipped under "Other lists"). */
  lists: string[];
  /** Control tag identifiers: `my_counter`, `kofi:total_received`. */
  controls: string[];
  /** The static Twitch tag catalogue, flattened. */
  catalogue: CatalogueTag[];
}

function tag(key: string): string {
  return `[[[${key}]]]`;
}

const BOT_LABELS: Record<string, string> = {
  'bot:from_user': 'Their name',
  'bot:from_user_login': 'Their login',
  'bot:from_user_id': 'Their user id',
  'bot:args': 'Everything they typed',
  'bot:args.0': 'First word they typed',
  'bot:args.1': 'Second word they typed',
  'bot:args.2': 'Third word they typed',
  'bot:command': 'The command',
  'bot:channel': 'Your channel',
};

const LIST_LABELS: Record<string, string> = {
  ':count': 'How many entries',
  ':mine': 'How many are theirs',
  ':first': 'Oldest entry',
  ':last': 'Newest entry',
  ':random': 'A random entry',
  ':empty': 'Is it empty',
  ':sum': 'Entries added up',
  ':countdown': 'Seconds until it expires',
  ':expires_at': 'When it expires',
};

const PIPES: Array<{ label: string; insert: string; description: string }> = [
  { label: 'As a ping', insert: '|mention', description: 'Puts one @ in front so Twitch pings them: @Name.' },
  { label: 'As a login', insert: '|login', description: 'Lowercase, no @. For links like twitch.tv/name.' },
  { label: 'UPPERCASE', insert: '|uppercase', description: 'Every letter in capitals.' },
  { label: 'lowercase', insert: '|lowercase', description: 'Every letter small.' },
  { label: 'Readable number', insert: '|number', description: '12345 becomes 12,345 in your language settings.' },
  { label: 'Round', insert: '|round:2', description: 'Round to 2 decimals. Change the 2 for more or fewer.' },
  { label: 'Time of day', insert: '|date:HH:mm', description: 'A timestamp shown as 21:05.' },
  { label: 'Fallback text', insert: ' ?? something', description: 'Says "something" instead when the tag is empty. Replace the word.' },
];

function snippet(label: string, before: string, after: string, description: string): ReplyTag {
  return { label, insert: before + after, cursor: before.length, description, kind: 'snippet' };
}

/**
 * The menu, in order: who and what (the two things every reply needs), the
 * list being edited, formatting and conditions, then everything else the
 * account has. Empty groups are dropped.
 */
export function replyTagGroups(sources: ReplyTagSources): ReplyTagGroup[] {
  const groups: ReplyTagGroup[] = [];
  const bot = (keys: string[]): ReplyTag[] =>
    BOT_TAGS.filter((t) => keys.includes(t.label)).map((t) => ({
      label: BOT_LABELS[t.label] ?? t.label,
      insert: tag(t.label),
      description: t.info,
      kind: 'tag' as const,
    }));

  groups.push({
    key: 'who',
    title: 'Who typed it',
    items: [
      {
        label: 'Ping them',
        insert: tag('bot:from_user|mention'),
        description: 'Their name with an @ in front, so Twitch notifies them.',
        kind: 'tag',
      },
      ...bot(['bot:from_user', 'bot:from_user_login', 'bot:from_user_id']),
    ],
  });

  groups.push({
    key: 'what',
    title: 'What they typed',
    items: [
      ...bot(['bot:args', 'bot:args.0', 'bot:args.1', 'bot:args.2']),
      {
        label: 'First word, or a fallback',
        insert: tag('bot:args.0 ?? nothing'),
        description: 'The first word they typed, or "nothing" when they typed none. Replace the word.',
        kind: 'tag',
      },
      ...bot(['bot:command', 'bot:channel']),
    ],
  });

  if (sources.listSlug) {
    groups.push({
      key: 'list',
      title: `This list (${sources.listSlug})`,
      items: listItems(sources.listSlug),
    });
  }

  groups.push({
    key: 'format',
    title: 'Change how a tag looks',
    items: PIPES.map((p) => ({ ...p, kind: 'pipe' as const })),
  });

  const conditionSubject = sources.listSlug ? `c:list:${sources.listSlug}:mine` : 'bot:args';
  // The number the plural snippets follow. A list command's reply usually
  // reports how many entries are the chatter's; elsewhere it is a placeholder
  // the author replaces with their own counter.
  const countSubject = sources.listSlug ? `c:list:${sources.listSlug}:mine` : 'c:my_counter';
  groups.push({
    key: 'conditions',
    title: 'Say different things',
    items: [
      snippet(
        'Only when they typed something',
        `${tag('if:bot:args')}`,
        `${tag('endif')}`,
        'The text you put between the two tags is only said when they typed something after the command.',
      ),
      snippet(
        'One thing or another',
        `${tag(`if:${conditionSubject} > 1`)}`,
        `${tag('else')}${tag('endif')}`,
        'Write what to say when the condition is true, then after else what to say otherwise.',
      ),
      snippet(
        'Plural s (apple, apples)',
        `${tag(`if:${countSubject} != 1`)}s`,
        `${tag('endif')}`,
        'Put it right after the word: adds an s unless the number is exactly 1, so it reads 1 apple, 2 apples.',
      ),
      snippet(
        'Singular or plural word (entry, entries)',
        `${tag(`if:${countSubject} = 1`)}entry${tag('else')}`,
        `entries${tag('endif')}`,
        'For words that change more than an s: 1 entry, 2 entries. Swap both words for yours.',
      ),
      { label: 'Random number', insert: tag('rand:1-6'), description: 'A random whole number from 1 to 6, new every time.', kind: 'tag' },
    ],
  });

  const otherLists = sources.lists.filter((slug) => slug !== sources.listSlug);
  if (otherLists.length > 0) {
    groups.push({
      key: 'lists',
      title: 'Your other lists',
      items: otherLists.flatMap((slug) => [
        { label: `${slug}: how many`, insert: tag(`c:list:${slug}:count`), description: `How many entries ${slug} holds.`, kind: 'tag' as const },
        { label: `${slug}: newest`, insert: tag(`c:list:${slug}:last`), description: `The newest entry in ${slug}.`, kind: 'tag' as const },
      ]),
    });
  }

  if (sources.controls.length > 0) {
    groups.push({
      key: 'controls',
      title: 'Your controls',
      items: sources.controls.map((key) => ({
        label: key,
        insert: tag(`c:${key}`),
        description: 'The current value of this control.',
        kind: 'tag' as const,
      })),
    });
  }

  const byCategory = new Map<string, ReplyTag[]>();
  for (const row of sources.catalogue) {
    const items = byCategory.get(row.category) ?? [];
    items.push({ label: row.tag_name, insert: tag(row.tag_name), description: row.description, kind: 'tag' });
    byCategory.set(row.category, items);
  }
  for (const [category, items] of byCategory) {
    groups.push({ key: `twitch:${category}`, title: `Twitch: ${category}`, items });
  }

  return groups.filter((g) => g.items.length > 0);
}

function listItems(slug: string): ReplyTag[] {
  return CHAT_LIST_SUFFIXES.map(({ suffix, info }) => ({
    label: LIST_LABELS[suffix] ?? suffix,
    insert: tag(`c:list:${slug}${suffix}`),
    description: info,
    kind: 'tag' as const,
  }));
}

/**
 * Groups whose title or items match every word of the query, keeping only the
 * matching items (a title match keeps the whole group). Case-insensitive,
 * searching the label, the description and the inserted text, so "ping",
 * "mention" and "from_user" all find the same item.
 */
export function filterReplyTags(groups: ReplyTagGroup[], query: string): ReplyTagGroup[] {
  const words = query.toLowerCase().split(/\s+/).filter(Boolean);
  if (words.length === 0) return groups;

  const matches = (text: string) => words.every((w) => text.includes(w));

  return groups
    .map((group) => {
      if (matches(group.title.toLowerCase())) return group;
      const items = group.items.filter((item) => matches(`${item.label} ${item.description} ${item.insert}`.toLowerCase()));
      return { ...group, items };
    })
    .filter((group) => group.items.length > 0);
}

export interface TextEdit {
  from: number;
  to: number;
  insert: string;
  /** Where the cursor goes after the edit, as an offset in the new document. */
  anchor: number;
}

const CLOSE = DSL.lexical.close.replace(/\\/g, '');
const OPEN = DSL.lexical.open.replace(/\\/g, '');

/**
 * The tag the cursor is in, or sits right after, on the same line: the
 * offset of its closing `]]]`. Null when the cursor is in plain text.
 */
function closerOfTagAt(doc: string, pos: number): number | null {
  const lineStart = doc.lastIndexOf('\n', pos - 1) + 1;
  const before = doc.slice(lineStart, pos);

  // Right after a tag: `[[[bot:from_user]]]|`
  if (before.endsWith(CLOSE) && before.lastIndexOf(OPEN) !== -1) {
    return pos - CLOSE.length;
  }

  // Inside a tag: an opener before the cursor with no closer after it.
  const open = before.lastIndexOf(OPEN);
  if (open === -1 || before.indexOf(CLOSE, open) !== -1) return null;

  const close = doc.indexOf(CLOSE, pos);
  const lineEnd = doc.indexOf('\n', pos);
  if (close === -1 || (lineEnd !== -1 && close > lineEnd)) return null;

  return close;
}

/**
 * The edit a menu click makes on the document, given the selection.
 *
 * A pipe goes into the tag at the cursor, just before its `]]]`, and after
 * any pipe the tag already has, so clicking "As a ping" right after
 * `[[[bot:from_user]]]` gives `[[[bot:from_user|mention]]]`. With no tag at
 * the cursor there is nothing to format, so the edit is null and the caller
 * says so. Everything else replaces the selection.
 */
export function editFor(item: ReplyTag, doc: string, from: number, to: number): TextEdit | null {
  if (item.kind === 'pipe') {
    const close = closerOfTagAt(doc, to);
    if (close === null) return null;

    // A fallback (` ?? x`) must stay last: a pipe goes before it.
    const tagStart = doc.lastIndexOf(OPEN, close);
    const body = doc.slice(tagStart, close);

    // Clicking "As a ping" twice must not give `|mention|mention`: a tag that
    // already carries this formatter (or a fallback) is left as it is.
    const name = item.insert.startsWith(' ??') ? ' ??' : item.insert.split(':')[0];
    if (body.includes(name)) return { from: to, to, insert: '', anchor: to };

    const fallback = body.indexOf(' ??');
    const at = item.insert.startsWith(' ??') || fallback === -1 ? close : tagStart + fallback;

    return { from: at, to: at, insert: item.insert, anchor: at + item.insert.length };
  }

  return { from, to, insert: item.insert, anchor: from + (item.cursor ?? item.insert.length) };
}

/**
 * Words that end in s after a number without being plurals of a noun.
 * "3 is" is not a plural to fix.
 */
const NOT_PLURALS = new Set(['is', 'was', 'has', 'does', 'this', 'yes', 'plus', 'minus', 'times', 'its', 'thus', 'less', 'bonus', 'status']);

const COUNT_THEN_WORD = /\[\[\[c:list:[a-zA-Z0-9_.\-]+:(?:count|mine|sum)[^\]]*\]\]\]\s+([A-Za-z]+s)(?![A-Za-z[])/g;

/**
 * Plural words that follow a list count with nothing to make them singular,
 * so the reply would say "1 apples" when the count is 1. Returns the words,
 * each once. A word followed straight by a tag (`apple[[[if:...]]]s`) is
 * already handled and never matches.
 */
export function unguardedPlurals(doc: string): string[] {
  const found = new Set<string>();
  for (const match of doc.matchAll(COUNT_THEN_WORD)) {
    const word = match[1];
    if (word.length > 2 && !NOT_PLURALS.has(word.toLowerCase())) found.add(word);
  }
  return [...found];
}
