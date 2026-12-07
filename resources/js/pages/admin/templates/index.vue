<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface TemplateRow {
  id: number;
  name: string;
  slug: string;
  type: string;
  is_public: boolean;
  fork_count: number;
  view_count: number;
  /** Times an overlay link loaded it in the last 90 days. */
  stream_loads: number;
  created_at: string;
  owner_id: number | null;
  owner_name: string | null;
}

defineProps<{
  rows: AdminPaginator<TemplateRow>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Templates', href: route('admin.templates.index') },
];
</script>

<template>
  <Head><title>Admin - Templates</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Templates" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} total</span>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No templates yet.">
        <template #cell-name="{ row }">
          <Link class="font-medium hover:underline" :href="route('admin.templates.show', row.id)">{{ row.name }}</Link>
          <div class="font-mono text-xs text-muted-foreground">{{ row.slug }}</div>
        </template>
        <template #cell-type="{ row }">
          <Badge variant="outline">{{ row.type }}</Badge>
        </template>
        <template #cell-is_public="{ row }">
          <Badge :variant="row.is_public ? 'default' : 'secondary'">{{ row.is_public ? 'public' : 'private' }}</Badge>
        </template>
        <template #actions="{ row }">
          <a :href="route('admin.templates.show', row.id)" class="text-xs text-primary hover:underline">View</a>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
