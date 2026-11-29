<script setup lang="ts">
// One duck design drawn crisp at `scale` screen pixels per sprite pixel, by the
// pond's own sprite code (paintDesign -> designPixels). Used by the Duck
// Designer and the admin ducks page, so both draw a design the same way.
import { onMounted, ref, watch } from 'vue';
import { paintDesign } from '@/ducks/duckDesignCanvas';
import type { DuckDesign } from '@/ducks/duckSprites';

const props = withDefaults(defineProps<{ design: DuckDesign; scale?: number; flip?: boolean; label?: string }>(), {
  scale: 4,
  flip: false,
  label: 'A pixel duck',
});

const canvas = ref<HTMLCanvasElement | null>(null);

function paint(): void {
  if (canvas.value) paintDesign(canvas.value, props.design, props.scale);
}

onMounted(paint);
watch(() => [props.design, props.scale], paint, { deep: true });
</script>

<template>
  <canvas ref="canvas" role="img" :aria-label="label" class="block [image-rendering:pixelated]" :class="flip ? '-scale-x-100' : ''" />
</template>
