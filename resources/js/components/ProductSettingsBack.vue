<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';

/**
 * The way back from a product's own settings page, as two text links: its
 * designer, when it has one, in the same drifting color as the install
 * page's "Open the designer", and its install page, pushed to the right.
 * Fed by ProductSettings::backFor().
 */
defineProps<{
  back: { name: string; installer: string; designer: string | null };
}>();
</script>

<template>
  <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
    <Link
      v-if="back.designer"
      :href="back.designer"
      class="color-drift inline-flex cursor-pointer items-center gap-1.5 font-medium underline-offset-4 hover:underline"
      style="color: var(--drift)"
    >
      <ArrowLeft class="size-4" />
      Back to the designer
    </Link>
    <Link
      :href="back.installer"
      class="ml-auto inline-flex cursor-pointer items-center gap-1.5 font-medium text-muted-foreground underline-offset-4 hover:text-foreground hover:underline"
    >
      <ArrowLeft class="size-4" />
      Back to the product installer
    </Link>
  </div>
</template>
