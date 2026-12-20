<script setup lang="ts">
// A firework bursting: eight rays around a bright core, sparks at their tips.
import IconFrame from './IconFrame.vue';
import type { ProductIconProps } from './types';

const props = defineProps<ProductIconProps>();
</script>

<template>
  <IconFrame v-bind="props">
    <g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
      <g v-for="turn in [0, 45, 90, 135, 180, 225, 270, 315]" :key="turn" :transform="`rotate(${turn} 12 12)`">
        <path d="M12 8.5V4.5" />
      </g>
    </g>
    <circle cx="12" cy="12" r="1.6" fill="currentColor" />
    <g fill="currentColor">
      <circle v-for="turn in [22.5, 112.5, 202.5, 292.5]" :key="turn" cx="12" cy="3.2" r="1" :transform="`rotate(${turn} 12 12)`" />
    </g>
  </IconFrame>
</template>
