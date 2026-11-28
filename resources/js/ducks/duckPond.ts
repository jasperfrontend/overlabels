/**
 * The Duck'n Quack pond: a three.js canvas inside the `[[[duck_pond]]]`
 * placeholder, plus a layer of name bubbles above the ducks.
 *
 * A consumer, never a referee. It draws the ducks the server sent
 * (duckPondState.ts) at the positions duckMotion.ts gives on the SERVER's
 * clock, so every pond open at once shows the same thing. It sends nothing.
 *
 * Every duck is one instance of a single InstancedMesh, so a full pond is one
 * draw call. The 27 species are one atlas texture (duckSprites.ts), sampled
 * with NearestFilter so the pixel art stays crisp at any scale; the shader
 * picks each instance's row from its species. Facing is a negative x scale.
 *
 * Loaded as a lazy chunk: three.js only downloads when a template contains the
 * tag. The look is CSS custom properties on the placeholder, re-read twice a
 * second like the snow:
 *   --duck-scale         pixel size of one sprite pixel (default 3, so 96 x 60)
 *   --duck-bubble-bg     name bubble background (default #120c09)
 *   --duck-bubble-color  name bubble text (default #ffffff)
 *   --duck-font          name bubble font (default inherits the page's)
 */

import * as THREE from 'three';
import { duckAt } from './duckMotion';
import type { PondDuck, PondState } from './duckPondState';
import { trackToPixels } from './duckPondState';
import { drawDuckAtlas, SPECIES, SPRITE_HEIGHT, SPRITE_WIDTH } from './duckSprites';

export interface DuckPondInstance {
  setPond(state: PondState): void;
  destroy(): void;
}

const LOOK_INTERVAL_MS = 500;
const DEFAULT_SCALE = 3;
/** The bob: one step up and back every 1.6 s, like the sprite sheet. */
const BOB_PERIOD = 1.6;

const VERTEX = /* glsl */ `
  attribute float aSpecies;
  uniform float uRows;
  varying vec2 vUv;
  void main() {
    // Atlas row 0 is the TOP of the canvas; with flipY the texture's v runs
    // bottom-up, so species s spans v from (rows-1-s)/rows to (rows-s)/rows.
    vUv = vec2(uv.x, (uv.y + (uRows - 1.0 - aSpecies)) / uRows);
    gl_Position = projectionMatrix * modelViewMatrix * instanceMatrix * vec4(position, 1.0);
  }
`;

const FRAGMENT = /* glsl */ `
  uniform sampler2D uAtlas;
  varying vec2 vUv;
  void main() {
    vec4 c = texture2D(uAtlas, vUv);
    if (c.a < 0.5) discard;
    gl_FragColor = c;
  }
`;

interface Look {
  scale: number;
  bubbleBg: string;
  bubbleColor: string;
  font: string;
}

function readLook(el: HTMLElement): Look {
  const style = getComputedStyle(el);
  const scale = Number.parseFloat(style.getPropertyValue('--duck-scale'));
  return {
    scale: Number.isFinite(scale) && scale > 0 ? Math.min(scale, 12) : DEFAULT_SCALE,
    bubbleBg: style.getPropertyValue('--duck-bubble-bg').trim() || '#120c09',
    bubbleColor: style.getPropertyValue('--duck-bubble-color').trim() || '#ffffff',
    font: style.getPropertyValue('--duck-font').trim() || 'inherit',
  };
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

  const atlas = new THREE.CanvasTexture(drawDuckAtlas());
  atlas.magFilter = THREE.NearestFilter;
  atlas.minFilter = THREE.NearestFilter;
  atlas.generateMipmaps = false;
  // Raw sRGB in, raw sRGB out: the shader writes the sprite colours unconverted.
  atlas.colorSpace = THREE.NoColorSpace;

  const material = new THREE.ShaderMaterial({
    vertexShader: VERTEX,
    fragmentShader: FRAGMENT,
    transparent: true,
    depthTest: false,
    depthWrite: false,
    side: THREE.DoubleSide, // a duck facing left is mirrored with a negative scale
    uniforms: { uAtlas: { value: atlas }, uRows: { value: SPECIES.length } },
  });
  const geometry = new THREE.PlaneGeometry(SPRITE_WIDTH, SPRITE_HEIGHT);

  let capacity = 0;
  let mesh: THREE.InstancedMesh | null = null;
  let speciesAttr: THREE.InstancedBufferAttribute | null = null;

  function ensureCapacity(count: number): void {
    if (mesh && count <= capacity) return;
    capacity = Math.max(64, capacity * 2, count);
    if (mesh) {
      scene.remove(mesh);
      mesh.dispose();
    }
    speciesAttr = new THREE.InstancedBufferAttribute(new Float32Array(capacity), 1);
    geometry.setAttribute('aSpecies', speciesAttr);
    mesh = new THREE.InstancedMesh(geometry, material, capacity);
    mesh.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
    mesh.frustumCulled = false;
    scene.add(mesh);
  }

  let state: PondState = { clockOffset: 0, ducks: [] };
  const bubbles = new Map<number, HTMLElement>();
  let look = readLook(el);

  function styleBubble(b: HTMLElement): void {
    Object.assign(b.style, {
      position: 'absolute',
      left: '0',
      top: '0',
      padding: '2px 8px',
      borderRadius: '6px',
      whiteSpace: 'nowrap',
      fontSize: '14px',
      lineHeight: '1.3',
      background: look.bubbleBg,
      color: look.bubbleColor,
      fontFamily: look.font,
      willChange: 'transform',
    });
  }

  function syncBubbles(ducks: PondDuck[]): void {
    const live = new Set(ducks.map((d) => d.id));
    for (const [id, b] of bubbles) {
      if (!live.has(id)) {
        b.remove();
        bubbles.delete(id);
      }
    }
    for (const d of ducks) {
      let b = bubbles.get(d.id);
      if (!b) {
        b = document.createElement('div');
        b.className = 'ol-duck-name';
        styleBubble(b);
        names.appendChild(b);
        bubbles.set(d.id, b);
      }
      if (b.textContent !== d.name) b.textContent = d.name;
    }
  }

  function applyLook(): void {
    const next = readLook(el);
    const restyle = next.bubbleBg !== look.bubbleBg || next.bubbleColor !== look.bubbleColor || next.font !== look.font;
    look = next;
    if (restyle) for (const b of bubbles.values()) styleBubble(b);
  }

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

    for (let i = 0; i < ducks.length; i++) {
      const d = ducks[i];
      const { x, facing } = duckAt(d, serverNow);
      const px = trackToPixels(x, width, s);
      // A two-step bob, offset per duck so the pond does not bob in unison.
      const bob = Math.sin(((serverNow + d.id * 0.37) / BOB_PERIOD) * Math.PI * 2) > 0 ? s : 0;
      const centreY = Math.round(duckHeight / 2 + bob);

      position.set(px, centreY, 0);
      scale.set(facing * s, s, 1);
      matrix.compose(position, rotation, scale);
      mesh!.setMatrixAt(i, matrix);
      speciesAttr!.setX(i, d.species);

      const bubble = bubbles.get(d.id);
      if (bubble) {
        const top = height - (centreY + duckHeight / 2) - bubble.offsetHeight - 4;
        bubble.style.transform = `translate(${px - bubble.offsetWidth / 2}px, ${top}px)`;
      }
    }
    mesh!.count = ducks.length;
    mesh!.instanceMatrix.needsUpdate = true;
    speciesAttr!.needsUpdate = true;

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
      mesh?.dispose();
      geometry.dispose();
      material.dispose();
      atlas.dispose();
      renderer.dispose();
      canvas.remove();
      names.remove();
    },
  };
}
