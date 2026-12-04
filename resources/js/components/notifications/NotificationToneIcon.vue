<script setup lang="ts">
import { toneLook } from '@/utils/notifications';
import { computed } from 'vue';

// One notification's tone as an icon: the shape says it, the colour backs it up,
// and the tone's word is what a screen reader hears.
const props = defineProps<{ tone: string }>();

const look = computed(() => toneLook(props.tone));
</script>

<template>
  <component :is="look.icon" role="img" :aria-label="look.word" class="size-4 shrink-0" :class="look.colorClass" />
</template>
