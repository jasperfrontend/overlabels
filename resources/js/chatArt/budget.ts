import type { ArtShape } from './types';

/** The fewest points a shape can have. */
export const MIN_POINTS = 3;

/**
 * The stack's point budget, applied in chat order: every shape spends its
 * points, and the shape that would go over gets what is left instead of
 * being refused, so a command never vanishes without a trace. Fewer than
 * MIN_POINTS left means the stack is full and later shapes are not added.
 *
 * The server applies the same rule when a shape arrives; this copy is for
 * sample stacks (scrubber, designer preview). A budget of 0 means no budget.
 */
export function fitToBudget(shapes: ArtShape[], budget: number): ArtShape[] {
  if (budget <= 0) return shapes;
  const fitted: ArtShape[] = [];
  let left = budget;
  for (const shape of shapes) {
    if (left < MIN_POINTS) break;
    const points = Math.min(shape.points, left);
    fitted.push(points === shape.points ? shape : { ...shape, points });
    left -= points;
  }
  return fitted;
}

/** Points still free in a stack, never below 0. A budget of 0 means no budget, so nothing is counted. */
export function pointsLeft(shapes: ArtShape[], budget: number): number {
  if (budget <= 0) return Infinity;
  return Math.max(0, budget - shapes.reduce((sum, s) => sum + s.points, 0));
}
