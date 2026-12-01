<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { axisTicks, type GrowthBucket } from '@/utils/signupGrowth';

/**
 * One time series over contiguous buckets, drawn as plain SVG.
 *
 * `columns` draws a column per bucket with the trailing average as a line over
 * it; `total` draws the running total as a line with a light wash under it.
 * One y-axis either way. Hover or arrow keys move a crosshair that snaps to a
 * bucket and reads out every value there.
 */
const props = defineProps<{
  buckets: GrowthBucket[];
  mode: 'columns' | 'total';
  height: number;
  /** "Sign-ups" / "Accounts": the name of the plotted value. */
  valueLabel: string;
  /** "7-day average": the name of the average line, columns only. */
  averageLabel?: string;
  /** Bucket start -> short axis label. */
  formatTick: (start: number) => string;
  /** Bucket -> its full name in the tooltip ("Mon, Dec 1"). */
  formatBucket: (bucket: GrowthBucket) => string;
}>();

const container = ref<HTMLElement | null>(null);
const width = ref(640);
let observer: ResizeObserver | null = null;

onMounted(() => {
  if (!container.value) return;
  width.value = container.value.clientWidth || width.value;
  observer = new ResizeObserver(([entry]) => {
    width.value = Math.max(280, entry.contentRect.width);
  });
  observer.observe(container.value);
});
onBeforeUnmount(() => observer?.disconnect());

const pad = { top: 16, right: 16, bottom: 28, left: 36 };
const plotWidth = computed(() => Math.max(1, width.value - pad.left - pad.right));
const plotHeight = computed(() => Math.max(1, props.height - pad.top - pad.bottom));
const baseline = computed(() => pad.top + plotHeight.value);

const value = (bucket: GrowthBucket) => (props.mode === 'columns' ? bucket.count : bucket.cumulative);

const ticks = computed(() => {
  const max = Math.max(0, ...props.buckets.map(value), ...props.buckets.map((b) => (props.mode === 'columns' ? (b.average ?? 0) : 0)));
  return axisTicks(max);
});
const ceiling = computed(() => ticks.value[ticks.value.length - 1]);
const y = (v: number) => baseline.value - (v / ceiling.value) * plotHeight.value;

const band = computed(() => plotWidth.value / Math.max(1, props.buckets.length));
const centre = (i: number) => pad.left + band.value * (i + 0.5);

// Columns: at most 24px wide, a 2px surface gap between neighbours, 4px rounded
// top, square at the baseline.
const columnWidth = computed(() => Math.max(1, Math.min(24, band.value - 2)));
function columnPath(i: number, count: number): string {
  const w = columnWidth.value;
  const x = centre(i) - w / 2;
  const top = y(count);
  const h = baseline.value - top;
  const r = Math.min(4, w / 2, h);
  return `M${x},${baseline.value}V${top + r}Q${x},${top} ${x + r},${top}H${x + w - r}Q${x + w},${top} ${x + w},${top + r}V${baseline.value}Z`;
}

const averagePath = computed(() => {
  const points = props.buckets.map((b, i) => (b.average === null ? null : `${centre(i)},${y(b.average)}`)).filter(Boolean);
  return points.length > 1 ? `M${points.join('L')}` : '';
});

const totalPath = computed(() => props.buckets.map((b, i) => `${i === 0 ? 'M' : 'L'}${centre(i)},${y(b.cumulative)}`).join(''));
const totalArea = computed(() => {
  if (props.buckets.length === 0) return '';
  const last = props.buckets.length - 1;
  return `${totalPath.value}L${centre(last)},${baseline.value}L${centre(0)},${baseline.value}Z`;
});

// About six labels along the bottom, always including the last bucket.
const xTicks = computed(() => {
  const n = props.buckets.length;
  if (n === 0) return [];
  const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(plotWidth.value / 110))));
  const picked: number[] = [];
  for (let i = n - 1; i >= 0; i -= every) picked.unshift(i);
  return picked;
});

// The tallest column carries its value, once: the spike is the story.
const peak = computed(() => {
  if (props.mode !== 'columns') return null;
  let best = -1;
  props.buckets.forEach((b, i) => {
    if (b.count > 0 && (best === -1 || b.count >= props.buckets[best].count)) best = i;
  });
  return best === -1 ? null : best;
});

const active = ref<number | null>(null);

function onPointer(event: PointerEvent) {
  const svg = event.currentTarget as SVGElement;
  const x = event.clientX - svg.getBoundingClientRect().left - pad.left;
  const i = Math.floor(x / band.value);
  active.value = i >= 0 && i < props.buckets.length ? i : null;
}

function onKey(event: KeyboardEvent) {
  const last = props.buckets.length - 1;
  if (last < 0) return;
  if (event.key === 'ArrowRight') active.value = Math.min(last, (active.value ?? -1) + 1);
  else if (event.key === 'ArrowLeft') active.value = Math.max(0, (active.value ?? last + 1) - 1);
  else if (event.key === 'Home') active.value = 0;
  else if (event.key === 'End') active.value = last;
  else return;
  event.preventDefault();
}

const activeBucket = computed(() => (active.value === null ? null : props.buckets[active.value]));

// Keep the readout inside the chart: flip it to the left of the crosshair on
// the right half.
const tooltipStyle = computed(() => {
  if (active.value === null) return {};
  const x = centre(active.value);
  return x > width.value / 2 ? { right: `${width.value - x + 12}px`, top: `${pad.top}px` } : { left: `${x + 12}px`, top: `${pad.top}px` };
});

function formatAverage(v: number | null): string {
  return v === null ? '-' : v.toFixed(1);
}
</script>

<template>
  <div ref="container" class="relative w-full">
    <svg
      :width="width"
      :height="height"
      class="block touch-none outline-none focus-visible:ring-2 focus-visible:ring-cyan-600/60"
      tabindex="0"
      role="img"
      :aria-label="`${valueLabel} per bucket. Use the arrow keys to read each one.`"
      @pointermove="onPointer"
      @pointerleave="active = null"
      @keydown="onKey"
      @blur="active = null"
    >
      <!-- Gridlines and y-axis labels -->
      <g>
        <template v-for="tick in ticks" :key="tick">
          <line :x1="pad.left" :x2="pad.left + plotWidth" :y1="y(tick)" :y2="y(tick)" class="stroke-border" stroke-width="1" />
          <text :x="pad.left - 8" :y="y(tick)" text-anchor="end" dominant-baseline="middle" class="fill-muted-foreground text-[11px] tabular-nums">
            {{ tick.toLocaleString() }}
          </text>
        </template>
      </g>

      <!-- X-axis labels -->
      <text v-for="i in xTicks" :key="`x-${i}`" :x="centre(i)" :y="baseline + 18" text-anchor="middle" class="fill-muted-foreground text-[11px]">
        {{ formatTick(buckets[i].start) }}
      </text>

      <!-- Crosshair -->
      <line
        v-if="active !== null"
        :x1="centre(active)"
        :x2="centre(active)"
        :y1="pad.top"
        :y2="baseline"
        class="stroke-muted-foreground/50"
        stroke-width="1"
      />

      <template v-if="mode === 'columns'">
        <template v-for="(bucket, i) in buckets" :key="bucket.start">
          <path
            v-if="bucket.count > 0"
            :d="columnPath(i, bucket.count)"
            :class="[bucket.partial ? 'fill-cyan-600/40' : 'fill-cyan-600', active === i ? 'opacity-80' : '']"
          />
        </template>
        <path
          v-if="averagePath"
          :d="averagePath"
          fill="none"
          class="stroke-foreground"
          stroke-width="2"
          stroke-linejoin="round"
          stroke-linecap="round"
        />
        <text
          v-if="peak !== null"
          :x="centre(peak)"
          :y="y(buckets[peak].count) - 6"
          text-anchor="middle"
          class="fill-foreground text-[11px] font-semibold tabular-nums"
        >
          {{ buckets[peak].count }}
        </text>
      </template>

      <template v-else-if="buckets.length">
        <path :d="totalArea" class="fill-cyan-600/10" />
        <path :d="totalPath" fill="none" class="stroke-cyan-600" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        <circle
          :cx="centre(buckets.length - 1)"
          :cy="y(buckets[buckets.length - 1].cumulative)"
          r="4"
          class="fill-cyan-600 stroke-background"
          stroke-width="2"
        />
        <text
          :x="centre(buckets.length - 1) - 8"
          :y="y(buckets[buckets.length - 1].cumulative) - 10"
          text-anchor="end"
          class="fill-foreground text-[11px] font-semibold tabular-nums"
        >
          {{ buckets[buckets.length - 1].cumulative.toLocaleString() }}
        </text>
        <circle
          v-if="active !== null"
          :cx="centre(active)"
          :cy="y(buckets[active].cumulative)"
          r="4"
          class="fill-cyan-600 stroke-background"
          stroke-width="2"
        />
      </template>
    </svg>

    <div
      v-if="activeBucket"
      class="pointer-events-none absolute z-10 min-w-36 rounded-md border border-sidebar bg-background px-3 py-2 text-xs shadow-sm"
      :style="tooltipStyle"
    >
      <div class="mb-1.5 text-muted-foreground">{{ formatBucket(activeBucket) }}<span v-if="activeBucket.partial"> (so far)</span></div>
      <template v-if="mode === 'columns'">
        <div class="flex items-center gap-2">
          <span class="h-0.5 w-3 rounded-full bg-cyan-600" />
          <span class="font-semibold text-foreground tabular-nums">{{ activeBucket.count }}</span>
          <span class="text-muted-foreground">{{ valueLabel.toLowerCase() }}</span>
        </div>
        <div v-if="averageLabel" class="mt-1 flex items-center gap-2">
          <span class="h-0.5 w-3 rounded-full bg-foreground" />
          <span class="font-semibold text-foreground tabular-nums">{{ formatAverage(activeBucket.average) }}</span>
          <span class="text-muted-foreground">{{ averageLabel }}</span>
        </div>
      </template>
      <div v-else class="flex items-center gap-2">
        <span class="h-0.5 w-3 rounded-full bg-cyan-600" />
        <span class="font-semibold text-foreground tabular-nums">{{ activeBucket.cumulative.toLocaleString() }}</span>
        <span class="text-muted-foreground">{{ valueLabel.toLowerCase() }}</span>
      </div>
    </div>
  </div>
</template>
