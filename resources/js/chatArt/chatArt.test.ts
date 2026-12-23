import { readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { fitToBudget, pointsLeft } from './budget';
import { EXIT_PRESETS, exitTriangle, fallY } from './exits';
import { fakeStack, worstCaseStack } from './fakeStack';
import { FORMATION_CATALOGUE, formationFor, FORMATIONS } from './formations';
import { fanHalfAngle, fanHeading, polygonVertex, TAU, triangleCorners, type Pose } from './geometry';
import palettes from './palettes.json';
import { deriveSeed, seededStream, unitHash } from './random';
import { createArtRenderer, type ArtCanvas } from './renderer';
import { actAt, TIMELINE } from './timeline';
import { DEFAULT_LOOK, type ArtRound } from './types';

const PALETTE = palettes.palettes[0].colors;

/** A canvas that writes down every call, so two frames can be compared exactly. */
class RecordingCanvas implements ArtCanvas {
  log: string[] = [];
  private style: ArtCanvas['fillStyle'] = '';
  private alpha = 1;
  private op: GlobalCompositeOperation = 'source-over';
  fills = 0;

  get fillStyle() {
    return this.style;
  }
  set fillStyle(v) {
    this.style = v;
    this.log.push(`style ${String(v)}`);
  }
  get globalAlpha() {
    return this.alpha;
  }
  set globalAlpha(v) {
    this.alpha = v;
    this.log.push(`alpha ${v.toFixed(6)}`);
  }
  get globalCompositeOperation() {
    return this.op;
  }
  set globalCompositeOperation(v) {
    this.op = v;
    this.log.push(`op ${v}`);
  }
  clearRect() {
    this.log.push('clear');
  }
  beginPath() {
    this.log.push('begin');
  }
  moveTo(x: number, y: number) {
    this.log.push(`m ${x.toFixed(4)} ${y.toFixed(4)}`);
  }
  lineTo(x: number, y: number) {
    this.log.push(`l ${x.toFixed(4)} ${y.toFixed(4)}`);
  }
  closePath() {
    this.log.push('close');
  }
  fill() {
    this.fills++;
    this.log.push('fill');
  }
}

function roundOf(seed: number, formation: string, size = 8): ArtRound {
  return { seed, formation, palette: PALETTE, shapes: fakeStack(seed, size, PALETTE.length) };
}

function frame(round: ArtRound, t: number): RecordingCanvas {
  const ctx = new RecordingCanvas();
  createArtRenderer(round).draw(ctx, t, DEFAULT_LOOK, 1280, 720);
  return ctx;
}

const isFinitePose = (p: Pose) => [p.x, p.y, p.angle, p.length].every(Number.isFinite) && p.length > 0;

describe('formation registry', () => {
  it('has a formation file for every catalogue entry and an entry for every file', () => {
    const catalogueIds = FORMATION_CATALOGUE.map((f) => f.id).sort();
    expect(Object.keys(FORMATIONS).sort()).toEqual(catalogueIds);

    const dir = fileURLToPath(new URL('./formations', import.meta.url));
    expect(readdirSync(dir).filter((f) => f.endsWith('.ts')).length).toBe(catalogueIds.length);
  });

  it('gives every entry a name, a known rarity, and odds exactly when it is rare', () => {
    expect(new Set(FORMATION_CATALOGUE.map((f) => f.id)).size).toBe(FORMATION_CATALOGUE.length);
    for (const f of FORMATION_CATALOGUE) {
      expect(f.name.trim()).not.toBe('');
      expect(['common', 'rare', 'candidate']).toContain(f.rarity);
      if (f.rarity === 'rare') expect(f.odds).toBeGreaterThan(1);
      else expect(f.odds).toBeUndefined();
    }
  });

  it('falls back to a drawable formation for an id this overlay does not know', () => {
    expect(formationFor('from_a_newer_server')).toBe(FORMATIONS[FORMATION_CATALOGUE[0].id]);
  });
});

describe.each(FORMATION_CATALOGUE.map((f) => f.id))('formation %s', (id) => {
  const formation = FORMATIONS[id];
  const center = { x: 640, y: 360 };
  const rand = (n: number) => unitHash(42, n);

  it.each([3, 4, 7, 12, 60, 241, 600])('places all %i triangles on finite poses inside the stage', (count) => {
    for (let j = 0; j < count; j++) {
      const start = { x: 600 + (j % 17) * 5, y: 340 + (j % 11) * 4, angle: j * 0.3, length: 180 };
      const pose = formation.target({ j, count, start, apex: TAU / 5, share: j / count, center, radius: 316, rand });
      expect(isFinitePose(pose), `triangle ${j} of ${count}`).toBe(true);
      expect(Math.hypot(pose.x - center.x, pose.y - center.y)).toBeLessThan(316 * 1.6);
    }
  });

  it('is pure: the same input gives the same pose, whatever was asked before', () => {
    const input = (j: number) => ({
      j,
      count: 50,
      start: { x: 700, y: 300, angle: 1, length: 150 },
      apex: TAU / 6,
      share: j / 50,
      center,
      radius: 300,
      rand,
    });
    const first = formation.target(input(17));
    for (let j = 0; j < 50; j++) formation.target(input(j));
    expect(formation.target(input(17))).toEqual(first);
  });

  it('returns finite mirror copies, if it has any', () => {
    for (const copy of formation.copies?.({ count: 40, rand }) ?? []) {
      expect(Number.isFinite(copy.rotate)).toBe(true);
    }
  });
});

describe('vortex', () => {
  it.each([7, 25, 64, 100, 241, 600])('never leaves a nearly empty outer ring (%i triangles)', (count) => {
    const center = { x: 0, y: 0 };
    const start = { x: 0, y: 0, angle: 0, length: 100 };
    const perRing = new Map<number, number>();
    for (let j = 0; j < count; j++) {
      const p = FORMATIONS.vortex.target({ j, count, start, apex: TAU / 5, share: j / count, center, radius: 300, rand: () => 0 });
      // Three decimals, not Math.round: floating-point noise can put one ring on both sides of a .5.
      const ring = Number(Math.hypot(p.x, p.y).toFixed(3));
      perRing.set(ring, (perRing.get(ring) ?? 0) + 1);
    }
    const sizes = [...perRing.entries()].sort((a, b) => a[0] - b[0]).map(([, n]) => n);
    for (let i = 1; i < sizes.length; i++) expect(sizes[i]).toBeGreaterThanOrEqual(sizes[i - 1]);
  });
});

describe('point budget', () => {
  const shape = (points: number) => ({ points, color: 1, opacity: 1, chatter: `c${points}` });

  it('spends points in chat order and shrinks the shape that goes over to what is left', () => {
    const fitted = fitToBudget([shape(30), shape(30), shape(30), shape(30)], 100);
    expect(fitted.map((s) => s.points)).toEqual([30, 30, 30, 10]);
    expect(pointsLeft(fitted, 100)).toBe(0);
  });

  it('is full once fewer than three points are left', () => {
    expect(fitToBudget([shape(30), shape(29), shape(5)], 61).map((s) => s.points)).toEqual([30, 29]);
    expect(fitToBudget([shape(30), shape(28), shape(5)], 61).map((s) => s.points)).toEqual([30, 28, 3]);
  });

  it('changes nothing without a budget or under it', () => {
    const stack = [shape(5), shape(8)];
    expect(fitToBudget(stack, 0)).toBe(stack);
    expect(fitToBudget(stack, 200)).toEqual(stack);
    expect(pointsLeft(stack, 200)).toBe(187);
  });
});

describe('fan triangulation', () => {
  it.each([3, 5, 8, 30])('reproduces the %i-gon exactly: triangle k spans vertex k to vertex k + 1', (points) => {
    const rotation = 0.7;
    for (let k = 0; k < points; k++) {
      const [tip, b1, b2] = triangleCorners({ x: 100, y: 50, angle: fanHeading(points, k, rotation), length: 40 }, fanHalfAngle(points));
      const v1 = polygonVertex(100, 50, 40, points, k, rotation);
      const v2 = polygonVertex(100, 50, 40, points, (k + 1) % points, rotation);
      expect(tip).toEqual({ x: 100, y: 50 });
      expect(b1.x).toBeCloseTo(v1.x, 9);
      expect(b1.y).toBeCloseTo(v1.y, 9);
      expect(b2.x).toBeCloseTo(v2.x, 9);
      expect(b2.y).toBeCloseTo(v2.y, 9);
    }
  });
});

describe('timeline', () => {
  it('runs the five acts in order', () => {
    const marks = [0, TIMELINE.scatterEnd, TIMELINE.splitStart, TIMELINE.flyStart, TIMELINE.holdStart, TIMELINE.exitStart, TIMELINE.end];
    expect([...marks].sort((a, b) => a - b)).toEqual(marks);
    expect(['spin', 'split', 'fly', 'hold', 'exit', 'done'].map((_, i) => actAt([1, 3000, 4800, 6800, 13000, 14500][i]))).toEqual([
      'spin',
      'split',
      'fly',
      'hold',
      'exit',
      'done',
    ]);
  });
});

describe('the split act', () => {
  it('pulls the triangles apart, then holds them apart while they circle', () => {
    const round: ArtRound = { seed: 5, formation: 'bloom', palette: PALETTE, shapes: [{ points: 6, color: 1, opacity: 1, chatter: 'a' }] };
    // Each triangle's first corner is its tip; how far the tips sit from their shared middle is the gap.
    const tips = (t: number) =>
      frame(round, t)
        .log.filter((l) => l.startsWith('m '))
        .map((l) => l.split(' ').slice(1).map(Number));
    const spread = (points: number[][]) => {
      const x = points.reduce((sum, p) => sum + p[0], 0) / points.length;
      const y = points.reduce((sum, p) => sum + p[1], 0) / points.length;
      return Math.hypot(points[0][0] - x, points[0][1] - y);
    };

    const apart = tips(TIMELINE.splitEnd);
    const later = tips(TIMELINE.flyStart - 1);
    expect(TIMELINE.flyStart - TIMELINE.splitEnd).toBe(1000);
    expect(spread(tips(TIMELINE.splitStart + 100))).toBeLessThan(spread(apart));
    expect(spread(later)).toBeCloseTo(spread(apart), 2);
    expect(later).not.toEqual(apart);
  });
});

describe('seeded randomness', () => {
  it('gives the same stream for the same seed and a different one for another', () => {
    const a = seededStream(7);
    const b = seededStream(7);
    const c = seededStream(8);
    const first = [a(), a(), a()];
    expect([b(), b(), b()]).toEqual(first);
    expect([c(), c(), c()]).not.toEqual(first);
    expect(deriveSeed(7, 'shapes')).not.toBe(deriveSeed(7, 'triangles'));
  });

  it('stays in [0, 1)', () => {
    const roll = seededStream(123);
    for (let i = 0; i < 1000; i++) {
      const v = roll();
      const h = unitHash(i, i * 3);
      expect(v >= 0 && v < 1 && h >= 0 && h < 1).toBe(true);
    }
  });
});

describe('fake stacks', () => {
  it('stay inside the rules of the command', () => {
    for (const s of [...fakeStack(99, 20, 7), ...worstCaseStack(7)]) {
      expect(s.points).toBeGreaterThanOrEqual(3);
      expect(s.points).toBeLessThanOrEqual(30);
      expect(s.color).toBeGreaterThanOrEqual(1);
      expect(s.color).toBeLessThanOrEqual(7);
      expect(s.opacity).toBeGreaterThanOrEqual(0.05);
      expect(s.opacity).toBeLessThanOrEqual(1);
    }
  });
});

describe('renderer', () => {
  const moments = [0, 400, 2000, 3400, 4500, 6000, 9000, 12800, 13499];

  it.each(FORMATION_CATALOGUE.map((f) => f.id))('draws the same frame for the same round and time (%s)', (id) => {
    for (const t of moments) {
      expect(frame(roundOf(5, id), t).log).toEqual(frame(roundOf(5, id), t).log);
    }
  });

  it('draws any moment without having drawn the ones before it', () => {
    const renderer = createArtRenderer(roundOf(11, 'sunflower'));
    const scrubbed = new RecordingCanvas();
    for (const t of [9000, 100, 13000, 4000]) renderer.draw(scrubbed, t, DEFAULT_LOOK, 1280, 720);
    const scrubbedLast = scrubbed.log.slice(scrubbed.log.lastIndexOf('clear'));
    expect(scrubbedLast).toEqual(frame(roundOf(11, 'sunflower'), 4000).log);
  });

  it('draws a different picture for a different seed', () => {
    expect(frame(roundOf(5, 'kaleidoscope'), 9000).log).not.toEqual(frame(roundOf(6, 'kaleidoscope'), 9000).log);
  });

  it('batched, draws exactly the same triangles in a handful of fills, the same way every time', () => {
    const round = roundOf(3, 'kaleidoscope', 12);
    const draw = (batched: boolean) => {
      const ctx = new RecordingCanvas();
      createArtRenderer(round, { batched }).draw(ctx, 9000, DEFAULT_LOOK, 1280, 720);
      return ctx;
    };
    const moves = (ctx: RecordingCanvas) => ctx.log.filter((l) => l.startsWith('m ')).sort();
    const one = draw(false);
    const batched = draw(true);

    expect(moves(batched)).toEqual(moves(one));
    expect(batched.fills).toBeLessThan(one.fills / 20);
    expect(draw(true).log).toEqual(batched.log);
  });

  it('draws whole polygons in act 1 and one fill per triangle after it', () => {
    const round = roundOf(3, 'sunflower', 5);
    const triangles = round.shapes.reduce((sum, s) => sum + s.points, 0);
    expect(frame(round, 1000).fills).toBe(5);
    expect(frame(round, 3400).fills).toBe(triangles);
    expect(frame(round, 9000).fills).toBe(triangles);
  });

  it('draws the mirror copies of a formation that has them', () => {
    const round = roundOf(3, 'kaleidoscope', 5);
    const triangles = round.shapes.reduce((sum, s) => sum + s.points, 0);
    const mirrors = (FORMATIONS.kaleidoscope.copies?.({ count: triangles, rand: () => 0 }) ?? []).length + 1;
    expect(frame(round, 9000).fills % triangles).toBe(0);
    expect(frame(round, 9000).fills / triangles).toBeGreaterThanOrEqual(6);
    expect(mirrors).toBeGreaterThanOrEqual(6);
  });

  it('draws nothing once the round is over, and nothing for an empty stack', () => {
    expect(frame(roundOf(3, 'bloom'), TIMELINE.end).fills).toBe(0);
    expect(frame({ seed: 1, formation: 'bloom', palette: PALETTE, shapes: [] }, 6000).fills).toBe(0);
  });

  it('survives a color number outside the palette and an unknown formation', () => {
    const round: ArtRound = { seed: 2, formation: 'nope', palette: PALETTE, shapes: [{ points: 5, color: 99, opacity: 1, chatter: 'a' }] };
    expect(frame(round, 9000).fills).toBe(5);
    expect(frame(round, 9000).log.some((l) => l.startsWith('l NaN'))).toBe(false);
  });
});

describe('exit presets', () => {
  const stage = { center: { x: 640, y: 360 }, width: 1280, height: 720 };
  const corners = [
    { x: 700, y: 300 },
    { x: 760, y: 320 },
    { x: 720, y: 380 },
  ];
  const piece = { wobble: 0.4, kick: 0.7 };

  function framed(round: ArtRound, t: number, exit: (typeof EXIT_PRESETS)[number]): string[] {
    const ctx = new RecordingCanvas();
    createArtRenderer(round).draw(ctx, t, { ...DEFAULT_LOOK, exit }, 1280, 720);
    return ctx.log;
  }

  it('every preset starts in place and is gone by the end of the fixed window', () => {
    for (const preset of EXIT_PRESETS) {
      const start = exitTriangle(preset, corners, 0, piece, stage);
      expect(start.alpha, preset).toBe(1);
      start.corners.forEach((p, i) => {
        expect(p.x, preset).toBeCloseTo(corners[i].x, 6);
        expect(p.y, preset).toBeCloseTo(corners[i].y, 6);
      });
      expect(exitTriangle(preset, corners, 1, piece, stage).alpha, preset).toBeLessThanOrEqual(0);
    }
  });

  it('changes nothing before act 5, and does change it after', () => {
    const round = roundOf(41, 'kaleidoscope');
    for (const preset of EXIT_PRESETS) {
      expect(framed(round, TIMELINE.exitStart - 1, preset)).toEqual(framed(round, TIMELINE.exitStart - 1, 'fall_apart'));
    }
    const mid = TIMELINE.exitStart + 600;
    const drawn = EXIT_PRESETS.map((preset) => framed(round, mid, preset).join('|'));
    expect(new Set(drawn).size).toBe(EXIT_PRESETS.length);
  });

  it('nothing draws no triangle once the exit starts', () => {
    const log = framed(roundOf(41, 'bloom'), TIMELINE.exitStart + 1, 'nothing');
    expect(log.filter((l) => l === 'fill')).toHaveLength(0);
  });

  it('gravity drops, bounces once and never goes through the floor', () => {
    const floor = 700;
    let landed = false;
    for (let t = 0; t <= 1.5; t += 0.01) {
      const y = fallY(300, -150, 2600, floor, t);
      expect(y).toBeLessThanOrEqual(floor + 1e-9);
      if (y > floor - 0.5) landed = true;
    }
    expect(landed).toBe(true);
    expect(fallY(300, -150, 2600, floor, 0.05)).toBeLessThan(300);
    expect(fallY(800, 0, 2600, floor, 0.2)).toBe(floor);
  });

  it('gravity sends a mirrored copy down too', () => {
    const top = exitTriangle('gravity', corners, 0.5, piece, stage);
    const flipped = corners.map((p) => ({ x: p.x, y: 2 * stage.center.y - p.y }));
    const copy = exitTriangle('gravity', flipped, 0.5, piece, stage);
    const middle = (c: { y: number }[]) => (c[0].y + c[1].y + c[2].y) / 3;
    expect(middle(top.corners)).toBeGreaterThan(middle(corners));
    expect(middle(copy.corners)).toBeGreaterThan(middle(flipped));
  });
});
