/**
 * The `[[[duck_pond]]]` tag and its placeholder.
 *
 * Same arrangement as `[[[snow_scene]]]`, `[[[plinko_board]]]` and
 * `[[[checkin_globe]]]`: a literal pre-pass over the AUTHORED template source
 * swaps the tag for a placeholder div before the block engine and the tag pass
 * run, so nothing here scans substituted output. duckPond.ts mounts a three.js
 * canvas inside it. The tag is the exact literal, no pipes or arguments; the
 * look rides CSS custom properties on the placeholder.
 */

export const DUCK_POND_TAG = '[[[duck_pond]]]';

export const DUCK_POND_SELECTOR = '[data-duck-pond]';

const PLACEHOLDER = '<div class="ol-duck-pond" data-duck-pond></div>';

export function sourceUsesDuckPond(source: string): boolean {
  return source.includes(DUCK_POND_TAG);
}

export function replaceDuckPondTags(source: string): string {
  return source.split(DUCK_POND_TAG).join(PLACEHOLDER);
}
