<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PencilIcon, PlusIcon, Trash2 } from '@lucide/vue';
import { useConfirm } from '@/composables/useConfirm';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface HighlightRow {
  id: number;
  body: string;
  link_url: string;
  link_label: string;
  sort_order: number;
  enabled: boolean;
}

defineProps<{
  rows: AdminPaginator<HighlightRow>;
  table: AdminTableSpec;
}>();

const { confirm } = useConfirm();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Highlights', href: route('admin.highlights.index') },
];

async function handleDelete(h: HighlightRow) {
  if (await confirm({ message: `Delete the highlight linking to ${h.link_url}? This cannot be undone.`, confirmLabel: 'Delete' })) {
    router.delete(route('admin.highlights.destroy', h.id));
  }
}
</script>

<template>
  <Head><title>Admin - Highlights</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Dashboard highlights" title-class="text-2xl font-bold">
        <template #actions>
          <Link :href="route('admin.highlights.create')" class="btn btn-primary cursor-pointer">
            <PlusIcon class="mr-2 h-4 w-4" />
            New highlight
          </Link>
        </template>
      </PageHeader>

      <p class="text-sm text-muted-foreground">
        Short notes about features worth knowing, each with one link. Every dashboard shows the enabled ones, lowest order first.
      </p>

      <AdminTable :table="table" :rows="rows" empty-message="No highlights yet.">
        <template #cell-sort_order="{ row }">
          <span class="font-mono text-xs text-muted-foreground tabular-nums">{{ row.sort_order }}</span>
        </template>
        <template #cell-body="{ row }">
          <Link class="block max-w-xl hover:underline" :href="route('admin.highlights.edit', row.id)">{{ row.body }}</Link>
        </template>
        <template #cell-link_label="{ row }">
          <div>{{ row.link_label }}</div>
          <div class="font-mono text-xs text-muted-foreground">{{ row.link_url }}</div>
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end gap-3 whitespace-nowrap">
            <Link :href="route('admin.highlights.edit', row.id)" class="inline-flex items-center text-xs text-primary hover:underline">
              <PencilIcon class="mr-1 h-3.5 w-3.5" />
              Edit
            </Link>
            <button type="button" class="inline-flex cursor-pointer items-center text-xs text-red-500 hover:underline" @click="handleDelete(row)">
              <Trash2 class="mr-1 h-3.5 w-3.5" />
              Delete
            </button>
          </div>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
