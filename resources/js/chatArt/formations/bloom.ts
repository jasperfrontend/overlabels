import { fanHalfAngle, TAU } from '../geometry';
import type { Formation } from '../types';

/** A flower has at least this many petals; a smaller stack is repeated around the center until it does. */
const MIN_PETALS = 18;

/** How many times each triangle is drawn around the center. 1 once the stack is big enough on its own. */
const repeatsFor = (count: number): number => Math.max(1, Math.ceil(MIN_PETALS / Math.max(1, count)));

/** Two layers of petals for a small flower, up to five for a full stack. */
const layersFor = (petals: number): number => Math.max(2, Math.min(5, Math.round(Math.sqrt(petals) / 3) + 1));

/** How far out a layer's petals reach, 0 being the outer one. */
const reachOf = (layer: number, layers: number): number => 1 - (0.7 * layer) / layers;

/**
 * Layers of pointed petals, one inside the other. Every petal in a layer ends
 * on the same circle and they are spaced evenly, so the flower is symmetrical
 * whatever shapes chat sent: how many points a shape has only changes how long
 * and wide its petals are. Neighboring layers sit half a petal apart.
 */
const bloom: Formation = {
  id: 'bloom',
  target({ j, count, apex, center, radius, rand }) {
    const repeats = repeatsFor(count);
    const layers = layersFor(count * repeats);
    // A layer's share of the triangles goes by its circle, so petals sit about as close in every layer.
    const weights = Array.from({ length: layers }, (_, k) => reachOf(k, layers));
    const weight = weights.reduce((sum, w) => sum + w, 0);

    let before = 0;
    let layer = 0;
    let first = 0;
    let size = count;
    for (let k = 0; k < layers; k++) {
      const from = Math.round((count * before) / weight);
      const to = Math.round((count * (before + weights[k])) / weight);
      before += weights[k];
      if (j < to || k === layers - 1) {
        layer = k;
        first = from;
        size = Math.max(1, to - from);
        break;
      }
    }

    const reach = reachOf(layer, layers) * radius;
    // The angle between two petals of this layer, counting the repeats.
    const step = TAU / (size * repeats);
    const theta = rand(1) * TAU + (j - first + (layer % 2) / 2) * step;
    // The innermost layer is the heart of the flower: it fans out from the middle instead of pointing in from its circle.
    if (layer === layers - 1) return { x: center.x, y: center.y, angle: theta, length: reach * 0.75 };
    // Wide enough to meet the neighbors, never so long that it reaches through the middle.
    const fit = (reach * step * 0.8) / Math.sin(fanHalfAngle(TAU / apex));
    const length = Math.max(radius * 0.16, Math.min(reach * 0.65, fit));
    return { x: center.x + Math.cos(theta) * reach, y: center.y + Math.sin(theta) * reach, angle: theta + Math.PI, length };
  },
  copies({ count }) {
    const repeats = repeatsFor(count);
    return Array.from({ length: repeats - 1 }, (_, i) => ({ rotate: ((i + 1) * TAU) / repeats, mirror: false }));
  },
};

export default bloom;
