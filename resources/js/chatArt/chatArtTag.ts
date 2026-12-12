/**
 * The `[[[chat_art]]]` tag and its placeholder.
 *
 * Same arrangement as `[[[duck_pond]]]` and `[[[plinko_board]]]`: a literal
 * pre-pass over the AUTHORED template source swaps the tag for a placeholder
 * div before the block engine and the tag pass run, so nothing here scans
 * substituted output. chatArtStage.ts mounts a canvas inside it. The tag is
 * the exact literal, no pipes or arguments; the look rides CSS custom
 * properties on the placeholder.
 */

export const CHAT_ART_TAG = '[[[chat_art]]]';

export const CHAT_ART_SELECTOR = '[data-chat-art]';

const PLACEHOLDER = '<div class="ol-chat-art" data-chat-art></div>';

export function sourceUsesChatArt(source: string): boolean {
  return source.includes(CHAT_ART_TAG);
}

export function replaceChatArtTags(source: string): string {
  return source.split(CHAT_ART_TAG).join(PLACEHOLDER);
}
