import { latLngToUnitVector } from './landmask';

/**
 * At full size, names fade in between these two values of cos(how far the pin
 * has turned round the spin axis from the meridian facing the viewer): fully
 * shown within about 53 degrees of it, gone beyond about 66, so the crowded
 * left and right edges carry pins without names.
 */
const NAME_FADE_FROM = 0.4;
const NAME_FADE_TO = 0.6;

/** The --globe-zoom at which there is room to name every pin in sight. */
const ALL_NAMES_ZOOM = 70;
/** How soft the edge of the extra names is, as a cosine to the line of sight. */
const EXTRA_FADE = 0.15;
/** A pin's tip stops being drawn just past the rim; names stop with it. */
const RIM = 0.05;

function smoothstep(x: number, from: number, to: number): number {
  const t = Math.min(1, Math.max(0, (x - from) / (to - from)));

  return t * t * (3 - 2 * t);
}

/**
 * How visible a pin's name is, 0 to 1.
 *
 * `turn` is measured around the spin axis only, so latitude plays no part:
 * measured against the line of sight, a tilted globe never brought far-south
 * (or far-north) pins close enough and their names never showed. That is the
 * whole rule at zoom 100 and above. Zooming out frees space around the globe,
 * so names are also given to pins by how squarely they face the viewer
 * (`toward`, the cosine to the line of sight): a circle that grows from the
 * middle until, at ALL_NAMES_ZOOM, it takes in every pin in sight.
 */
export function nameAlpha(turn: number, toward: number, zoom: number): number {
  const out = Math.min(1, Math.max(0, (100 - zoom) / (100 - ALL_NAMES_ZOOM)));
  const edge = 1 + (RIM - 1) * out;

  return Math.max(smoothstep(turn, NAME_FADE_FROM, NAME_FADE_TO), smoothstep(toward, edge, edge + EXTRA_FADE));
}

/**
 * How far to spin from `current` (radians about the axis) so the meridian at
 * `lng` faces the viewer, the short way round. Latitude is the tilt's job.
 */
export function spinToFace(current: number, lng: number): number {
  const [x, , z] = latLngToUnitVector(0, lng);
  const turn = Math.atan2(-x, z) - current;

  return Math.atan2(Math.sin(turn), Math.cos(turn));
}
