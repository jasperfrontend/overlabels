<script setup lang="ts">
import { FlaskConical } from '@lucide/vue';

/**
 * The one Test mode switch row: a yellow switch, the flask, and the state
 * spelled out in words. Saving is the caller's job, because every product saves
 * test mode its own way; this only says it was clicked.
 *
 * TestModeToggle wraps it with the donation copy and endpoint. Products with
 * their own test mode (Chat Makes Art, Duck'n Quack, Chat Tower) use it bare
 * and write their own explanation under it.
 */
defineProps<{
  on: boolean;
  disabled?: boolean;
}>();

const emit = defineEmits<{ toggle: [] }>();
</script>

<template>
  <div class="flex items-center gap-3">
    <button
      type="button"
      role="switch"
      :aria-checked="on"
      :disabled="disabled"
      class="relative inline-flex h-6 w-10 shrink-0 cursor-pointer items-center rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50"
      :class="on ? 'bg-yellow-500' : 'bg-muted-foreground/30'"
      @click="emit('toggle')"
    >
      <span
        class="pointer-events-none block h-5 w-5 rounded-full bg-white shadow-sm ring-0 transition-transform"
        :class="on ? 'translate-x-4.5' : 'translate-x-0.5'"
      />
    </button>
    <button
      type="button"
      class="flex cursor-pointer items-center gap-1.5 text-sm font-medium text-foreground"
      :disabled="disabled"
      @click="emit('toggle')"
    >
      <FlaskConical class="size-4 shrink-0" :class="on ? 'text-yellow-500' : 'text-muted-foreground'" aria-hidden="true" />
      Test mode is {{ on ? 'on' : 'off' }}
    </button>
  </div>
</template>
