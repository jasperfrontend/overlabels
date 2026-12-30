import { expandScene } from '@/utils/previewScene';
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import {
  clockShows,
  clockText,
  COUNTDOWN_FROM,
  DEFAULT_SETTINGS,
  engineOptions,
  LOCAL_TIME,
  midnightMessage,
  msToNextNewYear,
  newYearClock,
  newYearCues,
  paletteFor,
  readFireworksSettings,
  rehearsalOffset,
  shouldRun,
  startOfYear,
} from './fireworksSettings';
import { FIREWORKS_TAG, replaceFireworksTags, sourceUsesFireworks } from './fireworksTag';

const props = (values: Record<string, string>) => (name: string) => values[name] ?? '';
const LEAD = 1800;

describe('the fireworks tag', () => {
  it('swaps the literal tag for the placeholder and nothing else', () => {
    const html = `<div>${FIREWORKS_TAG}</div>[[[fireworks_show|upper]]]`;
    expect(sourceUsesFireworks(html)).toBe(true);
    expect(replaceFireworksTags(html)).toBe('<div><div class="ol-fireworks" data-fireworks-show></div></div>[[[fireworks_show|upper]]]');
  });
});

describe('readFireworksSettings', () => {
  it('reads every control off the custom properties', () => {
    const s = readFireworksSettings(
      props({
        '--fw-look': ' bold',
        '--fw-theme': 'custom',
        '--fw-color-1': '#ff0000',
        '--fw-color-2': '#00ff00cc',
        '--fw-color-3': 'not a color',
        '--fw-intensity': '80',
        '--fw-size': '150',
        '--fw-speed': '50',
        '--fw-quality': 'ultra',
        '--fw-sound': '0',
        '--fw-volume': '25',
        '--fw-ambience': '50',
        '--fw-stereo': '0',
        '--fw-whistles': '40',
        '--fw-boom-style': 'rolling',
        '--fw-boom-variation': '10',
        '--fw-near-booms': '300',
        '--fw-finale-rhythm': '0',
        '--fw-max-sounds': '12',
        '--fw-when': 'midnight',
        '--fw-after-minutes': '10',
        '--fw-clock': 'on',
        '--fw-time-zone': ' Europe/Madrid',
      }),
    );
    expect(s).toEqual({
      look: 'bold',
      theme: 'custom',
      colors: ['#ff0000', '#00ff00cc'],
      intensity: 0.8,
      speed: 0.5,
      size: 1.5,
      quality: 'ultra',
      sound: false,
      volume: 0.25,
      ambience: 0.06,
      stereo: false,
      whistleChance: 0.4,
      boomStyle: 'rolling',
      boomVariation: 0.1,
      nearBoomMultiplier: 3,
      finaleRhythm: false,
      maxVoices: 12,
      when: 'midnight',
      afterMinutes: 10,
      clock: 'on',
      timeZone: 'Europe/Madrid',
    });
  });

  it('falls back to the defaults for empty or unknown values', () => {
    expect(readFireworksSettings(props({ '--fw-look': 'sparkly', '--fw-when': 'later' }))).toEqual(DEFAULT_SETTINGS);
  });

  it('accepts a hand-typed choice in the wrong case', () => {
    expect(readFireworksSettings(props({ '--fw-look': 'oldschool', '--fw-theme': 'GOLDENSUN' }))).toMatchObject({
      look: 'oldSchool',
      theme: 'goldenSun',
    });
  });

  it('clamps numbers to what the engine can take', () => {
    const s = readFireworksSettings(props({ '--fw-intensity': '500', '--fw-size': '1', '--fw-speed': '-3' }));
    expect([s.intensity, s.size, s.speed]).toEqual([1, 0.4, 0.25]);
  });

  it('clamps the sound settings to the ranges the engine takes', () => {
    const s = readFireworksSettings(props({ '--fw-ambience': '400', '--fw-boom-variation': '90', '--fw-near-booms': '5', '--fw-max-sounds': '500' }));
    expect([s.ambience, s.boomVariation, s.nearBoomMultiplier, s.maxVoices]).toEqual([0.12, 0.5, 0.2, 96]);
  });

  it('plays no background hiss for an overlay that has no control for it', () => {
    // Version 1 of the overlay sets no --fw-ambience. The engine's own default
    // is a faint hiss that sounds like rain, so this must not be left to it.
    const s = readFireworksSettings(props({ '--fw-sound': '1', '--fw-volume': '50' }));
    expect(s.ambience).toBe(0);
    expect((engineOptions(s) as { sound: { ambience: number } }).sound.ambience).toBe(0);
  });
});

describe('engine options', () => {
  it('hands every sound setting to the engine under its own option name', () => {
    expect(engineOptions(DEFAULT_SETTINGS).sound).toEqual({
      enabled: true,
      volume: 0.5,
      ambience: 0,
      stereo: true,
      whistleChance: 0.03,
      boomStyle: 'mixed',
      boomVariation: 0.25,
      nearBoomMultiplier: 1,
      finaleRhythm: true,
      maxVoices: 36,
    });
  });

  it('keeps launches across the whole screen at any size', () => {
    const o = engineOptions({ ...DEFAULT_SETTINGS, size: 2 }) as { visuals: { zoom: number }; show: { launchHorizon: number } };
    expect(o.visuals.zoom).toBe(2);
    expect(o.show.launchHorizon).toBe(0.5);
  });

  it('uses a named theme, or the custom colors without their alpha', () => {
    expect(paletteFor({ ...DEFAULT_SETTINGS, theme: 'iceBlue' })).toEqual({ theme: 'iceBlue' });
    expect(paletteFor({ ...DEFAULT_SETTINGS, theme: 'custom', colors: ['#ff0000', '#00ff00cc'] })).toEqual({ palettes: ['#ff0000', '#00ff00'] });
  });

  it('falls back to Festival when Custom has no color', () => {
    expect(paletteFor({ ...DEFAULT_SETTINGS, theme: 'custom', colors: [] })).toEqual({ theme: 'festival' });
  });
});

describe('the New Year clock', () => {
  it('counts down on December 31st and up on January 1st, local time', () => {
    expect(newYearClock(new Date(2026, 11, 31, 23, 59, 50))).toEqual({ year: 2027, msToMidnight: 10_000 });
    expect(newYearClock(new Date(2027, 0, 1, 0, 2, 0))).toEqual({ year: 2027, msToMidnight: -120_000 });
  });

  it('is nowhere near on any other day', () => {
    expect(newYearClock(new Date(2026, 11, 30, 23, 59, 59))).toBeNull();
    expect(newYearClock(new Date(2027, 0, 2, 0, 0, 1))).toBeNull();
  });

  it('fills the year into the midnight message', () => {
    expect(midnightMessage('HAPPY {year}!', 2027)).toBe('HAPPY 2027!');
    expect(midnightMessage('  ', 2027)).toBe('HAPPY 2027');
  });

  it('rehearses from twenty seconds before the coming midnight on any day', () => {
    const real = new Date(2026, 5, 15, 14, 30).getTime();
    expect(newYearClock(new Date(real + rehearsalOffset(real)))).toEqual({ year: 2027, msToMidnight: 20_000 });

    const newYearsDay = new Date(2027, 0, 1, 9, 0).getTime();
    expect(newYearClock(new Date(newYearsDay + rehearsalOffset(newYearsDay)))).toEqual({ year: 2027, msToMidnight: 20_000 });
  });
});

describe('a time zone other than the computer running OBS', () => {
  // Fixed moments in UTC, so these hold whatever zone the test runs in.
  const at = (iso: string) => new Date(iso);

  it('goes off at midnight in Madrid for an OBS in England, an hour before London', () => {
    const now = at('2026-12-31T22:59:50Z');
    expect(newYearClock(now, 'Europe/Madrid')).toEqual({ year: 2027, msToMidnight: 10_000 });
    expect(newYearClock(now, 'Europe/London')).toEqual({ year: 2027, msToMidnight: 3_610_000 });
    expect(msToNextNewYear(now, 'Europe/Madrid')).toBe(10_000);
  });

  it('is already January 1st there while it is still December 31st elsewhere', () => {
    const now = at('2026-12-31T23:02:00Z');
    expect(newYearClock(now, 'Europe/Madrid')).toEqual({ year: 2027, msToMidnight: -120_000 });
    expect(msToNextNewYear(now, 'Europe/Madrid')).toBeNull();
    expect(newYearClock(now, 'America/Los_Angeles')).toEqual({ year: 2027, msToMidnight: 32_280_000 });
  });

  it('starts New Year in the furthest zones on the right day', () => {
    expect(newYearClock(at('2026-12-31T09:59:50Z'), 'Pacific/Kiritimati')).toEqual({ year: 2027, msToMidnight: 10_000 });
    expect(newYearClock(at('2027-01-01T10:59:50Z'), 'Pacific/Pago_Pago')).toEqual({ year: 2027, msToMidnight: 10_000 });
  });

  it('counts the days from summer without the clock change adding an hour', () => {
    expect(msToNextNewYear(at('2026-07-01T00:00:00Z'), 'Europe/Madrid')).toBe(Date.UTC(2026, 11, 31, 23) - Date.UTC(2026, 6, 1));
  });

  it('keeps the milliseconds, so the countdown stays on the beat', () => {
    expect(newYearClock(at('2026-12-31T22:59:50.250Z'), 'Europe/Madrid')?.msToMidnight).toBe(9_750);
  });

  it('rehearses against the midnight of the zone', () => {
    const real = at('2026-12-30T12:00:00Z').getTime();
    const shifted = new Date(real + rehearsalOffset(real, 'Asia/Kolkata'));
    expect(newYearClock(shifted, 'Asia/Kolkata')).toEqual({ year: 2027, msToMidnight: 20_000 });
  });

  it("uses the computer's own clock when none is picked, and for a zone that does not exist", () => {
    for (const value of ['', 'local', 'Europe/Atlantis']) {
      expect(readFireworksSettings(props({ '--fw-time-zone': value })).timeZone).toBe(LOCAL_TIME);
    }
    expect(startOfYear(2027)).toBe(new Date(2027, 0, 1).getTime());
  });

  it('labels every place on the list with the offset it has at New Year', () => {
    const recipe = readFileSync('resources/recipes/fireworks-overlay/fireworks.md', 'utf8');
    const line = recipe.split('\n').find((l) => l.includes('"value":"Europe/Madrid"')) ?? '';
    const choices = JSON.parse(line.slice(line.indexOf('['), line.indexOf('}]') + 2)) as { value: string; label: string }[];
    expect(choices[0].value).toBe(LOCAL_TIME);
    expect(choices.length).toBeGreaterThan(40);

    for (const { value, label } of choices.slice(1)) {
      expect(readFireworksSettings(props({ '--fw-time-zone': value })).timeZone).toBe(value);
      const minutes = (Date.UTC(2027, 0, 1) - startOfYear(2027, value)) / 60_000;
      const rest = Math.abs(minutes) % 60;
      const offset = `${minutes < 0 ? '-' : '+'}${Math.floor(Math.abs(minutes) / 60)}${rest ? `:${rest}` : ''}`;
      expect(label).toContain(`(UTC${offset})`);
      // The designer's column cuts a longer one off, offset first.
      expect(label.length).toBeLessThanOrEqual(48);

      // OBS brings its own browser, whose time zone data can be years old. A
      // place whose clock changed since (Vancouver, Calgary, Winnipeg and
      // Morocco in 2026, Fiji before) sits under a zone that did not.
      expect(Date.UTC(2022, 0, 1) - startOfYear(2022, value)).toBe(minutes * 60_000);
    }
  });
});

describe('the clock to midnight', () => {
  it('counts to the next New Year from any day, but not on New Year itself', () => {
    expect(msToNextNewYear(new Date(2026, 11, 20, 12, 0, 0))).toBe(new Date(2027, 0, 1).getTime() - new Date(2026, 11, 20, 12).getTime());
    expect(msToNextNewYear(new Date(2026, 11, 31, 23, 59, 30))).toBe(30_000);
    expect(msToNextNewYear(new Date(2027, 0, 2, 0, 0, 0))).toBe(new Date(2028, 0, 1).getTime() - new Date(2027, 0, 2).getTime());
    expect(msToNextNewYear(new Date(2027, 0, 1, 0, 0, 5))).toBeNull();
  });

  it('leads with the days while there are any', () => {
    expect(clockText(11 * 86_400_000 + 4 * 3600_000 + 12 * 60_000 + 37_000)).toBe('11 days 04:12:37');
    expect(clockText(86_400_000 + 5_000)).toBe('1 day 00:00:05');
    expect(clockText(86_400_000)).toBe('1 day 00:00:00');
    expect(clockText(86_400_000 - 1)).toBe('1 day 00:00:00');
    expect(clockText(86_400_000 - 1000)).toBe('23:59:59');
  });

  it('drops the hours in the last hour and the minutes in the last minute', () => {
    expect(clockText(10 * 3600_000)).toBe('10:00:00');
    expect(clockText(9 * 3600_000 + 59 * 60_000 + 59_000)).toBe('9:59:59');
    expect(clockText(3600_000)).toBe('1:00:00');
    expect(clockText(3600_000 - 1)).toBe('1:00:00');
    expect(clockText(59 * 60_000 + 12_000)).toBe('59:12');
    expect(clockText(5 * 60_000 + 7_000)).toBe('5:07');
    expect(clockText(60_000)).toBe('1:00');
    expect(clockText(59_000)).toBe('59');
  });

  it('shows a second until it has fully passed, and hands over to the fireworks at ten', () => {
    expect(clockText(10_500)).toBe('11');
    expect(clockText(10_001)).toBe('11');
    expect(clockText(10_000)).toBeNull();
    expect(clockText(0)).toBeNull();
    expect(clockText(-60_000)).toBeNull();
    expect(clockText(null)).toBeNull();
  });

  it('is on when the fireworks wait for midnight, or in both New Year modes when asked', () => {
    expect(clockShows('midnight', 'midnight')).toBe(true);
    expect(clockShows('midnight', 'countdown')).toBe(false);
    expect(clockShows('on', 'countdown')).toBe(true);
    expect(clockShows('on', 'always')).toBe(false);
    expect(clockShows('off', 'midnight')).toBe(false);
  });

  it('never shows in an overlay from before the clock, which has no styles for it', () => {
    const s = readFireworksSettings(props({ '--fw-when': 'midnight' }));
    expect(s.clock).toBe('off');
    expect(clockShows(s.clock, s.when)).toBe(false);
  });
});

describe('the countdown cues', () => {
  it("fires ten numbers a second apart, early by the rockets' flight, then the message and the finale", () => {
    const cues = newYearCues('countdown', 2027, 5, LEAD);
    expect(cues.map((c) => c.cue)).toEqual([
      ...Array.from({ length: COUNTDOWN_FROM }, (_, i) => ({ kind: 'number', n: COUNTDOWN_FROM - i })),
      { kind: 'message', year: 2027 },
      { kind: 'finale' },
    ]);
    expect(cues[0].at).toBe(-10_000 - LEAD);
    expect(cues[9].at).toBe(-1_000 - LEAD);
    expect(cues.at(-1)?.at).toBe(0);
  });

  it('has nothing to do when the show runs all the time without a countdown', () => {
    expect(newYearCues('always', 2027, 5, LEAD)).toEqual([]);
  });

  it('runs the midnight-only sky from just before the first number until the minutes after are over', () => {
    const firstNumber = -(COUNTDOWN_FROM * 1000 + LEAD);
    expect(shouldRun('midnight', null, 5, LEAD)).toBe(false);
    expect(shouldRun('midnight', -firstNumber + 1000, 5, LEAD)).toBe(false);
    expect(shouldRun('midnight', -firstNumber + 100, 5, LEAD)).toBe(true);
    expect(shouldRun('midnight', -4 * 60_000, 5, LEAD)).toBe(true);
    expect(shouldRun('midnight', -5 * 60_000, 5, LEAD)).toBe(false);
    expect(shouldRun('countdown', null, 5, LEAD)).toBe(true);
    expect(shouldRun('always', null, 5, LEAD)).toBe(true);
  });
});

describe('the Midnight preview scene', () => {
  it('expands to one rehearsal step', () => {
    expect(expandScene([{ event: 'fireworks.countdown' }], 0)).toEqual([{ kind: 'fireworks', payload: { rehearse: true } }]);
  });
});
