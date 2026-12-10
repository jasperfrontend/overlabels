<script setup lang="ts">
/**
 * Craft a chat message: a tag menu on the left (search, groups, click to
 * insert at the cursor) and an editor with `[[[` autocomplete on the right,
 * with a live render of what the bot would say and the save gate's own
 * checks underneath.
 *
 * Edits a draft. Nothing reaches the field it was opened from until "Use this
 * text", so Cancel always leaves the field as it was.
 *
 * The menu is `utils/replyTags.ts`, the autocomplete is tagCompletions.ts in
 * chat mode, and the preview is the bot command builder's own endpoint
 * (`settings.bot.commands.preview`), which also reports a broken if block in
 * the save gate's wording.
 */
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import axios from 'axios';
import { oneDark } from '@codemirror/theme-one-dark';
import { EditorView } from '@codemirror/view';
import { Codemirror } from 'vue-codemirror';
import { AlertTriangle, Info, Search, Sparkles } from '@lucide/vue';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Accordion, AccordionContent, AccordionItem, AccordionTrigger } from '@/components/ui/accordion';
import { flattenCatalogue, useTemplateTagCatalogue } from '@/composables/useTemplateTagCatalogue';
import { overlabelsCompletion } from '@/utils/tagCompletions';
import { editFor, filterReplyTags, replyTagGroups, unguardedPlurals, type ReplyTag } from '@/utils/replyTags';

const props = withDefaults(
  defineProps<{
    open: boolean;
    /** The field's current text; the draft starts from it on every open. */
    modelValue: string;
    /** What this text is, e.g. "Reply when it's added". */
    title: string;
    /** When the bot uses it, one sentence. */
    hint: string;
    /** The List a list command adds to, or null. */
    listSlug?: string | null;
    lists?: string[];
    controls?: string[];
    maxLength?: number;
  }>(),
  { listSlug: null, lists: () => [], controls: () => [], maxLength: 500 },
);

const emit = defineEmits<{
  'update:open': [value: boolean];
  'update:modelValue': [value: string];
}>();

const draft = ref('');
const query = ref('');
const DEFAULT_OPEN = ['who', 'what', 'list'];
const openGroups = ref<string[]>([...DEFAULT_OPEN]);
const notice = ref<string | null>(null);
let noticeTimer: ReturnType<typeof setTimeout> | null = null;

const { catalogue, load: loadCatalogue } = useTemplateTagCatalogue();
const catalogueTags = computed(() => flattenCatalogue(catalogue.value));

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    draft.value = props.modelValue ?? '';
    query.value = '';
    openGroups.value = [...DEFAULT_OPEN];
    notice.value = null;
    loadCatalogue();
    refreshPreview();
  },
  { immediate: true },
);

// ── Tag menu ────────────────────────────────────────────────────────────────

const groups = computed(() =>
  replyTagGroups({
    listSlug: props.listSlug,
    lists: props.lists,
    controls: props.controls,
    catalogue: catalogueTags.value,
  }),
);
const shownGroups = computed(() => filterReplyTags(groups.value, query.value));

// While searching every matching group is open, so a hit is never hidden
// behind a collapsed header. Clearing the search restores what was open.
const accordionValue = computed<string[]>({
  get: () => (query.value.trim() ? shownGroups.value.map((g) => g.key) : openGroups.value),
  set: (value) => {
    if (!query.value.trim()) openGroups.value = value;
  },
});

// ── Editor ──────────────────────────────────────────────────────────────────

const view = shallowRef<EditorView | null>(null);
const isDark = ref(document.documentElement.classList.contains('dark'));
const observer = new MutationObserver(() => {
  isDark.value = document.documentElement.classList.contains('dark');
});
observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
onBeforeUnmount(() => observer.disconnect());

const completion = overlabelsCompletion(() => ({
  tags: catalogueTags.value,
  eventTags: [],
  controls: props.controls.map((key) => ({ key })),
  lists: props.lists.map((slug) => ({ slug })),
  templateType: null,
  chat: true,
}));

const theme = EditorView.theme({
  '&': { height: '100%', fontSize: '14px' },
  '.cm-scroller': { overflow: 'auto' },
  '.cm-content': { padding: '8px 4px' },
});
const extensions = computed(() => [EditorView.lineWrapping, completion, theme, ...(isDark.value ? [oneDark] : [])]);

function onReady({ view: v }: { view: EditorView }) {
  view.value = v;
  nextTick(() => {
    v.focus();
    const end = v.state.doc.length;
    v.dispatch({ selection: { anchor: end } });
  });
}

function insert(item: ReplyTag) {
  const v = view.value;
  if (!v) {
    draft.value += item.insert;
    return;
  }

  const { from, to } = v.state.selection.main;
  const edit = editFor(item, v.state.doc.toString(), from, to);
  if (!edit) {
    flash('Put your cursor inside a tag, or right after one, to change how it looks.');
    v.focus();
    return;
  }

  v.dispatch({
    changes: { from: edit.from, to: edit.to, insert: edit.insert },
    selection: { anchor: edit.anchor },
    scrollIntoView: true,
    userEvent: 'input',
  });
  v.focus();
}

function flash(message: string) {
  notice.value = message;
  if (noticeTimer) clearTimeout(noticeTimer);
  noticeTimer = setTimeout(() => (notice.value = null), 4000);
}

// Esc closes an open autocomplete list first, not the whole dialog.
function onEscape(event: KeyboardEvent) {
  if (document.querySelector('.cm-tooltip-autocomplete')) event.preventDefault();
}

// ── Preview and checks ──────────────────────────────────────────────────────

const preview = ref('');
const previewLength = ref(0);
const previewLoading = ref(false);
const previewError = ref<string | null>(null);
const problem = ref<string | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | null = null;
let previewSeq = 0;

async function refreshPreview() {
  const text = draft.value;
  const seq = ++previewSeq;

  if (!text.trim()) {
    preview.value = '';
    previewLength.value = 0;
    previewError.value = null;
    problem.value = null;
    return;
  }

  previewLoading.value = true;
  try {
    const { data } = await axios.post(route('settings.bot.commands.preview'), { reply: text });
    if (seq !== previewSeq) return;
    preview.value = data.resolved;
    previewLength.value = data.length;
    problem.value = data.problem ?? null;
    previewError.value = null;
  } catch (e: any) {
    if (seq !== previewSeq) return;
    previewError.value = e.response?.data?.message ?? 'The preview could not be rendered.';
  } finally {
    if (seq === previewSeq) previewLoading.value = false;
  }
}

watch(draft, () => {
  if (previewTimer) clearTimeout(previewTimer);
  previewTimer = setTimeout(refreshPreview, 300);
});

const tooLong = computed(() => draft.value.length > props.maxLength);
const startsWithSlash = computed(() => draft.value.trimStart().startsWith('/'));
const plurals = computed(() => unguardedPlurals(draft.value));

function useText() {
  emit('update:modelValue', draft.value);
  emit('update:open', false);
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="flex h-[min(88dvh,820px)] flex-col gap-0 p-0 sm:max-w-[1100px]" @escape-key-down="onEscape">
      <DialogHeader class="border-b border-sidebar-border px-5 py-4 text-left md:px-7">
        <DialogTitle class="tracking-tight">{{ title }}</DialogTitle>
        <DialogDescription class="text-[13px]">{{ hint }}</DialogDescription>
      </DialogHeader>

      <div class="grid min-h-0 flex-1 grid-rows-[minmax(0,2fr)_minmax(0,3fr)] md:grid-cols-[320px_minmax(0,1fr)] md:grid-rows-1">
        <!-- Tag menu -->
        <div class="flex min-h-0 flex-col border-b border-sidebar-border md:border-r md:border-b-0">
          <div class="border-b border-sidebar-border p-3">
            <div class="relative">
              <Search class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
              <input
                v-model="query"
                type="search"
                placeholder="Search tags: ping, word, count..."
                aria-label="Search tags"
                class="input-border w-full pl-8"
              />
            </div>
          </div>
          <div class="min-h-0 flex-1 overflow-y-auto px-3">
            <Accordion v-model="accordionValue" type="multiple">
              <AccordionItem v-for="group in shownGroups" :key="group.key" :value="group.key" class="border-sidebar-border">
                <AccordionTrigger class="py-2.5 text-[13px]">
                  <span class="flex items-center gap-2">
                    {{ group.title }}
                    <span class="font-mono text-[11px] font-normal text-muted-foreground">{{ group.items.length }}</span>
                  </span>
                </AccordionTrigger>
                <AccordionContent>
                  <!--
                    The accordion keeps a closed group's content in the page, so
                    without this v-if every item of every group renders on open:
                    2810 nodes and ~430 ms on an account with 419 controls. Only
                    an open group renders its items.
                  -->
                  <ul v-if="accordionValue.includes(group.key)" class="-mt-1 flex flex-col gap-0.5">
                    <li v-for="item in group.items" :key="item.insert">
                      <button
                        type="button"
                        class="w-full cursor-pointer px-2 py-1.5 text-left hover:bg-violet-500/10 focus-visible:bg-violet-500/10 focus-visible:outline-none"
                        :title="item.kind === 'pipe' ? 'Adds to the tag at your cursor' : 'Inserts at your cursor'"
                        @click="insert(item)"
                      >
                        <span class="block text-[13px] text-foreground">{{ item.label }}</span>
                        <code class="block font-mono text-[11.5px] break-all text-violet-700 dark:text-violet-400">{{ item.insert }}</code>
                        <span class="block text-xs leading-snug text-muted-foreground">{{ item.description }}</span>
                      </button>
                    </li>
                  </ul>
                </AccordionContent>
              </AccordionItem>
            </Accordion>
            <p v-if="shownGroups.length === 0" class="py-6 text-center text-sm text-muted-foreground">Nothing matches "{{ query }}".</p>
          </div>
        </div>

        <!-- Editor, preview, checks -->
        <div class="flex min-h-0 flex-col gap-4 overflow-y-auto p-4 md:px-7 md:py-5">
          <div class="flex flex-col gap-1.5">
            <div class="flex items-baseline justify-between gap-3">
              <span class="text-sm font-medium">Your text</span>
              <span class="text-xs text-muted-foreground">Click a tag on the left, or type <code class="font-mono">[[[</code> for suggestions</span>
            </div>
            <div
              class="h-40 min-h-24 resize-y overflow-hidden border border-violet-400/80 focus-within:ring-2 focus-within:ring-violet-400 dark:border-violet-400/50"
            >
              <Codemirror
                :key="isDark ? 'dark' : 'light'"
                v-model="draft"
                class="h-full"
                :extensions="extensions"
                :indent-with-tab="false"
                placeholder="Type your message, or click a tag on the left"
                @ready="onReady"
              />
            </div>
            <p v-if="notice" class="flex items-center gap-1.5 text-xs text-cyan-700 dark:text-cyan-400">
              <Info class="size-3.5 shrink-0" />
              {{ notice }}
            </p>
          </div>

          <!-- What chat sees -->
          <div class="border border-sidebar-border bg-sidebar-accent/30 p-4">
            <div class="mb-2 flex items-center justify-between gap-2">
              <div class="flex items-center gap-2 text-xs tracking-wide text-muted-foreground uppercase">
                <Sparkles class="size-3.5" />
                What chat sees
              </div>
              <span class="text-xs" :class="previewLength > maxLength ? 'text-rose-500' : 'text-muted-foreground'">
                {{ previewLength }} / {{ maxLength }}
              </span>
            </div>
            <div class="min-h-12 text-sm">
              <p v-if="previewError" class="text-rose-500">{{ previewError }}</p>
              <p v-else-if="!preview" class="text-muted-foreground italic">{{ draft.trim() ? '(says nothing)' : '(empty: the bot stays silent)' }}</p>
              <p v-else class="wrap-break-word whitespace-pre-wrap transition-opacity" :class="{ 'opacity-50': previewLoading }">{{ preview }}</p>
            </div>
            <p class="mt-3 text-xs text-muted-foreground">
              As if <code class="font-mono">CoolChatter</code> typed the command followed by <code class="font-mono">sample arg one two</code>. List
              numbers are what your lists hold right now. Twitch tags stay empty here and fill in on stream.
            </p>
          </div>

          <!-- Checks -->
          <div v-if="problem || tooLong || startsWithSlash || plurals.length" class="flex flex-col gap-2 text-[13px]">
            <p v-if="problem" class="flex items-start gap-2 text-rose-600 dark:text-rose-400">
              <AlertTriangle class="mt-0.5 size-4 shrink-0" />
              <span>{{ problem }}</span>
            </p>
            <p v-if="tooLong" class="flex items-start gap-2 text-rose-600 dark:text-rose-400">
              <AlertTriangle class="mt-0.5 size-4 shrink-0" />
              <span>This is {{ draft.length }} characters long and can be at most {{ maxLength }}.</span>
            </p>
            <p v-if="startsWithSlash" class="flex items-start gap-2 text-rose-600 dark:text-rose-400">
              <AlertTriangle class="mt-0.5 size-4 shrink-0" />
              <span>Slash commands like <code>/timeout</code> don't work here. The bot sends plain chat text, so Twitch posts it as a message.</span>
            </p>
            <p v-if="plurals.length" class="flex items-start gap-2 text-cyan-700 dark:text-cyan-400">
              <Info class="mt-0.5 size-4 shrink-0" />
              <span>
                When the number is 1 this reads "1 {{ plurals[0] }}". Use <strong>Plural s</strong> or <strong>Singular or plural word</strong> under
                <strong>Say different things</strong> to fix it.
              </span>
            </p>
          </div>
        </div>
      </div>

      <DialogFooter class="gap-2.5 border-t border-sidebar-border px-5 py-3.5 md:px-7">
        <button type="button" class="btn btn-chill btn-sm" @click="emit('update:open', false)">Cancel</button>
        <button type="button" class="btn btn-primary btn-sm" :disabled="tooLong || !!problem" @click="useText">Use this text</button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
