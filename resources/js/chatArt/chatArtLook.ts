import { EXIT_PRESETS } from './exits';
import { DEFAULT_LOOK, type ArtLook, type BlendMode, type SpinDirection, type TriangleOrder } from './types';

/**
 * The overlay's look, read from CSS custom properties on `.ol-chat-art`, the
 * way the Plinko board and the duck pond read theirs. The overlay document's
 * controls write these properties, so the designer repaints the art live.
 * Anything unset or unknown falls back to the default.
 */
export interface StageLook {
  art: ArtLook;
  /** Whether the formation's name shows during the hold. */
  showName: boolean;
  /** The numbers, the points left and the formation name. */
  text: string;
  /** The countdown bar while it runs. */
  accent: string;
  font: string;
}

export const DEFAULT_STAGE_LOOK: StageLook = {
  art: DEFAULT_LOOK,
  showName: true,
  text: '#f4f1ff',
  accent: '#22d3ee',
  font: 'system-ui, sans-serif',
};

const BLENDS: BlendMode[] = ['difference', 'screen', 'exclusion', 'add', 'none'];
const DIRECTIONS: SpinDirection[] = ['random', 'same', 'alternating'];
const ORDERS: TriangleOrder[] = ['shuffle', 'color', 'chatter'];

function pick<T extends string>(value: string, allowed: readonly T[], fallback: T): T {
  return (allowed as readonly string[]).includes(value) ? (value as T) : fallback;
}

/** `get` returns a custom property's value, trimmed ('' when unset). */
export function parseLook(get: (name: string) => string): StageLook {
  const speed = Number.parseFloat(get('--art-speed'));
  const showName = get('--art-show-name');
  return {
    art: {
      blend: pick(get('--art-blend'), BLENDS, DEFAULT_LOOK.blend),
      direction: pick(get('--art-direction'), DIRECTIONS, DEFAULT_LOOK.direction),
      order: pick(get('--art-order'), ORDERS, DEFAULT_LOOK.order),
      speed: Number.isFinite(speed) && speed > 0 ? Math.min(4, speed) : DEFAULT_LOOK.speed,
      exit: pick(get('--art-exit'), EXIT_PRESETS, DEFAULT_LOOK.exit),
    },
    showName: showName === '' ? DEFAULT_STAGE_LOOK.showName : showName !== '0' && showName !== 'false',
    text: get('--art-text') || DEFAULT_STAGE_LOOK.text,
    accent: get('--art-accent') || DEFAULT_STAGE_LOOK.accent,
    font: get('--art-font') || DEFAULT_STAGE_LOOK.font,
  };
}
