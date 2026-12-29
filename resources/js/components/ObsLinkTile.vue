<script setup lang="ts">
import { computed, ref } from 'vue';
import { CheckIcon } from '@lucide/vue';
import { FULL_CANVAS, obsDragUrl, type ObsSize } from '@/utils/obsDrag';

/**
 * The one thing to do in the Add to OBS dialog: drag this into OBS.
 *
 * The link itself is never shown. People went straight for it, selected it by
 * hand and pasted it into a browser source they had made themselves, which OBS
 * starts at 800x600; and it holds the streamer's token, on a screen that may
 * be on stream. Dragged, OBS makes the source with the right name and size.
 *
 * Clicking still copies the link, for whoever needs it. Then the tile itself
 * says the size to type, because it is the only thing anybody looks at.
 *
 * Not an <a>: a browser shows a link's address in its status bar on hover and
 * next to the pointer while it is dragged.
 */
const props = defineProps<{
  url: string;
  name: string;
  /** Null for an overlay that fills the canvas. */
  size?: ObsSize | null;
  icon: string;
}>();

const copied = ref(false);
const typed = computed(() => props.size ?? FULL_CANVAS);

function onDragStart(event: DragEvent) {
  if (!event.dataTransfer) return;
  const link = obsDragUrl(props.url, props.name, props.size);
  event.dataTransfer.effectAllowed = 'all';
  // Firefox hands other programs a link only through its own type.
  event.dataTransfer.setData('text/x-moz-url', `${link}\n${props.name}`);
  event.dataTransfer.setData('text/uri-list', link);
  event.dataTransfer.setData('text/plain', link);
}

async function copy() {
  await navigator.clipboard.writeText(props.url);
  copied.value = true;
}
</script>

<template>
  <div
    role="button"
    tabindex="0"
    draggable="true"
    data-journey="Copy OBS link"
    :aria-label="`Drag ${name} into OBS, or press to copy its link`"
    class="btn btn-primary min-h-44 w-full cursor-grab flex-col gap-3 p-6 text-center select-none active:cursor-grabbing"
    @dragstart="onDragStart"
    @click="copy"
    @keydown.enter.prevent="copy"
    @keydown.space.prevent="copy"
  >
    <template v-if="copied">
      <span class="flex items-center gap-2 text-lg leading-6 font-semibold"><CheckIcon class="size-5" /> Link copied. Now set this in OBS:</span>
      <span class="flex gap-6 text-3xl leading-9 font-bold tabular-nums">
        <span>Width {{ typed.w }}</span>
        <span>Height {{ typed.h }}</span>
      </span>
      <span class="text-sm leading-5">Or drag me into OBS and skip all that</span>
    </template>
    <template v-else>
      <span v-html="icon" class="inline-block size-12 motion-safe:animate-bounce" />
      <span class="text-3xl leading-9 font-bold">Drag me into OBS</span>
      <span class="text-sm leading-5">{{ name }}</span>
    </template>
  </div>
</template>
