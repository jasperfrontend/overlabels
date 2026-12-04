<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { ref } from 'vue';
import { useConfirm } from '@/composables/useConfirm';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';

const { formatDateTime } = useDateTimeFormat();

const { confirm } = useConfirm();
interface SessionUser {
  id: number;
  name: string;
  twitch_id: string | null;
}

interface Session {
  id: string;
  user_id: number | null;
  ip_address: string | null;
  last_activity: number;
  last_activity_human: string;
  user: SessionUser | null;
  is_user_banned: boolean;
  is_ip_banned: boolean;
}

interface Paginator {
  data: Session[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

defineProps<{ sessions: Paginator }>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Sessions', href: route('admin.sessions.index') },
];

async function invalidate(id: string) {
  if (await confirm({ message: 'Invalidate this session?', confirmLabel: 'Invalidate' })) {
    router.delete(route('admin.sessions.destroy', id));
  }
}

// Ban from session
const banTarget = ref<Session | null>(null);
const banForm = useForm({
  session_id: '',
  ban_user: false,
  ban_ip: false,
  comment: '',
  duration: 'permanent',
  rule: '',
  facts: '',
});

function openBanForm(session: Session, banUser: boolean, banIp: boolean) {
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
  <Head><title>Admin — Sessions</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Active Sessions" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ sessions.meta.total }} total</span>
        </template>
      </PageHeader>

      <!-- Ban Form Dialog -->
      <div v-if="banTarget" class="space-y-3 rounded border border-destructive bg-destructive/5 p-4">
        <h3 class="text-sm font-medium">
          Ban {{ banForm.ban_user && banTarget.user ? banTarget.user.name : '' }}
          {{ banForm.ban_user && banForm.ban_ip ? ' + ' : '' }}
          {{ banForm.ban_ip ? banTarget.ip_address : '' }}
        </h3>
        <div class="flex flex-wrap gap-3">
          <Input v-model="banForm.comment" placeholder="Internal note (optional)" class="w-64" />
          <select v-model="banForm.duration" class="rounded border border-sidebar bg-background px-3 py-1.5 text-sm">
            <option v-for="d in durations" :key="d.value" :value="d.value">{{ d.label }}</option>
          </select>
          <button
            @click="submitBan"
            :disabled="banForm.processing"
            class="rounded bg-destructive px-3 py-1.5 text-sm text-destructive-foreground hover:bg-destructive/90 disabled:opacity-50"
          >
            Confirm Ban
          </button>
          <button @click="closeBanForm" class="rounded border border-sidebar px-3 py-1.5 text-sm hover:bg-muted">Cancel</button>
        </div>
        <!-- Banning the account sends it a ban notice with exactly this. An IP ban has nobody to tell. -->
        <div v-if="banForm.ban_user" class="flex flex-col gap-2">
          <p class="text-xs text-muted-foreground">They get a ban notice with exactly this, on the one page a banned account can still see.</p>
          <Input v-model="banForm.rule" placeholder="Which rule: Terms, section 4.2 - ..." maxlength="300" />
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
          class="text-sm text-destructive"
        >
          {{ banForm.errors.ban_user || banForm.errors.ban_ip || banForm.errors.session_id || banForm.errors.rule || banForm.errors.facts }}
        </div>
      </div>

      <!-- Card view (< lg) -->
      <div class="space-y-2 lg:hidden">
        <EmptyState v-if="sessions.data.length === 0" message="No sessions found." />
        <div v-for="session in sessions.data" :key="`card-${session.id}`" class="rounded border p-3 text-sm">
          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="flex items-center gap-2 font-medium">
                <a v-if="session.user" :href="route('admin.users.show', session.user.id)" class="hover:underline">{{ session.user.name }}</a>
                <span v-else class="text-muted-foreground">Guest</span>
                <Badge v-if="session.is_user_banned" variant="destructive" class="text-[10px]">Banned</Badge>
                <Badge v-if="session.is_ip_banned" variant="destructive" class="text-[10px]">IP Banned</Badge>
              </div>
              <div class="font-mono text-xs text-muted-foreground">{{ session.id.substring(0, 24) }}…</div>
            </div>
            <div class="flex shrink-0 flex-col gap-1">
              <button @click="invalidate(session.id)" class="text-xs text-destructive hover:underline">Invalidate</button>
              <button
                v-if="session.user && !session.is_user_banned"
                @click="openBanForm(session, true, false)"
                class="text-xs text-destructive hover:underline"
              >
                Ban User
              </button>
              <button
                v-if="session.ip_address && !session.is_ip_banned"
                @click="openBanForm(session, false, true)"
                class="text-xs text-destructive hover:underline"
              >
                Ban IP
              </button>
            </div>
          </div>
          <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <span v-if="session.ip_address" class="font-mono">{{ session.ip_address }}</span>
            <span v-else>No IP</span>
            <span>Active {{ formatDateTime(session.last_activity) }}</span>
          </div>
        </div>
      </div>

      <!-- Table (≥ lg) -->
      <div class="hidden overflow-x-auto rounded border border-sidebar lg:block">
        <table class="w-full text-sm">
          <thead class="bg-card text-left text-muted-foreground">
            <tr>
              <th class="px-3 py-2">User</th>
              <th class="px-3 py-2">IP Address</th>
              <th class="px-3 py-2">Status</th>
              <th class="px-3 py-2">Last Activity</th>
              <th class="px-3 py-2">Session ID</th>
              <th class="px-3 py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="session in sessions.data" :key="session.id" class="border-t border-sidebar">
              <td class="px-3 py-2">
                <div v-if="session.user">
                  <a :href="route('admin.users.show', session.user.id)" class="hover:underline">{{ session.user.name }}</a>
                </div>
                <span v-else class="text-muted-foreground">Guest</span>
              </td>
              <td class="px-3 py-2 font-mono text-xs">
                <span v-if="session.ip_address" class="text-muted-foreground">{{ session.ip_address }}</span>
                <span v-else class="text-muted-foreground">&mdash;</span>
              </td>
              <td class="px-3 py-2">
                <div class="flex gap-1">
                  <Badge v-if="session.is_user_banned" variant="destructive" class="text-[10px]">User Banned</Badge>
                  <Badge v-if="session.is_ip_banned" variant="destructive" class="text-[10px]">IP Banned</Badge>
                </div>
              </td>
              <td class="px-3 py-2 text-xs text-muted-foreground">{{ formatDateTime(session.last_activity) }}</td>
              <td class="px-3 py-2 font-mono text-xs text-muted-foreground">{{ session.id.substring(0, 16) }}…</td>
              <td class="px-3 py-2">
                <div class="flex gap-2">
                  <button @click="invalidate(session.id)" class="text-xs text-destructive hover:underline">Invalidate</button>
                  <button
                    v-if="session.user && !session.is_user_banned"
                    @click="openBanForm(session, true, false)"
                    class="text-xs text-destructive hover:underline"
                  >
                    Ban User
                  </button>
                  <button
                    v-if="session.ip_address && !session.is_ip_banned"
                    @click="openBanForm(session, false, true)"
                    class="text-xs text-destructive hover:underline"
                  >
                    Ban IP
                  </button>
                </div>
              </td>
            </tr>
            <EmptyState v-if="sessions.data.length === 0" :colspan="6" message="No sessions found." />
          </tbody>
        </table>
      </div>
    </div>
  </AppLayout>
</template>
