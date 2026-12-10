import { describe, expect, it } from 'vitest';
import { plural } from './plural';
import { editFor, filterReplyTags, replyTagGroups, unguardedPlurals, type ReplyTag, type ReplyTagSources } from './replyTags';

const sources: ReplyTagSources = {
  listSlug: 'apple',
  lists: ['apple', 'queue'],
  controls: ['wins', 'kofi:total_received'],
  catalogue: [{ tag_name: 'followers_total', description: 'Total followers', category: 'Followers' }],
};

function item(groupKey: string, label: string): ReplyTag {
  const found = replyTagGroups(sources)
    .find((g) => g.key === groupKey)
    ?.items.find((i) => i.label.startsWith(label));
  if (!found) throw new Error(`no ${label} in ${groupKey}`);
  return found;
}

function apply(doc: string, pos: number, it: ReplyTag, to = pos): string | null {
  const edit = editFor(it, doc, pos, to);
  if (!edit) return null;
  return doc.slice(0, edit.from) + edit.insert + doc.slice(edit.to);
}

describe('replyTagGroups', () => {
  it('leads with who and what, then this list, and keeps the current list out of "other lists"', () => {
    const groups = replyTagGroups(sources);
    expect(groups.slice(0, 3).map((g) => g.key)).toEqual(['who', 'what', 'list']);
    expect(groups.find((g) => g.key === 'list')?.items.map((i) => i.insert)).toContain('[[[c:list:apple:mine]]]');
    const others = groups.find((g) => g.key === 'lists')?.items.map((i) => i.insert) ?? [];
    expect(others).toContain('[[[c:list:queue:count]]]');
    expect(others.some((i) => i.includes('c:list:apple'))).toBe(false);
  });

  it('pings with |mention, never a hardcoded @', () => {
    expect(item('who', 'Ping them').insert).toBe('[[[bot:from_user|mention]]]');
    const all = replyTagGroups(sources).flatMap((g) => g.items.map((i) => i.insert));
    expect(all.some((i) => i.includes('@['))).toBe(false);
  });

  it('offers controls by their tag identifier and Twitch tags by category', () => {
    const groups = replyTagGroups(sources);
    expect(groups.find((g) => g.key === 'controls')?.items.map((i) => i.insert)).toEqual(['[[[c:wins]]]', '[[[c:kofi:total_received]]]']);
    expect(groups.find((g) => g.key === 'twitch:Followers')?.items[0].insert).toBe('[[[followers_total]]]');
  });

  it('drops the list group outside a list, and the plural snippets fall back to a placeholder counter', () => {
    const groups = replyTagGroups({ ...sources, listSlug: null });
    expect(groups.some((g) => g.key === 'list')).toBe(false);
    const plurals = groups.find((g) => g.key === 'conditions')?.items.filter((i) => i.label.startsWith('Plural')) ?? [];
    expect(plurals[0].insert).toContain('c:my_counter');
  });

  it('every snippet is a well-formed block', () => {
    for (const s of replyTagGroups(sources).flatMap((g) => g.items.filter((i) => i.kind === 'snippet'))) {
      const opens = (s.insert.match(/\[\[\[if:/g) ?? []).length;
      const closes = (s.insert.match(/\[\[\[endif]]]/g) ?? []).length;
      expect(opens, s.label).toBe(closes);
    }
  });
});

describe('plural snippets', () => {
  it('reads 1 apple and 2 apples', () => {
    const s = item('conditions', 'Plural s');
    const doc = 'You have [[[c:list:apple:mine]]] apple';
    expect(apply(doc, doc.length, s)).toBe('You have [[[c:list:apple:mine]]] apple[[[if:c:list:apple:mine != 1]]]s[[[endif]]]');
  });

  it('swaps the whole word for entry and entries', () => {
    const s = item('conditions', 'Singular or plural');
    expect(s.insert).toBe('[[[if:c:list:apple:mine = 1]]]entry[[[else]]]entries[[[endif]]]');
  });
});

describe('filterReplyTags', () => {
  const groups = replyTagGroups(sources);

  it('finds an item by its label, its description or its tag text', () => {
    for (const query of ['ping', 'notifies', 'from_user|mention']) {
      const found = filterReplyTags(groups, query).flatMap((g) => g.items.map((i) => i.insert));
      expect(found, query).toContain('[[[bot:from_user|mention]]]');
    }
  });

  it('needs every word to match, and a title match keeps the whole group', () => {
    expect(filterReplyTags(groups, 'first word').flatMap((g) => g.items.map((i) => i.label))).toContain('First word they typed');
    expect(filterReplyTags(groups, 'zzz nothing matches')).toEqual([]);
    const who = filterReplyTags(groups, 'who typed').find((g) => g.key === 'who');
    expect(who?.items.length).toBe(groups.find((g) => g.key === 'who')?.items.length);
  });

  it('returns everything for an empty query', () => {
    expect(filterReplyTags(groups, '   ')).toBe(groups);
  });
});

describe('editFor', () => {
  const mention = item('format', 'As a ping');
  const fallback = item('format', 'Fallback');

  it('inserts a tag at the cursor and replaces a selection', () => {
    const who = item('who', 'Their name');
    expect(apply('Hi !', 3, who)).toBe('Hi [[[bot:from_user]]]!');
    expect(apply('Hi XYZ!', 3, who, 6)).toBe('Hi [[[bot:from_user]]]!');
  });

  it('puts a snippet cursor between the tags', () => {
    const s = item('conditions', 'Only when');
    const edit = editFor(s, '', 0, 0)!;
    expect(edit.insert.slice(0, edit.anchor)).toBe('[[[if:bot:args]]]');
  });

  it('adds a pipe to the tag the cursor is right after', () => {
    const doc = 'Hi [[[bot:from_user]]] there';
    expect(apply(doc, 'Hi [[[bot:from_user]]]'.length, mention)).toBe('Hi [[[bot:from_user|mention]]] there');
  });

  it('adds a pipe to the tag the cursor is inside', () => {
    const doc = 'Hi [[[bot:from_user]]]';
    expect(apply(doc, 'Hi [[[bot:fr'.length, mention)).toBe('Hi [[[bot:from_user|mention]]]');
  });

  it('keeps a fallback last', () => {
    const doc = '[[[bot:args.0 ?? you]]]';
    expect(apply(doc, doc.length, mention)).toBe('[[[bot:args.0|mention ?? you]]]');
    const bare = '[[[bot:args.0]]]';
    expect(apply(bare, bare.length, fallback)).toBe('[[[bot:args.0 ?? something]]]');
  });

  it('does not stack the same formatter or a second fallback', () => {
    const doc = 'hi [[[bot:from_user|mention]]]';
    expect(apply(doc, doc.length, mention)).toBe(doc);
    const withFallback = '[[[bot:args.0 ?? you]]]';
    expect(apply(withFallback, withFallback.length, fallback)).toBe(withFallback);
  });

  it('refuses a pipe when the cursor is in plain text', () => {
    expect(editFor(mention, 'Hi there', 3, 3)).toBeNull();
    expect(editFor(mention, '[[[a]]] then text', 12, 12)).toBeNull();
  });
});

describe('unguardedPlurals', () => {
  it('flags a plural noun straight after a list count', () => {
    expect(unguardedPlurals('You have eaten [[[c:list:apple:mine]]] apples today')).toEqual(['apples']);
    expect(unguardedPlurals('[[[c:list:queue:count]]] entries, [[[c:list:queue:count]]] entries')).toEqual(['entries']);
  });

  it('leaves a word that is already handled, and words that are not plurals', () => {
    expect(unguardedPlurals('[[[c:list:apple:mine]]] apple[[[if:c:list:apple:mine != 1]]]s[[[endif]]]')).toEqual([]);
    expect(unguardedPlurals('[[[c:list:apple:mine]]] is plenty')).toEqual([]);
    expect(unguardedPlurals('[[[c:wins]]] apples')).toEqual([]);
  });

  it('flags a plural after a list sum too', () => {
    expect(unguardedPlurals('[[[c:list:queue:sum]]] points')).toEqual(['points']);
  });

  it('skips a short word and a listed non-plural, each on its own rule', () => {
    expect(unguardedPlurals('[[[c:list:apple:mine]]] as well')).toEqual([]);
    expect(unguardedPlurals('[[[c:list:apple:count]]] times today')).toEqual([]);
  });

  it('does not flag the live !apple reply, which handles its plural', () => {
    const reply =
      '[[[bot:from_user|mention]]] an apple a day keeps the haters away 🍎🍏 You have eaten [[[c:list:apple:mine]]] apple[[[if:c:list:apple:mine != 1]]]s[[[endif]]] so far!';
    expect(unguardedPlurals(reply)).toEqual([]);
    expect(unguardedPlurals(reply.replace('apple[[[if:c:list:apple:mine != 1]]]s[[[endif]]]', 'apples'))).toEqual(['apples']);
  });
});

describe('plural', () => {
  it('never says 1 items', () => {
    expect(plural(1, 'tag')).toBe('1 tag');
    expect(plural(2, 'tag')).toBe('2 tags');
    expect(plural(0, 'entry', 'entries')).toBe('0 entries');
  });
});
