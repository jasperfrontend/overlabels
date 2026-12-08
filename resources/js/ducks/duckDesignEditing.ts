/**
 * Editing a duck design: the labels, the colour regions and the rules for
 * turning the bench into a saved design. Shared by the Duck Designer on /ducks
 * and the Overlabels extension panel (XP4), so both edit a duck the same way
 * and save the same shape (DuckDesignRules checks it on the server).
 */
import type { DuckDesign, Patch } from './duckSprites';

export type ColourRegion = 'H' | 'K' | 'E' | 'P' | 'N' | 'R' | 'W' | 'F' | 'S' | 'T' | 'B';

export const COLOUR_GROUPS: { title: string; regions: { key: ColourRegion; label: string }[] }[] = [
  {
    title: 'Head',
    regions: [
      { key: 'H', label: 'Head' },
      { key: 'K', label: 'Crown' },
      { key: 'E', label: 'Eye' },
      { key: 'B', label: 'Bill' },
    ],
  },
  {
    title: 'Body',
    regions: [
      { key: 'N', label: 'Neck ring' },
      { key: 'R', label: 'Breast' },
      { key: 'W', label: 'Back' },
      { key: 'F', label: 'Flank' },
      { key: 'S', label: 'Wing mark' },
      { key: 'T', label: 'Tail' },
    ],
  },
];

export const PATCH_LABELS: Record<Patch, string> = {
  eyeband: 'Eye band',
  crescent: 'Crescent',
  bigwhite: 'Big white cheek',
  spot: 'Cheek spot',
  nape: 'Nape',
  harlequin: 'Harlequin marks',
  hood: 'Hood',
  cheekdark: 'Dark cheek',
  mandarin: 'Mandarin stripe',
  face: 'Face mask',
  neckstripe: 'Neck stripe',
  whitecheek: 'White cheek',
  wood: 'Wood duck stripes',
};

export const CREST_LABELS: [NonNullable<DuckDesign['crest']> | '', string][] = [
  ['', 'None'],
  ['tuft', 'Tuft'],
  ['slick', 'Slicked back'],
  ['big', 'Big fan'],
];

export const TAIL_LABELS: [NonNullable<DuckDesign['tail']> | '', string][] = [
  ['', 'Normal'],
  ['long', 'Long'],
  ['stiff', 'Stiff'],
];

export type Bill = 'normal' | 'bigbill' | 'longbill' | 'knob';

export const BILL_LABELS: [Bill, string][] = [
  ['normal', 'Normal'],
  ['bigbill', 'Wide'],
  ['longbill', 'Long'],
  ['knob', 'Knob'],
];

/** A region's colour as the picker shows it; the eye and patch have defaults when unset. */
export function colourOf(design: DuckDesign, region: ColourRegion): string {
  if (region === 'E') return design.E ?? '#111111';
  if (region === 'P') return design.P ?? '#ffffff';
  return design[region];
}

/** A colour as typed: "#1D1D1D" or "1d1d1d" both become "#1d1d1d"; anything else is null. */
export function normalHex(value: string): string | null {
  const hex = value.trim().toLowerCase().replace(/^#?/, '#');
  return /^#[0-9a-f]{6}$/.test(hex) ? hex : null;
}

export function billOf(design: DuckDesign): Bill {
  return design.bigbill ? 'bigbill' : design.longbill ? 'longbill' : design.knob ? 'knob' : 'normal';
}

export function withBill(design: DuckDesign, bill: Bill): DuckDesign {
  return { ...design, bigbill: bill === 'bigbill', longbill: bill === 'longbill', knob: bill === 'knob' };
}

/** The design as it is saved: unset switches and false flags left out, the patch colour only with a patch. */
export function cleanDesign(d: DuckDesign): DuckDesign {
  const out: DuckDesign = { H: d.H, K: d.K, N: d.N, R: d.R, F: d.F, W: d.W, S: d.S, T: d.T, B: d.B };
  if (d.E) out.E = d.E;
  if (d.patch) {
    out.patch = d.patch;
    out.P = d.P ?? '#ffffff';
  }
  if (d.crest) out.crest = d.crest;
  if (d.tail) out.tail = d.tail;
  for (const flag of ['big', 'knob', 'longbill', 'bigbill', 'sail'] as const) if (d[flag]) out[flag] = true;
  if (d.preset) out.preset = d.preset;
  return out;
}
