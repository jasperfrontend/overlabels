/**
 * The Duck'n Quack pond: a three.js canvas inside the `[[[duck_pond]]]`
 * placeholder, plus a layer of name bubbles above the ducks. No background of
 * its own: just the ducks floating, over whatever is below it in OBS.
 *
 * A consumer, never a referee. It draws the ducks and balls the server sent
 * (duckPondState.ts) at the positions duckMotion.ts gives on the SERVER's clock,
 * so every pond open at once shows the same thing. It sends nothing.
 *
 * Three instanced meshes, one draw call each: the ducks (the 27 species are one
 * atlas texture, sampled with NearestFilter so the pixel art stays crisp; the
 * shader picks each instance's row from its species), the balls with their
 * trails, and the winner's confetti. Facing is a negative x scale.
 *
 * A pop arrives already decided. The ball is drawn on the path it describes,
 * with a short trail of fading pixel squares so chat can see where it went: a
 * lob arcs, a 0 degree pop goes straight up and comes down on the popper
 * wherever it waddled, a 90 degree pop flies flat. A miss lies splatted for a
 * moment. A hit duck blinks three times where it was hit, then drops to the
 * bottom in whole-pixel steps, old-pixel-game style (hitLook).
 *
 * The bubbles are HTML in the Pixel Code font (OFL, bundled in
 * public/fonts/pixel-code), animated with CSS: a quack bounces the name, the
 * quack dots and the pop squares out, springs QUACK! in letter by letter, holds
 * it for 3 seconds and plays the same back.
 *
 * Loaded as a lazy chunk: three.js only downloads when a template contains the
 * tag. The look is CSS custom properties on the placeholder, re-read twice a
 * second like the snow:
 *   --duck-scale         pixel size of one sprite pixel (default 3, so 96 x 60)
 *   --duck-bob           1 bobs the ducks up and down (default), 0 keeps them level
 *   --duck-bubble-bg     name bubble background (default #120c09)
 *   --duck-bubble-color  name bubble text (default #ffffff)
 *   --duck-font          name bubble font (default Pixel Code)
 *   --duck-highlight     the champion's marker ring (default #f472b6)
 *   --duck-pip-color     the pop squares under each name (default #facc15)
 *   --duck-ball          what they throw: snowball (default), egg, bauble, pepernoot
 */

import * as THREE from 'three';
import { BALL_SIZE, ballKind, type BallKind, BALLS, DEFAULT_BALL, paintBall } from './duckBalls';
import { designId, lookupDesign, lookupSheen } from './duckDesignStore';
import { duckAt } from './duckMotion';
import { paintSheenRow } from './duckPondSheen';
import type { BubbleSpan, PondDuck, PondPop, PondState } from './duckPondState';
import {
  ballAt,
  CONFETTI_SECONDS,
  confettiNow,
  diveDepth,
  EMPTY_POND,
  farewellText,
  hitLook,
  leaveLook,
  quackPhase,
  roundBanner,
  stackBubbles,
  stormCountdown,
  throwFacing,
  trackToPixels,
} from './duckPondState';
import { drawDuckAtlas, paintAtlasRow, SPECIES, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

export interface DuckPondInstance {
  setPond(state: PondState): void;
  destroy(): void;
}

const LOOK_INTERVAL_MS = 500;
const DEFAULT_SCALE = 3;
/** The bob: one step up and back every 1.6 s, like the sprite sheet. */
const BOB_PERIOD = 1.6;
/** Never draw more pop squares than this, whatever a magazine holds. */
const MAX_PIPS = 6;
const MAX_BALLS = 128;
/** Atlas rows for viewers' own ducks (Duck Designer) in one pond; more falls back to species. */
const CUSTOM_ROWS = 64;
/** A hailstone is drawn this many times a thrown ball's size, so it reads as a storm. */
const HAIL_SCALE = 2;
/** The trail behind a ball: this many squares, this far apart in time. */
const TRAIL_LENGTH = 6;
const TRAIL_SPACING = 0.035;
const CONFETTI_PIECES = 160;
const CONFETTI_COLORS = ['#facc15', '#f472b6', '#22d3ee', '#ffffff', '#4ade80', '#fb923c'];
const QUACK = 'QUACK!';

const DUCK_VERTEX = /* glsl */ `
  attribute float aSpecies;
  attribute float aAlpha;
  uniform float uRows;
  varying vec2 vUv;
  varying vec2 vLocal;
  varying float vAlpha;
  varying float vPhase;
  void main() {
    vAlpha = aAlpha;
    vLocal = uv;
    // Sheened ducks glint out of step with each other, by atlas row.
    vPhase = aSpecies * 0.7;
    // Atlas row 0 is the TOP of the canvas; with flipY the texture's v runs
    // bottom-up, so species s spans v from (rows-1-s)/rows to (rows-s)/rows.
    vUv = vec2(uv.x, (uv.y + (uRows - 1.0 - aSpecies)) / uRows);
    gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0);
  }
`;

const DUCK_FRAGMENT = /* glsl */ `
  uniform sampler2D uAtlas;
  uniform float uTime;
  varying vec2 vUv;
  varying vec2 vLocal;
  varying float vAlpha;
  varying float vPhase;
  void main() {
    vec4 c = texture2D(uAtlas, vUv);
    if (c.a < 0.5) discard;
    // 1 for a duck in play; less while a duck that is out swims off (leaveLook).
    float alpha = vAlpha;
    vec3 rgb = c.rgb;
    // A minted duck's calm sheen, marked in the atlas alpha (duckPondSheen.ts):
    // its border pulses slowly, and a soft glint crosses the duck.
    if (c.a < 0.75) {
      alpha *= 0.55 + 0.25 * sin(uTime * 2.0 + vPhase);
    } else if (c.a < 0.95) {
      vec2 px = floor(vec2(vLocal.x * 32.0, (1.0 - vLocal.y) * 20.0));
      float k = fract((uTime + vPhase) / 2.6) * 70.0 - 15.0;
      if (abs(px.x + px.y - k) < 1.2) rgb = mix(rgb, vec3(1.0), 0.5);
    }
    gl_FragColor = vec4(rgb, alpha);
  }
`;

// Each trail square is two instances, a dark one a pixel bigger behind a light
// one, so the trail reads over any background the way the outlined ball does.
const TRAIL_VERTEX = /* glsl */ `
  attribute float aAlpha;
  varying float vAlpha;
  varying vec3 vColor;
  void main() {
    vAlpha = aAlpha;
    vColor = vec3(1.0);
    #ifdef USE_INSTANCING_COLOR
      vColor = instanceColor;
    #endif
    gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0);
  }
`;

const TRAIL_FRAGMENT = /* glsl */ `
  varying float vAlpha;
  varying vec3 vColor;
  void main() {
    if (vAlpha <= 0.0) discard;
    gl_FragColor = vec4(vColor, vAlpha);
  }
`;
const TRAIL_OUTLINE = new THREE.Color('#120c09');

/**
 * The bubble's CSS, the font and the quack animation, added to the page once.
 * Every class is `ol-duck-*`, so nothing collides with a template's own CSS.
 */
const STYLE = `
@font-face { font-family: 'Pixel Code'; src: url('/fonts/pixel-code/PixelCode.woff2') format('woff2'); font-weight: 400; font-display: block; }
@font-face { font-family: 'Pixel Code'; src: url('/fonts/pixel-code/PixelCode-Bold.woff2') format('woff2'); font-weight: 700; font-display: block; }
.ol-duck-name { position: absolute; left: 0; top: 0; will-change: transform; pointer-events: none; }
.ol-duck-bubble { display: grid; place-items: center; padding: 3px 8px; background: var(--ol-duck-bg); color: var(--ol-duck-fg); font-family: var(--ol-duck-font); font-size: 13px; line-height: 1.25; white-space: nowrap; transform-origin: 50% 100%; }
.ol-duck-normal, .ol-duck-quack { grid-area: 1 / 1; display: flex; flex-direction: column; align-items: center; gap: 3px; }
.ol-duck-label { display: block; }
.ol-duck-quack { flex-direction: row; gap: 0; font-weight: 700; font-size: 15px; letter-spacing: 1px; visibility: hidden; }
.ol-duck-letter { display: inline-block; }
.ol-duck-row { display: flex; flex-direction: row; gap: 2px; height: 4px; align-items: center; }
.ol-duck-row:empty { display: none; }
.ol-duck-pip, .ol-duck-qdot { display: block; flex: none; }
.ol-duck-pip { width: 4px; height: 4px; background: var(--ol-duck-pip); }
.ol-duck-qdot { width: 3px; height: 3px; background: currentColor; opacity: 0.7; }
.ol-duck-name.is-fake .ol-duck-bubble { opacity: 0.85; outline: 1px dashed currentColor; outline-offset: -4px; }
.ol-duck-name.is-champion .ol-duck-bubble { outline: 2px solid var(--ol-duck-hl); outline-offset: 2px; }
.ol-duck-name.q-in .ol-duck-bubble, .ol-duck-name.q-hold .ol-duck-bubble { background: var(--ol-duck-fg); color: var(--ol-duck-bg); box-shadow: 0 0 0 2px var(--ol-duck-bg); }
.ol-duck-name.q-in .ol-duck-bubble { animation: ol-duck-squash 0.45s ease-out both; }
.ol-duck-name.q-in .ol-duck-normal > * { animation: ol-duck-away 0.3s cubic-bezier(0.5, -0.6, 0.7, 0.4) both; }
.ol-duck-name.q-in .ol-duck-normal > :nth-child(2) { animation-delay: 0.04s; }
.ol-duck-name.q-in .ol-duck-normal > :nth-child(3) { animation-delay: 0.08s; }
.ol-duck-name.q-in .ol-duck-quack, .ol-duck-name.q-hold .ol-duck-quack, .ol-duck-name.q-out .ol-duck-quack { visibility: inherit; }
.ol-duck-name.q-in .ol-duck-letter { animation: ol-duck-letter-in 0.38s cubic-bezier(0.3, 1.8, 0.5, 1) both; animation-delay: calc(0.12s + var(--i) * 0.04s); }
.ol-duck-name.q-hold .ol-duck-normal { visibility: hidden; }
.ol-duck-name.q-hold .ol-duck-bubble { animation: ol-duck-shake 0.5s steps(2) infinite; }
.ol-duck-name.q-hold .ol-duck-letter { animation: ol-duck-wave 0.6s ease-in-out infinite; animation-delay: calc(var(--i) * 0.07s); }
.ol-duck-name.q-out .ol-duck-bubble { animation: ol-duck-squash 0.45s ease-out both; }
.ol-duck-name.q-out .ol-duck-letter { animation: ol-duck-letter-out 0.28s ease-in both; animation-delay: calc(var(--i) * 0.03s); }
.ol-duck-name.q-out .ol-duck-normal > * { animation: ol-duck-back 0.35s cubic-bezier(0.3, 1.8, 0.5, 1) both; animation-delay: 0.12s; }
.ol-duck-bye { display: none; font-weight: 700; }
.ol-duck-name.is-leaving .ol-duck-bye { display: block; animation: ol-duck-letter-in 0.38s cubic-bezier(0.3, 1.8, 0.5, 1) both; }
.ol-duck-name.is-leaving .ol-duck-label, .ol-duck-name.is-leaving .ol-duck-row { display: none; }
.ol-duck-name.is-leaving .ol-duck-quack { visibility: hidden; }
.ol-duck-countdown { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); font-family: var(--ol-duck-font); font-weight: 700; line-height: 1; color: var(--ol-duck-fg); -webkit-text-stroke: 0.08em var(--ol-duck-bg); paint-order: stroke fill; visibility: hidden; }
.ol-duck-countdown.is-tick { animation: ol-duck-tick 0.45s cubic-bezier(0.3, 1.8, 0.5, 1) both; }
@keyframes ol-duck-tick { from { transform: translate(-50%, -50%) scale(1.6); opacity: 0; } to { transform: translate(-50%, -50%) scale(1); opacity: 1; } }
.ol-duck-round { position: absolute; top: 8px; left: 50%; transform: translateX(-50%); padding: 4px 14px; font-family: var(--ol-duck-font); font-weight: 700; font-size: 28px; line-height: 1.25; white-space: nowrap; background: var(--ol-duck-bg); color: var(--ol-duck-fg); }
.ol-duck-round.is-storm { font-size: 36px; }
@keyframes ol-duck-squash { 0% { transform: scale(1); } 30% { transform: scale(1.35, 0.7); } 60% { transform: scale(0.85, 1.2); } 100% { transform: scale(1); } }
@keyframes ol-duck-shake { 0% { transform: rotate(-3deg); } 100% { transform: rotate(3deg); } }
@keyframes ol-duck-away { to { transform: translateY(-12px) scale(0) rotate(-25deg); opacity: 0; } }
@keyframes ol-duck-back { from { transform: translateY(-12px) scale(0) rotate(25deg); opacity: 0; } to { transform: none; opacity: 1; } }
@keyframes ol-duck-letter-in { 0% { transform: translateY(-16px) scale(0) rotate(-30deg); opacity: 0; } 60% { transform: translateY(2px) scale(1.4); opacity: 1; } 100% { transform: none; opacity: 1; } }
@keyframes ol-duck-wave { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-3px) scale(1.15); } }
@keyframes ol-duck-letter-out { to { transform: translateY(-16px) scale(0) rotate(30deg); opacity: 0; } }
`;

function ensureStyle(): void {
  if (document.getElementById('ol-duck-pond-style')) return;
  const style = document.createElement('style');
  style.id = 'ol-duck-pond-style';
  style.textContent = STYLE;
  document.head.appendChild(style);
}

/** A repeatable 0..1 from a piece number and a seed, so every pond throws the same confetti. */
function hash01(i: number, seed: number): number {
  let h = Math.imul(i ^ 0x9e3779b9, 0x85ebca6b) ^ Math.imul(seed + 0x27d4eb2f, 0xc2b2ae35);
  h ^= h >>> 15;
  h = Math.imul(h, 0x2c1b3c6d);
  h ^= h >>> 12;
  return (h >>> 0) / 4294967296;
}

interface Look {
  scale: number;
  bob: boolean;
  bubbleBg: string;
  bubbleColor: string;
  font: string;
  highlight: string;
  pip: string;
  ball: BallKind;
}

function readLook(el: HTMLElement): Look {
  const style = getComputedStyle(el);
  const scale = Number.parseFloat(style.getPropertyValue('--duck-scale'));
  return {
    scale: Number.isFinite(scale) && scale > 0 ? Math.min(scale, 12) : DEFAULT_SCALE,
    bob: style.getPropertyValue('--duck-bob').trim() !== '0',
    bubbleBg: style.getPropertyValue('--duck-bubble-bg').trim() || '#120c09',
    bubbleColor: style.getPropertyValue('--duck-bubble-color').trim() || '#ffffff',
    font: style.getPropertyValue('--duck-font').trim() || "'Pixel Code', monospace",
    highlight: style.getPropertyValue('--duck-highlight').trim() || '#f472b6',
    pip: style.getPropertyValue('--duck-pip-color').trim() || '#facc15',
    ball: ballKind(style.getPropertyValue('--duck-ball')),
  };
}

interface Bubble {
  el: HTMLElement;
  name: HTMLElement;
  pips: HTMLElement;
  qdots: HTMLElement;
  /** The goodbye a leaving duck's tag says, and whether it is showing. */
  bye: HTMLElement;
  leaving: boolean;
  phase: 'none' | 'in' | 'hold' | 'out';
  champion: boolean;
  pipCount: number;
  qdotCount: number;
  /** The lane it was stacked into (stackBubbles) and how far up it is drawn right now, easing toward that lane. */
  lane: number;
  lift: number;
}

function squares(row: HTMLElement, count: number, className: string): void {
  row.replaceChildren(...Array.from({ length: count }, () => Object.assign(document.createElement('span'), { className })));
}

export function mountDuckPond(el: HTMLElement): DuckPondInstance {
  ensureStyle();
  if (getComputedStyle(el).position === 'static') el.style.position = 'relative';

  const renderer = new THREE.WebGLRenderer({ alpha: true, antialias: false, premultipliedAlpha: true });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.setClearColor(0x000000, 0);
  const canvas = renderer.domElement;
  Object.assign(canvas.style, { display: 'block', position: 'absolute', inset: '0', width: '100%', height: '100%' });
  el.appendChild(canvas);

  const names = document.createElement('div');
  Object.assign(names.style, { position: 'absolute', inset: '0', pointerEvents: 'none', overflow: 'hidden' });
  el.appendChild(names);

  const scene = new THREE.Scene();
  // Pixel coordinates, y up from the bottom of the pond.
  const camera = new THREE.OrthographicCamera(0, 1, 1, 0, -1, 1);
  let width = 1;
  let height = 1;

  // ── Ducks ──
  // The 27 species, then CUSTOM_ROWS empty rows for viewers' own ducks (Duck
  // Designer), allocated as their designs load. Fixed size on purpose: a
  // texture that changes size after upload has to be rebuilt.
  const atlasCanvas = drawDuckAtlas(CUSTOM_ROWS);
  const atlas = new THREE.CanvasTexture(atlasCanvas);
  atlas.magFilter = THREE.NearestFilter;
  atlas.minFilter = THREE.NearestFilter;
  atlas.generateMipmaps = false;
  // Raw sRGB in, raw sRGB out: the shader writes the sprite colours unconverted.
  atlas.colorSpace = THREE.NoColorSpace;

  const duckMaterial = new THREE.ShaderMaterial({
    vertexShader: DUCK_VERTEX,
    fragmentShader: DUCK_FRAGMENT,
    transparent: true,
    depthTest: false,
    depthWrite: false,
    side: THREE.DoubleSide, // a duck facing left is mirrored with a negative scale
    uniforms: { uAtlas: { value: atlas }, uRows: { value: SPECIES.length + CUSTOM_ROWS }, uTime: { value: 0 } },
  });
  const duckGeometry = new THREE.PlaneGeometry(SPRITE_WIDTH, SPRITE_HEIGHT);

  /** design public id -> its atlas row, once painted. */
  const designRows = new Map<string, number>();

  /**
   * The atlas row a duck draws from: its own design's row once that design
   * has loaded (painted on first use), else its random species, which is
   * also what a gone design or a full atlas falls back to.
   */
  function atlasRow(d: PondDuck): number {
    const id = designId(d.design);
    if (id === null) return d.species;
    const row = designRows.get(id);
    if (row !== undefined) return row;
    const design = lookupDesign(id);
    if (!design || designRows.size >= CUSTOM_ROWS) return d.species;
    const next = SPECIES.length + designRows.size;
    const sheen = lookupSheen(id);
    if (sheen) paintSheenRow(atlasCanvas, next, design, sheen.color);
    else paintAtlasRow(atlasCanvas, next, design);
    atlas.needsUpdate = true;
    designRows.set(id, next);
    return next;
  }

  let capacity = 0;
  let ducksMesh: THREE.InstancedMesh | null = null;
  let speciesAttr: THREE.InstancedBufferAttribute | null = null;
  let alphaAttr: THREE.InstancedBufferAttribute | null = null;

  function ensureCapacity(count: number): void {
    if (ducksMesh && count <= capacity) return;
    capacity = Math.max(64, capacity * 2, count);
    if (ducksMesh) {
      scene.remove(ducksMesh);
      ducksMesh.dispose();
    }
    speciesAttr = new THREE.InstancedBufferAttribute(new Float32Array(capacity), 1);
    duckGeometry.setAttribute('aSpecies', speciesAttr);
    alphaAttr = new THREE.InstancedBufferAttribute(new Float32Array(capacity).fill(1), 1);
    duckGeometry.setAttribute('aAlpha', alphaAttr);
    ducksMesh = new THREE.InstancedMesh(duckGeometry, duckMaterial, capacity);
    ducksMesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
    ducksMesh.frustumCulled = false;
    scene.add(ducksMesh);
  }

  // ── Balls and their trails ──
  const ballCanvas = document.createElement('canvas');
  paintBall(ballCanvas, DEFAULT_BALL);
  const ballTexture = new THREE.CanvasTexture(ballCanvas);
  ballTexture.magFilter = THREE.NearestFilter;
  ballTexture.minFilter = THREE.NearestFilter;
  ballTexture.generateMipmaps = false;
  ballTexture.colorSpace = THREE.SRGBColorSpace;
  const ballMaterial = new THREE.MeshBasicMaterial({ map: ballTexture, transparent: true, alphaTest: 0.5, depthTest: false, depthWrite: false });
  const ballGeometry = new THREE.PlaneGeometry(BALL_SIZE, BALL_SIZE);
  const ballsMesh = new THREE.InstancedMesh(ballGeometry, ballMaterial, MAX_BALLS);
  ballsMesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
  ballsMesh.frustumCulled = false;
  ballsMesh.renderOrder = 2;
  scene.add(ballsMesh);

  const trailCapacity = MAX_BALLS * TRAIL_LENGTH * 2;
  const trailGeometry = new THREE.PlaneGeometry(1, 1);
  const trailAlpha = new THREE.InstancedBufferAttribute(new Float32Array(trailCapacity), 1);
  trailGeometry.setAttribute('aAlpha', trailAlpha);
  const trailMaterial = new THREE.ShaderMaterial({
    vertexShader: TRAIL_VERTEX,
    fragmentShader: TRAIL_FRAGMENT,
    transparent: true,
    depthTest: false,
    depthWrite: false,
  });
  const trailMesh = new THREE.InstancedMesh(trailGeometry, trailMaterial, trailCapacity);
  // Even instances are the dark outline, odd ones the light square on top,
  // in the colour of the season's ball.
  const trailFill = new THREE.Color();
  function paintTrail(kind: BallKind): void {
    trailFill.set(BALLS[kind].trail);
    for (let i = 0; i < trailCapacity; i++) trailMesh.setColorAt(i, i % 2 === 0 ? TRAIL_OUTLINE : trailFill);
    if (trailMesh.instanceColor) trailMesh.instanceColor.needsUpdate = true;
  }
  paintTrail(DEFAULT_BALL);
  trailMesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
  trailMesh.frustumCulled = false;
  trailMesh.renderOrder = 1;
  scene.add(trailMesh);

  // ── Confetti ──
  const confettiGeometry = new THREE.PlaneGeometry(2, 3);
  const confettiMaterial = new THREE.MeshBasicMaterial({ depthTest: false, depthWrite: false, side: THREE.DoubleSide });
  const confettiMesh = new THREE.InstancedMesh(confettiGeometry, confettiMaterial, CONFETTI_PIECES);
  confettiMesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
  confettiMesh.frustumCulled = false;
  confettiMesh.renderOrder = 3;
  const swatch = new THREE.Color();
  for (let i = 0; i < CONFETTI_PIECES; i++) {
    confettiMesh.setColorAt(i, swatch.set(CONFETTI_COLORS[i % CONFETTI_COLORS.length]));
  }
  confettiMesh.count = 0;
  scene.add(confettiMesh);

  // ── Bubbles ──
  let state: PondState = EMPTY_POND;
  const bubbles = new Map<number, Bubble>();
  let look = readLook(el);
  let ball: BallKind = DEFAULT_BALL;

  /** Swap the sprite and the trail colour when the season's ball changes. */
  function applyBall(): void {
    if (look.ball === ball) return;
    ball = look.ball;
    paintBall(ballCanvas, ball);
    ballTexture.needsUpdate = true;
    paintTrail(ball);
  }
  applyBall();

  function applyLookVars(): void {
    names.style.setProperty('--ol-duck-bg', look.bubbleBg);
    names.style.setProperty('--ol-duck-fg', look.bubbleColor);
    names.style.setProperty('--ol-duck-font', look.font);
    names.style.setProperty('--ol-duck-hl', look.highlight);
    names.style.setProperty('--ol-duck-pip', look.pip);
  }
  applyLookVars();

  function syncBubbles(ducks: PondDuck[]): void {
    const live = new Set(ducks.map((d) => d.id));
    for (const [id, b] of bubbles) {
      if (!live.has(id)) {
        b.el.remove();
        bubbles.delete(id);
      }
    }
    for (const d of ducks) {
      let b = bubbles.get(d.id);
      if (!b) {
        const root = document.createElement('div');
        root.className = 'ol-duck-name';
        const bubble = document.createElement('div');
        bubble.className = 'ol-duck-bubble';
        const normal = document.createElement('div');
        normal.className = 'ol-duck-normal';
        const qdots = document.createElement('span');
        qdots.className = 'ol-duck-row ol-duck-qdots';
        const name = document.createElement('span');
        name.className = 'ol-duck-label';
        const pips = document.createElement('span');
        pips.className = 'ol-duck-row ol-duck-pips';
        const bye = document.createElement('span');
        bye.className = 'ol-duck-bye';
        normal.append(qdots, name, pips, bye);
        const quack = document.createElement('div');
        quack.className = 'ol-duck-quack';
        [...QUACK].forEach((ch, i) => {
          const letter = Object.assign(document.createElement('span'), { className: 'ol-duck-letter', textContent: ch });
          letter.style.setProperty('--i', String(i));
          quack.appendChild(letter);
        });
        bubble.append(normal, quack);
        root.appendChild(bubble);
        names.appendChild(root);
        b = { el: root, name, pips, qdots, bye, leaving: false, phase: 'none', champion: false, pipCount: -1, qdotCount: -1, lane: 0, lift: 0 };
        bubbles.set(d.id, b);
      }
      if (b.name.textContent !== d.name) b.name.textContent = d.name;
      b.el.classList.toggle('is-fake', d.fake === true);
      const pipCount = Math.max(0, Math.min(MAX_PIPS, d.pops));
      if (pipCount !== b.pipCount) {
        squares(b.pips, pipCount, 'ol-duck-pip');
        b.pipCount = pipCount;
      }
      const qdotCount = Math.max(0, d.quacksLeft);
      if (qdotCount !== b.qdotCount) {
        squares(b.qdots, qdotCount, 'ol-duck-qdot');
        b.qdotCount = qdotCount;
      }
    }
  }

  function applyLook(): void {
    look = readLook(el);
    applyLookVars();
    applyBall();
  }

  // The round line above the pond: countdown, round number, the winner.
  const banner = document.createElement('div');
  banner.className = 'ol-duck-round';
  names.appendChild(banner);

  // The freeze before a hailstorm: a big countdown in the middle of the pond.
  const countdown = document.createElement('div');
  countdown.className = 'ol-duck-countdown';
  names.appendChild(countdown);

  function resize(): void {
    width = Math.max(1, el.clientWidth);
    height = Math.max(1, el.clientHeight);
    countdown.style.fontSize = `${Math.round(Math.min(260, Math.max(72, height * 0.6)))}px`;
    renderer.setSize(width, height, false);
    camera.right = width;
    camera.top = height;
    camera.updateProjectionMatrix();
  }
  const observer = new ResizeObserver(resize);
  observer.observe(el);
  resize();

  const matrix = new THREE.Matrix4();
  const position = new THREE.Vector3();
  const scale = new THREE.Vector3();
  const rotation = new THREE.Quaternion();
  const zAxis = new THREE.Vector3(0, 0, 1);
  const hidden = new THREE.Matrix4().makeScale(0, 0, 0);

  /** A duck's on-screen centre at a server moment; a hit duck stops where the ball found it. */
  function duckPixelX(d: PondDuck, serverNow: number): { px: number; facing: 1 | -1 } {
    const at = d.hitAt !== null ? Math.min(serverNow, d.hitAt) : serverNow;
    const { x, facing } = duckAt(d, at);
    return { px: trackToPixels(x, width, look.scale), facing };
  }

  let raf = 0;
  let destroyed = false;
  let lastLook = 0;

  function drawDucks(serverNow: number): void {
    const ducks = state.ducks;
    ensureCapacity(ducks.length);
    const s = look.scale;
    const duckWidth = SPRITE_WIDTH * s;
    const duckHeight = SPRITE_HEIGHT * s;
    const restY = Math.round(duckHeight / 2);
    // A duck faces the way it just popped, for a moment, then back to waddling.
    const throwing = throwFacing(state.pops, serverNow);
    // Where each shown bubble would sit on its duck, before stacking.
    const placed: { bubble: Bubble; id: number; left: number; top: number; width: number; height: number }[] = [];

    for (let i = 0; i < ducks.length; i++) {
      const d = ducks[i];
      const bubble = bubbles.get(d.id);
      const hit = hitLook(d.hitAt, serverNow);
      const { px, facing } = duckPixelX(d, serverNow);
      const offScreen = px < -duckWidth || px > width + duckWidth; // swum off the edge
      // Its leave timer ran out: out of the round, fading as it swims off.
      const leaving = leaveLook(d, serverNow);

      if (offScreen || hit?.gone || hit?.visible === false || leaving?.gone) {
        ducksMesh!.setMatrixAt(i, hidden);
        if (bubble) bubble.el.style.visibility = 'hidden';
        continue;
      }
      alphaAttr!.setX(i, leaving ? leaving.alpha : 1);

      // A diving duck (a quack in a hailstorm) ducks under the bottom edge and
      // comes back up; its name stays at the surface so chat sees who dived.
      const dive = hit ? 0 : diveDepth(d, state.round, serverNow);
      // A two-step bob, offset per duck so the pond does not bob in unison.
      const bob = look.bob && !hit && dive === 0 && Math.sin(((serverNow + d.id * 0.37) / BOB_PERIOD) * Math.PI * 2) > 0 ? s : 0;
      // A hit duck drops below the bottom edge in whole sprite-pixel steps.
      const drop = Math.round((Math.max(hit?.drop ?? 0, dive) * (restY + duckHeight)) / s) * s;
      const centreY = Math.round(restY + bob - drop);
      const surfaceY = Math.round(restY + bob);

      position.set(px, centreY, 0);
      scale.set((throwing.get(d.id) ?? facing) * s, s, 1);
      rotation.identity();
      matrix.compose(position, rotation, scale);
      ducksMesh!.setMatrixAt(i, matrix);
      speciesAttr!.setX(i, atlasRow(d));

      if (bubble) {
        // A leaving duck's tag says goodbye for a moment, then goes.
        const sayingBye = leaving?.farewell === true;
        if (sayingBye !== bubble.leaving) {
          if (sayingBye) bubble.bye.textContent = farewellText(d);
          bubble.el.classList.toggle('is-leaving', sayingBye);
          bubble.leaving = sayingBye;
        }
        const tagShown = !hit && (!leaving || sayingBye);
        bubble.el.style.visibility = tagShown ? 'visible' : 'hidden';
        const phase = quackPhase(d, serverNow);
        const champion = state.round.championId === d.id;
        if (phase !== bubble.phase || champion !== bubble.champion) {
          bubble.el.classList.remove('q-in', 'q-hold', 'q-out');
          if (phase !== 'none') bubble.el.classList.add(`q-${phase}`);
          bubble.el.classList.toggle('is-champion', champion);
          bubble.phase = phase;
          bubble.champion = champion;
        }
        if (tagShown) {
          const w = bubble.el.offsetWidth;
          const h = bubble.el.offsetHeight;
          placed.push({ bubble, id: d.id, left: px - w / 2, top: height - (surfaceY + duckHeight / 2) - h - 6, width: w, height: h });
        }
      }
    }

    // Crossing ducks: stack their bubbles instead of printing one name over
    // the other, and ease each one toward its lane so nothing jumps.
    const spans: BubbleSpan[] = placed.map((p) => ({ id: p.id, left: p.left, right: p.left + p.width, lane: p.bubble.lane }));
    const lanes = stackBubbles(spans);
    for (const p of placed) {
      const lane = lanes.get(p.id) ?? 0;
      p.bubble.lane = lane;
      const target = lane * (p.height + 4);
      p.bubble.lift += (target - p.bubble.lift) * 0.2;
      if (Math.abs(target - p.bubble.lift) < 0.5) p.bubble.lift = target;
      p.bubble.el.style.transform = `translate(${p.left}px, ${Math.round(p.top - p.bubble.lift)}px)`;
    }
    ducksMesh!.count = ducks.length;
    ducksMesh!.instanceMatrix.needsUpdate = true;
    speciesAttr!.needsUpdate = true;
    alphaAttr!.needsUpdate = true;
  }

  function drawBalls(serverNow: number): void {
    const s = look.scale;
    const duckHeight = SPRITE_HEIGHT * s;
    // Launched from the top of the duck, landing back at that height.
    const launchY = Math.round(duckHeight / 2) + duckHeight * 0.35;
    const maxArc = Math.max(24, height - launchY - BALL_SIZE * s);
    const toPx = (x: number) => trackToPixels(x, width, s);
    const popperPx = (pop: PondPop, at: number): number | null => {
      if (pop.angle !== 0) return null;
      const popper = state.ducks.find((d) => d.id === pop.byId);
      return popper ? duckPixelX(popper, at).px : null;
    };

    let balls = 0;
    let trail = 0;
    for (const pop of state.pops) {
      if (balls >= MAX_BALLS) break;
      const ball = ballAt(pop, serverNow, toPx, launchY, maxArc, popperPx(pop, serverNow));
      if (!ball) continue;

      // A miss lies squashed where it landed. Hail is drawn bigger.
      const bs = pop.hail ? s * HAIL_SCALE : s;
      position.set(ball.px, ball.py, 0);
      scale.set(ball.landed ? bs * 1.6 : bs, ball.landed ? bs * 0.45 : bs, 1);
      rotation.identity();
      matrix.compose(position, rotation, scale);
      ballsMesh.setMatrixAt(balls++, matrix);

      // The trail: where the ball was a moment ago, fading and shrinking.
      if (ball.landed) continue;
      for (let k = 1; k <= TRAIL_LENGTH; k++) {
        const at = serverNow - k * TRAIL_SPACING;
        if (at < pop.poppedAt) break;
        const ghost = ballAt(pop, at, toPx, launchY, maxArc, popperPx(pop, at));
        if (!ghost) break;
        const size = Math.max(1, Math.round(4 - k * 0.5)) * (pop.hail ? s * HAIL_SCALE : s);
        const alpha = 0.75 * (1 - k / (TRAIL_LENGTH + 1));
        position.set(ghost.px, ghost.py, 0);
        // The outline: one sprite pixel bigger all round.
        scale.set(size + 2 * s, size + 2 * s, 1);
        matrix.compose(position, rotation, scale);
        trailMesh.setMatrixAt(trail, matrix);
        trailAlpha.setX(trail++, alpha);
        scale.set(size, size, 1);
        matrix.compose(position, rotation, scale);
        trailMesh.setMatrixAt(trail, matrix);
        trailAlpha.setX(trail++, alpha);
      }
    }
    ballsMesh.count = balls;
    ballsMesh.instanceMatrix.needsUpdate = true;
    trailMesh.count = trail;
    trailMesh.instanceMatrix.needsUpdate = true;
    trailAlpha.needsUpdate = true;
  }

  function drawConfetti(serverNow: number): void {
    const confetti = confettiNow(state, serverNow);
    if (confetti === null) {
      confettiMesh.count = 0;
      return;
    }
    const s = look.scale;
    const t = confetti.progress * CONFETTI_SECONDS; // seconds since the win or the mint
    const seed = confetti.seed;
    for (let i = 0; i < CONFETTI_PIECES; i++) {
      const x0 = hash01(i, seed) * width;
      const y0 = height + hash01(i + 1000, seed) * height * 0.6;
      const fall = (220 + hash01(i + 2000, seed) * 260) * t;
      const sway = Math.sin(t * (3 + hash01(i + 3000, seed) * 4) + i) * 18 * hash01(i + 4000, seed);
      const spin = t * (4 + hash01(i + 5000, seed) * 8) + i;
      position.set(Math.round(x0 + sway), Math.round(y0 - fall), 0);
      rotation.setFromAxisAngle(zAxis, spin);
      // Flutter: the piece turns edge-on and back as it falls.
      scale.set(s * Math.max(0.2, Math.abs(Math.cos(spin * 1.3))), s, 1);
      matrix.compose(position, rotation, scale);
      confettiMesh.setMatrixAt(i, matrix);
    }
    confettiMesh.count = CONFETTI_PIECES;
    confettiMesh.instanceMatrix.needsUpdate = true;
  }

  function frame(nowMs: number): void {
    if (destroyed) return;
    if (nowMs - lastLook >= LOOK_INTERVAL_MS) {
      lastLook = nowMs;
      applyLook();
    }

    const serverNow = Date.now() / 1000 + state.clockOffset;
    // Seconds, kept small: a float in the shader cannot hold Unix time to the millisecond.
    duckMaterial.uniforms.uTime.value = (nowMs / 1000) % 1300;
    drawDucks(serverNow);
    drawBalls(serverNow);
    drawConfetti(serverNow);

    const line = roundBanner(state.round, state.ducks, serverNow);
    banner.style.visibility = line === null ? 'hidden' : 'visible';
    if (line !== null && banner.textContent !== line) banner.textContent = line;
    // The hailstorm lines tell chat what to do, so they are the biggest.
    banner.classList.toggle('is-storm', state.round.state === 'live' && (state.round.stormAt ?? null) !== null);

    const left = stormCountdown(state.round, serverNow);
    countdown.style.visibility = left === null ? 'hidden' : 'visible';
    const digit = left === null ? '' : String(left);
    if (countdown.textContent !== digit) {
      countdown.textContent = digit;
      // Restart the pop-in on every new number.
      countdown.classList.remove('is-tick');
      if (left !== null) {
        void countdown.offsetWidth;
        countdown.classList.add('is-tick');
      }
    }

    renderer.render(scene, camera);
    raf = requestAnimationFrame(frame);
  }
  raf = requestAnimationFrame(frame);

  return {
    setPond(next: PondState): void {
      state = next;
      syncBubbles(next.ducks);
    },
    destroy(): void {
      destroyed = true;
      cancelAnimationFrame(raf);
      observer.disconnect();
      ducksMesh?.dispose();
      ballsMesh.dispose();
      trailMesh.dispose();
      confettiMesh.dispose();
      duckGeometry.dispose();
      ballGeometry.dispose();
      trailGeometry.dispose();
      confettiGeometry.dispose();
      duckMaterial.dispose();
      ballMaterial.dispose();
      trailMaterial.dispose();
      confettiMaterial.dispose();
      atlas.dispose();
      ballTexture.dispose();
      renderer.dispose();
      canvas.remove();
      names.remove();
    },
  };
}
