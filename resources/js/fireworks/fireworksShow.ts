/**
 * The fireworks show: grand-fireworks-js inside the `[[[fireworks_show]]]`
 * placeholder.
 *
 * Loaded as a lazy chunk - the engine only ever downloads when a template
 * contains the tag. Everything runs in the overlay: nothing is fetched and
 * nothing is sent, so it costs Overlabels nothing however long the show runs.
 *
 * The engine draws (WebGL 2, Canvas 2D fallback) and makes its own sound; this
 * file feeds it settings and runs the New Year clock. Settings are CSS custom
 * properties on the placeholder, re-read twice a second, so a control bound
 * into one changes the show live in OBS and in the designer without a reload
 * (fireworksSettings.ts). The background is not ours: the template's CSS
 * paints the stage, and the engine's own backdrop stays off.
 *
 * Sound: OBS lets a browser source play audio without a click, so the booms
 * work on stream. An ordinary browser tab (the designer's preview) keeps it
 * silent until someone clicks inside it - the engine unlocks on that click
 * itself. A product demo is always silent.
 */

import GrandFireworks from 'grand-fireworks-js';
import {
  clockShows,
  clockText,
  engineOptions,
  type FireworksSettings,
  midnightMessage,
  msToNextNewYear,
  newYearClock,
  newYearCues,
  paletteFor,
  readFireworksSettings,
  rehearsalOffset,
  shouldRun,
} from './fireworksSettings';

export interface FireworksInstance {
  /** Play the New Year countdown now, against a clock shifted to just before midnight. */
  rehearse(): void;
  destroy(): void;
}

export interface FireworksMountOptions {
  /** A product demo: never any sound, whatever the controls say. */
  silent?: boolean;
}

/**
 * The engine's copyright notice, which its MIT License asks every copy to
 * carry. A string, not a comment: the production minifier strips comments,
 * license comments included, so this is what keeps the notice in the shipped
 * chunk. It is also written onto the engine's layer, where anyone inspecting
 * the overlay finds it.
 */
export const ENGINE_NOTICE =
  'Fireworks by grand-fireworks-js, Copyright (c) 2026 Travis MacDonald, MIT License, https://github.com/travisjmac/grand-fireworks-js';

/** How often the custom properties are re-read, in ms. */
const LOOK_INTERVAL_MS = 500;
/** How often the New Year clock is checked, in ms. */
const CLOCK_INTERVAL_MS = 100;
/**
 * How long a text firework's rockets fly before the text bursts into shape:
 * grand-fireworks-js schedules the burst at launch time + 1800 ms.
 */
const TEXT_LEAD_MS = 1800;
/** A cue missed by more than this (a hidden tab, a sleeping laptop) is skipped, not fired late. */
const STALE_CUE_MS = 1500;

/** The countdown numbers: big, quick, gone before the next one lands. */
const NUMBER_TEXT = {
  fontSize: 200,
  revealDuration: 150,
  holdDuration: 450,
  dissolveDuration: 250,
  // A sparkle dissolve leaves glitter that is still in the air when the
  // next number lands, and the two read as one smudge.
  dissolveStyle: 'fade',
  // The dissolved sparks fall and fade fast for the same reason.
  fallDuration: 500,
  exclusive: true,
} as const;

/** The midnight message: held long enough to read, while the finale goes off around it. */
const MESSAGE_TEXT = {
  fontSize: 130,
  revealDuration: 350,
  holdDuration: 5000,
  dissolveDuration: 1600,
  dissolveStyle: 'fall',
  exclusive: false,
} as const;

export function mountFireworksShow(el: HTMLElement, options: FireworksMountOptions = {}): FireworksInstance {
  const read = (): FireworksSettings => {
    const style = getComputedStyle(el);
    const s = readFireworksSettings((name) => style.getPropertyValue(name));
    return options.silent ? { ...s, sound: false } : s;
  };

  let settings = read();

  // Two children of the placeholder, which morphdom leaves alone: the sky the
  // engine draws in, and the clock to midnight. They are separate so the
  // template can fade the fireworks (`.ol-fireworks-sky`) and not the clock.
  // An overlay from before version 3 styles neither and fades the placeholder
  // itself, which still works: its clock never shows (the setting reads off).
  const sky = document.createElement('div');
  sky.className = 'ol-fireworks-sky';
  const clockEl = document.createElement('div');
  clockEl.className = 'ol-fireworks-clock';
  const clockLabel = document.createElement('div');
  clockLabel.className = 'ol-fireworks-clock-label';
  const clockTime = document.createElement('div');
  clockTime.className = 'ol-fireworks-clock-time';
  const digitMeasure = document.createElement('canvas').getContext('2d');

  /**
   * The widest of the ten digits in the clock's current font, in em, or null
   * when it cannot be measured. Most fonts (Albert Sans and Lexend included)
   * have no tabular digits, so `tabular-nums` changes nothing and the text
   * would change width every second.
   */
  function widestDigitEm(target: HTMLElement): number | null {
    if (!digitMeasure) return null;
    const cs = getComputedStyle(target);
    const size = parseFloat(cs.fontSize);
    if (!size) return null;
    digitMeasure.font = `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
    let widest = 0;
    for (const d of '0123456789') widest = Math.max(widest, digitMeasure.measureText(d).width);
    return widest > 0 ? widest / size : null;
  }

  /**
   * Writes the clock with every digit in a box as wide as the widest digit, so
   * the clock holds still when it is right-aligned or centered. Measured on
   * every write, so a late-loading or newly picked font corrects itself on the
   * next second. The box is styled here, not in the template, so overlays
   * installed before this need no update.
   */
  function writeClockDigits(target: HTMLElement, text: string): void {
    const em = widestDigitEm(target);
    if (em === null) {
      target.textContent = text;
      return;
    }
    target.replaceChildren(
      ...Array.from(text, (ch) => {
        if (ch < '0' || ch > '9') return document.createTextNode(ch);
        const cell = document.createElement('span');
        cell.style.cssText = `display:inline-block;width:${em}em;text-align:center`;
        cell.textContent = ch;
        return cell;
      }),
    );
  }
  clockEl.append(clockLabel, clockTime);
  el.append(sky, clockEl);

  const engine = new GrandFireworks({
    container: sky,
    // Fullscreen keeps the engine on WebGL 2; contained mode drops to Canvas 2D.
    // Its root is a fixed layer INSIDE the placeholder, so the template's
    // opacity and stacking still apply to it.
    mode: 'fullscreen',
    zIndex: 0,
    background: false,
    ...engineOptions(settings),
    // OBS reports the streamer's own reduced-motion setting, and the show is
    // for the viewers: the streamer chose fireworks by adding the source.
    performance: { preset: settings.quality, respectReducedMotion: false },
  });
  // On the engine's own layer, not the placeholder: morphdom resets the
  // placeholder's attributes on every render, but leaves its children alone.
  el.querySelector('.grand-fireworks-root')?.setAttribute('data-credit', ENGINE_NOTICE);
  applyPalette(settings);

  let destroyed = false;
  let clockOffset = 0;
  /** ms since the nearest New Year's midnight at the previous tick, null = not New Year. */
  let lastSince: number | null = null;

  const now = (): number => Date.now() + clockOffset;

  /**
   * A named theme goes through setColorTheme(), which also recolors what is
   * already in the sky; a custom pool is set as plain palettes. A style switch
   * clears the palettes it owns, so this runs again after every look change.
   */
  function applyPalette(s: FireworksSettings): void {
    const palette = paletteFor(s);
    if ('palettes' in palette) engine.setOptions({ colorTheme: 'default', show: { palettes: palette.palettes } });
    else engine.setColorTheme(palette.theme);
  }

  function applySettings(next: FireworksSettings): void {
    const prev = settings;
    settings = next;
    if (next.look !== prev.look) engine.setStyle(next.look);
    engine.setOptions(engineOptions(next));
    if (next.look !== prev.look || next.theme !== prev.theme || next.colors.join() !== prev.colors.join()) applyPalette(next);
    if (next.sound && !prev.sound) engine.enableSound();
    if (!next.sound && prev.sound) engine.disableSound();
    if (next.timeZone !== prev.timeZone) {
      // Another midnight. A rehearsal's shifted clock belongs to the old one,
      // and the jump between the two is not time passing, so no cue fires on it.
      clockOffset = 0;
      lastSince = null;
    }
  }

  function syncRunning(msToMidnight: number | null): void {
    const want = shouldRun(settings.when, msToMidnight, settings.afterMinutes, TEXT_LEAD_MS);
    const state = engine.getStats().state;
    if (want && (state === 'idle' || state === 'stopped')) engine.start();
    else if (!want && state === 'running') void engine.stop();
  }

  function fire(cue: ReturnType<typeof newYearCues>[number]['cue']): void {
    if (cue.kind === 'number') {
      void engine.launchText(String(cue.n), NUMBER_TEXT);
    } else if (cue.kind === 'message') {
      const holder = el.closest<HTMLElement>('[data-midnight-text]');
      void engine.launchText(midnightMessage(holder?.dataset.midnightText ?? '', cue.year), MESSAGE_TEXT);
    } else if (cue.kind === 'finale') {
      engine.launchFinale({ stopAfter: false });
    }
  }

  /**
   * The clock's text and label are written only when they change; whether it
   * shows is the `data-visible` attribute, so the template's CSS decides how
   * it fades in and out.
   */
  function drawClock(msToMidnight: number | null): void {
    const text = clockShows(settings.clock, settings.when) ? clockText(msToMidnight) : null;
    if (text !== null && clockTime.textContent !== text) writeClockDigits(clockTime, text);
    const label = el.closest<HTMLElement>('[data-clock-label]')?.dataset.clockLabel?.trim() ?? '';
    if (clockLabel.textContent !== label) clockLabel.textContent = label;
    clockEl.toggleAttribute('data-visible', text !== null);
  }

  function tickClock(): void {
    const clock = newYearClock(new Date(now()), settings.timeZone);
    syncRunning(clock ? clock.msToMidnight : null);
    // The clock counts to the next New Year from any day, not only on the 31st.
    drawClock(msToNextNewYear(new Date(now()), settings.timeZone));
    if (!clock) {
      lastSince = null;
      return;
    }
    const since = -clock.msToMidnight;
    if (lastSince !== null && since > lastSince) {
      for (const { at, cue } of newYearCues(settings.when, clock.year, settings.afterMinutes, TEXT_LEAD_MS)) {
        if (at > lastSince && at <= since && since - at < STALE_CUE_MS) fire(cue);
      }
    }
    lastSince = since;
  }

  const lookTimer = window.setInterval(() => {
    if (destroyed) return;
    const next = read();
    if (JSON.stringify(next) !== JSON.stringify(settings)) applySettings(next);
  }, LOOK_INTERVAL_MS);

  const clockTimer = window.setInterval(() => {
    if (!destroyed) tickClock();
  }, CLOCK_INTERVAL_MS);
  tickClock();

  return {
    rehearse(): void {
      clockOffset = rehearsalOffset(Date.now(), settings.timeZone);
      // Read the shifted clock as "already here", so no cue from the real
      // clock's position fires on the jump.
      const clock = newYearClock(new Date(now()), settings.timeZone);
      lastSince = clock ? -clock.msToMidnight : null;
      tickClock();
    },
    destroy(): void {
      destroyed = true;
      window.clearInterval(lookTimer);
      window.clearInterval(clockTimer);
      engine.destroy();
      sky.remove();
      clockEl.remove();
    },
  };
}
