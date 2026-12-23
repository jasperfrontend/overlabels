import { describe, expect, it } from 'vitest';
import { DEFAULT_STAGE_LOOK, parseLook } from './chatArtLook';
import { SAMPLE_CYCLE, sampleRound } from './chatArtSample';
import { applyArtUpdate, artFromPayload, EMPTY_ART, pointsLeftIn, toRound } from './chatArtState';
import { replaceChatArtTags, sourceUsesChatArt } from './chatArtTag';
import { FORMATION_CATALOGUE } from './formations';
import { stackShapes } from './renderer';

const serverRound = {
  state: 'collecting',
  number: 3,
  seed: 12345,
  palette: { id: 'neon', name: 'Neon', colors: ['#ff0000', '#00ff00', '#0000ff'] },
  shapes: [
    { points: 5, color: 2, opacity: 1, chatter: 'quietfox', at: 1000 },
    { points: 7, color: 1, opacity: 0.4, chatter: 'mossy', at: 1002 },
  ],
  formation: null,
  idleUntil: 1032,
  idleLeft: null,
  revealAt: null,
  cooldownUntil: null,
  rules: { maxStack: 10, budget: 200, idleSeconds: 30, command: 'shape' },
};

describe('the chat_art tag', () => {
  it('is found and swapped for one placeholder per occurrence', () => {
    expect(sourceUsesChatArt('<div>[[[chat_art]]]</div>')).toBe(true);
    expect(sourceUsesChatArt('<div>[[[chat_art|x]]]</div>')).toBe(false);
    expect(replaceChatArtTags('[[[chat_art]]][[[chat_art]]]').match(/data-chat-art/g)).toHaveLength(2);
  });
});

describe('the round from the server', () => {
  it('reads the render payload and measures the clock against it', () => {
    const state = artFromPayload({ server_now: 1010, ...serverRound }, 1000);
    expect(state.clockOffset).toBe(10);
    expect(state.round?.shapes).toHaveLength(2);
    expect(state.round?.rules.command).toBe('shape');
  });

  it('is empty when the payload has no chat_art, and never throws on junk', () => {
    expect(artFromPayload(null, 1)).toBe(EMPTY_ART);
    expect(artFromPayload({ server_now: 'x' }, 1)).toBe(EMPTY_ART);
    expect(toRound({ ...serverRound, state: 'dancing' })).toBeNull();
    expect(toRound({ ...serverRound, palette: { colors: [] } })).toBeNull();
    expect(toRound({ ...serverRound, shapes: [{ points: 'five' }, serverRound.shapes[0]] })?.shapes).toHaveLength(1);
  });

  it('replaces the whole round on a broadcast, and ignores a broadcast without one', () => {
    const state = artFromPayload({ server_now: 1000, ...serverRound }, 1000);
    const next = applyArtUpdate(state, { round: { ...serverRound, state: 'revealing', formation: 'vortex', revealAt: 1040 } });
    expect(next.round?.state).toBe('revealing');
    expect(next.clockOffset).toBe(0);
    expect(applyArtUpdate(state, { nope: true })).toBe(state);
  });

  it('counts the points left the way the server does', () => {
    expect(pointsLeftIn(toRound(serverRound)!)).toBe(188);
  });
});

describe('the stack before the reveal', () => {
  it("keeps a shape's look as more shapes arrive, so nothing jumps", () => {
    const round = { seed: 7, palette: ['#fff', '#000'], formation: '', shapes: [{ points: 5, color: 1, opacity: 1, chatter: 'a' }] };
    const one = stackShapes(round)[0];
    const two = stackShapes({ ...round, shapes: [...round.shapes, { points: 9, color: 2, opacity: 1, chatter: 'b' }] })[0];
    expect(two).toEqual(one);
  });
});

describe('the look', () => {
  it('reads the custom properties and falls back on anything unknown', () => {
    const props: Record<string, string> = { '--art-blend': 'screen', '--art-speed': '2', '--art-show-name': '0', '--art-order': 'sideways' };
    const look = parseLook((name) => props[name] ?? '');
    expect(look.art.blend).toBe('screen');
    expect(look.art.speed).toBe(2);
    expect(look.art.order).toBe(DEFAULT_STAGE_LOOK.art.order);
    expect(look.showName).toBe(false);
    expect(parseLook(() => '')).toEqual(DEFAULT_STAGE_LOOK);
  });
});

describe('the sample rounds', () => {
  it('build a stack, then reveal it, and give every released formation a turn and no candidate', () => {
    expect(sampleRound(0.1).state).toBe('collecting');
    expect(sampleRound(SAMPLE_CYCLE - 0.5).state).toBe('revealing');
    const released = FORMATION_CATALOGUE.filter((f) => f.rarity !== 'candidate').map((f) => f.id);
    const seen = new Set<string | null>();
    for (let i = 0; i < FORMATION_CATALOGUE.length; i++) seen.add(sampleRound(i * SAMPLE_CYCLE + SAMPLE_CYCLE - 0.5).formation);
    expect([...seen].sort()).toEqual(released.sort());
  });

  it('start from the first shape when a preview scene starts them, and fly into the formation it names', () => {
    const start = 5000.3;
    const first = sampleRound(start, { start, formation: 'heart' });
    expect(first.state).toBe('collecting');
    expect(first.shapes).toHaveLength(1);
    const late = sampleRound(start + SAMPLE_CYCLE - 0.5, { start, formation: 'heart' });
    expect(late.state).toBe('revealing');
    expect(late.formation).toBe('heart');
    expect(sampleRound(start + 2 * SAMPLE_CYCLE - 0.5, { start, formation: 'heart' }).formation).toBe('heart');
    // Every formation the designer names is one the renderer knows.
    const ids = FORMATION_CATALOGUE.map((f) => f.id);
    for (const id of ['sunflower', 'vortex', 'snowflake', 'heart']) expect(ids).toContain(id);
  });
});

describe('the rare line on the overlay', () => {
  it('is the sentence the bot posts (ChatArtFormations::announcement, pinned in ChatArtFormationTest)', async () => {
    const { rareLine } = await import('./chatArtStage');
    expect(rareLine('Heart', 60)).toBe("Chat just found the Heart! That's a 1 in 60 chance, well done!");
  });
});
