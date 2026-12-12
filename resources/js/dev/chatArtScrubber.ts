/**
 * Chat Makes Art scrubber: the real renderer on fake stacks, for judging
 * formations by eye and measuring the cost of a frame. Development only, see
 * chatArtScrubber.html.
 */
import { fitToBudget, pointsLeft } from '../chatArt/budget';
import { EXIT_PRESETS, type ExitPreset } from '../chatArt/exits';
import { fakeStack, worstCaseStack } from '../chatArt/fakeStack';
import { FORMATION_CATALOGUE } from '../chatArt/formations';
import palettes from '../chatArt/palettes.json';
import { createArtRenderer, type ArtRenderer } from '../chatArt/renderer';
import { actAt, TIMELINE } from '../chatArt/timeline';
import type { ArtLook, ArtShape, BlendMode, SpinDirection, TriangleOrder } from '../chatArt/types';

const $ = <T extends HTMLElement>(id: string) => document.getElementById(id) as T;

const formationSelect = $<HTMLSelectElement>('formation');
const paletteSelect = $<HTMLSelectElement>('palette');
const scrub = $<HTMLInputElement>('scrub');
const playButton = $<HTMLButtonElement>('play');
const viewButton = $<HTMLButtonElement>('view');
const gallery = $<HTMLDivElement>('gallery');
const single = $<HTMLDivElement>('single');

for (const f of FORMATION_CATALOGUE) {
  const note = f.rarity === 'candidate' ? ' (candidate)' : f.rarity === 'rare' ? ` (rare, 1 in ${f.odds})` : '';
  formationSelect.add(new Option(f.name + note, f.id));
}
for (const p of palettes.palettes) paletteSelect.add(new Option(p.name, p.id));
scrub.max = String(TIMELINE.end);

// URL options, so a browser source in OBS can run a test without clicking:
// `seed=123` replays one round exactly (without it every visit rolls a new one),
// `formation=kaleidoscope`, `worst=1` for 20 shapes of 30 points,
// `batched=1` for batched drawing, `all=1` for all formations at once,
// `budget=200` for a point budget (the shape that goes over shrinks to fit).
const params = new URLSearchParams(location.search);
$<HTMLInputElement>('budget').value = String(Math.max(0, Number(params.get('budget')) || 0));
let seed = Number(params.get('seed')) || 1 + Math.floor(Math.random() * 1_000_000);
let shapes: ArtShape[] = [];
let worstCase = params.get('worst') === '1';
let showAll = params.get('all') === '1';
if (params.get('exit') && (EXIT_PRESETS as readonly string[]).includes(params.get('exit')!)) $<HTMLSelectElement>('exit').value = params.get('exit')!;
if (params.get('formation') && FORMATION_CATALOGUE.some((f) => f.id === params.get('formation'))) formationSelect.value = params.get('formation')!;
$<HTMLInputElement>('batched').checked = params.get('batched') === '1';
viewButton.setAttribute('aria-pressed', String(showAll));
if (showAll) viewButton.textContent = 'Show one formation';

interface View {
  canvas: HTMLCanvasElement;
  renderer: ArtRenderer;
}
let views: View[] = [];

const palette = () => palettes.palettes.find((p) => p.id === paletteSelect.value)!.colors;

function look(): ArtLook {
  return {
    blend: $<HTMLSelectElement>('blend').value as BlendMode,
    direction: $<HTMLSelectElement>('direction').value as SpinDirection,
    order: $<HTMLSelectElement>('order').value as TriangleOrder,
    speed: Number($<HTMLInputElement>('speed').value),
    exit: $<HTMLSelectElement>('exit').value as ExitPreset,
  };
}

function makeStack(): void {
  const size = Number($<HTMLInputElement>('size').value);
  const stack = worstCase ? worstCaseStack(palette().length) : fakeStack(seed, size, palette().length);
  shapes = fitToBudget(stack, budget());
}

const budget = () => Math.max(0, Number($<HTMLInputElement>('budget').value) || 0);

function labelFor(id: string): HTMLSpanElement {
  const tag = document.createElement('span');
  tag.className = 'tag mono';
  tag.textContent = FORMATION_CATALOGUE.find((f) => f.id === id)?.name ?? id;
  return tag;
}

function build(): void {
  const ids = showAll ? FORMATION_CATALOGUE.map((f) => f.id) : [formationSelect.value];
  gallery.replaceChildren();
  views = ids.map((formation) => {
    const canvas = showAll ? document.createElement('canvas') : $<HTMLCanvasElement>('canvas');
    if (showAll) {
      const stage = document.createElement('div');
      stage.className = 'stage';
      stage.append(canvas, labelFor(formation));
      gallery.append(stage);
    }
    return {
      canvas,
      renderer: createArtRenderer({ seed, shapes, palette: palette(), formation }, { batched: $<HTMLInputElement>('batched').checked }),
    };
  });
  gallery.hidden = !showAll;
  single.hidden = showAll;
}

function rebuild(): void {
  makeStack();
  build();
}

let playing = true;
let started = performance.now();
let current = 0;

function setPlaying(on: boolean): void {
  playing = on;
  playButton.textContent = on ? 'Pause' : 'Play';
  if (on) started = performance.now() - current;
}

playButton.onclick = () => {
  if (!playing && current >= TIMELINE.end) current = 0;
  setPlaying(!playing);
};
scrub.addEventListener('input', () => {
  current = Number(scrub.value);
  setPlaying(false);
});
viewButton.onclick = () => {
  showAll = !showAll;
  viewButton.setAttribute('aria-pressed', String(showAll));
  viewButton.textContent = showAll ? 'Show one formation' : 'Show all formations';
  build();
};
$<HTMLButtonElement>('random').onclick = () => {
  worstCase = false;
  seed = 1 + Math.floor(Math.random() * 1_000_000);
  rebuild();
  current = 0;
  setPlaying(true);
};
$<HTMLButtonElement>('worst').onclick = () => {
  worstCase = true;
  rebuild();
  current = 0;
  setPlaying(true);
};
formationSelect.onchange = build;
$<HTMLInputElement>('batched').onchange = build;
paletteSelect.onchange = rebuild;
$<HTMLInputElement>('budget').addEventListener('change', rebuild);
$<HTMLInputElement>('size').addEventListener('input', () => {
  $('sizeValue').textContent = $<HTMLInputElement>('size').value;
  worstCase = false;
  rebuild();
});
$<HTMLInputElement>('speed').addEventListener('input', () => {
  $('speedValue').textContent = Number($<HTMLInputElement>('speed').value).toFixed(1);
});

function fit(canvas: HTMLCanvasElement): { ctx: CanvasRenderingContext2D; width: number; height: number } {
  const dpr = Math.min(window.devicePixelRatio || 1, 2);
  const width = canvas.clientWidth;
  const height = canvas.clientHeight;
  if (canvas.width !== Math.round(width * dpr) || canvas.height !== Math.round(height * dpr)) {
    canvas.width = Math.round(width * dpr);
    canvas.height = Math.round(height * dpr);
  }
  const ctx = canvas.getContext('2d')!;
  ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
  return { ctx, width, height };
}

const ACT_NAMES = { spin: 'act 1, spin', split: 'act 2, split', fly: 'act 3, fly', hold: 'act 4, hold', exit: 'act 5, exit', done: 'round over' };

let frames = 0;
let fps = 0;
let drawMs = 0;
let worstDrawMs = 0;
let lastSecond = performance.now();

function loop(now: number): void {
  if (playing) {
    current = now - started;
    if (current >= TIMELINE.end) {
      if ($<HTMLInputElement>('loop').checked) {
        current = 0;
        started = now;
      } else {
        current = TIMELINE.end;
        setPlaying(false);
      }
    }
    scrub.value = String(current);
  }

  const before = performance.now();
  const currentLook = look();
  for (const view of views) {
    const { ctx, width, height } = fit(view.canvas);
    view.renderer.draw(ctx, current, currentLook, width, height);
  }
  const took = performance.now() - before;
  drawMs = drawMs * 0.9 + took * 0.1;
  worstDrawMs = Math.max(worstDrawMs, took);

  frames++;
  if (now - lastSecond >= 1000) {
    fps = Math.round((frames * 1000) / (now - lastSecond));
    frames = 0;
    lastSecond = now;
    const triangles = views[0]?.renderer.triangleCount ?? 0;
    const left = budget() > 0 ? ` (budget ${budget()}, ${pointsLeft(shapes, budget())} left)` : '';
    $('info').textContent =
      `${shapes.length} shapes, ${triangles} triangles${left} | seed ${seed} | ${fps} fps | draw ${drawMs.toFixed(1)} ms ` +
      `(worst ${worstDrawMs.toFixed(1)} ms) for ${views.length} canvas${views.length === 1 ? '' : 'es'}`;
    worstDrawMs = 0;
  }

  $('act').textContent = ACT_NAMES[actAt(current)];
  $('time').textContent = `${(current / 1000).toFixed(1)}s`;
  requestAnimationFrame(loop);
}

rebuild();
requestAnimationFrame(loop);
