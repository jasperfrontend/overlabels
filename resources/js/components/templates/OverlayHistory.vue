<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, nextTick } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { Eye, History, RotateCcw } from '@lucide/vue';
import CollectionList from '@/components/CollectionList.vue';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { renderTemplateSource } from '@/utils/renderTemplate';
import { compileTailwindCss } from '@/utils/compileTailwind';
import { controlsToPreviewData, type PreviewableControl } from '@/utils/controlPreview';
import type { AppPageProps } from '@/types';

/**
 * Every saved state of the overlay, newest first, with a preview and Restore.
 * Restore is WordPress style: the code, your values and the control list come
 * back as they were; live values (counters, timers, service data) stay as
 * they are now. The state you leave is kept in this list, so a restore is
 * undone by restoring the entry before it. Server side: RevisionRestore.
 */
const props = defineProps<{
  templateId: number;
  /** The editor's preview data (sample tags and current control values). */
  previewData: Record<string, unknown>;
  /** The editor holds changes that are not saved yet. */
  unsaved: boolean;
}>();

interface RevisionRow {
  id: number;
  author: string;
  note: string | null;
  edited: boolean;
  version: number | null;
  controls_count: number;
  created_at: number;
  is_current: boolean;
}

interface RevisionSource {
  head: string;
  html: string;
  css: string;
  controls: Array<PreviewableControl & { value?: string | null }>;
}

const page = usePage<AppPageProps>();
const locale = computed(() => page.props.auth.user?.locale ?? 'en-US');

const rows = ref<RevisionRow[]>([]);
const loading = ref(true);
const loadError = ref(false);

onMounted(async () => {
  try {
    const { data } = await axios.get(route('templates.revisions.index', props.templateId));
    rows.value = data.revisions;
  } catch {
    loadError.value = true;
  } finally {
    loading.value = false;
  }
});

const AUTHOR_LABELS: Record<string, string> = {
  streamer: 'Saved by you',
  install: 'Installed',
  upgrade: 'Updated by Overlabels',
  restore: 'Restored',
  snapshot: 'Kept before a change',
  migration: 'Fixed by Overlabels',
  backfill: 'History starts here',
};

function title(row: RevisionRow): string {
  const label = AUTHOR_LABELS[row.author] ?? row.author;

  return row.version !== null && ['install', 'upgrade'].includes(row.author) ? `${label}, version ${row.version}` : label;
}

function when(row: RevisionRow): string {
  return new Date(row.created_at * 1000).toLocaleString(locale.value, { dateStyle: 'medium', timeStyle: 'short' });
}

function details(row: RevisionRow): string {
  const parts = [when(row), row.controls_count === 1 ? '1 control' : `${row.controls_count} controls`];
  // The label already says what a backfill or a restore is.
  if (row.note && !['backfill', 'restore'].includes(row.author)) parts.push(row.note);

  return parts.join(' - ');
}

async function fetchSource(row: RevisionRow): Promise<RevisionSource> {
  const { data } = await axios.get(route('templates.revisions.show', { template: props.templateId, revision: row.id }));

  return data;
}

// --- Preview ---------------------------------------------------------------

const STAGE = { w: 1920, h: 1080 };
const previewRow = ref<RevisionRow | null>(null);
const previewDoc = ref('');
const previewError = ref(false);
const stageEl = ref<HTMLElement | null>(null);
const scale = ref(0.4);
let observer: ResizeObserver | null = null;

async function openPreview(row: RevisionRow) {
  previewRow.value = row;
  previewDoc.value = '';
  previewError.value = false;

  try {
    const source = await fetchSource(row);
    // That moment's own values. A live control has none stored, so it shows
    // what it holds now.
    const ownValues = source.controls.filter((control) => 'value' in control);
    const data = { ...props.previewData, ...controlsToPreviewData(ownValues) };
    const compiled = await compileTailwindCss(source);

    previewDoc.value = `<!DOCTYPE html>
<html lang="en">
  <head>${source.head}<style>${compiled}</style><style>${renderTemplateSource(source.css, data, locale.value, false)}</style></head>
  <body style="margin:0">${renderTemplateSource(source.html, data, locale.value, true)}</body>
</html>`;
  } catch {
    previewError.value = true;
  }

  await nextTick();
  observeStage();
}

function observeStage() {
  observer?.disconnect();
  if (!stageEl.value) return;
  observer = new ResizeObserver(() => {
    if (stageEl.value) scale.value = stageEl.value.clientWidth / STAGE.w;
  });
  observer.observe(stageEl.value);
}

onBeforeUnmount(() => observer?.disconnect());

// --- Restore ---------------------------------------------------------------

const restoreRow = ref<RevisionRow | null>(null);
const restoring = ref(false);
const restoreError = ref(false);

function askRestore(row: RevisionRow) {
  restoreRow.value = row;
  restoreError.value = false;
}

// From inside the preview: the confirm opens once the preview has closed. Opened
// in the same click, the closing dialog's dismiss handling closes it straight away.
function restoreFromPreview() {
  const row = previewRow.value;
  previewRow.value = null;
  if (row) setTimeout(() => askRestore(row), 200);
}

async function restore() {
  if (!restoreRow.value) return;
  restoring.value = true;
  restoreError.value = false;

  try {
    // Tailwind is compiled in the browser, as on every save.
    const compiled = await compileTailwindCss(await fetchSource(restoreRow.value));
    await axios.post(route('templates.revisions.restore', { template: props.templateId, revision: restoreRow.value.id }), {
      compiled_css: compiled,
    });
    // A fresh page, so the editor holds the restored code. The URL keeps
    // #tab-history, so this list is what comes back, with the restore on top.
    router.visit(window.location.href, { preserveState: false, preserveScroll: true });
  } catch {
    restoreError.value = true;
    restoring.value = false;
  }
}
</script>

<template>
  <div class="max-w-4xl space-y-4">
    <div class="flex items-start gap-3">
      <History class="mt-0.5 h-5 w-5 shrink-0 text-muted-foreground" />
      <p class="text-sm text-foreground">
        Every time this overlay's code or controls change, the version before is kept here. Restore puts back the code, your values and your controls
        as they were. Live values, like counters and timers, stay as they are now.
        <a href="/help/history-and-updates" target="_blank" rel="noopener" class="text-violet-400 hover:underline">How history works</a>
      </p>
    </div>

    <p v-if="loading" class="text-sm text-muted-foreground">Loading history...</p>
    <p v-else-if="loadError" class="text-sm text-foreground">Could not load the history. Reload the page to try again.</p>

    <CollectionList
      v-else
      :items="rows"
      :item-key="(row) => row.id"
      empty-message="Nothing here yet. The next time you save, the version before is kept here."
      empty-dashed
    >
      <template #item="{ item }">
        <div class="flex flex-wrap items-center gap-2">
          <span class="font-medium text-foreground">{{ title(item) }}</span>
          <span v-if="item.is_current" class="rounded-full border border-sidebar px-2 py-0.5 text-xs text-muted-foreground">What you have now</span>
        </div>
        <p class="mt-0.5 text-sm text-muted-foreground">{{ details(item) }}</p>
      </template>
      <template #actions="{ item }">
        <button type="button" class="btn btn-secondary btn-xs cursor-pointer" @click="openPreview(item)">
          <Eye class="h-3 w-3" />
          Preview
        </button>
        <button v-if="!item.is_current" type="button" class="btn btn-primary btn-xs cursor-pointer" @click="askRestore(item)">
          <RotateCcw class="h-3 w-3" />
          Restore
        </button>
      </template>
    </CollectionList>

    <Dialog :open="previewRow !== null" @update:open="(open) => !open && (previewRow = null)">
      <DialogContent class="max-w-4xl">
        <DialogHeader>
          <DialogTitle>{{ previewRow ? `${title(previewRow)} - ${when(previewRow)}` : '' }}</DialogTitle>
        </DialogHeader>
        <p v-if="previewError" class="text-sm text-foreground">Could not load this version.</p>
        <div v-else ref="stageEl" class="relative aspect-video w-full overflow-hidden rounded-md border border-sidebar bg-neutral-900">
          <iframe
            v-if="previewDoc"
            :srcdoc="previewDoc"
            sandbox=""
            tabindex="-1"
            title="Preview of this version"
            class="pointer-events-none absolute top-0 left-0 origin-top-left border-0"
            :style="{ width: `${STAGE.w}px`, height: `${STAGE.h}px`, transform: `scale(${scale})` }"
          />
          <span class="absolute top-2 right-3 font-mono text-[11px] tracking-widest text-white/40 uppercase">Preview, sample data</span>
        </div>
        <DialogFooter>
          <button type="button" class="btn btn-cancel cursor-pointer" @click="previewRow = null">Close</button>
          <button v-if="previewRow && !previewRow.is_current" type="button" class="btn btn-primary cursor-pointer" @click="restoreFromPreview">
            Restore this version
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>

    <Dialog :open="restoreRow !== null" @update:open="(open) => !open && !restoring && (restoreRow = null)">
      <DialogContent class="max-w-lg">
        <DialogHeader>
          <DialogTitle>Restore this version?</DialogTitle>
        </DialogHeader>
        <div v-if="restoreRow" class="space-y-3 text-sm text-foreground">
          <p>
            Your overlay goes back to how it was on {{ when(restoreRow) }}: the code, your values and your controls. Counters, timers and other live
            values stay as they are now.
          </p>
          <p>What you have now is kept in History, so you can restore it again.</p>
          <p v-if="unsaved"><strong>Your unsaved changes in the editor will be lost.</strong></p>
          <p v-if="restoreError">Could not restore this version. Please try again.</p>
        </div>
        <DialogFooter>
          <button type="button" class="btn btn-cancel cursor-pointer" :disabled="restoring" @click="restoreRow = null">Cancel</button>
          <button type="button" class="btn btn-primary cursor-pointer" :disabled="restoring" @click="restore">
            {{ restoring ? 'Restoring...' : 'Restore' }}
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
