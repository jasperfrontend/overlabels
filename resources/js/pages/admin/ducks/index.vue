<script setup lang="ts">
// Admin: every viewer-designed duck (Duck Designer), newest first. Drawn at 1x
// by default so more fit in a row; "As designed" shows each at exactly the size
// the designer showed it (DESIGNER_PREVIEW_SCALE), so what is judged is what
// the viewer saw. "Delete this" removes the design; "Ban" bans its author for good
// through the existing admin.bans.store.
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import RemovalReasonDialog from '@/components/admin/RemovalReasonDialog.vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import EmptyState from '@/components/EmptyState.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';
import { DESIGNER_PREVIEW_SCALE } from '@/ducks/duckDesignCanvas';
import type { DuckDesign } from '@/ducks/duckSprites';
import AppLayout from '@/layouts/AppLayout.vue';

interface DesignEntry {
  id: string;
  design: DuckDesign;
  created_at: string;
  swimming: boolean;
  owner: { id: number; name: string; avatar: string | null; viewer: boolean; admin: boolean; banned: boolean } | null;
}

defineProps<{
  designs: {
    data: DesignEntry[];
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
  };
}>();

const { formatDateTime } = useDateTimeFormat();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Ducks', href: route('admin.ducks.index') },
];

/** null = the designer's own preview size; otherwise sprite pixels per screen pixel. */
const SIZES: { label: string; scale: number | null }[] = [
  { label: 'As designed', scale: null },
  { label: '1x', scale: 1 },
  { label: '2x', scale: 2 },
  { label: '4x', scale: 4 },
  { label: '6x', scale: 6 },
];
const size = ref<number | null>(1);

// Deleting a design is a removal: the dialog asks for the rule and the facts,
// which reach the owner as a removal notice. A duck already swimming keeps the
// design until the round ends; the design is copied to the audit log first.
const removing = ref<DesignEntry | null>(null);

function remove(entry: DesignEntry): void {
  removing.value = entry;
}

function submitRemoval(reason: { rule: string; facts: string }): void {
  if (!removing.value) return;
  router.delete(route('admin.ducks.destroy', removing.value.id), {
    data: reason,
    preserveScroll: true,
    onSuccess: () => (removing.value = null),
  });
}

// Banning asks for the rule and the facts too: they reach the author as a ban
// notice, on the one page a banned account can still see.
const banning = ref<DesignEntry | null>(null);

function ban(entry: DesignEntry): void {
  if (entry.owner) banning.value = entry;
}

function submitBan(reason: { rule: string; facts: string }): void {
  const entry = banning.value;
  if (!entry?.owner) return;
  router.post(
    route('admin.bans.store'),
    { type: 'user', user_id: entry.owner.id, duration: 'permanent', comment: `Duck design ${entry.id}`, ...reason },
    { preserveScroll: true, onSuccess: () => (banning.value = null) },
  );
}
</script>

<template>
  <Head><title>Admin - Ducks</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Ducks" description="Every duck a viewer designed, newest first, drawn as they saw it." title-class="text-2xl font-bold">
        <template #actions>
          <Badge variant="outline">{{ designs.total }} {{ designs.total === 1 ? 'design' : 'designs' }}</Badge>
        </template>
      </PageHeader>

      <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Size">
        <span class="mr-1 text-sm text-muted-foreground">Size</span>
        <button
          v-for="option in SIZES"
          :key="option.label"
          type="button"
          class="btn btn-sm cursor-pointer"
          :class="size === option.scale ? 'btn-secondary' : 'btn-cancel'"
          :aria-pressed="size === option.scale"
          @click="size = option.scale"
        >
          {{ option.label }}
        </button>
      </div>

      <EmptyState v-if="designs.data.length === 0" message="No ducks designed yet." />

      <ul class="flex flex-col gap-3">
        <li v-for="entry in designs.data" :key="entry.id" class="collection-row flex flex-col gap-3 p-3 md:flex-row md:items-center">
          <div class="flex shrink-0 justify-center overflow-x-auto bg-sky-500/10 p-3">
            <DuckCanvas :design="entry.design" :scale="size ?? DESIGNER_PREVIEW_SCALE" :label="`Duck design ${entry.id}`" />
          </div>
          <div class="flex min-w-0 flex-1 flex-col gap-1 text-sm">
            <div class="flex flex-wrap items-center gap-2">
              <template v-if="entry.owner">
                <img v-if="entry.owner.avatar" :src="entry.owner.avatar" alt="" class="h-5 w-5 rounded-full" />
                <a :href="route('admin.users.show', entry.owner.id)" class="cursor-pointer font-medium hover:underline">{{ entry.owner.name }}</a>
                <Badge v-if="entry.owner.viewer" variant="outline">viewer</Badge>
                <Badge v-if="entry.owner.banned" variant="destructive">banned</Badge>
              </template>
              <span v-else class="text-muted-foreground">Owner gone</span>
              <Badge v-if="entry.swimming" variant="secondary">swimming</Badge>
            </div>
            <span class="text-xs text-muted-foreground">{{ entry.id }} &middot; {{ formatDateTime(entry.created_at) }}</span>
          </div>
          <div class="flex shrink-0 gap-2">
            <button type="button" class="btn btn-sm btn-danger cursor-pointer" @click="remove(entry)">Delete this</button>
            <button
              v-if="entry.owner && !entry.owner.banned && !entry.owner.admin"
              type="button"
              class="btn btn-sm btn-danger cursor-pointer"
              @click="ban(entry)"
            >
              Ban {{ entry.owner.name }}
            </button>
          </div>
        </li>
      </ul>

      <div v-if="designs.links?.length > 3" class="flex gap-1">
        <template v-for="link in designs.links" :key="link.label">
          <a
            v-if="link.url"
            :href="link.url"
            class="cursor-pointer rounded border px-3 py-1 text-sm"
            :class="link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
            v-html="link.label"
          />
          <span v-else class="rounded border px-3 py-1 text-sm opacity-40" v-html="link.label" />
        </template>
      </div>
    </div>

    <RemovalReasonDialog
      :open="removing !== null"
      title="Delete this duck design"
      confirm-label="Delete and send notice"
      @update:open="(open: boolean) => (removing = open ? removing : null)"
      @submit="submitRemoval"
    />
    <RemovalReasonDialog
      :open="banning !== null"
      :title="`Ban ${banning?.owner?.name ?? ''} for good`"
      confirm-label="Ban and send notice"
      description="They can never use Overlabels again and none of their ducks will swim anywhere. They get a ban notice with exactly this, on the one page they can still see."
      @update:open="(open: boolean) => (banning = open ? banning : null)"
      @submit="submitBan"
    />
  </AppLayout>
</template>
