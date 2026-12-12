<script setup lang="ts">
import { computed, onBeforeUnmount, watch } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { marked } from 'marked';
import AppLayout from '@/layouts/AppLayout.vue';
import { ArrowLeft, PencilIcon } from '@lucide/vue';
import type { BreadcrumbItem, Update, AppPageProps } from '@/types';

const props = defineProps<{
  update: Update;
  // An admin's unsaved post, drawn from the form (AdminUpdateController::showPreview).
  preview?: boolean;
}>();

// No `breaks`: a single line break joins the lines and a blank line starts a
// new paragraph, so a post can be written wrapped like prose (Jasper,
// 2026-11-26). `breaks: true` turned every wrap into a <br>, and as a global
// setOptions it leaked into every other marked call once a post was opened.
marked.setOptions({ gfm: true });

const page = usePage<AppPageProps>();
const isAdmin = computed(() => page.props.isAdmin);

const renderedBody = computed(() => marked.parse(props.update.body) as string);
const renderedExcerpt = computed(() => (props.update.excerpt ? (marked.parse(props.update.excerpt) as string) : ''));

// Tailwind v4 only ships utilities that appear in source files. Anything
// authors write inside markdown (e.g. `bg-yellow-400/10`) is invisible to it,
// so the compiler in the admin form pre-generates the missing utilities via
// UnoCSS preset-wind3 and stores them on the row. We inject that CSS into
// <head> while the post is mounted, then strip it on unmount so it doesn't
// leak utilities into other pages on client-side navigation.
//
// The sheet MUST be scoped to the post container. It is a flat set of global
// utility rules, and UnoCSS emits it unlayered, while Tailwind v4 keeps every
// utility inside `@layer utilities` - and an unlayered rule beats a layered
// one outright, whatever the specificity or source order. So a post whose
// markdown mentions `hidden` anywhere ships a global `.hidden{display:none}`
// that outranks the app shell's own `hidden md:block`, and the entire sidebar
// disappears for as long as that post is open (Sidebar.vue builds both the
// desktop wrapper and the fixed panel out of `hidden` + a `md:` override).
// `@scope` confines the sheet to post content so it can never reach the shell.
// A browser without `@scope` support drops the whole block, which costs the
// post its custom utilities but leaves the app navigable - the safe way to
// fail of the two.
const STYLE_ID = 'updates-post-style';
const POST_SCOPE_ID = 'updates-post';
function injectPostStyle(css: string) {
  document.getElementById(STYLE_ID)?.remove();
  if (!css.trim()) return;
  const style = document.createElement('style');
  style.id = STYLE_ID;
  style.textContent = `@scope (#${POST_SCOPE_ID}) {\n${css}\n}`;
  document.head.appendChild(style);
}
watch(
  () => props.update.compiled_css,
  (css) => injectPostStyle(css ?? ''),
  { immediate: true },
);
onBeforeUnmount(() => {
  document.getElementById(STYLE_ID)?.remove();
});

const formattedDate = computed(() =>
  new Intl.DateTimeFormat(undefined, {
    year: 'numeric',
    month: 'long',
    day: 'numeric',
  }).format(new Date(props.update.published_at)),
);

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Updates', href: '/updates' },
  { title: props.update.title, href: `/updates/${props.update.slug}` },
];
</script>

<template>
  <Head>
    <title>{{ props.update.title }}</title>
    <meta v-if="props.update.excerpt" name="description" :content="props.update.excerpt" />
  </Head>

  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="min-h-screen bg-background">
      <div class="mx-auto max-w-4xl p-6">
        <div v-if="props.preview" class="mb-6 rounded border border-violet-500/50 bg-violet-500/10 px-4 py-3 text-sm text-foreground">
          <strong>Preview - not published.</strong> Only admins can open this link, and it expires an hour after the last Preview click. Click Preview
          again in the form and reload this tab to see your changes.
        </div>
        <div class="mb-6 flex items-center justify-between gap-4">
          <Link href="/updates" class="inline-flex cursor-pointer items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
            <ArrowLeft class="h-4 w-4" />
            All updates
          </Link>
          <Link
            v-if="isAdmin && !props.preview"
            :href="`/admin/updates/${props.update.id}/edit`"
            class="inline-flex cursor-pointer items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
          >
            <PencilIcon class="h-4 w-4" />
            Edit
          </Link>
        </div>

        <div class="mb-8">
          <h1 class="text-4xl font-extrabold tracking-tight">{{ props.update.title }}</h1>
          <p class="mt-3 text-sm text-muted-foreground">{{ formattedDate }}</p>

          <div v-if="props.update.tags && props.update.tags.length" class="mt-3 flex flex-wrap gap-1">
            <Link
              v-for="tag in props.update.tags"
              :key="tag"
              :href="`/updates?tag=${encodeURIComponent(tag)}`"
              class="inline-flex cursor-pointer items-center rounded-sm bg-sidebar px-2 py-0.5 text-xs text-foreground hover:bg-sidebar-accent"
            >
              {{ tag }}
            </Link>
          </div>
        </div>

        <!-- Scope root for the post's compiled CSS (see injectPostStyle).
             Everything inside is author-written markdown - the excerpt and the
             body, which are exactly the two sources the admin form compiles
             from. Everything outside is app chrome and must stay out of reach,
             so do not move the back link, title or tags in here. -->
        <!-- The link colour: the help docs' violet, darker on a light page. -->
        <div :id="POST_SCOPE_ID" class="[--post-link:var(--color-violet-700)] dark:[--post-link:var(--color-violet-400)]">
          <div v-if="renderedExcerpt" class="prose prose-invert mb-8 max-w-none text-lg text-foreground" v-html="renderedExcerpt" />

          <article class="prose prose-invert max-w-none text-foreground" v-html="renderedBody" />
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<style scoped>
:deep(.prose) {
  color: var(--foreground);
}
:deep(.prose h1),
:deep(.prose h2),
:deep(.prose h3),
:deep(.prose h4) {
  color: var(--foreground);
  font-weight: 700;
  margin-top: 1.5em;
  margin-bottom: 0.5em;
}
:deep(.prose h1) {
  font-size: 2rem;
}
:deep(.prose h2) {
  font-size: 1.5rem;
}
:deep(.prose h3) {
  font-size: 1.25rem;
}
:deep(.prose p) {
  margin-top: 1em;
  margin-bottom: 1em;
  line-height: 1.7;
}
/* Links carry a colour of their own (--post-link, set on the post wrapper):
   --primary is near-white in dark mode, which left a link telling itself apart
   from body text by its underline alone. A soft underline at rest that firms up
   on hover (the help docs' pattern), a ring for keyboard focus only, and the
   foreground colour while pressed, so each state reads differently. */
:deep(.prose a) {
  cursor: pointer;
  border-radius: 0.2em;
  color: var(--post-link);
  text-decoration: underline;
  text-decoration-color: color-mix(in srgb, var(--post-link) 40%, transparent);
  text-decoration-thickness: 1px;
  text-underline-offset: 3px;
  transition:
    color 0.15s ease,
    background-color 0.15s ease,
    text-decoration-color 0.15s ease;
}
:deep(.prose a:hover) {
  background-color: color-mix(in srgb, var(--post-link) 15%, transparent);
  text-decoration-color: var(--post-link);
  text-decoration-thickness: 2px;
}
:deep(.prose a:focus-visible) {
  outline: 2px solid var(--post-link);
  outline-offset: 2px;
  text-decoration-color: var(--post-link);
}
:deep(.prose a:active) {
  color: var(--foreground);
  background-color: color-mix(in srgb, var(--post-link) 25%, transparent);
  text-decoration-color: var(--foreground);
}
:deep(.prose ul),
:deep(.prose ol) {
  padding-left: 1.5em;
  margin-top: 1em;
  margin-bottom: 1em;
}
:deep(.prose ul) {
  list-style: disc;
}
:deep(.prose ol) {
  list-style: decimal;
}
:deep(.prose li) {
  margin-top: 0.25em;
  margin-bottom: 0.25em;
}
:deep(.prose code) {
  background-color: var(--sidebar);
  padding: 0.1em 0.3em;
  border-radius: 0.25em;
  font-size: 0.9em;
}
:deep(.prose pre) {
  background-color: var(--sidebar);
  padding: 1em;
  border-radius: 0.375em;
  overflow-x: auto;
  margin-top: 1em;
  margin-bottom: 1em;
}
:deep(.prose pre code) {
  background-color: transparent;
  padding: 0;
}
:deep(.prose blockquote) {
  border-left: 4px solid var(--sidebar-border);
  padding-left: 1em;
  font-style: italic;
  color: var(--muted-foreground);
}
:deep(.prose img) {
  max-width: 100%;
  height: auto;
  border-radius: 0.375em;
  margin-top: 1em;
  margin-bottom: 1em;
}
</style>
