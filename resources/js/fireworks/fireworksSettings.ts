/**
 * The fireworks show's settings and its New Year clock, as pure functions.
 *
 * The overlay's controls reach the show as CSS custom properties on the
 * `[[[fireworks_show]]]` placeholder (read by readFireworksSettings), plus the
 * midnight message, which is text and so rides an HTML attribute instead (a
 * value with a quote in it cannot break an attribute the way it breaks a CSS
 * string). engineOptions() turns them into grand-fireworks-js options.
 *
 * Midnight is the one of the computer running OBS, unless the streamer names a
 * time zone: someone streaming from Spain through a PC in England has an OBS
 * whose midnight is an hour after theirs (`timeZone`).
 */

export type FireworksLook = 'classic' | 'oldSchool' | 'thin' | 'medium' | 'cinematic' | 'bold' | 'spectacle' | 'mixed';
export type FireworksTheme = 'default' | 'iceBlue' | 'emberRed' | 'neonGreen' | 'goldenSun' | 'royalPurple' | 'festival' | 'custom';
export type FireworksQuality = 'low' | 'medium' | 'high' | 'ultra';
/**
 * always: fireworks all the time, no countdown.
 * countdown: fireworks all the time, and on New Year's Eve a countdown from
 *   ten and a finale at midnight.
 * midnight: a quiet sky until the countdown, then the finale and a show for
 *   `afterMinutes`, then quiet again.
 */
export type FireworksWhen = 'always' | 'countdown' | 'midnight';
export type FireworksBoomStyle = 'classic' | 'deep' | 'artillery' | 'double' | 'rolling' | 'mixed';
/**
 * The clock that counts down to midnight on New Year's Eve, until the
 * fireworks take the last ten seconds over.
 * midnight: only when When is `midnight`, where the sky is otherwise empty.
 * on: in both New Year modes.
 * off: never.
 */
export type FireworksClock = 'midnight' | 'on' | 'off';

export interface FireworksSettings {
  look: FireworksLook;
  theme: FireworksTheme;
  colors: string[];
  intensity: number;
  speed: number;
  size: number;
  quality: FireworksQuality;
  sound: boolean;
  volume: number;
  /** The engine's `sound.ambience`: a looping hiss under the show, 0 to 0.12. */
  ambience: number;
  stereo: boolean;
  whistleChance: number;
  boomStyle: FireworksBoomStyle;
  boomVariation: number;
  nearBoomMultiplier: number;
  finaleRhythm: boolean;
  maxVoices: number;
  when: FireworksWhen;
  afterMinutes: number;
  clock: FireworksClock;
  /** An IANA time zone whose midnight counts, or LOCAL_TIME for the computer's own. */
  timeZone: string;
}

export const LOOKS: readonly FireworksLook[] = ['classic', 'oldSchool', 'thin', 'medium', 'cinematic', 'bold', 'spectacle', 'mixed'];
export const THEMES: readonly FireworksTheme[] = ['default', 'iceBlue', 'emberRed', 'neonGreen', 'goldenSun', 'royalPurple', 'festival', 'custom'];
export const QUALITIES: readonly FireworksQuality[] = ['low', 'medium', 'high', 'ultra'];
export const WHENS: readonly FireworksWhen[] = ['always', 'countdown', 'midnight'];
export const BOOM_STYLES: readonly FireworksBoomStyle[] = ['classic', 'deep', 'artillery', 'double', 'rolling', 'mixed'];
export const CLOCKS: readonly FireworksClock[] = ['midnight', 'on', 'off'];

/** The `timeZone` that means the clock of the computer running OBS. */
export const LOCAL_TIME = 'local';

/** The loudest background hiss the engine allows; the control is a percent of it. */
export const MAX_AMBIENCE = 0.12;

export const DEFAULT_SETTINGS: FireworksSettings = {
  look: 'cinematic',
  theme: 'festival',
  colors: [],
  intensity: 0.6,
  speed: 1,
  size: 1,
  quality: 'high',
  sound: true,
  volume: 0.5,
  // Off, where the engine's own default is a faint hiss that sounds like rain.
  // An overlay from version 1 has no control for it, so it falls back to this.
  ambience: 0,
  stereo: true,
  whistleChance: 0.03,
  boomStyle: 'mixed',
  boomVariation: 0.25,
  nearBoomMultiplier: 1,
  finaleRhythm: true,
  maxVoices: 36,
  when: 'countdown',
  afterMinutes: 5,
  // Off, where the control's own default is `midnight`: an overlay from before
  // version 3 has no styles for the clock, so it must never draw one.
  clock: 'off',
  // Also what an overlay from before version 4 gets, which has no control for it.
  timeZone: LOCAL_TIME,
};

/** The countdown starts this many seconds before midnight. */
export const COUNTDOWN_FROM = 10;

/** Placeholder in the midnight message for the year that just began. */
export const YEAR_TOKEN = '{year}';

export const DEFAULT_MIDNIGHT_TEXT = `HAPPY ${YEAR_TOKEN}`;

const clamp = (value: number, min: number, max: number): number => Math.min(max, Math.max(min, value));

function pick<T extends string>(value: string, allowed: readonly T[], fallback: T): T {
  // The designer writes the choice exactly; a value typed by hand on the
  // Values tab may not be, so a case-folded match counts too (`oldschool`).
  const exact = allowed.find((a) => a === value);
  if (exact) return exact;
  const folded = allowed.find((a) => a.toLowerCase() === value.toLowerCase());
  return folded ?? fallback;
}

export function readFireworksSettings(get: (name: string) => string): FireworksSettings {
  const prop = (name: string): string =>
    get(name)
      .trim()
      .replace(/^["']|["']$/g, '');
  const num = (name: string, fallback: number, min: number, max: number): number => {
    const raw = prop(name);
    const value = Number.parseFloat(raw);
    return raw !== '' && Number.isFinite(value) ? clamp(value, min, max) : fallback;
  };
  const flag = (name: string, fallback: boolean): boolean => {
    const raw = prop(name).toLowerCase();
    if (raw === '1' || raw === 'true') return true;
    if (raw === '0' || raw === 'false') return false;
    return fallback;
  };

  return {
    look: pick(prop('--fw-look'), LOOKS, DEFAULT_SETTINGS.look),
    theme: pick(prop('--fw-theme'), THEMES, DEFAULT_SETTINGS.theme),
    colors: ['--fw-color-1', '--fw-color-2', '--fw-color-3'].map(prop).filter((c) => isHexColor(c)),
    intensity: num('--fw-intensity', 60, 5, 100) / 100,
    speed: num('--fw-speed', 100, 25, 300) / 100,
    size: num('--fw-size', 100, 40, 200) / 100,
    quality: pick(prop('--fw-quality'), QUALITIES, DEFAULT_SETTINGS.quality),
    sound: flag('--fw-sound', DEFAULT_SETTINGS.sound),
    volume: num('--fw-volume', 50, 0, 100) / 100,
    ambience: (num('--fw-ambience', 0, 0, 100) / 100) * MAX_AMBIENCE,
    stereo: flag('--fw-stereo', DEFAULT_SETTINGS.stereo),
    whistleChance: num('--fw-whistles', 3, 0, 100) / 100,
    boomStyle: pick(prop('--fw-boom-style'), BOOM_STYLES, DEFAULT_SETTINGS.boomStyle),
    boomVariation: num('--fw-boom-variation', 25, 0, 50) / 100,
    nearBoomMultiplier: num('--fw-near-booms', 100, 20, 1000) / 100,
    finaleRhythm: flag('--fw-finale-rhythm', DEFAULT_SETTINGS.finaleRhythm),
    maxVoices: Math.round(num('--fw-max-sounds', DEFAULT_SETTINGS.maxVoices, 4, 96)),
    when: pick(prop('--fw-when'), WHENS, DEFAULT_SETTINGS.when),
    afterMinutes: num('--fw-after-minutes', DEFAULT_SETTINGS.afterMinutes, 1, 120),
    clock: pick(prop('--fw-clock'), CLOCKS, DEFAULT_SETTINGS.clock),
    timeZone: readTimeZone(prop('--fw-time-zone')),
  };
}

/**
 * The engine takes hex colors only (it parses them itself). The designer's
 * color picker writes `#rrggbb`, or `#rrggbbaa` when a transparency is picked;
 * the alpha digits are dropped, since a see-through spark is the opacity
 * control's job.
 */
export function isHexColor(value: string): boolean {
  return /^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(value.trim());
}

/**
 * The grand-fireworks-js options for these settings, colors aside (see
 * paletteFor). Applying a change is one setOptions() call with these.
 *
 * `size` is the engine's zoom: above 1 the fireworks are bigger and closer.
 * The launch area is measured in screen widths, so it is widened by the
 * inverse of the zoom to keep launches across the whole screen.
 */
export function engineOptions(s: FireworksSettings): Record<string, unknown> {
  return {
    baseStyle: s.look,
    speedMultiplier: s.speed,
    performance: { preset: s.quality },
    visuals: { zoom: s.size },
    show: { intensity: s.intensity, launchHorizon: 1 / s.size },
    sound: {
      enabled: s.sound,
      volume: s.volume,
      ambience: s.ambience,
      stereo: s.stereo,
      whistleChance: s.whistleChance,
      boomStyle: s.boomStyle,
      boomVariation: s.boomVariation,
      nearBoomMultiplier: s.nearBoomMultiplier,
      finaleRhythm: s.finaleRhythm,
      maxVoices: s.maxVoices,
    },
  };
}

/**
 * The colors: a named engine theme, or a custom pool of the streamer's own
 * colors with each shell one of them. Custom with no color picked falls back
 * to Festival rather than showing nothing.
 */
export function paletteFor(s: FireworksSettings): { theme: Exclude<FireworksTheme, 'custom'> } | { palettes: string[] } {
  if (s.theme === 'custom' && s.colors.length > 0) {
    return { palettes: s.colors.map((c) => (c.trim().length === 9 ? c.trim().slice(0, 7) : c.trim())) };
  }
  return { theme: s.theme === 'custom' ? 'festival' : s.theme };
}

/** The message shown at midnight, with `{year}` filled in. */
export function midnightMessage(template: string, year: number): string {
  const text = template.trim() === '' ? DEFAULT_MIDNIGHT_TEXT : template.trim();
  return text.split(YEAR_TOKEN).join(String(year));
}

const zoneFormats = new Map<string, Intl.DateTimeFormat | null>();

/** The formatter that reads a zone's wall clock, or null for a zone this browser does not know. */
function zoneFormat(timeZone: string): Intl.DateTimeFormat | null {
  let format = zoneFormats.get(timeZone);
  if (format === undefined) {
    try {
      format = new Intl.DateTimeFormat('en-US', {
        timeZone,
        calendar: 'gregory',
        numberingSystem: 'latn',
        hourCycle: 'h23',
        year: 'numeric',
        month: 'numeric',
        day: 'numeric',
        hour: 'numeric',
        minute: 'numeric',
        second: 'numeric',
      });
    } catch {
      format = null;
    }
    zoneFormats.set(timeZone, format);
  }
  return format;
}

/** A zone the browser does not know falls back to the computer's own clock. */
function readTimeZone(value: string): string {
  return value !== '' && value !== LOCAL_TIME && zoneFormat(value) ? value : LOCAL_TIME;
}

/** What the wall clock in `timeZone` reads at a moment. `month` counts from 0, as Date does. */
function wallClock(at: Date, format: Intl.DateTimeFormat): { year: number; month: number; day: number; asUtc: number } {
  const part: Record<string, number> = {};
  for (const { type, value } of format.formatToParts(at)) part[type] = Number(value);
  return {
    year: part.year,
    month: part.month - 1,
    day: part.day,
    asUtc: Date.UTC(part.year, part.month - 1, part.day, part.hour, part.minute, part.second),
  };
}

/** The date at a moment, on the computer's clock or in a time zone. */
function dateIn(at: Date, timeZone: string): { year: number; month: number; day: number } {
  const format = timeZone === LOCAL_TIME ? null : zoneFormat(timeZone);
  return format ? wallClock(at, format) : { year: at.getFullYear(), month: at.getMonth(), day: at.getDate() };
}

/** The moment `year` begins, on the computer's clock or in a time zone, as ms since 1970. */
export function startOfYear(year: number, timeZone: string = LOCAL_TIME): number {
  const format = timeZone === LOCAL_TIME ? null : zoneFormat(timeZone);
  if (!format) return new Date(year, 0, 1, 0, 0, 0, 0).getTime();
  // How far the zone's clock is ahead of UTC then is how much earlier it is midnight there.
  const utc = Date.UTC(year, 0, 1);
  return utc - (wallClock(new Date(utc), format).asUtc - utc);
}

/**
 * Where a moment stands against the nearest New Year's midnight, on the
 * computer's clock or in `timeZone`.
 *
 * `msToMidnight` counts down to the coming midnight on December 31st and is
 * negative after it on January 1st (milliseconds since). Any other day of the
 * year is far away and reads as null: nothing about New Year applies then.
 * `year` is the year that begins at that midnight.
 */
export function newYearClock(now: Date, timeZone: string = LOCAL_TIME): { year: number; msToMidnight: number } | null {
  const today = dateIn(now, timeZone);
  if (today.month === 11 && today.day === 31) {
    const year = today.year + 1;
    return { year, msToMidnight: startOfYear(year, timeZone) - now.getTime() };
  }
  if (today.month === 0 && today.day === 1) {
    return { year: today.year, msToMidnight: startOfYear(today.year, timeZone) - now.getTime() };
  }
  return null;
}

/**
 * Whether the clock to midnight is on for these settings. Never when the show
 * has no New Year at all.
 */
export function clockShows(clock: FireworksClock, when: FireworksWhen): boolean {
  if (when === 'always') return false;
  return clock === 'on' || (clock === 'midnight' && when === 'midnight');
}

/**
 * Milliseconds to the next New Year's midnight, on the computer's clock or in
 * `timeZone`, for the clock. Any day of the year counts down, so the clock can be on screen weeks ahead;
 * January 1st is the one day with nothing to count (midnight just happened),
 * so it reads null.
 */
export function msToNextNewYear(now: Date, timeZone: string = LOCAL_TIME): number | null {
  const today = dateIn(now, timeZone);
  if (today.month === 0 && today.day === 1) return null;
  return startOfYear(today.year + 1, timeZone) - now.getTime();
}

/**
 * The clock's text at `msToMidnight`, or null when it is not on screen: from
 * the last ten seconds on (the fireworks count those), and when there is
 * nothing to count down to.
 *
 * A second shows until it has fully passed (seconds round up), so midnight
 * itself is the moment "1" ends. Days lead while there are any
 * (`11 days 04:12:37`); after that the leading unit is unpadded and drops away
 * as it runs out: `9:59:59`, then `59:59` in the last hour, then `59` in the
 * last minute, down to `11`.
 */
export function clockText(msToMidnight: number | null): string | null {
  if (msToMidnight === null) return null;
  const total = Math.ceil(msToMidnight / 1000);
  if (total <= COUNTDOWN_FROM) return null;
  const days = Math.floor(total / 86400);
  const hours = Math.floor((total % 86400) / 3600);
  const minutes = Math.floor((total % 3600) / 60);
  const seconds = total % 60;
  const pad = (n: number): string => String(n).padStart(2, '0');
  if (days > 0) return `${days} ${days === 1 ? 'day' : 'days'} ${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
  if (hours > 0) return `${hours}:${pad(minutes)}:${pad(seconds)}`;
  if (minutes > 0) return `${minutes}:${pad(seconds)}`;
  return String(seconds);
}

/**
 * How far before midnight the Midnight button starts: long enough to see the
 * clock count a few seconds and hand over to the fireworks at ten.
 */
export const REHEARSAL_SECONDS = 20;

/**
 * A clock offset that makes "now" read as `secondsBefore` seconds before New
 * Year's midnight. The designer's Midnight button and the product demo use it
 * to play the real countdown on any day of the year: the show runs its normal
 * rules against a shifted clock, so nothing in it knows it is a rehearsal.
 */
export function rehearsalOffset(realNow: number, timeZone: string = LOCAL_TIME, secondsBefore: number = REHEARSAL_SECONDS): number {
  const today = dateIn(new Date(realNow), timeZone);
  const year = today.month === 0 && today.day === 1 ? today.year : today.year + 1;
  return startOfYear(year, timeZone) - secondsBefore * 1000 - realNow;
}

/** A step the show takes at a moment of the New Year clock. */
export type NewYearCue =
  { kind: 'start' } | { kind: 'number'; n: number } | { kind: 'message'; year: number } | { kind: 'finale' } | { kind: 'stop' };

/**
 * The cues of one New Year, each at its own time, in ms relative to midnight
 * (negative is before). The text cues are fired `textLead` ms early, because
 * a text firework's rockets need that long to fly up and burst into shape;
 * that is what puts "10" in the sky at ten seconds to midnight, not 1.8 s later.
 *
 * `midnight` mode adds a start before the countdown (the sky is quiet until
 * then) and a stop after `afterMinutes`.
 */
export function newYearCues(when: FireworksWhen, year: number, afterMinutes: number, textLead: number): Array<{ at: number; cue: NewYearCue }> {
  if (when === 'always') return [];

  const cues: Array<{ at: number; cue: NewYearCue }> = [];
  if (when === 'midnight') cues.push({ at: -COUNTDOWN_FROM * 1000 - textLead - 500, cue: { kind: 'start' } });
  for (let n = COUNTDOWN_FROM; n >= 1; n--) {
    cues.push({ at: -n * 1000 - textLead, cue: { kind: 'number', n } });
  }
  cues.push({ at: -textLead, cue: { kind: 'message', year } });
  cues.push({ at: 0, cue: { kind: 'finale' } });
  if (when === 'midnight') cues.push({ at: afterMinutes * 60_000, cue: { kind: 'stop' } });

  return cues;
}

/**
 * Whether the sky should be running at `msToMidnight` (null = not New Year's
 * Eve or Day) when nothing else is going on. Used when the overlay loads or a
 * setting changes, so a source added at 00:02 in `midnight` mode joins the
 * show already running instead of waiting a year.
 */
export function shouldRun(when: FireworksWhen, msToMidnight: number | null, afterMinutes: number, textLead: number): boolean {
  if (when !== 'midnight') return true;
  if (msToMidnight === null) return false;
  const since = -msToMidnight;
  return since >= -(COUNTDOWN_FROM * 1000 + textLead + 500) && since < afterMinutes * 60_000;
}
