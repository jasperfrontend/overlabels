<script setup lang="ts">
import { ref } from 'vue';
import { FileText, Loader2, Upload } from '@lucide/vue';

// The overlay import's drop zone. Same look and the same three ways in as
// ImageDropZone (click and paste, drag and drop, browse), but what it takes is
// an overlay document: a .md file, or the document's text pasted straight in.
// It only hands over what it got; the page does the posting.

defineProps<{ busy?: boolean }>();

const emit = defineEmits<{
  file: [file: File];
  text: [text: string];
}>();

const isDragging = ref(false);
const isFocused = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);

const ACCEPT = '.md,.markdown,.txt,text/markdown,text/plain';

function handlePaste(event: ClipboardEvent) {
  const data = event.clipboardData;
  if (!data) return;

  // A file copied in a file manager arrives as a file, not as its text.
  const file = data.files?.[0];
  if (file) {
    event.preventDefault();
    emit('file', file);
    return;
  }

  const text = data.getData('text/plain');
  if (text.trim() !== '') {
    event.preventDefault();
    emit('text', text);
  }
}

function handleDrop(event: DragEvent) {
  isDragging.value = false;
  const file = event.dataTransfer?.files[0];
  if (file) {
    emit('file', file);
    return;
  }

  // Text dragged out of another tab is fine too.
  const text = event.dataTransfer?.getData('text/plain') ?? '';
  if (text.trim() !== '') emit('text', text);
}

function handleFileSelect(event: Event) {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (file) emit('file', file);
  input.value = '';
}
</script>

<template>
  <div
    tabindex="0"
    @paste="handlePaste"
    @drop.prevent="handleDrop"
    @dragover.prevent="isDragging = true"
    @dragleave="isDragging = false"
    @focus="isFocused = true"
    @blur="isFocused = false"
    :class="[
      'flex flex-col items-center justify-center rounded border-2 border-dashed p-8 text-center transition-all outline-none',
      isDragging
        ? 'border-violet-500 bg-violet-500/10'
        : isFocused
          ? 'border-violet-500 bg-violet-500/5 ring-2 ring-violet-500/20'
          : 'border-muted-foreground/25 hover:border-muted-foreground/50',
    ]"
  >
    <template v-if="busy">
      <Loader2 class="mb-3 h-10 w-10 animate-spin text-violet-500" />
      <p class="text-sm text-muted-foreground">Importing...</p>
    </template>
    <template v-else>
      <FileText :class="['mb-3 h-10 w-10 transition-colors', isFocused ? 'text-violet-500' : 'text-muted-foreground/50']" />
      <p v-if="!isFocused" class="mb-1 text-sm font-medium text-accent-foreground">Click here, then paste the overlay's text (Ctrl+V)</p>
      <p v-else class="mb-1 animate-pulse text-sm font-medium text-violet-500">Ready - press Ctrl+V to paste the overlay's text</p>
      <p class="mb-4 text-xs text-muted-foreground">or drag and drop a .md file, or use the button below</p>
      <button type="button" @click.stop="fileInput?.click()" class="btn btn-secondary btn-sm cursor-pointer">
        <Upload class="mr-1.5 h-3.5 w-3.5" />
        Browse files
      </button>
      <input ref="fileInput" type="file" :accept="ACCEPT" class="hidden" @change="handleFileSelect" />
    </template>
  </div>
</template>
