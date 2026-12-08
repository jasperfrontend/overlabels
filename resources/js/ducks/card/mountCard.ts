/**
 * The minted duck card (Part D, E5), ported from the card prototype: raw WebGL2 (WebGL1 fallback, the flat art if neither), one
 * canvas at the screen's real pixel size holding the card as a real 3D object
 * (face, edge, back, soft shadow), the duck as raised pixel blocks.
 *
 * Never CSS 3D transforms for the card, and never a canvas drawn larger than
 * it is shown: both were tried in the prototype and broke in Firefox.
 *
 * Light rules (Jasper): nothing animates on its own except the slow turn; one
 * lamp, upper left in front, decides where the foil and the white shine are
 * strongest.
 *
 * mountCard() draws one card on a canvas it is handed, from data it is handed:
 * the card page on the site (mintedCard.ts) and the Overlabels extension panel
 * (XP6) both mount it, so there is one card.
 */
import { designPixels, type DuckDesign, speciesByKey } from '@/ducks/duckSprites';
import { type CardFace, drawCard, drawDuckShadow } from './cardArt';
import { buildCardGeometry, buildDuckBlocks, CARD_H, CARD_W, type CardGeometry, DUCK_PX, type Motion, rgb, rotation, settle } from './cardGeometry';

/** What the duck wears (DuckSheens::worn): a foil pattern, by its index in FS_FACE, and its border colour. */
export interface Sheen {
  name: string;
  pattern: number;
  color: string;
}

export interface CardData {
  number: number;
  design: DuckDesign;
  designedBy: string;
  mintedAt: string | null;
  sheen: Sheen | null;
}

/** The server always sends a minted duck's sheen; this only covers a malformed page. */
const PLAIN: Sheen = { name: 'Smooth', pattern: 0, color: '#46e0f0' };

const PROJECT = `
uniform mat3 u_rot; uniform float u_D; uniform vec2 u_half; uniform float u_side; uniform float u_back;
// u_side -1 draws the same thing on the back: turned half a turn around the card's upright
// axis (x and z flip) and moved to the back of the card (u_back = its thickness).
vec4 project(vec3 local) {
  vec3 l = vec3(local.x * u_side, local.y, local.z * u_side - u_back);
  vec3 p = u_rot * l; float w = u_D - p.z;
  return vec4(p.x * u_D / u_half.x, p.y * u_D / u_half.y, -p.z / 2000.0 * w, w);
}`;
const VS_FACE = `attribute vec3 a_pos; attribute vec2 a_uv; varying vec2 v_uv;
${PROJECT}
void main(){ v_uv = a_uv; gl_Position = project(a_pos); }`;
const FS_FACE = `precision highp float;
varying vec2 v_uv;
uniform sampler2D u_art; uniform sampler2D u_mask;
uniform vec2 u_tilt; uniform float u_pattern; uniform vec3 u_sheen;
uniform sampler2D u_shadow; uniform vec2 u_shadowOff;

float hash(vec2 p){ p = fract(p * vec2(123.34, 456.21)); p += dot(p, p + 45.32); return fract(p.x * p.y); }
vec3 spectrum(float t){ return 0.5 + 0.5 * cos(6.28318 * (t + vec3(0.0, 0.33, 0.67))); }
vec2 voronoi(vec2 x){
  vec2 n = floor(x); vec2 f = fract(x);
  float md = 8.0; vec2 mg = vec2(0.0); vec2 mr = vec2(0.0);
  for (int j = -1; j <= 1; j++) for (int i = -1; i <= 1; i++) {
    vec2 g = vec2(float(i), float(j));
    vec2 o = vec2(hash(n + g), hash(n + g + 17.1));
    vec2 r = g + o - f; float d = dot(r, r);
    if (d < md) { md = d; mr = r; mg = g; }
  }
  float ed = 8.0;
  for (int j = -1; j <= 1; j++) for (int i = -1; i <= 1; i++) {
    vec2 g = mg + vec2(float(i), float(j));
    vec2 o = vec2(hash(n + g), hash(n + g + 17.1));
    vec2 r = g + o - f;
    if (dot(mr - r, mr - r) > 0.00001) ed = min(ed, dot(0.5 * (mr + r), normalize(r - mr)));
  }
  return vec2(hash(n + mg), ed);
}
void main(){
  vec4 art = texture2D(u_art, v_uv);
  float m = texture2D(u_mask, v_uv).r;
  vec2 p = vec2(v_uv.x, (1.0 - v_uv.y) * 1.4);
  vec2 t = u_tilt;
  // One lamp in the room. Its reflection lands on the card at lp and slides
  // across it as the card turns. spot = the wide glow, core = the bright centre.
  vec2 lp = vec2(0.4 - t.x * 1.1, 0.55 + t.y * 1.1);
  vec2 q = p - lp;
  float d2 = dot(q, q);
  float spot = exp(-d2 * 2.2);
  float core = exp(-d2 * 14.0);
  float light = 0.12 + 0.88 * spot;
  float phase = dot(p, vec2(0.9, 0.55)) * 1.3 + t.x * 1.1 - t.y * 0.8;
  float pat = 1.0; float off = 0.0;
  if (u_pattern < 0.5) {
    pat = 1.0;
  } else if (u_pattern < 1.5) {
    // Pillar beams: 4 broad beams, each its own colour, handing over in the dim gaps.
    float x = p.x * 4.0 + t.x * 1.8 - t.y * 0.6;
    pat = 0.15 + 1.1 * pow(0.5 + 0.5 * cos(6.28318 * x), 1.5);
    float sb = x + 0.5;
    off = (floor(sb) + smoothstep(0.8, 1.0, fract(sb))) * 0.17;
  } else if (u_pattern < 2.5) {
    float a = abs(sin((p.x + p.y) * 110.0)); float b = abs(sin((p.x - p.y) * 110.0));
    pat = 0.2 + 0.9 * smoothstep(0.75, 1.0, max(a, b)); off = (p.x - p.y) * 0.6 + t.x * 0.3;
  } else if (u_pattern < 3.5) {
    vec2 v = voronoi(p * 7.0);
    pat = 0.35 + 0.65 * (0.5 + 0.5 * sin(v.x * 6.283 + t.x * 6.0 + t.y * 4.0)) + 0.5 * (1.0 - smoothstep(0.0, 0.05, v.y));
    off = v.x * 0.8;
  } else if (u_pattern < 4.5) {
    float h = hash(floor(p * 140.0));
    float s = step(0.82, h) * pow(max(0.0, sin(h * 50.0 + t.x * 14.0 + t.y * 11.0)), 20.0);
    pat = 0.22 + s * 3.5; off = h * 0.5;
  } else if (u_pattern < 5.5) {
    float d = length(p - vec2(0.5, 0.55));
    pat = 0.4 + 0.6 * (0.5 + 0.5 * sin(d * 80.0 + (t.x + t.y) * 4.0)); off = d * 1.5;
  } else if (u_pattern < 6.5) {
    pat = 0.1 + 1.7 * exp(-pow((p.x - lp.x) * 6.0, 2.0)); off = p.y * 0.25;
    light = 0.25 + 0.75 * exp(-q.y * q.y * 1.2);
  } else {
    // Horizon: Cat eye turned 90 degrees.
    pat = 0.1 + 1.7 * exp(-pow((p.y - lp.y) * 6.0, 2.0)); off = p.x * 0.25;
    light = 0.25 + 0.75 * exp(-q.x * q.x * 1.2);
    phase = dot(p.yx, vec2(0.9, 0.55)) * 1.3 + t.y * 1.1 - t.x * 0.8;
  }
  vec3 holo = mix(spectrum(phase + off), u_sheen, 0.3);
  vec3 foil = holo * pat;
  float f = m * light;
  vec3 col = art.rgb;
  col = mix(col, col * 0.45 + foil * 1.1, clamp(f * 0.85, 0.0, 1.0)) + foil * f * 0.2;
  col += core * 0.22 + spot * 0.05;
  // The raised duck's soft shadow: its blurred silhouette, shifted away from the lamp.
  col *= 1.0 - 0.55 * texture2D(u_shadow, v_uv - u_shadowOff).r;
  gl_FragColor = vec4(clamp(col, 0.0, 1.0), 1.0);
}`;
// The edge and the back: a plain dark card core, lit by the same lamp.
const VS_SOLID = `attribute vec3 a_pos; attribute vec3 a_nrm; attribute float a_back;
varying vec3 v_n; varying float v_back;
${PROJECT}
void main(){ v_n = u_rot * a_nrm; v_back = a_back; gl_Position = project(a_pos); }`;
const FS_SOLID = `precision highp float;
varying vec3 v_n; varying float v_back;
uniform vec3 u_base; uniform vec3 u_sheen;
void main(){
  vec3 n = normalize(v_n);
  vec3 L = normalize(vec3(-0.5, 0.6, 0.65));
  float diff = max(dot(n, L), 0.0);
  float spec = pow(max(dot(n, normalize(L + vec3(0.0, 0.0, 1.0))), 0.0), 40.0);
  vec3 col = u_base * (0.5 + 0.9 * diff) * (1.0 - 0.3 * (1.0 - abs(v_back * 2.0 - 1.0)));
  col += spec * 0.45 * mix(vec3(1.0), u_sheen, 0.5);
  gl_FragColor = vec4(clamp(col, 0.0, 1.0), 1.0);
}`;
// A soft shadow under the card, drawn flat before it.
const VS_SHADOW = `attribute vec2 a_corner; uniform vec2 u_center; uniform vec2 u_size; uniform vec2 u_half;
varying vec2 v_px;
void main(){ v_px = a_corner * u_size; gl_Position = vec4((u_center + v_px) / u_half, 0.0, 1.0); }`;
const FS_SHADOW = `precision highp float;
varying vec2 v_px; uniform vec2 u_box; uniform float u_r; uniform float u_blur;
float sdRound(vec2 p, vec2 b, float r){ vec2 q = abs(p) - b + r; return length(max(q, 0.0)) + min(max(q.x, q.y), 0.0) - r; }
void main(){
  float a = 0.6 * (1.0 - smoothstep(-u_blur * 0.5, u_blur, sdRound(v_px, u_box, u_r)));
  gl_FragColor = vec4(0.0, 0.0, 0.0, a);
}`;
// The raised duck: coloured pixel blocks, lit by the same lamp as the card's edge.
const VS_DUCK = `attribute vec3 a_pos; attribute vec3 a_nrm; attribute vec3 a_col;
varying vec3 v_n; varying vec3 v_col;
${PROJECT}
void main(){ v_n = u_rot * (a_nrm * vec3(u_side, 1.0, u_side)); v_col = a_col; gl_Position = project(a_pos); }`;
const FS_DUCK = `precision highp float;
varying vec3 v_n; varying vec3 v_col;
uniform vec3 u_sheen;
void main(){
  vec3 n = normalize(v_n);
  vec3 L = normalize(vec3(-0.5, 0.6, 0.65));
  float diff = max(dot(n, L), 0.0);
  float spec = pow(max(dot(n, normalize(L + vec3(0.0, 0.0, 1.0))), 0.0), 30.0);
  vec3 col = v_col * (0.55 + 0.6 * diff) + spec * 0.18 * mix(vec3(1.0), u_sheen, 0.5);
  gl_FragColor = vec4(clamp(col, 0.0, 1.0), 1.0);
}`;

interface Program {
  p: WebGLProgram;
  u: Record<string, WebGLUniformLocation | null>;
  a: Record<string, number>;
}

type GL = WebGLRenderingContext | WebGL2RenderingContext;

function mintedLabel(iso: string | null): string {
  const d = iso ? new Date(iso) : null;
  if (!d || Number.isNaN(d.getTime())) return '';
  return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }).toUpperCase();
}

export interface CardOptions {
  /**
   * How wide the card is drawn, from the canvas's size in CSS pixels. The site
   * leaves room around it to turn: 62% of the width.
   */
  cardWidth?: (width: number, height: number) => number;
  /**
   * The word the card uses for having the duck. The site's card says
   * "MINTED"; the Twitch panel's says "OWNED", Twitch's word for it.
   */
  verb?: string;
}

/** Draw `data` on `canvas` and keep it turning. Returns the function that stops it and lets go of WebGL. */
export function mountCard(canvas: HTMLCanvasElement, data: CardData, options: CardOptions = {}): () => void {
  const cardWidth = options.cardWidth ?? ((width: number) => width * 0.62);
  const grid = designPixels(data.design);
  const look = data.sheen ?? PLAIN;
  const face: CardFace = {
    number: data.number,
    designedBy: data.designedBy,
    minted: mintedLabel(data.mintedAt),
    verb: options.verb ?? 'MINTED',
    sheenName: look.name,
    startedFrom: speciesByKey(data.design.preset)?.name ?? 'Own design',
    color: look.color,
    grid,
  };
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const artCanvas = document.createElement('canvas');
  const maskCanvas = document.createElement('canvas');
  const shadowCanvas = document.createElement('canvas');
  for (const c of [artCanvas, maskCanvas, shadowCanvas]) {
    c.width = CARD_W;
    c.height = CARD_H;
  }

  let gl: GL | null = null;
  let isGL2 = false;
  const P: Record<'face' | 'solid' | 'shadow' | 'duck', Program> = {} as never;
  let texArt: WebGLTexture | null = null;
  let texMask: WebGLTexture | null = null;
  let texShadow: WebGLTexture | null = null;
  let bufFace: WebGLBuffer | null = null;
  let bufSolid: WebGLBuffer | null = null;
  let bufShadow: WebGLBuffer | null = null;
  let bufDuck: WebGLBuffer | null = null;
  let duckCount = 0;
  let geo: CardGeometry | null = null;
  const view = { cw: 0, ch: 0, card: 0 };

  const makeProgram = (g: GL, vs: string, fs: string, uniforms: string[], attribs: string[]): Program => {
    const sh = (type: number, src: string) => {
      const s = g.createShader(type) as WebGLShader;
      g.shaderSource(s, src);
      g.compileShader(s);
      if (!g.getShaderParameter(s, g.COMPILE_STATUS)) throw new Error(g.getShaderInfoLog(s) ?? 'shader');
      return s;
    };
    const p = g.createProgram() as WebGLProgram;
    g.attachShader(p, sh(g.VERTEX_SHADER, vs));
    g.attachShader(p, sh(g.FRAGMENT_SHADER, fs));
    g.linkProgram(p);
    if (!g.getProgramParameter(p, g.LINK_STATUS)) throw new Error(g.getProgramInfoLog(p) ?? 'program');
    const u: Program['u'] = {};
    const a: Program['a'] = {};
    for (const n of uniforms) u[n] = g.getUniformLocation(p, n);
    for (const n of attribs) a[n] = g.getAttribLocation(p, n);
    return { p, u, a };
  };

  try {
    const opts = { antialias: true, premultipliedAlpha: true, alpha: true };
    gl = canvas.getContext('webgl2', opts) as WebGL2RenderingContext | null;
    isGL2 = !!gl;
    if (!gl) gl = canvas.getContext('webgl', opts) as WebGLRenderingContext | null;
    if (gl) {
      const g = gl;
      const aniso = g.getExtension('EXT_texture_filter_anisotropic');
      const ROT = ['u_rot', 'u_D', 'u_half', 'u_side', 'u_back'];
      P.face = makeProgram(
        g,
        VS_FACE,
        FS_FACE,
        [...ROT, 'u_art', 'u_mask', 'u_tilt', 'u_pattern', 'u_sheen', 'u_shadow', 'u_shadowOff'],
        ['a_pos', 'a_uv'],
      );
      P.solid = makeProgram(g, VS_SOLID, FS_SOLID, [...ROT, 'u_base', 'u_sheen'], ['a_pos', 'a_nrm', 'a_back']);
      P.shadow = makeProgram(g, VS_SHADOW, FS_SHADOW, ['u_center', 'u_size', 'u_half', 'u_box', 'u_r', 'u_blur'], ['a_corner']);
      P.duck = makeProgram(g, VS_DUCK, FS_DUCK, [...ROT, 'u_sheen'], ['a_pos', 'a_nrm', 'a_col']);
      bufDuck = g.createBuffer();
      bufFace = g.createBuffer();
      bufSolid = g.createBuffer();
      bufShadow = g.createBuffer();
      g.bindBuffer(g.ARRAY_BUFFER, bufShadow);
      g.bufferData(g.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), g.STATIC_DRAW);
      g.pixelStorei(g.UNPACK_FLIP_Y_WEBGL, true);
      const makeTexture = (unit: number) => {
        const t = g.createTexture();
        g.activeTexture(g.TEXTURE0 + unit);
        g.bindTexture(g.TEXTURE_2D, t);
        g.texParameteri(g.TEXTURE_2D, g.TEXTURE_WRAP_S, g.CLAMP_TO_EDGE);
        g.texParameteri(g.TEXTURE_2D, g.TEXTURE_WRAP_T, g.CLAMP_TO_EDGE);
        g.texParameteri(g.TEXTURE_2D, g.TEXTURE_MIN_FILTER, isGL2 ? g.LINEAR_MIPMAP_LINEAR : g.LINEAR);
        g.texParameteri(g.TEXTURE_2D, g.TEXTURE_MAG_FILTER, g.LINEAR);
        if (aniso) g.texParameterf(g.TEXTURE_2D, aniso.TEXTURE_MAX_ANISOTROPY_EXT, Math.min(8, g.getParameter(aniso.MAX_TEXTURE_MAX_ANISOTROPY_EXT)));
        return t;
      };
      texArt = makeTexture(0);
      texMask = makeTexture(1);
      texShadow = makeTexture(2);
    }
  } catch (e) {
    console.error(e);
    gl = null;
  }

  if (!gl) {
    // No WebGL: the flat card art instead.
    artCanvas.className = 'flat';
    artCanvas.setAttribute('role', 'img');
    artCanvas.setAttribute('aria-label', canvas.getAttribute('aria-label') ?? '');
    canvas.replaceWith(artCanvas);
  }

  const buildDuck = () => {
    if (!gl || !view.card) return;
    const data = buildDuckBlocks(grid, view.card);
    duckCount = data.length / 9;
    gl.bindBuffer(gl.ARRAY_BUFFER, bufDuck);
    gl.bufferData(gl.ARRAY_BUFFER, data, gl.STATIC_DRAW);
  };

  const resize = () => {
    if (!gl) return;
    const dpr = window.devicePixelRatio || 1;
    view.cw = canvas.clientWidth;
    view.ch = canvas.clientHeight;
    const w = Math.round(view.cw * dpr);
    const h = Math.round(view.ch * dpr);
    if (canvas.width !== w || canvas.height !== h) {
      canvas.width = w;
      canvas.height = h;
    }
    view.card = cardWidth(view.cw, view.ch);
    geo = buildCardGeometry(view.card);
    gl.bindBuffer(gl.ARRAY_BUFFER, bufFace);
    gl.bufferData(gl.ARRAY_BUFFER, geo.face, gl.STATIC_DRAW);
    gl.bindBuffer(gl.ARRAY_BUFFER, bufSolid);
    gl.bufferData(gl.ARRAY_BUFFER, geo.solid, gl.STATIC_DRAW);
    buildDuck();
  };

  let enabled: number[] = [];
  const attribs = (g: GL, prog: Program, buf: WebGLBuffer | null, layout: [string, number][], stride: number) => {
    for (const l of enabled) g.disableVertexAttribArray(l);
    enabled = [];
    g.bindBuffer(g.ARRAY_BUFFER, buf);
    let off = 0;
    for (const [name, size] of layout) {
      const l = prog.a[name];
      if (l >= 0) {
        g.enableVertexAttribArray(l);
        g.vertexAttribPointer(l, size, g.FLOAT, false, stride * 4, off * 4);
        enabled.push(l);
      }
      off += size;
    }
  };

  const motion: Motion = { a: { x: 0, y: 0 }, v: { x: 0, y: 0 } };

  const render = () => {
    if (!gl || !geo) return;
    const g = gl;
    const half = [view.cw / 2, view.ch / 2];
    const D = view.card * 2.9;
    const k = view.card / 380;
    const rot = rotation(motion.a.x, motion.a.y);
    const sheen = rgb(face.color).map((v) => v / 255);
    g.viewport(0, 0, canvas.width, canvas.height);
    g.clearColor(0, 0, 0, 0);
    g.clear(g.COLOR_BUFFER_BIT | g.DEPTH_BUFFER_BIT);
    g.enable(g.BLEND);
    g.blendFunc(g.ONE, g.ONE_MINUS_SRC_ALPHA);

    // The card's shadow.
    g.disable(g.DEPTH_TEST);
    g.depthMask(false);
    g.useProgram(P.shadow.p);
    const blur = 40 * k;
    const rad = Math.PI / 180;
    g.uniform2f(P.shadow.u.u_center, -Math.sin(motion.a.y * rad) * 40 * k, -(Math.sin(motion.a.x * rad) * 24 + 26) * k);
    g.uniform2f(P.shadow.u.u_size, geo.hw + blur * 2, geo.hh + blur * 2);
    g.uniform2f(P.shadow.u.u_half, half[0], half[1]);
    g.uniform2f(P.shadow.u.u_box, geo.hw * 0.96, geo.hh * 0.96);
    g.uniform1f(P.shadow.u.u_r, geo.r);
    g.uniform1f(P.shadow.u.u_blur, blur);
    attribs(g, P.shadow, bufShadow, [['a_corner', 2]], 2);
    g.drawArrays(g.TRIANGLE_STRIP, 0, 4);

    // Edge and back.
    g.enable(g.DEPTH_TEST);
    g.depthFunc(g.LEQUAL);
    g.depthMask(true);
    g.useProgram(P.solid.p);
    g.uniformMatrix3fv(P.solid.u.u_rot, false, rot);
    g.uniform1f(P.solid.u.u_D, D);
    g.uniform2f(P.solid.u.u_half, half[0], half[1]);
    g.uniform1f(P.solid.u.u_side, 1);
    g.uniform1f(P.solid.u.u_back, 0);
    g.uniform3f(P.solid.u.u_base, 0x3a / 255, 0x33 / 255, 0x50 / 255);
    g.uniform3f(P.solid.u.u_sheen, sheen[0], sheen[1], sheen[2]);
    attribs(
      g,
      P.solid,
      bufSolid,
      [
        ['a_pos', 3],
        ['a_nrm', 3],
        ['a_back', 1],
      ],
      7,
    );
    g.drawArrays(g.TRIANGLES, 0, geo.solid.length / 7);

    // The face and its raised duck, once per side. The back is the front again (side -1).
    const L = [-0.5, 0.6, 0.65];
    const Ln = Math.hypot(L[0], L[1], L[2]);
    const duckH = (DUCK_PX / CARD_W) * view.card;
    for (const side of [1, -1]) {
      const back = side < 0 ? geo.T : 0;
      g.useProgram(P.face.p);
      g.uniformMatrix3fv(P.face.u.u_rot, false, rot);
      g.uniform1f(P.face.u.u_D, D);
      g.uniform2f(P.face.u.u_half, half[0], half[1]);
      g.uniform1f(P.face.u.u_side, side);
      g.uniform1f(P.face.u.u_back, back);
      g.activeTexture(g.TEXTURE0);
      g.bindTexture(g.TEXTURE_2D, texArt);
      g.uniform1i(P.face.u.u_art, 0);
      g.activeTexture(g.TEXTURE1);
      g.bindTexture(g.TEXTURE_2D, texMask);
      g.uniform1i(P.face.u.u_mask, 1);
      g.activeTexture(g.TEXTURE2);
      g.bindTexture(g.TEXTURE_2D, texShadow);
      g.uniform1i(P.face.u.u_shadow, 2);
      // Where the duck's shadow falls: the lamp as seen from this side, times the duck's height.
      const lx = (side * (rot[0] * L[0] + rot[1] * L[1] + rot[2] * L[2])) / Ln;
      const ly = (rot[3] * L[0] + rot[4] * L[1] + rot[5] * L[2]) / Ln;
      const lz = Math.max(0.25, (side * (rot[6] * L[0] + rot[7] * L[1] + rot[8] * L[2])) / Ln);
      g.uniform2f(P.face.u.u_shadowOff, (-duckH * lx) / lz / view.card, (-duckH * ly) / lz / (view.card * 1.4));
      // How far this side has turned away from the viewer slides the lamp's reflection across it.
      g.uniform2f(P.face.u.u_tilt, side * rot[6] * 1.9, side * rot[7] * 1.9);
      g.uniform1f(P.face.u.u_pattern, look.pattern);
      g.uniform3f(P.face.u.u_sheen, sheen[0], sheen[1], sheen[2]);
      attribs(
        g,
        P.face,
        bufFace,
        [
          ['a_pos', 3],
          ['a_uv', 2],
        ],
        5,
      );
      g.drawArrays(g.TRIANGLES, 0, geo.face.length / 5);

      if (duckCount) {
        g.useProgram(P.duck.p);
        g.uniformMatrix3fv(P.duck.u.u_rot, false, rot);
        g.uniform1f(P.duck.u.u_D, D);
        g.uniform2f(P.duck.u.u_half, half[0], half[1]);
        g.uniform1f(P.duck.u.u_side, side);
        g.uniform1f(P.duck.u.u_back, back);
        g.uniform3f(P.duck.u.u_sheen, sheen[0], sheen[1], sheen[2]);
        attribs(
          g,
          P.duck,
          bufDuck,
          [
            ['a_pos', 3],
            ['a_nrm', 3],
            ['a_col', 3],
          ],
          9,
        );
        g.drawArrays(g.TRIANGLES, 0, duckCount);
      }
    }
  };

  const paint = () => {
    const art = artCanvas.getContext('2d');
    const mask = maskCanvas.getContext('2d');
    if (art) drawCard(art, 'art', face, !gl);
    if (mask) drawCard(mask, 'mask', face, !gl);
    if (!gl) return;
    const g = gl;
    drawDuckShadow(shadowCanvas, grid);
    for (const [tex, src, unit] of [
      [texArt, artCanvas, 0],
      [texMask, maskCanvas, 1],
      [texShadow, shadowCanvas, 2],
    ] as const) {
      g.activeTexture(g.TEXTURE0 + unit);
      g.bindTexture(g.TEXTURE_2D, tex);
      g.texImage2D(g.TEXTURE_2D, 0, g.RGBA, g.RGBA, g.UNSIGNED_BYTE, src);
      if (isGL2) g.generateMipmap(g.TEXTURE_2D);
    }
  };

  // Drag to turn, with inertia; at rest it settles on the nearest side.
  let dragging = false;
  let last = { x: 0, y: 0 };
  let lastT = 0;
  canvas.addEventListener('pointerdown', (e) => {
    dragging = true;
    canvas.classList.add('dragging');
    try {
      canvas.setPointerCapture(e.pointerId);
    } catch {
      // A pointer that cannot be captured still drags while it stays over the card.
    }
    last = { x: e.clientX, y: e.clientY };
    motion.v.x = motion.v.y = 0;
  });
  canvas.addEventListener('pointermove', (e) => {
    if (!dragging) return;
    const dx = e.clientX - last.x;
    const dy = e.clientY - last.y;
    last = { x: e.clientX, y: e.clientY };
    motion.v.y = dx * 0.4;
    motion.v.x = -dy * 0.4;
    motion.a.y += motion.v.y;
    motion.a.x += motion.v.x;
  });
  const endDrag = () => {
    dragging = false;
    canvas.classList.remove('dragging');
  };
  canvas.addEventListener('pointerup', endDrag);
  canvas.addEventListener('pointercancel', endDrag);

  let stopped = false;
  let frameId = 0;
  const frame = (now: number) => {
    if (stopped) return;
    const dt = Math.min(2.5, lastT ? (now - lastT) / 16.67 : 1);
    lastT = now;
    if (!dragging) settle(motion, now / 1000, dt, !reduced);
    render();
    frameId = requestAnimationFrame(frame);
  };

  resize();
  const observer = gl ? new ResizeObserver(resize) : null;
  observer?.observe(canvas);
  paint();
  // Repaint once the card's fonts have arrived; the first paint used fallbacks.
  Promise.all([document.fonts.load('700 150px Unbounded'), document.fonts.load('22px Silkscreen'), document.fonts.load('600 32px "Inter Tight"')])
    .catch(() => undefined)
    .finally(() => {
      if (!stopped) paint();
    });
  if (gl) frameId = requestAnimationFrame(frame);

  return () => {
    stopped = true;
    cancelAnimationFrame(frameId);
    observer?.disconnect();
    // A browser holds only a handful of WebGL contexts: give this one back now, not at garbage collection.
    gl?.getExtension('WEBGL_lose_context')?.loseContext();
    // Without WebGL the flat art took the canvas's place: put the canvas back for whoever owns it.
    if (artCanvas.isConnected) artCanvas.replaceWith(canvas);
  };
}
