<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head } from '@inertiajs/vue3';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface AuditLog {
  id: number;
  action: string;
  admin_id: number | null;
  admin_name: string | null;
  target_type: string | null;
  target_id: number | null;
  /** Set only when the target is an account that still exists. */
  target_name: string | null;
  ip_address: string | null;
  created_at: string;
}

defineProps<{
  rows: AdminPaginator<AuditLog>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Audit Log', href: route('admin.audit.index') },
];
</script>

<template>
  <Head><title>Admin - Audit Log</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Audit Log" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} entries</span>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No audit entries yet.">
        <template #cell-action="{ row }">
          <span class="font-mono text-xs">{{ row.action }}</span>
        </template>
        <!-- A user target links to the account; any other target is its type and id. -->
        <template #cell-target="{ row }">
          <a v-if="row.target_name && row.target_id" :href="route('admin.users.show', row.target_id)" class="hover:underline">{{
            row.target_name
          }}</a>
          <span v-else-if="row.target_type" class="text-xs text-muted-foreground">{{ row.target_type }} #{{ row.target_id }}</span>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
