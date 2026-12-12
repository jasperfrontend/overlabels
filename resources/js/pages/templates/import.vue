<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Heading from '@/components/Heading.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import MarkdownDropZone from '@/components/MarkdownDropZone.vue';
import { Card, CardContent, CardHeader } from '@/components/ui/card';
import { Copy, ExternalLink, Sparkles, Upload } from '@lucide/vue';
import type { AppPageProps, BreadcrumbItem } from '@/types';

const props = defineProps<{
  exampleUrl: string;
}>();

const page = usePage<AppPageProps>();

const exampleMarkdownUrl = computed(() => `${props.exampleUrl}.md`);
const llmsUrl = 'https://overlabels.com/llms.txt';

const prompt = computed(
  () =>
    `Read ${llmsUrl} to learn how Overlabels overlays work. Then read ${exampleMarkdownUrl.value} - that is an example of an Overlabels overlay document. ` +
    `Write me a new overlay as one complete document in exactly that format, starting with the --- front matter, so I can import it into Overlabels. ` +
    `Here is what I want the overlay to do: `,
);

const copiedPrompt = ref(false);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;

function copyPrompt() {
  navigator.clipboard.writeText(prompt.value).then(() => {
    copiedPrompt.value = true;
    if (copiedTimer) clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => (copiedPrompt.value = false), 2000);
  });
}

// Import
const importing = ref(false);
const pastedLink = ref<string | null>(null);

const serverError = computed(() => {
  const errors = page.props.errors as Record<string, string> | undefined;
  return errors?.file ?? errors?.markdown ?? '';
});

function send(data: { file: File } | { markdown: string }) {
  pastedLink.value = null;
  importing.value = true;
  router.post(route('templates.import'), data, {
    forceFormData: true,
    preserveScroll: true,
    onFinish: () => {
      importing.value = false;
    },
  });
}

function importFile(file: File) {
  send({ file });
}

// A link is the most likely wrong paste: it names the document but is not it.
// Point at the .md twin so one click opens the text to copy.
function importText(text: string) {
  const trimmed = text.trim();
  if (/^https?:\/\/\S+$/i.test(trimmed)) {
    pastedLink.value = /\/overlay\/[^/]+\/public$/.test(trimmed) ? `${trimmed}.md` : trimmed;
    return;
  }
  send({ markdown: text });
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Overlays', href: route('templates.index') },
  { title: 'Import .md', href: route('templates.import.page') },
];
</script>

<template>
  <Head title="Import an overlay" />
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="max-w-3xl space-y-6 p-4">
      <div class="flex items-center gap-2">
        <Upload class="mr-2 size-6" />
        <Heading title="Import an overlay" />
      </div>

      <p class="text-sm text-foreground">
        Every overlay on Overlabels fits in one text file: its HTML, its CSS and all of its controls, written as markdown. Import a file like that
        here and you have the overlay on your account, ready to edit and add to OBS.
      </p>

      <!-- The AI angle leads: it is what a file can do that Copy cannot. -->
      <Card>
        <CardHeader>
          <div class="flex items-center gap-2">
            <Sparkles class="size-4 text-violet-400" />
            <HeadingSmall title="Let an AI write your overlay" />
          </div>
        </CardHeader>
        <CardContent class="space-y-4 text-sm text-foreground">
          <p>
            Because an overlay is just one text file, Claude, ChatGPT or any other AI chat can write a complete one for you. Describe what you want,
            and import what it writes.
          </p>
          <ol class="list-decimal space-y-2 pl-5">
            <li>
              Copy the prompt below and paste it into your AI chat. It points the AI at
              <a :href="llmsUrl" target="_blank" rel="noopener" class="text-violet-400 underline underline-offset-2">our guide for AIs</a>
              and at
              <a :href="exampleMarkdownUrl" target="_blank" rel="noopener" class="text-violet-400 underline underline-offset-2">a finished overlay</a>
              to copy the format from.
            </li>
            <li>Finish the last sentence with what you want: a goal bar, a "be right back" screen, a follower counter.</li>
            <li>Copy the whole answer and paste it into the box below.</li>
          </ol>
          <div class="rounded border border-sidebar bg-background p-3">
            <p class="font-mono text-xs break-words text-muted-foreground">{{ prompt }}</p>
            <button type="button" class="btn btn-secondary btn-xs mt-3 cursor-pointer" @click="copyPrompt">
              <Copy class="mr-1.5 h-3.5 w-3.5" />
              {{ copiedPrompt ? 'Copied!' : 'Copy prompt' }}
            </button>
          </div>
          <p class="text-muted-foreground">If the import says something is wrong, paste that message back into the chat and ask the AI to fix it.</p>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <HeadingSmall
            title="Import"
            description="Paste the overlay's text, or drop its .md file. It lands on your account as a private overlay and opens right away."
          />
        </CardHeader>
        <CardContent>
          <MarkdownDropZone :busy="importing" @file="importFile" @text="importText" />
          <p v-if="pastedLink" class="mt-3 text-sm text-foreground">
            That is a link, not the overlay itself. Open
            <a :href="pastedLink" target="_blank" rel="noopener" class="break-all text-violet-400 underline underline-offset-2">{{ pastedLink }}</a
            >, select all of its text (Ctrl+A), copy it and paste it here.
          </p>
          <p v-else-if="serverError" class="mt-3 text-sm text-destructive">{{ serverError }}</p>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <HeadingSmall title="Where to get a .md file" />
        </CardHeader>
        <CardContent class="space-y-3 text-sm text-foreground">
          <p>
            <strong>Any public overlay.</strong> Open it, scroll to the bottom and press Download .md. Or add <code>.md</code> to the end of its link.
            Try it with the Math Engine Showcase:
          </p>
          <div class="flex flex-wrap gap-2">
            <a :href="exampleUrl" target="_blank" rel="noopener" class="btn btn-secondary btn-xs">
              <ExternalLink class="mr-1.5 h-3.5 w-3.5" />
              The overlay
            </a>
            <a :href="exampleMarkdownUrl" target="_blank" rel="noopener" class="btn btn-secondary btn-xs">
              <ExternalLink class="mr-1.5 h-3.5 w-3.5" />
              Its .md
            </a>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <HeadingSmall title="What importing does" />
        </CardHeader>
        <CardContent class="space-y-3 text-sm text-foreground">
          <p>
            Importing does exactly what Copy does on a public overlay. You get your own copy: the HTML, the CSS, every control with its default value,
            and for alerts the sound, text to speech and chat message. The copy is private until you publish it.
          </p>
          <p>Integrations, Lists and which events trigger an alert stay with the account they came from, just like with Copy.</p>
        </CardContent>
      </Card>
    </div>
  </AppLayout>
</template>
