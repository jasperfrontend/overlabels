<script setup lang="ts">
// One owned duck's card, the real WebGL one (mountCard, the same card as the
// card page on the site, saying "OWNED" where the site says "MINTED"), drag to
// turn. Drawn as large as the canvas allows.
// Mounted afresh for another duck: give it a :key.
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { type CardData, mountCard } from '@/ducks/card/mountCard';

const props = defineProps<{ card: CardData; label: string }>();

const canvas = ref<HTMLCanvasElement | null>(null);
let stop: (() => void) | null = null;

/** The card fills the canvas, less a margin for its shadow and its turn. */
const fit = (width: number, height: number) => Math.min(width * 0.9, (height / 1.4) * 0.9);

onMounted(() => {
  // A plain copy: the renderer keeps it for the card's life, and a reactive one would track every read.
  if (canvas.value) stop = mountCard(canvas.value, JSON.parse(JSON.stringify(props.card)) as CardData, { cardWidth: fit, verb: 'OWNED' });
});
onBeforeUnmount(() => stop?.());
</script>

<template>
  <canvas ref="canvas" class="card-canvas" role="img" :aria-label="label" />
</template>
