<script setup lang="ts">
// A circle cut into six slices, one of them pulled out: chat's shapes splitting apart.
import IconFrame from './IconFrame.vue';
import type { ProductIconProps } from './types';

const props = defineProps<ProductIconProps>();
</script>

<template>
  <IconFrame v-bind="props">
    <path
      v-for="turn in [90, 150, 210, 270, 330]"
      :key="turn"
      d="M11.2 12.7L7.4 6.12A7.6 7.6 0 0 1 15 6.12Z"
      :transform="`rotate(${turn} 11.2 13.6)`"
    />
    <path d="M11.2 8.4L7.4 1.82A7.6 7.6 0 0 1 15 1.82Z" transform="rotate(30 11.2 13.6)" />
  </IconFrame>
</template>
