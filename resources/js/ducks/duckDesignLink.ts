import { toDesign } from './duckDesignStore';
import { DESIGN_PATCHES, type DuckDesign, SPECIES } from './duckSprites';

/**
 * A Duck Designer design as a short piece of URL (`/ducks?d=...`), so the
 * address bar always holds the duck on the bench: reload, reopen-closed-tab
 * and a link sent to a friend all land on the exact same duck. The same string
 * is the page's local draft, which is what brings a guest's duck back after
 * the Twitch login (that returns to a bare /ducks).
 *
 * Bytes, then base64url without padding (about 50 characters):
 *   0      format version (1)
 *   1      patch index + 1 (0 = none) << 4 | crest index + 1 << 2 | tail index + 1
 *   2      flags: big, knob, longbill, bigbill, sail (bits 0-4), eye colour present (bit 5)
 *   3      species index + 1 (0 = none)
 *   4-30   H K N R F W S T B, three bytes each
 *   then   E (if bit 5), then P (if a patch)
 *
 * THE LISTS BELOW ARE PART OF THE FORMAT. Indices go into links people have
 * shared, so a patch, crest, tail or species may only ever be APPENDED. A
 * reorder silently turns every shared duck into another one; the pinned link
 * in duckDesignLink.test.ts fails if that happens.
 */

const VERSION = 1;
const REQUIRED = ['H', 'K', 'N', 'R', 'F', 'W', 'S', 'T', 'B'] as const;
const CRESTS = ['tuft', 'slick', 'big'] as const;
const TAILS = ['long', 'stiff'] as const;
const FLAGS = ['big', 'knob', 'longbill', 'bigbill', 'sail'] as const;
const EYE_BIT = 1 << 5;
const PRESETS = SPECIES.map((s) => s.key);

function colourBytes(hex: string): number[] {
  const n = parseInt(hex.slice(1), 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}

function colourAt(bytes: Uint8Array, at: number): string {
  return '#' + [bytes[at], bytes[at + 1], bytes[at + 2]].map((b) => b.toString(16).padStart(2, '0')).join('');
}

function toBase64Url(bytes: number[]): string {
  return btoa(String.fromCharCode(...bytes))
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '');
}

function fromBase64Url(text: string): Uint8Array | null {
  if (!/^[A-Za-z0-9_-]{1,100}$/.test(text)) return null;
  try {
    const binary = atob(text.replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from(binary, (c) => c.charCodeAt(0));
  } catch {
    return null;
  }
}

/** The design as a link value. Expects a clean design (the designer's cleanDesign()). */
export function encodeDesign(design: DuckDesign): string {
  const patch = design.patch ? DESIGN_PATCHES.indexOf(design.patch) + 1 : 0;
  const crest = design.crest ? CRESTS.indexOf(design.crest) + 1 : 0;
  const tail = design.tail ? TAILS.indexOf(design.tail) + 1 : 0;
  let flags = 0;
  FLAGS.forEach((flag, i) => {
    if (design[flag]) flags |= 1 << i;
  });
  if (design.E) flags |= EYE_BIT;
  const preset = design.preset ? PRESETS.indexOf(design.preset) + 1 : 0;

  const bytes = [VERSION, (patch << 4) | (crest << 2) | tail, flags, preset];
  for (const region of REQUIRED) bytes.push(...colourBytes(design[region]));
  if (design.E) bytes.push(...colourBytes(design.E));
  if (patch) bytes.push(...colourBytes(design.P ?? '#ffffff'));

  return toBase64Url(bytes);
}

/** A link value back into a design, or null for anything that is not exactly one. */
export function decodeDesign(text: string | null | undefined): DuckDesign | null {
  if (!text) return null;
  const bytes = fromBase64Url(text);
  if (!bytes || bytes.length < 4 || bytes[0] !== VERSION) return null;

  const patch = bytes[1] >> 4;
  const crest = (bytes[1] >> 2) & 3;
  const tail = bytes[1] & 3;
  const flags = bytes[2];
  const preset = bytes[3];
  const hasEye = (flags & EYE_BIT) !== 0;

  if (patch > DESIGN_PATCHES.length || crest > CRESTS.length || tail > TAILS.length || preset > PRESETS.length) return null;
  if (flags >> 6 !== 0) return null;
  if (bytes.length !== 4 + REQUIRED.length * 3 + (hasEye ? 3 : 0) + (patch ? 3 : 0)) return null;

  let at = 4;
  const design: Record<string, unknown> = {};
  for (const region of REQUIRED) {
    design[region] = colourAt(bytes, at);
    at += 3;
  }
  if (hasEye) {
    design.E = colourAt(bytes, at);
    at += 3;
  }
  if (patch) {
    design.patch = DESIGN_PATCHES[patch - 1];
    design.P = colourAt(bytes, at);
  }
  if (crest) design.crest = CRESTS[crest - 1];
  if (tail) design.tail = TAILS[tail - 1];
  FLAGS.forEach((flag, i) => {
    if (flags & (1 << i)) design[flag] = true;
  });
  if (preset) design.preset = PRESETS[preset - 1];

  return toDesign(design);
}

const DRAFT_KEY = 'overlabels:duck-draft';

/** The duck last on the bench in this browser, if any. Storage can be off or full: never throw. */
export function readDraft(): DuckDesign | null {
  try {
    return decodeDesign(window.localStorage.getItem(DRAFT_KEY));
  } catch {
    return null;
  }
}

export function writeDraft(code: string): void {
  try {
    window.localStorage.setItem(DRAFT_KEY, code);
  } catch {
    // Private mode or a full store: the URL still holds the duck.
  }
}
