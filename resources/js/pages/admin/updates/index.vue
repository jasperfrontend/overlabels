<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { PencilIcon, PlusIcon, Trash2 } from '@lucide/vue';
import { useConfirm } from '@/composables/useConfirm';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

const { confirm } = useConfirm();

interface UpdateRow {
  id: number;
  title: string;
  slug: string;
  tags: string[];
  published_at: string | null;
}

defineProps<{
  rows: AdminPaginator<UpdateRow>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Updates', href: route('admin.updates.index') },
];

async function handleDelete(u: UpdateRow) {
  if (await confirm({ message: `Delete "${u.title}"? This cannot be undone.`, confirmLabel: 'Delete' })) {
    router.delete(route('admin.updates.destroy', u.id));
  }
}
</script>

<template>
  <Head><title>Admin - Updates</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Updates" title-class="text-2xl font-bold">
        <template #actions>
          <span class="mr-3 text-sm text-muted-foreground">{{ rows.total }} total</span>
          <Link :href="route('admin.updates.create')" class="btn btn-primary cursor-pointer">
            <PlusIcon class="mr-2 h-4 w-4" />
            New post
          </Link>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No updates yet.">
        <template #cell-title="{ row }">
          <Link class="font-medium hover:underline" :href="route('admin.updates.edit', row.id)">{{ row.title }}</Link>
          <div class="font-mono text-xs text-muted-foreground">{{ row.slug }}</div>
        </template>
        <template #cell-tags="{ row }">
          <div v-if="row.tags.length" class="flex flex-wrap gap-1">
            <span v-for="tag in row.tags" :key="tag" class="inline-flex items-center rounded-sm bg-sidebar px-2 py-0.5 text-xs text-foreground">
              {{ tag }}
            </span>
          </div>
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end gap-3 whitespace-nowrap">
            <Link :href="route('admin.updates.edit', row.id)" class="inline-flex items-center text-xs text-primary hover:underline">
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
