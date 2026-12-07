<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { ref } from 'vue';
import { useConfirm } from '@/composables/useConfirm';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

const { confirm } = useConfirm();

interface SessionRow {
  id: string;
  user_id: number | null;
  user_name: string | null;
  ip_address: string | null;
  last_activity: string;
  is_user_banned: boolean;
  is_ip_banned: boolean;
}

defineProps<{
  rows: AdminPaginator<SessionRow>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Sessions', href: route('admin.sessions.index') },
];

async function invalidate(id: string) {
  if (await confirm({ message: 'Invalidate this session?', confirmLabel: 'Invalidate' })) {
    router.delete(route('admin.sessions.destroy', id), { preserveScroll: true });
  }
}

// Ban from session
const banTarget = ref<SessionRow | null>(null);
const banForm = useForm({
  session_id: '',
  ban_user: false,
  ban_ip: false,
  comment: '',
  duration: 'permanent',
  rule: '',
  facts: '',
});

function openBanForm(session: SessionRow, banUser: boolean, banIp: boolean) {
  banTarget.value = session;
  banForm.session_id = session.id;
  banForm.ban_user = banUser;
  banForm.ban_ip = banIp;
  banForm.comment = '';
  banForm.duration = 'permanent';
  banForm.rule = '';
  banForm.facts = '';
}

function closeBanForm() {
  banTarget.value = null;
}

function submitBan() {
  banForm.post(route('admin.bans.from-session'), {
    preserveScroll: true,
    onSuccess: () => closeBanForm(),
  });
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
  <Head><title>Admin - Sessions</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Active Sessions" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} total</span>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="No sessions found.">
        <template v-if="banTarget" #toolbar>
          <div class="space-y-3 border border-red-500/30 bg-red-500/5 p-4">
            <h3 class="text-sm font-medium">
              Ban {{ banForm.ban_user && banTarget.user_name ? banTarget.user_name : '' }}
              {{ banForm.ban_ip ? banTarget.ip_address : '' }}
            </h3>
            <div class="flex flex-wrap gap-3">
              <input v-model="banForm.comment" type="text" placeholder="Internal note (optional)" class="input-border h-9 w-64 flex-none" />
              <select v-model="banForm.duration" class="input-border h-9 w-auto flex-none cursor-pointer">
                <option v-for="d in durations" :key="d.value" :value="d.value">{{ d.label }}</option>
              </select>
              <button type="button" class="btn btn-sm btn-danger" :disabled="banForm.processing" @click="submitBan">Confirm ban</button>
              <button type="button" class="btn btn-sm btn-cancel" @click="closeBanForm">Cancel</button>
            </div>
            <!-- Banning the account sends it a ban notice with exactly this. An IP ban has nobody to tell. -->
            <div v-if="banForm.ban_user" class="flex flex-col gap-2">
              <p class="text-xs text-muted-foreground">They get a ban notice with exactly this, on the one page a banned account can still see.</p>
              <input v-model="banForm.rule" type="text" placeholder="Which rule: Terms, section 4.2 - ..." maxlength="300" class="input-border h-9" />
              <textarea
                v-model="banForm.facts"
                rows="3"
                maxlength="5000"
                placeholder="The facts: what was found, and where."
                class="input-border w-full p-2 text-sm"
              />
            </div>
            <div
              v-if="banForm.errors.ban_user || banForm.errors.ban_ip || banForm.errors.session_id || banForm.errors.rule || banForm.errors.facts"
              class="text-sm text-red-500"
            >
              {{ banForm.errors.ban_user || banForm.errors.ban_ip || banForm.errors.session_id || banForm.errors.rule || banForm.errors.facts }}
            </div>
          </div>
        </template>
        <template #cell-user="{ row }">
          <Link v-if="row.user_id && row.user_name" :href="route('admin.users.show', row.user_id)" class="hover:underline">{{ row.user_name }}</Link>
          <span v-else class="text-muted-foreground">Guest</span>
        </template>
        <template #cell-ip_address="{ row }">
          <span class="font-mono text-xs">{{ row.ip_address }}</span>
        </template>
        <template #cell-bans="{ row }">
          <div class="flex gap-1">
            <Badge v-if="row.is_user_banned" variant="destructive" class="text-[10px]">User banned</Badge>
            <Badge v-if="row.is_ip_banned" variant="destructive" class="text-[10px]">IP banned</Badge>
          </div>
        </template>
        <template #cell-id="{ row }">
          <span class="font-mono text-xs text-muted-foreground">{{ row.id.substring(0, 16) }}…</span>
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end gap-3">
            <button type="button" class="cursor-pointer text-xs text-red-500 hover:underline" @click="invalidate(row.id)">Invalidate</button>
            <button
              v-if="row.user_id && !row.is_user_banned"
              type="button"
              class="cursor-pointer text-xs text-red-500 hover:underline"
              @click="openBanForm(row, true, false)"
            >
              Ban user
            </button>
            <button
              v-if="row.ip_address && !row.is_ip_banned"
              type="button"
              class="cursor-pointer text-xs text-red-500 hover:underline"
              @click="openBanForm(row, false, true)"
            >
              Ban IP
            </button>
          </div>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
