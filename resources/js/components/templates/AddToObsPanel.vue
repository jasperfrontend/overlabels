<script setup lang="ts">
import AddToObsButton from '@/components/AddToObsButton.vue';
import { VideoIcon } from '@lucide/vue';

// The "Add to OBS" tab body, shared by templates/show and templates/edit. It
// used to live inside the code editor's vertical tabs, but Builder-composed
// overlays replace that editor entirely, so it moved up to the main tabs.
const props = defineProps<{
  template: { id: number; name: string; slug: string; type?: string };
}>();
</script>

<template>
  <div class="mx-auto max-w-2xl space-y-4 text-sm text-foreground">
    <div class="flex items-center gap-3">
      <VideoIcon class="size-6 text-violet-500 dark:text-violet-400" />
      <h3 class="text-lg font-semibold">Add this overlay to OBS</h3>
    </div>
    <p>Click the button below, then drag what you get into OBS. It becomes a browser source with the right name and size.</p>

    <div>
      <AddToObsButton :template="props.template" />
    </div>
  </div>
</template>
