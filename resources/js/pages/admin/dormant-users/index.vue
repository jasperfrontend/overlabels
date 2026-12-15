<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface DormantRow {
  id: number;
  name: string;
  status: 'dormant' | 'never_loaded';
  last_load_at: string | null;
  last_stream_at: string | null;
  products_count: number;
  templates_count: number;
  bot_enabled: boolean;
  created_at: string;
}

defineProps<{
  rows: AdminPaginator<DormantRow>;
  table: AdminTableSpec;
  quietDays: number;
  setupHours: number;
}>();

const { formatDateTime } = useDateTimeFormat();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Dormant users', href: route('admin.dormant-users.index') },
];

const STATUS_LABELS: Record<DormantRow['status'], string> = { dormant: 'Dormant', never_loaded: 'Installed, never loaded' };
</script>

<template>
  <Head><title>Admin - Dormant users</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <PageHeader title="Dormant users" title-class="text-2xl font-bold" />

      <p class="max-w-3xl text-sm text-muted-foreground">
        Dormant means the account is over {{ quietDays }} days old, none of its overlay links were used in the last {{ quietDays }} days, and it runs
        no bot, Living Title or GPS feed. Installed, never loaded means a product was installed more than {{ setupHours }} hours ago and no overlay
        link was ever used. Nobody is deleted for being on this page.
      </p>

      <AdminTable :table="table" :rows="rows" empty-message="Nobody here.">
        <template #cell-name="{ row }">
          <Link :href="route('admin.users.show', row.id)" class="hover:underline">{{ row.name }}</Link>
        </template>
        <template #cell-status="{ row }">
          <span>{{ STATUS_LABELS[row.status] }}</span>
        </template>
        <template #cell-last_load_at="{ row }">
          <span>{{ formatDateTime(row.last_load_at, 'Never') }}</span>
        </template>
        <template #cell-last_stream_at="{ row }">
          <span>{{ formatDateTime(row.last_stream_at, 'Never') }}</span>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
