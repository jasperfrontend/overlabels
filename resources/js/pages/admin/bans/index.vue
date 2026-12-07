<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import RemovalReasonDialog from '@/components/admin/RemovalReasonDialog.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { ref } from 'vue';
import { useConfirm } from '@/composables/useConfirm';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

const { confirm } = useConfirm();
const { formatDateTime } = useDateTimeFormat();

interface BanRow {
  id: number;
  type: 'user' | 'ip';
  status: 'active' | 'expired';
  ip: string | null;
  comment: string | null;
  expired_at: string | null;
  created_at: string;
  target_id: number | null;
  target_name: string | null;
  admin_id: number | null;
  admin_name: string | null;
}

defineProps<{
  rows: AdminPaginator<BanRow>;
  table: AdminTableSpec;
  stats: {
    active: number;
    user_bans: number;
    ip_bans: number;
  };
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Bans', href: route('admin.bans.index') },
];

// Create ban form
const showForm = ref(false);
const form = useForm({
  type: 'ip' as 'user' | 'ip',
  user_id: '' as string | number,
  ip: '',
  comment: '',
  duration: 'permanent',
  rule: '',
  facts: '',
});

function submitBan() {
  form.post(route('admin.bans.store'), {
    preserveScroll: true,
    onSuccess: () => {
      form.reset();
      showForm.value = false;
    },
    onFinish: () => (askingBanReason.value = false),
  });
}

// An account ban asks for the rule and the facts, which reach the account as
// a ban notice. An IP ban has nobody to tell and asks nothing.
const askingBanReason = ref(false);

function submitUserBan(reason: { rule: string; facts: string }) {
  form.rule = reason.rule;
  form.facts = reason.facts;
  submitBan();
}

// Unban
async function removeBan(id: number) {
  if (await confirm({ message: 'Remove this ban?', confirmLabel: 'Remove' })) {
    router.delete(route('admin.bans.destroy', id), { preserveScroll: true });
  }
}

const durations = [
  { value: '1h', label: '1 hour' },
  { value: '6h', label: '6 hours' },
  { value: '24h', label: '24 hours' },
  { value: '7d', label: '7 days' },
  { value: '30d', label: '30 days' },
  { value: 'permanent', label: 'Permanent' },
];
</script>

<template>
  <Head><title>Admin - Bans</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Ban Management" title-class="text-2xl font-bold">
        <template #actions>
          <div class="flex items-center gap-3 text-sm">
            <Badge variant="outline">{{ stats.active }} active</Badge>
            <Badge variant="secondary">{{ stats.user_bans }} users</Badge>
            <Badge variant="secondary">{{ stats.ip_bans }} IPs</Badge>
            <button type="button" class="btn btn-sm" :class="showForm ? 'btn-cancel' : 'btn-primary'" @click="showForm = !showForm">
              {{ showForm ? 'Cancel' : 'Create ban' }}
            </button>
          </div>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No bans found.">
        <template v-if="showForm" #toolbar>
          <div class="space-y-3 border border-sidebar p-4">
            <h3 class="text-sm font-medium">Create new ban</h3>
            <div class="flex flex-wrap gap-3">
              <select v-model="form.type" class="input-border h-9 w-auto flex-none cursor-pointer">
                <option value="ip">IP address</option>
                <option value="user">User</option>
              </select>

              <input
                v-if="form.type === 'ip'"
                v-model="form.ip"
                type="text"
                placeholder="IP address (e.g. 1.2.3.4)"
                class="input-border h-9 w-48 flex-none"
              />
              <input v-else v-model="form.user_id" type="number" placeholder="User ID" class="input-border h-9 w-32 flex-none" />

              <input v-model="form.comment" type="text" placeholder="Internal note (optional)" class="input-border h-9 w-64 flex-none" />

              <select v-model="form.duration" class="input-border h-9 w-auto flex-none cursor-pointer">
                <option v-for="d in durations" :key="d.value" :value="d.value">{{ d.label }}</option>
              </select>

              <button
                type="button"
                class="btn btn-sm btn-danger"
                :disabled="form.processing"
                @click="form.type === 'user' ? (askingBanReason = true) : submitBan()"
              >
                Ban
              </button>
            </div>
            <div v-if="form.errors.user_id || form.errors.ip || form.errors.type" class="text-sm text-red-500">
              {{ form.errors.user_id || form.errors.ip || form.errors.type }}
            </div>
            <RemovalReasonDialog
              v-model:open="askingBanReason"
              title="Ban this account"
              confirm-label="Ban and send notice"
              description="They get a ban notice with exactly this, on the one page a banned account can still see."
              :processing="form.processing"
              @submit="submitUserBan"
            />
          </div>
        </template>
        <template #cell-target="{ row }">
          <Link v-if="row.target_id && row.target_name" :href="route('admin.users.show', row.target_id)" class="hover:underline">{{
            row.target_name
          }}</Link>
          <span v-else class="font-mono">{{ row.ip }}</span>
        </template>
        <template #cell-type="{ row }">
          <Badge :variant="row.type === 'user' ? 'default' : 'secondary'">{{ row.type === 'user' ? 'Account' : 'IP' }}</Badge>
        </template>
        <template #cell-comment="{ row }">
          <span class="block max-w-xs truncate text-muted-foreground" :title="row.comment ?? undefined">{{ row.comment }}</span>
        </template>
        <template #cell-status="{ row }">
          <Badge :variant="row.status === 'active' ? 'destructive' : 'secondary'">{{ row.status }}</Badge>
        </template>
        <template #cell-expired_at="{ row }">
          <Badge v-if="!row.expired_at" variant="destructive">Permanent</Badge>
          <span v-else class="text-xs text-muted-foreground">{{ formatDateTime(row.expired_at) }}</span>
        </template>
        <template #actions="{ row }">
          <button type="button" class="cursor-pointer text-xs text-red-500 hover:underline" @click="removeBan(row.id)">Unban</button>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
