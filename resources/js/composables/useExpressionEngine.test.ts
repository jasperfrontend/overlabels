import { evaluate } from '@/lib/expression-engine/engine.mjs';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick, ref } from 'vue';
import { useExpressionEngine } from './useExpressionEngine';

// Count the evaluations useExpressionEngine asks for. The engine's own
// recursion calls its module-local `evaluate`, not this spy, so one count is
// one expression being re-run, however deep its formula is.
vi.mock('@/lib/expression-engine/engine.mjs', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/lib/expression-engine/engine.mjs')>();
  return { ...actual, evaluate: vi.fn(actual.evaluate) };
});

const evaluations = vi.mocked(evaluate);

/**
 * A 50-message chat window, as withChatSlots() projects it into the overlay's
 * data: about sixteen keys a message. Chat, tower blocks, checkin pins and
 * Lists all land in the same object the expressions read.
 */
function chatWindow(messages: number): Record<string, string> {
  const fields = [
    'author',
    'login',
    'text',
    'html',
    'color',
    'badges',
    'badge_images',
    'at',
    'id',
    'mod',
    'sub',
    'vip',
    'broadcaster',
    'first',
    'source_channel',
    'x',
  ];
  const slots: Record<string, string> = { 'chat.count': String(messages) };
  for (let i = 0; i < messages; i++) {
    for (const field of fields) slots[`chat.${i}.${field}`] = `${field} ${i}`;
  }
  return slots;
}

describe('useExpressionEngine: what a write to the overlay data re-runs', () => {
  let engine: ReturnType<typeof useExpressionEngine> | null = null;

  afterEach(() => {
    engine?.destroy();
    engine = null;
  });

  async function setUp() {
    const data = ref<Record<string, any>>({ 'c:score': '3', 'c:bonus': '2', 'c:label': 'Round', ...chatWindow(50) });
    engine = useExpressionEngine(data);
    engine.registerExpression('total', 'c.score + c.bonus');
    engine.registerExpression('doubled', 'c.score * 2');
    await nextTick();
    evaluations.mockClear();
    return data;
  }

  it('re-runs an expression when a key it names changes', async () => {
    const data = await setUp();

    data.value = { ...data.value, 'c:bonus': '10' };
    await nextTick();

    expect(data.value['c:total']).toBe('13');
    expect(data.value['c:doubled']).toBe('6');
  });

  // Every product writes the same `data` object, and every expression used to
  // read all of it (buildContext walks every key), so a chat flush, a timer
  // tick or a now_ms() frame re-ran every expression on the overlay whether or
  // not anything it reads had moved. Measured 2026-12-21: 2.0 ms of a 2.4 ms
  // write in Follower Bowling, and 38 fps once a chat window sat beside it.
  it('re-runs nothing when only keys no expression names change', async () => {
    const data = await setUp();

    data.value = { ...data.value, ...chatWindow(50), 'chat.0.text': 'a new message' };
    await nextTick();

    expect(evaluations).not.toHaveBeenCalled();
  });
});

// Re-running only on a change to what an expression read must never leave a
// stale value on screen. These are the reads that are easy to miss.
describe('useExpressionEngine: an expression still sees every change it depends on', () => {
  let engine: ReturnType<typeof useExpressionEngine> | null = null;

  afterEach(() => {
    engine?.destroy();
    engine = null;
  });

  function start(initial: Record<string, any>, expressions: Record<string, string>) {
    const data = ref<Record<string, any>>({ ...initial, ...chatWindow(5) });
    engine = useExpressionEngine(data);
    for (const [key, expression] of Object.entries(expressions)) engine.registerExpression(key, expression);
    return data;
  }

  async function write(data: ReturnType<typeof start>, patch: Record<string, any>) {
    data.value = { ...data.value, ...patch };
    await nextTick();
  }

  it('picks up a namespaced control that did not exist when it first ran', async () => {
    const data = start({}, { goal: 'c.kofi.donations_received >= 3' });
    await nextTick();
    expect(data.value['c:goal']).toBe('0');

    await write(data, { 'c:kofi:donations_received': '4' });

    expect(data.value['c:goal']).toBe('1');
  });

  // buildContext() lets nested `c:kofi:*` keys replace a `c:kofi` that holds
  // null, exactly as it does an absent one.
  it('picks up a namespaced control under a name that held null', async () => {
    const data = start({ 'c:kofi': null }, { goal: 'c.kofi.donations_received >= 3' });
    await nextTick();
    expect(data.value['c:goal']).toBe('0');

    await write(data, { 'c:kofi:donations_received': '4' });

    expect(data.value['c:goal']).toBe('1');
  });

  it('follows a key chosen at runtime to the new key', async () => {
    const data = start({ 'c:pick': 'a', 'c:a': '1', 'c:b': '2' }, { picked: 'c[c.pick]' });
    await nextTick();
    expect(data.value['c:picked']).toBe('1');

    await write(data, { 'c:pick': 'b' });
    expect(data.value['c:picked']).toBe('2');

    await write(data, { 'c:b': '7' });
    expect(data.value['c:picked']).toBe('7');
  });

  it('notices a key being removed', async () => {
    const data = start({ 'c:score': '3' }, { shown: 'c.score' });
    await nextTick();
    expect(data.value['c:shown']).toBe('3');

    const next = { ...data.value };
    delete next['c:score'];
    data.value = next;
    await nextTick();

    expect(data.value['c:shown']).toBe('');
  });

  it('puts its result back when something overwrites it', async () => {
    const data = start({ 'c:score': '3' }, { doubled: 'c.score * 2' });
    await nextTick();
    expect(data.value['c:doubled']).toBe('6');

    await write(data, { 'c:doubled': '99' });

    expect(data.value['c:doubled']).toBe('6');
  });

  it('reads Twitch values in the t namespace', async () => {
    const data = start({ 't:followers_total': '10' }, { doubled: 't.followers_total * 2' });
    await nextTick();

    await write(data, { 't:followers_total': '11' });

    expect(data.value['c:doubled']).toBe('22');
  });

  it('updates an expression that reads another expression', async () => {
    const data = start({ 'c:score': '3', 'c:bonus': '2' }, { total: 'c.score + c.bonus', shown: 'c.total * 10' });
    await nextTick();
    expect(data.value['c:shown']).toBe('50');

    await write(data, { 'c:bonus': '4' });
    await nextTick();

    expect(data.value['c:total']).toBe('7');
    expect(data.value['c:shown']).toBe('70');
  });
});
