/** A browser source size in OBS pixels. */
export interface ObsSize {
  w: number;
  h: number;
}

/** What somebody types in by hand when the overlay fills the canvas. */
export const FULL_CANVAS: ObsSize = { w: 1920, h: 1080 };

/**
 * The overlay link as it is dragged into OBS.
 *
 * OBS reads `layer-name`, `layer-width` and `layer-height` off a dropped link,
 * names and sizes the new browser source with them, and takes them out of the
 * address it keeps (OBSBasic::AddDropURL). Without a size it uses the
 * streamer's own canvas, which is right for every full-screen overlay whatever
 * their resolution, so a size is only passed for one that is not.
 *
 * Built by hand, not with URLSearchParams: that writes a space as "+", which
 * OBS does not turn back, and the source would be called "Chat+Tower".
 */
export function obsDragUrl(url: string, name: string, size: ObsSize | null = null): string {
  const [address, fragment] = url.split('#', 2);
  const params = [`layer-name=${encodeURIComponent(name)}`];
  if (size) params.push(`layer-width=${size.w}`, `layer-height=${size.h}`);

  return `${address}${address.includes('?') ? '&' : '?'}${params.join('&')}${fragment === undefined ? '' : `#${fragment}`}`;
}
