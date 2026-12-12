import { DEFAULT_EXIT, type ExitPreset } from './exits';
import type { Point, Pose } from './geometry';

/** One shape a chatter added, as the server sends it. */
export interface ArtShape {
  /** Corners of the polygon, 3 to 30. */
  points: number;
  /** The palette number chat typed, 1-based. */
  color: number;
  /** 0.05 to 1. */
  opacity: number;
  /** The chatter's login. Used for "by chatter" ordering only. */
  chatter: string;
}

/** Everything that decides what a round looks like. The same round draws the same art everywhere. */
export interface ArtRound {
  seed: number;
  shapes: ArtShape[];
  /** Hex colors, numbered from 1 in chat. */
  palette: string[];
  /** A formation id from formations.json. */
  formation: string;
}

export type BlendMode = 'difference' | 'screen' | 'exclusion' | 'add' | 'none';
export type SpinDirection = 'random' | 'same' | 'alternating';
export type TriangleOrder = 'color' | 'chatter' | 'shuffle';

/** The streamer's look settings. Only the renderer reads these; they never change the timeline. */
export interface ArtLook {
  blend: BlendMode;
  direction: SpinDirection;
  /** Multiplies the spin of act 1 and the turn of the hold. 1 = as designed. */
  speed: number;
  order: TriangleOrder;
  /** How the formation leaves in act 5. Every preset fits the same window. */
  exit: ExitPreset;
}

export const DEFAULT_LOOK: ArtLook = { blend: 'difference', direction: 'random', speed: 1, order: 'shuffle', exit: DEFAULT_EXIT };

/**
 * What a formation is told about one triangle. Formations are pure: the same
 * input always gives the same pose.
 */
export interface FormationInput {
  /** This triangle's index after ordering, 0 to count - 1. */
  j: number;
  /** Total triangles in the round. */
  count: number;
  /** Where the triangle is at the end of the split act. */
  start: Pose;
  /** The triangle's apex angle in radians (2 * PI / points of its shape): fat for a triangle, a sliver for a 30-gon. */
  apex: number;
  /**
   * Where this triangle falls, from 0 to 1, if the triangles share a circle in
   * order with room in proportion to their width (the middle of its share).
   * A shape's triangles always add up to a full turn, so shared this way every
   * shape gets an equal slice, however many points it has. `j / count` shares
   * the circle evenly per triangle instead.
   */
  share: number;
  center: Point;
  /** The size of the formation area, in pixels. */
  radius: number;
  /** Per-round randomness: the same n always gives the same number in [0, 1) within one round. */
  rand: (n: number) => number;
}

/** An extra copy of every triangle: reflect across the horizontal line through the center first if `mirror`, then rotate. */
export interface MirrorCopy {
  rotate: number;
  mirror: boolean;
}

/**
 * A formation. Each lives in its own file in ./formations/ and is found
 * automatically; its name and rarity live in formations.json. Nothing else in
 * the game knows about a specific formation.
 */
export interface Formation {
  id: string;
  /** Where triangle j of N goes. */
  target(input: FormationInput): Pose;
  /** Extra copies drawn around the center (the kaleidoscope's mirrors). The original is always drawn. */
  copies?(input: { count: number; rand: (n: number) => number }): MirrorCopy[];
  /** How fast the formation turns while it holds: 1 is the default, 0 stands still. */
  holdSpin?: number;
}
