<script setup lang="ts">
import { computed } from 'vue';

/**
 * The statement of reasons in a removal or ban notice: what was done, which
 * rule, the facts. Shared by the notice page and the ban page.
 */
const props = defineProps<{
  details: { action?: string; subject?: string; rule?: string; facts?: string; until?: string | null };
}>();

const whatWeDid = computed(() => {
  const { action, subject } = props.details;
  if (!action || !subject) return null;
  return `${action.charAt(0).toUpperCase()}${action.slice(1)} ${subject}`;
});
</script>

<template>
  <dl class="grid gap-4 text-sm md:grid-cols-[9rem_1fr]">
    <template v-if="whatWeDid">
      <dt class="font-semibold text-foreground">What we did</dt>
      <dd class="text-foreground">{{ whatWeDid }}</dd>
    </template>
    <dt class="font-semibold text-foreground">Why</dt>
    <dd class="text-foreground">{{ details.rule }}</dd>
    <dt class="font-semibold text-foreground">The facts</dt>
    <dd class="whitespace-pre-line text-foreground">{{ details.facts }}</dd>
  </dl>
</template>
