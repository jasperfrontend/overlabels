<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import ImageDropZone from '@/components/ImageDropZone.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Codemirror } from 'vue-codemirror';
import { html as cmHtml } from '@codemirror/lang-html';
import { oneDark } from '@codemirror/theme-one-dark';
import { EditorView } from '@codemirror/view';
import { marked } from 'marked';
import { ArrowLeft, Save, Trash2, ExternalLink, Eye, Wand2 } from '@lucide/vue';
import { parseUpdateDraft } from '@/utils/updateDraft';
import { compileTailwindCss } from '@/utils/compileTailwind';
import type { Update } from '@/types';
import { useConfirm } from '@/composables/useConfirm';
import { useKeyboardShortcuts } from '@/composables/useKeyboardShortcuts';

const { confirm } = useConfirm();
const props = defineProps<{
  update: Update | null;
}>();

const isEditing = computed(() => !!props.update);

const breadcrumbs = computed(() => [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Updates', href: route('admin.updates.index') },
  {
    title: isEditing.value ? `Edit: ${props.update!.title}` : 'New post',
    href: isEditing.value ? route('admin.updates.edit', props.update!.id) : route('admin.updates.create'),
  },
]);

function toLocalDateTimeInput(iso: string | null): string {
  if (!iso) {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
  }
  const d = new Date(iso);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

const tagsInput = ref<string>((props.update?.tags ?? []).join(', '));

const form = useForm({
  title: props.update?.title ?? '',
  slug: props.update?.slug ?? '',
  tags: props.update?.tags ?? ([] as string[]),
  excerpt: props.update?.excerpt ?? '',
  body: props.update?.body ?? '',
  compiled_css: props.update?.compiled_css ?? '',
  featured_image: props.update?.featured_image ?? null,
  published_at: toLocalDateTimeInput(props.update?.published_at ?? null),
  // Only on publishing: a notification goes out once, never on an edit.
  notify_users: false,
});

// Saving waits for a running upload, or the post would go out without its image.
const imageUploading = ref(false);
const imageError = ref('');

function setFeaturedImage(url: string | null) {
  form.featured_image = url;
  imageError.value = '';
}

function syncTagsFromInput() {
  form.tags = tagsInput.value
    .split(',')
    .map((t) => t.trim())
    .filter(Boolean);
}

// A /changeblog draft pasted whole into Body: its Title/Excerpt/Tags/Slug
// block fills the fields and the rest stays as the body. Nothing is saved
// until Publish, so what got filled can be checked first.
const draftNote = ref('');
let filledBody: string | null = null;

function fillFromDraft() {
  const draft = parseUpdateDraft(form.body);
  // A second click on a body that was just filled is not a missing draft.
  if (!draft && form.body === filledBody) return;
  if (!draft) {
    draftNote.value = 'No draft found: Body has to start with Title:, Excerpt: and Tags: lines, then a line with ---.';
    return;
  }

  const filled: string[] = [];
  if (draft.title !== undefined) {
    form.title = draft.title;
    filled.push('title');
  }
  if (draft.slug !== undefined) {
    form.slug = draft.slug;
    filled.push('slug');
  }
  if (draft.excerpt !== undefined) {
    form.excerpt = draft.excerpt;
    filled.push('excerpt');
  }
  if (draft.tags !== undefined) {
    tagsInput.value = draft.tags.join(', ');
    syncTagsFromInput();
    filled.push('tags');
  }
  form.body = draft.body;
  filledBody = draft.body;
  draftNote.value = `Filled ${filled.join(', ')} from the draft. Check them, then Publish.`;
}

async function compilePostCss() {
  // Compile Tailwind utility classes that appear in the post body. The main
  // app uses Tailwind v4 with build-time scanning, so any class that only
  // exists in DB-stored markdown is invisible to it. We mirror the overlay
  // pattern: compile in the browser at save time via UnoCSS preset-wind3 and
  // persist the result, then inject it on the show page. We render markdown
  // through `marked` first so the compiler sees the actual HTML attributes
  // (markdown like `**bold**` doesn't carry classes, but inline HTML does).
  const renderedBody = marked.parse(form.body) as string;
  const renderedExcerpt = form.excerpt ? (marked.parse(form.excerpt) as string) : '';
  form.compiled_css = await compileTailwindCss({
    html: `${renderedExcerpt}\n${renderedBody}`,
  });
}

// datetime-local is naive; this is the browser's local time as UTC, or null.
function publishedAtIso(): string | null {
  if (!form.published_at) return null;
  const local = new Date(form.published_at);
  return Number.isNaN(local.getTime()) ? null : local.toISOString();
}

// Preview: the form as it stands, parked on the server for an hour and shown
// by the real post page in a new tab. Nothing is saved and nobody is notified.
// The key is kept, so the next click refreshes the same link.
const PREVIEW_TAB = 'overlabels-update-preview';
const previewKey = ref<string | null>(null);
const previewing = ref(false);
const previewError = ref('');

async function preview() {
  // Opened before the await (a tab opened after one is a blocked popup), and
  // named, so the next click reuses the preview tab instead of adding one.
  const tab = window.open('', PREVIEW_TAB);
  previewing.value = true;
  previewError.value = '';
  syncTagsFromInput();

  try {
    await compilePostCss();
    const response = await fetch(route('admin.updates.preview.store'), {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '',
      },
      body: JSON.stringify({
        key: previewKey.value,
        title: form.title,
        slug: form.slug,
        tags: form.tags,
        excerpt: form.excerpt,
        body: form.body,
        compiled_css: form.compiled_css,
        featured_image: form.featured_image,
        published_at: publishedAtIso(),
      }),
    });
    const payload = (await response.json().catch(() => null)) as { key?: string; url?: string; message?: string } | null;
    if (!response.ok || !payload?.url || !payload.key) {
      throw new Error(payload?.message || `Preview failed (${response.status}).`);
    }
    previewKey.value = payload.key;
    if (tab) tab.location.href = payload.url;
    else window.open(payload.url, PREVIEW_TAB);
  } catch (err: unknown) {
    tab?.close();
    previewError.value = err instanceof Error && err.message ? err.message : 'Preview failed.';
  } finally {
    previewing.value = false;
  }
}

async function submit() {
  syncTagsFromInput();
  await compilePostCss();

  // datetime-local is naive (no timezone). Reinterpret it as the browser's
  // local time and ship UTC, otherwise Laravel parses it as UTC and a post
  // saved at "now" lands in the future for any non-UTC streamer.
  if (form.published_at) {
    const local = new Date(form.published_at);
    if (!Number.isNaN(local.getTime())) {
      form.transform((data) => ({
        ...data,
        published_at: local.toISOString(),
      }));
    }
  }
  if (isEditing.value) {
    form.put(route('admin.updates.update', props.update!.id));
  } else {
    form.post(route('admin.updates.store'));
  }
}

async function handleDelete() {
  if (!props.update) return;
  if (await confirm({ message: `Delete "${props.update.title}"? This cannot be undone.`, confirmLabel: 'Delete' })) {
    router.delete(route('admin.updates.destroy', props.update.id));
  }
}

const isDark = ref(document.documentElement.classList.contains('dark'));
let observer: MutationObserver | null = null;

// Ctrl+S saves, as it does in the overlay editor. One save at a time.
const { register } = useKeyboardShortcuts();

onMounted(() => {
  register(
    'save-update',
    'ctrl+s',
    () => {
      if (!form.processing && !imageUploading.value) submit();
    },
    { description: isEditing.value ? 'Save update' : 'Publish update' },
  );
  observer = new MutationObserver(() => {
    isDark.value = document.documentElement.classList.contains('dark');
  });
  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
});

onUnmounted(() => {
  observer?.disconnect();
});

const baseTheme = EditorView.theme({
  '&': { height: '100%', fontSize: '14px' },
  '.cm-scroller': { overflow: 'auto' },
  '.cm-content': { padding: '8px 8px 3rem' },
  '.cm-focused .cm-cursor': { borderLeftColor: '#3b82f6' },
});

const editorKey = computed(() => (isDark.value ? 'dark' : 'light'));
const bodyExtensions = computed(() => [cmHtml(), baseTheme, ...(isDark.value ? [oneDark] : [])]);
</script>

<template>
  <Head>
    <title>{{ isEditing ? `Edit: ${props.update!.title}` : 'New update' }}</title>
  </Head>

  <AppLayout :breadcrumbs="breadcrumbs">
    <form @submit.prevent="submit" class="flex flex-col gap-4 p-4">
      <PageHeader :title="isEditing ? 'Edit update' : 'New update'" title-class="text-2xl font-bold">
        <template #actions>
          <a :href="route('admin.updates.index')" class="btn btn-cancel mr-2 cursor-pointer">
            <ArrowLeft class="mr-2 h-4 w-4" />
            Back
          </a>
        </template>
      </PageHeader>

      <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <div class="flex flex-col gap-4 lg:col-span-2">
          <div class="flex flex-col gap-1">
            <label for="field-title" class="text-sm font-medium">Title</label>
            <input id="field-title" v-model="form.title" class="input-border" placeholder="What are you announcing?" required />
            <p v-if="form.errors.title" class="text-xs text-destructive">{{ form.errors.title }}</p>
          </div>

          <div class="flex flex-col gap-1">
            <label for="field-slug" class="text-sm font-medium">
              Slug <span class="text-muted-foreground">(optional - auto-generated from title)</span>
            </label>
            <input id="field-slug" v-model="form.slug" class="input-border" placeholder="my-update-post" />
            <p v-if="form.errors.slug" class="text-xs text-destructive">{{ form.errors.slug }}</p>
          </div>

          <div class="flex flex-col gap-1">
            <label for="field-excerpt" class="text-sm font-medium">
              Excerpt <span class="text-muted-foreground">(markdown, shown in lists)</span>
            </label>
            <textarea
              id="field-excerpt"
              v-model="form.excerpt"
              rows="3"
              class="input-border w-full p-2 text-sm"
              placeholder="A short summary - markdown OK."
            />
            <p v-if="form.errors.excerpt" class="text-xs text-destructive">{{ form.errors.excerpt }}</p>
          </div>

          <div class="flex flex-col gap-1">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <label class="text-sm font-medium"> Body <span class="text-muted-foreground">(markdown, HTML allowed)</span> </label>
              <button
                type="button"
                class="btn btn-chill cursor-pointer"
                title="Paste a whole /changeblog draft into Body, then click to fill Title, Excerpt, Tags and Slug from it"
                @click="fillFromDraft"
              >
                <Wand2 class="mr-2 h-4 w-4" />
                Fill from draft
              </button>
            </div>
            <p v-if="draftNote" class="text-xs text-muted-foreground">{{ draftNote }}</p>
            <div class="overflow-hidden rounded-sm border border-sidebar-border" style="height: 600px">
              <Codemirror
                :key="'body-' + editorKey"
                v-model="form.body"
                class="h-full"
                :indent-with-tab="true"
                :tab-size="2"
                :extensions="bodyExtensions"
                placeholder="Write your update in markdown. HTML is also supported."
              />
            </div>
            <p v-if="form.errors.body" class="text-xs text-destructive">{{ form.errors.body }}</p>
          </div>
        </div>

        <div class="flex flex-col gap-4">
          <div class="flex flex-col gap-1">
            <label for="field-published" class="text-sm font-medium">Post date</label>
            <input id="field-published" v-model="form.published_at" type="datetime-local" class="input-border h-10 w-full" />
            <p v-if="form.errors.published_at" class="text-xs text-destructive">{{ form.errors.published_at }}</p>
          </div>

          <div class="flex flex-col gap-1">
            <label for="field-tags" class="text-sm font-medium"> Tags <span class="text-muted-foreground">(comma-separated)</span> </label>
            <input id="field-tags" v-model="tagsInput" placeholder="kits, kofi, release" class="input-border" @input="syncTagsFromInput" />
            <p v-if="form.errors.tags" class="text-xs text-destructive">{{ form.errors.tags }}</p>
            <p class="text-xs text-muted-foreground">Stored exactly as you type them - no HTML, case preserved.</p>
            <label v-if="!isEditing" class="mt-3 flex cursor-pointer items-start gap-2 text-sm">
              <input v-model="form.notify_users" type="checkbox" class="mt-0.5 cursor-pointer" />
              <span>
                Notify users
                <span class="block text-xs text-muted-foreground"
                  >Sends this post as News to every account, wherever their notification settings say.</span
                >
              </span>
            </label>
            <p v-if="form.errors.notify_users" class="text-xs text-destructive">{{ form.errors.notify_users }}</p>
            <div class="mt-3 flex gap-2">
              <button type="submit" :disabled="form.processing || imageUploading" class="btn btn-primary cursor-pointer">
                <Save class="mr-2 h-4 w-4" />
                {{ isEditing ? 'Save changes' : 'Publish' }}
              </button>
              <button type="button" :disabled="previewing" class="btn btn-secondary cursor-pointer" @click="preview">
                <Eye class="mr-2 h-4 w-4" />
                {{ previewing ? 'Opening...' : 'Preview' }}
              </button>
              <a :href="`/updates/${form.slug}`" target="_blank" class="btn btn-chill cursor-pointer">
                <ExternalLink class="mr-2 h-4 w-4" />
                View
              </a>
              <button v-if="isEditing" type="button" @click="handleDelete" class="btn btn-danger cursor-pointer">
                <Trash2 class="mr-2 h-4 w-4" />
                Delete
              </button>
            </div>
            <p v-if="previewError" class="text-xs text-destructive">{{ previewError }}</p>
          </div>

          <div class="flex flex-col gap-1">
            <span class="text-sm font-medium">Featured image <span class="text-muted-foreground">(optional)</span></span>
            <ImageDropZone
              :model-value="form.featured_image"
              kind="update_featured"
              compact
              @update:model-value="setFeaturedImage"
              @uploading="imageUploading = $event"
              @error="imageError = $event"
            />
            <p v-if="imageError || form.errors.featured_image" class="text-xs text-destructive">{{ imageError || form.errors.featured_image }}</p>
            <p class="text-xs text-muted-foreground">
              Opens the post and its card on /updates, and is the link preview image. Cropped to 16:9 and converted to WebP, so upload the original.
            </p>
          </div>
        </div>
      </div>
    </form>
  </AppLayout>
</template>
