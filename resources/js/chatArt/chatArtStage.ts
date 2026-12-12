/**
 * Chat Makes Art on screen: a canvas inside the `[[[chat_art]]]` placeholder.
 *
 * The overlay only draws. The round comes from the server (chatArtState.ts):
 * while chat builds it, the numbered palette on the left, the countdown bar
 * along the left edge, the points left, and the stack in the middle with each
 * shape popping in; once the reveal starts, MS1's renderer, which is a pure
 * function of time, so two overlays opened at different moments draw the same
 * frame. Lazy-loaded: an overlay without the tag never downloads it.
 */
import { DEFAULT_STAGE_LOOK, parseLook, type StageLook } from './chatArtLook';
import { pointsLeftIn, type ChatArtState, type OverlayRound } from './chatArtState';
import { FORMATION_CATALOGUE, formationName } from './formations';
import { clamp01, easeOut, polygonVertex, TAU } from './geometry';
import { BLEND_OPS, createArtRenderer, stackShapes, stageFor, type ArtRenderer } from './renderer';
import { TIMELINE } from './timeline';
import type { ArtRound } from './types';

/** How long a new shape takes to pop onto the stack, seconds. */
const POP_SECONDS = 0.35;
/** How long the palette and the countdown take to fade out when the reveal starts, ms. */
const UI_FADE_MS = 400;
/** How long the formation name takes to fade in and out, ms. */
const LABEL_FADE_MS = 400;
/** The look is read from CSS this often, ms (Plinko's LOOK_INTERVAL_MS). */
const LOOK_INTERVAL_MS = 500;

/** The rare announcement, the same sentence ChatArtFormations::announcement() posts to chat. */
export function rareLine(name: string, odds: number): string {
  return `Chat just found the ${name}! That's a 1 in ${odds} chance, well done!`;
}

export interface ChatArtInstance {
  setState(state: ChatArtState): void;
  /** Sample mode: draw made-up rounds from this function of the local clock instead. */
  setSample(sample: ((now: number) => OverlayRound) | null): void;
  destroy(): void;
}

function toArtRound(round: OverlayRound): ArtRound {
  return {
    seed: round.seed,
    shapes: round.shapes.map((s) => ({ points: s.points, color: s.color, opacity: s.opacity, chatter: s.chatter })),
    palette: round.palette.colors,
    formation: round.formation ?? '',
  };
}

export function mountChatArt(el: HTMLElement): ChatArtInstance {
  const canvas = document.createElement('canvas');
  canvas.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;display:block;';
  if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
  el.appendChild(canvas);
  const ctx = canvas.getContext('2d');

  let state: ChatArtState = { clockOffset: 0, round: null };
  let sample: ((now: number) => OverlayRound) | null = null;
  let look: StageLook = DEFAULT_STAGE_LOOK;
  let lookReadAt = 0;
  let width = 0;
  let height = 0;
  let frame = 0;
  let renderer: ArtRenderer | null = null;
  let rendererKey = '';

  const resize = () => {
    const dpr = window.devicePixelRatio || 1;
    width = el.clientWidth;
    height = el.clientHeight;
    canvas.width = Math.max(1, Math.round(width * dpr));
    canvas.height = Math.max(1, Math.round(height * dpr));
    ctx?.setTransform(dpr, 0, 0, dpr, 0, 0);
  };
  const observer = new ResizeObserver(resize);
  observer.observe(el);
  resize();

  function readLook(nowMs: number) {
    if (nowMs - lookReadAt < LOOK_INTERVAL_MS) return;
    lookReadAt = nowMs;
    const style = getComputedStyle(el);
    look = parseLook((name) => style.getPropertyValue(name).trim());
  }

  function rendererFor(round: OverlayRound): ArtRenderer {
    const key = `${round.number}:${round.seed}:${round.formation}:${round.shapes.length}`;
    if (!renderer || key !== rendererKey) {
      renderer = createArtRenderer(toArtRound(round));
      rendererKey = key;
    }
    return renderer;
  }

  function drawStack(g: CanvasRenderingContext2D, round: OverlayRound, now: number) {
    if (round.shapes.length === 0) return;
    const stage = stageFor(width, height);
    const layout = stackShapes(toArtRound(round));
    g.globalCompositeOperation = BLEND_OPS[look.art.blend];
    layout.forEach((s, i) => {
      const pop = clamp01((now - round.shapes[i].at) / POP_SECONDS);
      const r = stage.stackRadius * s.size * (0.6 + 0.4 * easeOut(pop));
      g.globalAlpha = s.opacity * Math.min(1, pop * 3);
      g.fillStyle = s.color;
      g.beginPath();
      for (let v = 0; v < s.points; v++) {
        const p = polygonVertex(stage.center.x, stage.center.y, r, s.points, v, s.rotation);
        if (v === 0) g.moveTo(p.x, p.y);
        else g.lineTo(p.x, p.y);
      }
      g.closePath();
      g.fill();
    });
    g.globalAlpha = 1;
    g.globalCompositeOperation = 'source-over';
  }

  /**
   * The numbered palette, the countdown bar along the left edge, the points
   * left and the command, over a dark fade from the left edge so all of it
   * stays readable whatever the overlay sits on.
   */
  function drawUi(g: CanvasRenderingContext2D, round: OverlayRound, now: number, alpha: number) {
    if (alpha <= 0) return;
    const u = height / 1080;
    const colors = round.palette.colors;
    const spacing = Math.min(76 * u, (height - 260 * u) / colors.length);
    const top = height / 2 - (spacing * (colors.length - 1)) / 2;
    const x = 78 * u;
    const radius = Math.min(26 * u, spacing * 0.38);
    const badge = radius * 0.62;

    g.globalAlpha = alpha;

    // The fade: dark at the edge, gone by the time the stack could be there.
    const fade = g.createLinearGradient(0, 0, 440 * u, 0);
    fade.addColorStop(0, 'rgba(0,0,0,0.72)');
    fade.addColorStop(0.5, 'rgba(0,0,0,0.45)');
    fade.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = fade;
    g.fillRect(0, 0, 440 * u, height);

    // Each color a big swatch with a dark border, its number in a dark
    // badge overlapping its right side.
    g.textBaseline = 'middle';
    g.textAlign = 'center';
    g.font = `700 ${Math.round(badge * 1.25)}px ${look.font}`;
    g.lineWidth = Math.max(1.5, 3 * u);
    g.strokeStyle = '#000000';
    colors.forEach((color, i) => {
      const y = top + i * spacing;
      g.fillStyle = color;
      g.beginPath();
      g.arc(x, y, radius, 0, TAU);
      g.fill();
      g.stroke();
      const bx = x + radius * 0.95;
      g.fillStyle = '#000000';
      g.beginPath();
      g.arc(bx, y, badge, 0, TAU);
      g.fill();
      g.fillStyle = '#ffffff';
      g.fillText(String(i + 1), bx, y + 1 * u);
    });
    g.textAlign = 'start';

    // Under the palette: the command, and the points the stack can still take.
    g.font = `600 ${Math.round(22 * u)}px ${look.font}`;
    g.fillStyle = look.text;
    const below = top + (colors.length - 1) * spacing + radius + 36 * u;
    const textX = x - radius;
    if (round.rules.command) g.fillText(`!${round.rules.command} points color`, textX, below);
    g.fillText(`${pointsLeftIn(round)} points left`, textX, below + 32 * u);

    // The countdown: full while nobody has played, shrinking from the top
    // after each shape, standing still while the gate is closed (D1).
    const barTop = 24 * u;
    const barLength = height - 48 * u;
    const barX = 14 * u;
    const barWidth = 14 * u;
    let share = 1;
    let running = false;
    if (round.state === 'collecting' && round.idleUntil !== null) {
      share = clamp01((round.idleUntil - now) / round.rules.idleSeconds);
      running = true;
    } else if (round.state === 'collecting' && round.idleLeft !== null) {
      share = clamp01(round.idleLeft / round.rules.idleSeconds);
    } else if (round.state === 'revealing') {
      share = 0;
    }
    g.fillStyle = 'rgba(0,0,0,0.55)';
    g.fillRect(barX, barTop, barWidth, barLength);
    g.fillStyle = running ? look.accent : 'rgba(255,255,255,0.55)';
    g.fillRect(barX, barTop + barLength * (1 - share), barWidth, barLength * share);
    g.globalAlpha = 1;
  }

  function drawLabel(g: CanvasRenderingContext2D, round: OverlayRound, t: number) {
    if (!look.showName || !round.formation) return;
    const alpha = Math.min(clamp01((t - TIMELINE.holdStart) / LABEL_FADE_MS), clamp01((TIMELINE.exitStart - t) / LABEL_FADE_MS));
    if (alpha <= 0) return;
    const u = height / 1080;
    const entry = FORMATION_CATALOGUE.find((f) => f.id === round.formation);
    const rare = entry?.rarity === 'rare' && entry.odds !== undefined;
    g.globalAlpha = alpha;
    g.fillStyle = look.text;
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.font = `700 ${Math.round(44 * u)}px ${look.font}`;
    g.fillText(formationName(round.formation), width / 2, height - (rare ? 110 : 70) * u);
    // A rare find says so on the overlay too, in the words the bot uses.
    if (rare) {
      g.font = `600 ${Math.round(26 * u)}px ${look.font}`;
      g.fillText(rareLine(entry.name, entry.odds!), width / 2, height - 60 * u);
    }
    g.textAlign = 'start';
    g.globalAlpha = 1;
  }

  function tick(nowMs: number) {
    frame = requestAnimationFrame(tick);
    if (!ctx) return;
    readLook(nowMs);
    const local = Date.now() / 1000;
    const now = sample ? local : local + state.clockOffset;
    const round = sample ? sample(local) : state.round;

    ctx.clearRect(0, 0, width, height);
    if (!round || round.state === 'cooldown') return;

    if (round.state === 'revealing' && round.revealAt !== null && now >= round.revealAt) {
      const t = (now - round.revealAt) * 1000;
      if (t >= TIMELINE.end) return;
      rendererFor(round).draw(ctx, t, look.art, width, height);
      drawUi(ctx, round, now, 1 - t / UI_FADE_MS);
      drawLabel(ctx, round, t);
      return;
    }

    drawStack(ctx, round, now);
    drawUi(ctx, round, now, 1);
  }
  frame = requestAnimationFrame(tick);

  return {
    setState(next) {
      state = next;
    },
    setSample(next) {
      sample = next;
    },
    destroy() {
      cancelAnimationFrame(frame);
      observer.disconnect();
      canvas.remove();
    },
  };
}
