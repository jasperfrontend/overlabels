import catalogue from './formations.json';

/**
 * The reveal's timeline in milliseconds from the reveal start. It lives in
 * formations.json because the server reads it too: it must know when a round
 * is over to accept the next shape and to start the cooldown.
 */
export interface Timeline {
  /** Act 1: the shapes have finished scattering from the center. */
  scatterEnd: number;
  /** Act 2 starts: every polygon splits into its triangles. */
  splitStart: number;
  /** The triangles have finished pulling apart. They keep circling until act 3. */
  splitEnd: number;
  /** Act 3 starts: the triangles fly into the formation. */
  flyStart: number;
  /** How long one triangle's flight takes. */
  flyPerTriangle: number;
  /** The last triangle leaves this much later than the first. */
  flyStagger: number;
  /** Act 4 starts: the formation holds, turns and breathes. */
  holdStart: number;
  /** Act 5 starts: the exit. */
  exitStart: number;
  /** The round is over. */
  end: number;
}

export const TIMELINE: Timeline = catalogue.timeline;

export type Act = 'spin' | 'split' | 'fly' | 'hold' | 'exit' | 'done';

export function actAt(t: number, timeline: Timeline = TIMELINE): Act {
  if (t < timeline.splitStart) return 'spin';
  if (t < timeline.flyStart) return 'split';
  if (t < timeline.holdStart) return 'fly';
  if (t < timeline.exitStart) return 'hold';
  if (t < timeline.end) return 'exit';
  return 'done';
}
