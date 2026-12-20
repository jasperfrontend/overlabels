/**
 * The `[[[fireworks_show]]]` tag and its placeholder.
 *
 * Same arrangement as `[[[snow_scene]]]` (see snow/snowTag.ts): a literal
 * pre-pass over the AUTHORED template source swaps the tag for a placeholder
 * div before the block engine and the tag pass run, so nothing here scans
 * substituted output. The fireworks module mounts the engine inside it.
 *
 * The tag is the exact literal, no pipes or arguments. The look, the amount,
 * the sound and the New Year countdown are CSS custom properties on the
 * placeholder (see fireworksSettings.ts), which is how the overlay's controls
 * reach the show.
 */

export const FIREWORKS_TAG = '[[[fireworks_show]]]';

export const FIREWORKS_SELECTOR = '[data-fireworks-show]';

const PLACEHOLDER = '<div class="ol-fireworks" data-fireworks-show></div>';

export function sourceUsesFireworks(source: string): boolean {
  return source.includes(FIREWORKS_TAG);
}

export function replaceFireworksTags(source: string): string {
  return source.split(FIREWORKS_TAG).join(PLACEHOLDER);
}
