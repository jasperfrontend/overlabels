<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import NotificationToneIcon from '@/components/notifications/NotificationToneIcon.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Send } from '@lucide/vue';
import { useConfirm } from '@/composables/useConfirm';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';
import { toneLook } from '@/utils/notifications';

/**
 * Announcements from Overlabels (Part N, N6): one notification to everyone,
 * or to the streamers who have a product installed and used it in the last
 * 90 days. Each account's own settings decide where its copy goes.
 */
interface SentRow {
  id: number;
  admin: string | null;
  created_at: string | null;
  title: string;
  body: string | null;
  link: string | null;
  tone: string;
  audience: string;
  product: string | null;
  recipients: number;
}

const props = defineProps<{
  products: Record<string, string>;
  tones: string[];
  sent: SentRow[];
}>();

const { confirm } = useConfirm();
const { formatDateTime } = useDateTimeFormat();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Announcements', href: route('admin.announcements.index') },
];

const form = useForm({
  title: '',
  body: '',
  link: '',
  tone: 'neutral',
  audience: 'everyone',
  product: '',
});

const audienceWords = computed(() =>
  form.audience === 'product' ? `everyone using ${props.products[form.product] ?? 'that product'}` : 'every account',
);

async function submit() {
  const ok = await confirm({
    message: `Send "${form.title}" to ${audienceWords.value}? This cannot be taken back.`,
    confirmLabel: 'Send',
  });
  if (!ok) return;
  form.post(route('admin.announcements.store'), { preserveScroll: true, onSuccess: () => form.reset() });
}

function audienceLabel(row: SentRow): string {
  return row.audience === 'product' ? `Using ${props.products[row.product ?? ''] ?? row.product}` : 'Everyone';
}
</script>

<template>
  <Head title="Announcements" />

  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <PageHeader title="Announcements" title-class="text-2xl font-bold" />

      <form class="flex max-w-2xl flex-col gap-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1">
          <label for="announce-title" class="text-sm font-medium">Title</label>
          <input id="announce-title" v-model="form.title" class="input-border" maxlength="160" required />
          <p v-if="form.errors.title" class="text-xs text-destructive">{{ form.errors.title }}</p>
        </div>

        <div class="flex flex-col gap-1">
          <label for="announce-body" class="text-sm font-medium">Body <span class="text-muted-foreground">(optional)</span></label>
          <textarea id="announce-body" v-model="form.body" rows="3" maxlength="2000" class="input-border w-full p-2 text-sm" />
          <p v-if="form.errors.body" class="text-xs text-destructive">{{ form.errors.body }}</p>
        </div>

        <div class="flex flex-col gap-1">
          <label for="announce-link" class="text-sm font-medium">
            Link <span class="text-muted-foreground">(optional, a path on Overlabels such as /products/snow)</span>
          </label>
          <input id="announce-link" v-model="form.link" class="input-border" placeholder="/products/..." />
          <p v-if="form.errors.link" class="text-xs text-destructive">{{ form.errors.link }}</p>
        </div>

        <fieldset class="flex flex-col gap-2">
          <legend class="mb-1 text-sm font-medium">Tone</legend>
          <div class="flex flex-wrap gap-3">
            <label v-for="tone in tones" :key="tone" class="flex cursor-pointer items-center gap-2 text-sm">
              <input v-model="form.tone" type="radio" name="tone" :value="tone" class="cursor-pointer" />
              <NotificationToneIcon :tone="tone" class="size-4" />
              {{ toneLook(tone).word }}
            </label>
          </div>
          <p v-if="form.errors.tone" class="text-xs text-destructive">{{ form.errors.tone }}</p>
        </fieldset>

        <fieldset class="flex flex-col gap-2">
          <legend class="mb-1 text-sm font-medium">Who gets it</legend>
          <label class="flex cursor-pointer items-center gap-2 text-sm">
            <input v-model="form.audience" type="radio" name="audience" value="everyone" class="cursor-pointer" />
            Everyone
          </label>
          <label class="flex cursor-pointer items-center gap-2 text-sm">
            <input v-model="form.audience" type="radio" name="audience" value="product" class="cursor-pointer" />
            Streamers who have this product installed and loaded it in the last 90 days:
          </label>
          <select v-model="form.product" class="input-border ml-6 max-w-sm" :disabled="form.audience !== 'product'" aria-label="Product">
            <option value="" disabled>Pick a product</option>
            <option v-for="(name, slug) in products" :key="slug" :value="slug">{{ name }}</option>
          </select>
          <p v-if="form.errors.audience" class="text-xs text-destructive">{{ form.errors.audience }}</p>
          <p v-if="form.errors.product" class="text-xs text-destructive">{{ form.errors.product }}</p>
        </fieldset>

        <p class="text-xs text-muted-foreground">
          Each account's notification settings decide where its copy goes: the bell, Discord, both or neither.
        </p>

        <div>
          <button type="submit" :disabled="form.processing" class="btn btn-primary cursor-pointer disabled:cursor-not-allowed disabled:opacity-60">
            <Send class="mr-2 size-4" />
            Send announcement
          </button>
        </div>
      </form>

      <section class="flex flex-col gap-3">
        <h2 class="text-lg font-semibold">Sent</h2>
        <EmptyState v-if="sent.length === 0" message="Nothing sent yet." />
        <ul v-else class="flex flex-col gap-2">
          <li v-for="row in sent" :key="row.id" class="collection-row flex items-start gap-3 p-3">
            <NotificationToneIcon :tone="row.tone" class="mt-0.5 size-4 shrink-0" />
            <div class="min-w-0 flex-1">
              <p class="font-medium text-foreground">{{ row.title }}</p>
              <p v-if="row.body" class="text-sm text-foreground">{{ row.body }}</p>
              <p class="text-xs text-muted-foreground">
                {{ audienceLabel(row) }} - {{ row.recipients }} {{ row.recipients === 1 ? 'account' : 'accounts' }}
                <template v-if="row.link"> - {{ row.link }}</template>
                - {{ row.created_at ? formatDateTime(row.created_at) : '' }}<template v-if="row.admin"> by {{ row.admin }}</template>
              </p>
            </div>
          </li>
        </ul>
      </section>
    </div>
  </AppLayout>
</template>
