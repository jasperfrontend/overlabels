<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import AdminPruneBar from '@/components/admin/AdminPruneBar.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface EventRow {
  id: number;
  event_type: string;
  created_at: string;
  user_id: number | null;
  user_name: string | null;
  /** Twitch only. */
  processed?: boolean;
  /** External only. */
  service?: string;
  controls_updated?: boolean;
  alert_dispatched?: boolean;
}

const props = defineProps<{
  source: 'twitch' | 'external';
  rows: AdminPaginator<EventRow>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Events', href: route('admin.events.index') },
];

const PERIODS = [
  { value: '30', label: '30 days' },
  { value: '60', label: '60 days' },
  { value: '90', label: '90 days' },
  { value: 'all', label: 'All records' },
];

function confirmPrune(period: string): string {
  return period === 'all' ? `Delete ALL ${props.source} event records?` : `Delete all ${props.source} events older than ${period} days?`;
}

function showRoute(row: EventRow): string {
  return props.source === 'external' ? route('admin.events.external.show', row.id) : route('admin.events.show', row.id);
}
</script>

<template>
  <Head><title>Admin - Events</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Events" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} total</span>
        </template>
      </PageHeader>

      <!-- Source tabs: each has its own columns, so switching starts from no filters. -->
      <nav class="flex gap-1" aria-label="Event source">
        <Link
          :href="route('admin.events.index', { source: 'twitch' })"
          class="btn btn-sm"
          :class="source === 'twitch' ? 'btn-secondary' : 'btn-cancel'"
          :aria-current="source === 'twitch' ? 'page' : undefined"
          >Twitch</Link
        >
        <Link
          :href="route('admin.events.index', { source: 'external' })"
          class="btn btn-sm"
          :class="source === 'external' ? 'btn-secondary' : 'btn-cancel'"
          :aria-current="source === 'external' ? 'page' : undefined"
          >External</Link
        >
      </nav>

      <AdminTable :key="source" :table="table" :rows="rows" :empty-message="source === 'external' ? 'No external events yet.' : 'No events yet.'">
        <template #toolbar>
          <AdminPruneBar
            action="admin.events.prune"
            :label="`${source} events`"
            :periods="PERIODS"
            initial="90"
            :data="{ source }"
            :confirm-text="confirmPrune"
          />
        </template>
        <template #cell-event_type="{ row }">
          <span class="font-mono text-xs">{{ row.event_type }}</span>
        </template>
        <template #cell-service="{ row }">
          <Badge variant="outline" class="font-mono text-xs">{{ row.service }}</Badge>
        </template>
        <template #cell-processed="{ row }">
          <Badge :variant="row.processed ? 'default' : 'secondary'">{{ row.processed ? 'processed' : 'pending' }}</Badge>
        </template>
        <template #actions="{ row }">
          <a :href="showRoute(row)" class="text-xs text-primary hover:underline">View</a>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
