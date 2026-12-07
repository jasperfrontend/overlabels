<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import AdminPruneBar from '@/components/admin/AdminPruneBar.vue';
import { Head, Link } from '@inertiajs/vue3';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface LogRow {
  id: number;
  template_slug: string | null;
  ip_address: string | null;
  accessed_at: string;
  token_id: number | null;
  token_name: string | null;
  token_prefix: string | null;
  owner_id: number | null;
  owner_name: string | null;
}

defineProps<{
  rows: AdminPaginator<LogRow>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Access Logs', href: route('admin.logs.index') },
];

const PERIODS = [
  { value: '30', label: '30 days' },
  { value: '60', label: '60 days' },
  { value: '90', label: '90 days' },
  { value: 'all', label: 'All records' },
];

function confirmPrune(period: string): string {
  return period === 'all' ? 'Delete ALL access log records?' : `Delete all entries older than ${period} days?`;
}
</script>

<template>
  <Head><title>Admin - Access Logs</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Access Logs" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} total</span>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No logs found.">
        <template #toolbar>
          <AdminPruneBar action="admin.logs.prune" label="entries" :periods="PERIODS" initial="90" :confirm-text="confirmPrune" />
        </template>
        <template #cell-template_slug="{ row }">
          <span class="font-mono text-xs">{{ row.template_slug }}</span>
        </template>
        <template #cell-token_name="{ row }">
          <Link v-if="row.token_id && row.token_name" :href="route('admin.tokens.show', row.token_id)" class="hover:underline">{{
            row.token_name
          }}</Link>
          <div v-if="row.token_prefix" class="font-mono text-xs text-muted-foreground">{{ row.token_prefix }}…</div>
        </template>
        <template #cell-ip_address="{ row }">
          <span class="font-mono text-xs text-muted-foreground">{{ row.ip_address }}</span>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
