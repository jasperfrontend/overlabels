<script setup lang="ts">
// Admin: every viewer-designed duck (Duck Designer), newest first. Drawn at 1x
// by default so more fit in a row; "As designed" shows each at exactly the size
// the designer showed it (DESIGNER_PREVIEW_SCALE), so what is judged is what
// the viewer saw. "Delete this" removes the design; "Ban" bans its author for good
// through the existing admin.bans.store.
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import RemovalReasonDialog from '@/components/admin/RemovalReasonDialog.vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { DESIGNER_PREVIEW_SCALE } from '@/ducks/duckDesignCanvas';
import type { DuckDesign } from '@/ducks/duckSprites';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface DesignEntry {
  id: string;
  design: DuckDesign;
  created_at: string;
  swimming: boolean;
  owner: { id: number; name: string; avatar: string | null; viewer: boolean; admin: boolean; banned: boolean } | null;
}

defineProps<{
  rows: AdminPaginator<DesignEntry>;
  table: AdminTableSpec;
}>();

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
          <Badge variant="outline">{{ rows.total }} {{ rows.total === 1 ? 'design' : 'designs' }}</Badge>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No ducks designed yet.">
        <template #toolbar>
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
        </template>
        <template #cell-design="{ row }">
          <div class="inline-flex justify-center overflow-x-auto bg-sky-500/10 p-3">
            <DuckCanvas :design="row.design" :scale="size ?? DESIGNER_PREVIEW_SCALE" :label="`Duck design ${row.id}`" />
          </div>
        </template>
        <template #cell-owner="{ row }">
          <div v-if="row.owner" class="flex flex-wrap items-center gap-2">
            <img v-if="row.owner.avatar" :src="row.owner.avatar" alt="" class="h-5 w-5 rounded-full" />
            <Link :href="route('admin.users.show', row.owner.id)" class="font-medium hover:underline">{{ row.owner.name }}</Link>
            <Badge v-if="row.owner.viewer" variant="outline">viewer</Badge>
            <Badge v-if="row.owner.banned" variant="destructive">banned</Badge>
          </div>
          <span v-else class="text-muted-foreground">Owner gone</span>
        </template>
        <template #cell-public_id="{ row }">
          <span class="font-mono text-xs text-muted-foreground">{{ row.id }}</span>
        </template>
        <template #cell-swimming="{ row }">
          <!-- Always an element: a slot rendering only a v-if comment falls back to the raw value ("false"). -->
          <span><Badge v-if="row.swimming" variant="secondary">swimming</Badge></span>
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end gap-2">
            <button type="button" class="btn btn-sm btn-danger cursor-pointer" @click="remove(row)">Delete this</button>
            <button
              v-if="row.owner && !row.owner.banned && !row.owner.admin"
              type="button"
              class="btn btn-sm btn-danger cursor-pointer"
              @click="ban(row)"
            >
              Ban {{ row.owner.name }}
            </button>
          </div>
        </template>
      </AdminTable>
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
