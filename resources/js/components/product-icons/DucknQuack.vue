<script setup lang="ts">
// A pixel duck facing right, on a 12 x 12 grid of 2-unit pixels: round head
// with an eye left open, a beak, a flick of a tail and a body on the water.
import IconFrame from './IconFrame.vue';
import type { ProductIconProps } from './types';

const props = defineProps<ProductIconProps>();
</script>

<template>
  <IconFrame v-bind="props">
    <rect x="12" y="2" width="6" height="2" />
    <rect x="10" y="4" width="10" height="2" />
    <rect x="10" y="6" width="6" height="2" />
    <rect x="18" y="6" width="6" height="2" />
    <rect x="10" y="8" width="12" height="2" />
    <rect x="12" y="10" width="6" height="2" />
    <rect x="0" y="12" width="4" height="2" />
    <rect x="8" y="12" width="12" height="2" />
    <rect x="2" y="14" width="20" height="2" />
    <rect x="2" y="16" width="20" height="2" />
    <rect x="4" y="18" width="16" height="2" />
    <rect x="6" y="20" width="12" height="2" />
  </IconFrame>
</template>
