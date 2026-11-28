/**
 * The Duck'n Quack pond: a three.js canvas inside the `[[[duck_pond]]]`
 * placeholder, plus a layer of name bubbles above the ducks.
 *
 * A consumer, never a referee. It draws the ducks and balls the server sent
 * (duckPondState.ts) at the positions duckMotion.ts gives on the SERVER's clock,
 * so every pond open at once shows the same thing. It sends nothing.
 *
 * Every duck is one instance of a single InstancedMesh, so a full pond is one
 * draw call; the balls are a second one. The 27 species are one atlas texture
 * (duckSprites.ts), sampled with NearestFilter so the pixel art stays crisp; the
 * shader picks each instance's row from its species and fades a sinking duck.
 * Facing is a negative x scale.
 *
 * A pop arrives already decided. The ball is drawn on the path it describes: a
 * lob arcs from the popper's spot to the landing spot, a 0 degree pop goes
 * straight up and comes down on the popper wherever it waddled, a 90 degree pop
 * flies flat. A miss lies splatted for a moment; a hit duck stops, sinks and
 * fades from the moment the ball lands.
 *
 * Loaded as a lazy chunk: three.js only downloads when a template contains the
 * tag. The look is CSS custom properties on the placeholder, re-read twice a
 * second like the snow:
 *   --duck-scale         pixel size of one sprite pixel (default 3, so 96 x 60)
 *   --duck-bubble-bg     name bubble background (default #120c09)
 *   --duck-bubble-color  name bubble text (default #ffffff)
 *   --duck-font          name bubble font (default inherits the page's)
 *   --duck-highlight     the champion's marker ring (default #f472b6)
 */

import * as THREE from 'three';
import { duckAt } from './duckMotion';
import type { PondDuck, PondState } from './duckPondState';
import {
  ballHeight,
  EMPTY_POND,
  flightProgress,
  isQuacking,
  roundBanner,
  SINK_SECONDS,
  SPLAT_SECONDS,
  throwFacing,
  trackToPixels,
} from './duckPondState';
import { drawDuckAtlas, SPECIES, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

export interface DuckPondInstance {
  setPond(state: PondState): void;
  destroy(): void;
}

const LOOK_INTERVAL_MS = 500;
const DEFAULT_SCALE = 3;
/** The bob: one step up and back every 1.6 s, like the sprite sheet. */
const BOB_PERIOD = 1.6;
/** Never draw more pips than this, whatever a magazine holds. */
const MAX_PIPS = 6;
/** The ball sprite, in sprite pixels. */
const BALL_SIZE = 7;
const MAX_BALLS = 256;

const DUCK_VERTEX = /* glsl */ `
  attribute float aSpecies;
  attribute float aAlpha;
  uniform float uRows;
  varying vec2 vUv;
  varying float vAlpha;
  void main() {
    // Atlas row 0 is the TOP of the canvas; with flipY the texture's v runs
    // bottom-up, so species s spans v from (rows-1-s)/rows to (rows-s)/rows.
    vUv = vec2(uv.x, (uv.y + (uRows - 1.0 - aSpecies)) / uRows);
    vAlpha = aAlpha;
    gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0);
  }
`;

const DUCK_FRAGMENT = /* glsl */ `
  uniform sampler2D uAtlas;
  varying vec2 vUv;
  varying float vAlpha;
  void main() {
    vec4 c = texture2D(uAtlas, vUv);
    if (c.a < 0.5 || vAlpha <= 0.0) discard;
    gl_FragColor = vec4(c.rgb, vAlpha);
  }
`;

/** A snowball: a white pixel disc with a dark outline, the default season's ball. */
function drawBall(): HTMLCanvasElement {
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = BALL_SIZE;
  const ctx = canvas.getContext('2d');
  if (ctx) {
    const rows = ['..###..', '.#ooo#.', '#ooooo#', '#ooooo#', '#oooo.#', '.#ooo#.', '..###..'];
    rows.forEach((row, y) =>
      [...row].forEach((ch, x) => {
        if (ch === '.') return;
        ctx.fillStyle = ch === '#' ? '#120c09' : '#ffffff';
        ctx.fillRect(x, y, 1, 1);
      }),
    );
    ctx.fillStyle = '#c9dbe6';
    ctx.fillRect(4, 4, 1, 1);
  }
  return canvas;
}

interface Look {
  scale: number;
  bubbleBg: string;
  bubbleColor: string;
  font: string;
  highlight: string;
}

function readLook(el: HTMLElement): Look {
  const style = getComputedStyle(el);
  const scale = Number.parseFloat(style.getPropertyValue('--duck-scale'));
  return {
    scale: Number.isFinite(scale) && scale > 0 ? Math.min(scale, 12) : DEFAULT_SCALE,
    bubbleBg: style.getPropertyValue('--duck-bubble-bg').trim() || '#120c09',
    bubbleColor: style.getPropertyValue('--duck-bubble-color').trim() || '#ffffff',
    font: style.getPropertyValue('--duck-font').trim() || 'inherit',
    highlight: style.getPropertyValue('--duck-highlight').trim() || '#f472b6',
  };
}

interface Bubble {
  el: HTMLElement;
  name: HTMLElement;
  pips: HTMLElement;
  quacks: HTMLElement;
  quacking: boolean;
  champion: boolean;
}

export function mountDuckPond(el: HTMLElement): DuckPondInstance {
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
  const atlas = new THREE.CanvasTexture(drawDuckAtlas());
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
    uniforms: { uAtlas: { value: atlas }, uRows: { value: SPECIES.length } },
  });
  const duckGeometry = new THREE.PlaneGeometry(SPRITE_WIDTH, SPRITE_HEIGHT);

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
    alphaAttr = new THREE.InstancedBufferAttribute(new Float32Array(capacity), 1);
    duckGeometry.setAttribute('aSpecies', speciesAttr);
    duckGeometry.setAttribute('aAlpha', alphaAttr);
    ducksMesh = new THREE.InstancedMesh(duckGeometry, duckMaterial, capacity);
    ducksMesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
    ducksMesh.frustumCulled = false;
    scene.add(ducksMesh);
  }

  // ── Balls ──
  const ballTexture = new THREE.CanvasTexture(drawBall());
  ballTexture.magFilter = THREE.NearestFilter;
  ballTexture.minFilter = THREE.NearestFilter;
  ballTexture.generateMipmaps = false;
  ballTexture.colorSpace = THREE.SRGBColorSpace;
  const ballMaterial = new THREE.MeshBasicMaterial({ map: ballTexture, transparent: true, alphaTest: 0.5, depthTest: false, depthWrite: false });
  const ballGeometry = new THREE.PlaneGeometry(BALL_SIZE, BALL_SIZE);
  const ballsMesh = new THREE.InstancedMesh(ballGeometry, ballMaterial, MAX_BALLS);
  ballsMesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
  ballsMesh.frustumCulled = false;
  ballsMesh.renderOrder = 1;
  scene.add(ballsMesh);

  // ── Bubbles ──
  let state: PondState = EMPTY_POND;
  const bubbles = new Map<number, Bubble>();
  let look = readLook(el);

  /** A bubble's colours: dark with light text, flipped to light with dark text while it quacks. */
  function styleBubble(b: Bubble): void {
    Object.assign(b.el.style, {
      position: 'absolute',
      left: '0',
      top: '0',
      padding: '2px 8px',
      borderRadius: '6px',
      whiteSpace: 'nowrap',
      fontSize: '14px',
      lineHeight: '1.3',
      textAlign: 'center',
      background: b.quacking ? look.bubbleColor : look.bubbleBg,
      color: b.quacking ? look.bubbleBg : look.bubbleColor,
      fontFamily: look.font,
      // The champion's target marker: cosmetic only, it changes nothing.
      outline: b.champion ? `2px solid ${look.highlight}` : 'none',
      outlineOffset: '2px',
      willChange: 'transform',
    });
  }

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
        const quacks = document.createElement('span');
        quacks.className = 'ol-duck-quacks';
        Object.assign(quacks.style, { display: 'block', fontSize: '9px', letterSpacing: '3px', lineHeight: '1', opacity: '0.75' });
        const name = document.createElement('span');
        const pips = document.createElement('span');
        pips.className = 'ol-duck-pips';
        Object.assign(pips.style, { display: 'block', fontSize: '10px', letterSpacing: '2px', lineHeight: '1' });
        root.append(quacks, name, pips);
        names.appendChild(root);
        b = { el: root, name, pips, quacks, quacking: false, champion: false };
        styleBubble(b);
        bubbles.set(d.id, b);
      }
      const pips = '●'.repeat(Math.max(0, Math.min(MAX_PIPS, d.pops)));
      if (b.pips.textContent !== pips) b.pips.textContent = pips;
      const quacks = '•'.repeat(Math.max(0, d.quacksLeft));
      if (b.quacks.textContent !== quacks) b.quacks.textContent = quacks;
    }
  }

  function applyLook(): void {
    const next = readLook(el);
    const restyle =
      next.bubbleBg !== look.bubbleBg || next.bubbleColor !== look.bubbleColor || next.font !== look.font || next.highlight !== look.highlight;
    look = next;
    if (restyle) {
      for (const b of bubbles.values()) styleBubble(b);
      styleBanner();
    }
  }

  // The round line above the pond: countdown, round number, the winner.
  const banner = document.createElement('div');
  banner.className = 'ol-duck-round';
  function styleBanner(): void {
    Object.assign(banner.style, {
      position: 'absolute',
      top: '8px',
      left: '50%',
      transform: 'translateX(-50%)',
      padding: '4px 14px',
      borderRadius: '8px',
      fontSize: '18px',
      fontWeight: '700',
      whiteSpace: 'nowrap',
      background: look.bubbleBg,
      color: look.bubbleColor,
      fontFamily: look.font,
    });
  }
  styleBanner();
  names.appendChild(banner);

  function resize(): void {
    width = Math.max(1, el.clientWidth);
    height = Math.max(1, el.clientHeight);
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

  function frame(nowMs: number): void {
    if (destroyed) return;
    if (nowMs - lastLook >= LOOK_INTERVAL_MS) {
      lastLook = nowMs;
      applyLook();
    }

    const serverNow = Date.now() / 1000 + state.clockOffset;
    const ducks = state.ducks;
    ensureCapacity(ducks.length);
    const s = look.scale;
    const duckHeight = SPRITE_HEIGHT * s;
    const restY = Math.round(duckHeight / 2);

    // A duck faces the way it just popped, for a moment, then back to waddling.
    const throwing = throwFacing(state.pops, serverNow);

    for (let i = 0; i < ducks.length; i++) {
      const d = ducks[i];
      const bubble = bubbles.get(d.id);
      const sinking = d.hitAt !== null && serverNow >= d.hitAt;
      const sunk = sinking && serverNow >= d.hitAt! + SINK_SECONDS;
      if (sunk) {
        ducksMesh!.setMatrixAt(i, hidden);
        alphaAttr!.setX(i, 0);
        if (bubble) bubble.el.style.visibility = 'hidden';
        continue;
      }

      const { px, facing } = duckPixelX(d, serverNow);
      // Swum off the edge: nothing left to draw.
      const duckWidth = SPRITE_WIDTH * s;
      if (px < -duckWidth || px > width + duckWidth) {
        ducksMesh!.setMatrixAt(i, hidden);
        alphaAttr!.setX(i, 0);
        if (bubble) bubble.el.style.visibility = 'hidden';
        continue;
      }
      const sink = sinking ? (serverNow - d.hitAt!) / SINK_SECONDS : 0;
      // A two-step bob, offset per duck so the pond does not bob in unison.
      const bob = !sinking && Math.sin(((serverNow + d.id * 0.37) / BOB_PERIOD) * Math.PI * 2) > 0 ? s : 0;
      const centreY = Math.round(restY + bob - sink * duckHeight);

      position.set(px, centreY, 0);
      scale.set((throwing.get(d.id) ?? facing) * s, s, 1);
      matrix.compose(position, rotation, scale);
      ducksMesh!.setMatrixAt(i, matrix);
      speciesAttr!.setX(i, d.species);
      alphaAttr!.setX(i, 1 - sink);

      if (bubble) {
        bubble.el.style.visibility = sinking ? 'hidden' : 'visible';
        const quacking = isQuacking(d, serverNow);
        const champion = state.round.championId === d.id;
        if (quacking !== bubble.quacking || champion !== bubble.champion) {
          bubble.quacking = quacking;
          bubble.champion = champion;
          styleBubble(bubble);
        }
        const label = quacking ? 'QUACK!' : d.name;
        if (bubble.name.textContent !== label) bubble.name.textContent = label;
        const top = height - (centreY + duckHeight / 2) - bubble.el.offsetHeight - 4;
        bubble.el.style.transform = `translate(${px - bubble.el.offsetWidth / 2}px, ${top}px)`;
      }
    }

    const line = roundBanner(state.round, ducks, serverNow);
    banner.style.visibility = line === null ? 'hidden' : 'visible';
    if (line !== null && banner.textContent !== line) banner.textContent = line;
    ducksMesh!.count = ducks.length;
    ducksMesh!.instanceMatrix.needsUpdate = true;
    speciesAttr!.needsUpdate = true;
    alphaAttr!.needsUpdate = true;

    // Balls: launched from the top of the duck, landing back at that height.
    const launchY = restY + duckHeight * 0.35;
    const maxArc = Math.max(24, height - launchY - BALL_SIZE * s);
    let balls = 0;
    for (const pop of state.pops) {
      if (balls >= MAX_BALLS) break;
      const progress = flightProgress(pop, serverNow);
      if (progress < 0) continue;
      const landed = progress >= 1;
      if (landed && (pop.hitId !== null || serverNow >= pop.landsAt + SPLAT_SECONDS)) continue;

      let px: number;
      if (pop.angle === 0) {
        // Straight up, and down onto the popper wherever it waddled meanwhile.
        const popper = ducks.find((d) => d.id === pop.byId);
        px = popper ? duckPixelX(popper, serverNow).px : trackToPixels(pop.fromX, width, s);
      } else {
        px = Math.round(
          trackToPixels(pop.fromX, width, s) + (trackToPixels(pop.landX, width, s) - trackToPixels(pop.fromX, width, s)) * Math.min(1, progress),
        );
      }
      const py = Math.round(launchY + ballHeight(pop, progress, maxArc));
      position.set(px, py, 0);
      // A miss lies squashed where it landed.
      scale.set(landed ? s * 1.6 : s, landed ? s * 0.45 : s, 1);
      matrix.compose(position, rotation, scale);
      ballsMesh.setMatrixAt(balls++, matrix);
    }
    ballsMesh.count = balls;
    ballsMesh.instanceMatrix.needsUpdate = true;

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
      duckGeometry.dispose();
      ballGeometry.dispose();
      duckMaterial.dispose();
      ballMaterial.dispose();
      atlas.dispose();
      ballTexture.dispose();
      renderer.dispose();
      canvas.remove();
      names.remove();
    },
  };
}
