<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import AdminPruneBar from '@/components/admin/AdminPruneBar.vue';
import RemovalReasonDialog from '@/components/admin/RemovalReasonDialog.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { ref } from 'vue';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface TokenRow {
  id: number;
  name: string;
  token_prefix: string;
  status: 'active' | 'inactive' | 'expired';
  access_count: number;
  last_used_at: string | null;
  expires_at: string | null;
  created_at: string;
  owner_id: number | null;
  owner_name: string | null;
}

defineProps<{
  rows: AdminPaginator<TokenRow>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Tokens', href: route('admin.tokens.index') },
];

const STATUS_LABELS: Record<TokenRow['status'], string> = { active: 'active', inactive: 'switched off', expired: 'expired' };

const PERIODS = [
  { value: '6', label: '6 months' },
  { value: '12', label: '12 months' },
  { value: '24', label: '24 months' },
  { value: 'all', label: 'Any age' },
];

function confirmPrune(period: string): string {
  return period === 'all' ? 'Delete ALL unused tokens?' : `Delete all unused tokens older than ${period} months?`;
}

// Deleting someone's overlay link takes that overlay off their stream, so it
// asks for the rule and the facts, which reach the owner as a removal notice.
// It also deletes the link's access logs.
const deletingToken = ref<number | null>(null);

function submitTokenDeletion(reason: { rule: string; facts: string }) {
  if (deletingToken.value === null) return;
  router.delete(route('admin.tokens.destroy', deletingToken.value), { data: reason, onSuccess: () => (deletingToken.value = null) });
}
</script>

<template>
  <Head><title>Admin - Tokens</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Access Tokens" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} total</span>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No tokens found.">
        <template #toolbar>
          <AdminPruneBar action="admin.tokens.prune" label="unused tokens (0 uses)" :periods="PERIODS" initial="12" :confirm-text="confirmPrune" />
        </template>
        <template #cell-name="{ row }">
          <Link class="font-medium hover:underline" :href="route('admin.tokens.show', row.id)">{{ row.name }}</Link>
          <div class="font-mono text-xs text-muted-foreground">{{ row.token_prefix }}…</div>
        </template>
        <template #cell-status="{ row }">
          <Badge :variant="row.status === 'active' ? 'default' : 'secondary'">{{ STATUS_LABELS[row.status] }}</Badge>
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end gap-3">
            <Link :href="route('admin.tokens.show', row.id)" class="text-xs text-primary hover:underline">View</Link>
            <button type="button" class="cursor-pointer text-xs text-red-500 hover:underline" @click="deletingToken = row.id">Delete</button>
          </div>
        </template>
      </AdminTable>
    </div>

    <RemovalReasonDialog
      :open="deletingToken !== null"
      title="Delete this overlay link"
      confirm-label="Delete and send notice"
      @update:open="(open: boolean) => (deletingToken = open ? deletingToken : null)"
      @submit="submitTokenDeletion"
    />
  </AppLayout>
</template>
