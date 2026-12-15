<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import EmptyState from '@/components/EmptyState.vue';
import RemovalReasonDialog from '@/components/admin/RemovalReasonDialog.vue';
import { ExternalLink } from '@lucide/vue';
import { Input } from '@/components/ui/input';
import { usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import type { AdminTemplate } from '@/types';
import { useConfirm } from '@/composables/useConfirm';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';

const { formatDateTime } = useDateTimeFormat();

const { confirm } = useConfirm();
interface User {
  id: number;
  name: string;
  twitch_id: string | null;
  avatar: string | null;
  role: string;
  is_system_user: boolean;
  deleted_at: string | null;
  created_at: string;
  onboarded_at: string | null;
  twitch_data: { login?: string } | null;
}

interface Token {
  id: number;
  name: string;
  token_prefix: string;
  is_active: boolean;
  expires_at: string | null;
  access_count: number;
  last_used_at: string | null;
}

interface AuditEntry {
  id: number;
  action: string;
  metadata: Record<string, unknown> | null;
  ip_address: string | null;
  created_at: string;
  admin: { id: number; name: string } | null;
}

interface BanInfo {
  id: number;
  comment: string | null;
  expired_at: string | null;
  created_at: string;
  ip: string | null;
}

interface IntegrationSeed {
  service: string;
  label: string;
  connected: boolean;
  seed_set: boolean;
  seed_value: number | null;
}

const props = defineProps<{
  user: User;
  templates: AdminTemplate[];
  accessTokens: Token[];
  recentAuditEntries: AuditEntry[];
  integrationSeeds: IntegrationSeed[];
  isBanned: boolean;
  activeBan: BanInfo | null;
  /** Removal or ban notices given to an earlier, erased account with this Twitch id. */
  warnedBefore: { kind: string; rule: string; created_at: string }[];
}>();

const page = usePage();
const currentUserId = computed(() => page.props.auth.user?.id);

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Users', href: route('admin.users.index') },
  { title: props.user.name, href: route('admin.users.show', props.user.id) },
];

// users.name is the Twitch DISPLAY name, which can be localised (CJK etc.) and then is not
// a valid twitch.tv path. The login lives in twitch_data; the name is the fallback.
const twitchLogin = computed(() => (props.user.is_system_user ? null : props.user.twitch_data?.login || props.user.name));

// An expired token no longer works, even while its is_active flag is still on.
function tokenState(token: Token): 'active' | 'expired' | 'inactive' {
  if (!token.is_active) return 'inactive';
  return token.expires_at && new Date(token.expires_at) < new Date() ? 'expired' : 'active';
}

// Role form
const roleForm = useForm({ role: props.user.role });

function submitRole() {
  roleForm.patch(route('admin.users.role', props.user.id));
}

// Per-service donations_received seed forms. One useForm per integration so
// each card has its own loading/error state and the inputs don't share v-model.
const seedForms = reactive(
  Object.fromEntries(props.integrationSeeds.map((s) => [s.service, useForm({ initial_count: s.seed_value ?? 0 })])) as Record<
    string,
    ReturnType<typeof useForm<{ initial_count: number }>>
  >,
);

function submitIntegrationSeed(service: string) {
  const form = seedForms[service];
  if (!form) return;
  form.post(route('admin.users.integration-seed', { user: props.user.id, service }));
}

const connectedSeedIntegrations = computed(() => props.integrationSeeds.filter((s) => s.connected));

// Ban form
const banForm = useForm({
  type: 'user' as const,
  user_id: props.user.id,
  comment: '',
  duration: 'permanent',
  rule: '',
  facts: '',
});

// Banning asks for the rule and the facts: the account gets them as a ban
// notice. The comment stays an internal note the user never sees.
const askingBanReason = ref(false);

function submitBan(reason: { rule: string; facts: string }) {
  banForm.rule = reason.rule;
  banForm.facts = reason.facts;
  banForm.post(route('admin.bans.store'), { onFinish: () => (askingBanReason.value = false) });
}

async function unban() {
  if (props.activeBan && (await confirm({ message: 'Remove this ban?', confirmLabel: 'Remove' }))) {
    router.delete(route('admin.bans.destroy', props.activeBan.id));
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

// Delete form
const deleteStrategy = ref<'assign_ghost' | 'delete_content' | 'delete_all'>('assign_ghost');
const showDeleteConfirm = ref(false);

function submitDelete() {
  router.delete(route('admin.users.destroy', props.user.id), {
    data: { strategy: deleteStrategy.value },
  });
}

// Restore
function restore() {
  router.post(route('admin.users.restore', props.user.id));
}
</script>

<template>
  <Head
    ><title>Admin — {{ user.name }}</title></Head
  >
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <!-- Profile header -->
      <div class="flex items-center gap-4">
        <img v-if="user.avatar" :src="user.avatar" class="h-14 w-14 rounded-full" alt="" />
        <div v-else class="flex h-14 w-14 items-center justify-center rounded-full bg-muted text-2xl font-bold">
          {{ user.name[0] }}
        </div>
        <div>
          <div class="flex items-center gap-2">
            <h1 class="text-2xl font-bold">{{ user.name }}</h1>
            <a
              v-if="twitchLogin"
              :href="`https://www.twitch.tv/${twitchLogin}`"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
              :aria-label="`Open ${twitchLogin} on Twitch`"
              :title="`twitch.tv/${twitchLogin}`"
            >
              <ExternalLink class="size-4" />
            </a>
          </div>
          <div class="flex items-center gap-2 text-sm text-muted-foreground">
            <span v-if="user.twitch_id">{{ user.twitch_id }}</span>
            <Badge :variant="user.role === 'admin' ? 'default' : 'secondary'">{{ user.role }}</Badge>
            <Badge v-if="user.is_system_user" variant="outline">system</Badge>
            <Badge v-if="user.deleted_at" variant="destructive">deleted</Badge>
            <Badge v-if="isBanned" variant="destructive">BANNED</Badge>
          </div>
          <p v-for="w in warnedBefore" :key="w.created_at + w.rule" class="mt-1 text-sm text-orange-500">
            Warned before, on {{ formatDateTime(w.created_at) }}, under {{ w.rule }} ({{ w.kind === 'ban_notice' ? 'a ban' : 'a removal' }}, on an
            earlier account with this Twitch id)
          </p>
        </div>
      </div>

      <Tabs default-value="templates">
        <TabsList>
          <TabsTrigger value="templates">Templates ({{ templates.length }})</TabsTrigger>
          <TabsTrigger value="tokens">Tokens ({{ accessTokens.length }})</TabsTrigger>
          <TabsTrigger value="audit">Audit</TabsTrigger>
          <TabsTrigger value="admin">Admin Actions</TabsTrigger>
        </TabsList>

        <TabsContent value="templates" class="mt-4">
          <div class="mb-2 flex justify-end">
            <a v-if="user.twitch_id" :href="route('admin.templates.index', { search: user.twitch_id })" class="text-xs text-primary hover:underline">
              All overlays in the table, with stream loads
            </a>
          </div>
          <table class="w-full rounded border text-sm">
            <thead class="bg-muted text-left text-muted-foreground">
              <tr>
                <th class="px-3 py-2">Name</th>
                <th class="px-3 py-2">Type</th>
                <th class="px-3 py-2">Public</th>
                <th class="px-3 py-2">Created</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="t in templates" :key="t.id" class="border-t">
                <td class="px-3 py-2">
                  <a :href="route('admin.templates.show', t.id)" class="hover:underline">{{ t.name }}</a>
                </td>
                <td class="px-3 py-2">
                  <Badge variant="outline">{{ t.type }}</Badge>
                </td>
                <td class="px-3 py-2">{{ t.is_public ? 'Yes' : 'No' }}</td>
                <td class="px-3 py-2 text-muted-foreground">{{ formatDateTime(t.created_at) }}</td>
              </tr>
              <EmptyState v-if="templates.length === 0" :colspan="4" message="No templates." />
            </tbody>
          </table>
        </TabsContent>

        <TabsContent value="tokens" class="mt-4">
          <table class="w-full rounded border text-sm">
            <thead class="bg-muted text-left text-muted-foreground">
              <tr>
                <th class="px-3 py-2">Name</th>
                <th class="px-3 py-2">Prefix</th>
                <th class="px-3 py-2">Active</th>
                <th class="px-3 py-2">Uses</th>
                <th class="px-3 py-2">Last used</th>
                <th class="px-3 py-2">Expires</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="t in accessTokens" :key="t.id" class="border-t">
                <td class="px-3 py-2">{{ t.name }}</td>
                <td class="px-3 py-2 font-mono text-xs">{{ t.token_prefix }}</td>
                <td class="px-3 py-2">
                  <Badge :variant="tokenState(t) === 'active' ? 'default' : 'secondary'">{{ tokenState(t) }}</Badge>
                </td>
                <td class="px-3 py-2">{{ t.access_count }}</td>
                <td class="px-3 py-2 text-muted-foreground">{{ formatDateTime(t.last_used_at, 'Never') }}</td>
                <td class="px-3 py-2 text-muted-foreground">{{ formatDateTime(t.expires_at, 'Never') }}</td>
              </tr>
              <EmptyState v-if="accessTokens.length === 0" :colspan="6" message="No tokens." />
            </tbody>
          </table>
        </TabsContent>

        <TabsContent value="audit" class="mt-4">
          <div class="space-y-2">
            <div v-for="entry in recentAuditEntries" :key="entry.id" class="rounded border p-3 text-sm">
              <div class="flex items-start justify-between">
                <div>
                  <span class="font-medium">{{ entry.admin?.name ?? 'Unknown' }}</span>
                  <span class="ml-1 text-muted-foreground">{{ entry.action }}</span>
                </div>
                <span class="text-xs text-muted-foreground">{{ formatDateTime(entry.created_at) }}</span>
              </div>
              <pre v-if="entry.metadata" class="mt-1 text-xs text-muted-foreground">{{ JSON.stringify(entry.metadata, null, 2) }}</pre>
            </div>
            <EmptyState v-if="recentAuditEntries.length === 0" message="No audit entries." />
          </div>
        </TabsContent>

        <TabsContent value="admin" class="mt-4 space-y-6">
          <!-- Role -->
          <Card v-if="!user.is_system_user">
            <CardHeader>
              <CardTitle>Change Role</CardTitle>
            </CardHeader>
            <CardContent>
              <form @submit.prevent="submitRole" class="flex items-center gap-3">
                <select v-model="roleForm.role" class="rounded border bg-background px-3 py-1.5 text-sm" :disabled="user.id === currentUserId">
                  <option value="user">user</option>
                  <option value="admin">admin</option>
                </select>
                <Button type="submit" class="cursor-pointer" size="sm" :disabled="roleForm.processing || user.id === currentUserId">Save </Button>
                <p v-if="user.id === currentUserId" class="text-xs text-muted-foreground">Cannot change your own role.</p>
                <p v-if="roleForm.errors.role" class="text-xs text-destructive">{{ roleForm.errors.role }}</p>
              </form>
            </CardContent>
          </Card>

          <!-- Donation-style integration seed values (total_received) -->
          <Card v-if="!user.is_system_user && connectedSeedIntegrations.length">
            <CardHeader>
              <CardTitle>Donation Total Seed Values</CardTitle>
            </CardHeader>
            <CardContent>
              <p class="mb-4 text-sm text-muted-foreground">
                Override the user's <code>total_received</code> seed value for any connected donation-style integration. This is the running monetary
                total, so decimals are expected. It bypasses the one-time lock the user-facing settings enforce, so use it to correct mistakes after
                the user has already set their starting total.
              </p>
              <div class="space-y-4">
                <div v-for="seed in connectedSeedIntegrations" :key="seed.service" class="space-y-2 rounded border border-sidebar p-3">
                  <div class="flex items-center justify-between">
                    <p class="text-sm font-medium">{{ seed.label }}</p>
                    <span v-if="seed.seed_set" class="text-xs text-muted-foreground">
                      Currently set to <strong>{{ seed.seed_value }}</strong>
                    </span>
                    <span v-else class="text-xs text-muted-foreground">Not yet set by user</span>
                  </div>
                  <form @submit.prevent="submitIntegrationSeed(seed.service)" class="flex items-center gap-3">
                    <input
                      type="number"
                      v-model="seedForms[seed.service].initial_count"
                      min="0"
                      max="9999999"
                      step="0.01"
                      class="w-32 rounded border bg-background px-3 py-1.5 text-sm"
                    />
                    <Button type="submit" class="cursor-pointer" size="sm" :disabled="seedForms[seed.service].processing"> Save </Button>
                    <p v-if="seedForms[seed.service].errors.initial_count" class="text-xs text-destructive">
                      {{ seedForms[seed.service].errors.initial_count }}
                    </p>
                  </form>
                </div>
              </div>
            </CardContent>
          </Card>

          <!-- Ban Management -->
          <Card v-if="!user.is_system_user && user.role !== 'admin'">
            <CardHeader>
              <CardTitle>Ban Management</CardTitle>
            </CardHeader>
            <CardContent>
              <div v-if="isBanned && activeBan" class="space-y-3">
                <div class="space-y-1 rounded border border-destructive bg-destructive/5 p-3 text-sm">
                  <div class="font-medium text-destructive">This user is currently banned</div>
                  <div v-if="activeBan.comment" class="text-muted-foreground">Reason: {{ activeBan.comment }}</div>
                  <div class="text-muted-foreground">
                    {{ activeBan.expired_at ? `Expires: ${formatDateTime(activeBan.expired_at)}` : 'Permanent ban' }}
                  </div>
                  <div class="text-muted-foreground">Banned on: {{ formatDateTime(activeBan.created_at) }}</div>
                </div>
                <Button variant="outline" class="cursor-pointer" size="sm" @click="unban">Remove Ban</Button>
              </div>
              <div v-else class="space-y-3">
                <p class="text-sm text-muted-foreground">Ban this user from accessing the application.</p>
                <form @submit.prevent="askingBanReason = true" class="flex flex-wrap items-center gap-3">
                  <Input v-model="banForm.comment" placeholder="Internal note (optional)" class="w-64" />
                  <select v-model="banForm.duration" class="rounded border bg-background px-3 py-1.5 text-sm">
                    <option v-for="d in durations" :key="d.value" :value="d.value">{{ d.label }}</option>
                  </select>
                  <Button
                    type="submit"
                    class="cursor-pointer"
                    variant="destructive"
                    size="sm"
                    :disabled="banForm.processing || user.id === currentUserId"
                    >Ban User
                  </Button>
                </form>
                <p v-if="user.id === currentUserId" class="text-xs text-muted-foreground">Cannot ban yourself.</p>
                <p v-if="banForm.errors.user_id" class="text-xs text-destructive">{{ banForm.errors.user_id }}</p>
                <RemovalReasonDialog
                  v-model:open="askingBanReason"
                  :title="`Ban ${user.name}`"
                  confirm-label="Ban and send notice"
                  description="They get a ban notice with exactly this, on the one page a banned account can still see."
                  :processing="banForm.processing"
                  @submit="submitBan"
                />
              </div>
            </CardContent>
          </Card>

          <!-- Impersonate -->
          <Card v-if="!user.is_system_user && !user.deleted_at && user.id !== currentUserId">
            <CardHeader>
              <CardTitle>Impersonate</CardTitle>
            </CardHeader>
            <CardContent>
              <p class="mb-3 text-sm text-muted-foreground">Log in as this user to debug issues. A banner will appear while impersonating.</p>
              <Button variant="outline" class="cursor-pointer" size="sm" @click="router.post(route('admin.impersonate.start', user.id))">
                Login as {{ user.name }}
              </Button>
            </CardContent>
          </Card>

          <!-- Restore -->
          <Card v-if="user.deleted_at">
            <CardHeader>
              <CardTitle>Restore User</CardTitle>
            </CardHeader>
            <CardContent>
              <Button variant="outline" class="cursor-pointer" size="sm" @click="restore">Restore Account</Button>
            </CardContent>
          </Card>

          <!-- Delete -->
          <Card v-if="!user.deleted_at && !user.is_system_user" class="border-destructive">
            <CardHeader>
              <CardTitle class="text-destructive">Danger Zone</CardTitle>
            </CardHeader>
            <CardContent class="space-y-3">
              <p class="text-sm text-muted-foreground">Deleting this user is soft-reversible (they can be restored). Choose a content strategy:</p>
              <label class="flex items-start gap-2 text-sm">
                <input type="radio" v-model="deleteStrategy" value="assign_ghost" />
                <div>
                  <div class="font-medium">Assign to Ghost User</div>
                  <div class="text-xs text-muted-foreground">Templates, kits, and tags are reassigned. Content is preserved.</div>
                </div>
              </label>
              <label class="flex items-start gap-2 text-sm">
                <input type="radio" v-model="deleteStrategy" value="delete_content" />
                <div>
                  <div class="font-medium">Keep content in place</div>
                  <div class="text-xs text-muted-foreground">User is soft-deleted. Content remains owned by them until purged.</div>
                </div>
              </label>
              <label class="flex items-start gap-2 text-sm">
                <input type="radio" v-model="deleteStrategy" value="delete_all" />
                <div>
                  <div class="font-medium text-destructive">Delete all content</div>
                  <div class="text-xs text-muted-foreground">
                    Permanently removes all templates, kits, controls, tags, and integrations. Cannot be undone.
                  </div>
                </div>
              </label>
              <div v-if="!showDeleteConfirm">
                <Button variant="destructive" class="cursor-pointer" size="sm" @click="showDeleteConfirm = true">Delete User </Button>
              </div>
              <div v-else class="space-y-2">
                <p class="text-sm font-medium text-destructive">Are you sure? This will delete the user (soft).</p>
                <div class="flex gap-2">
                  <Button variant="destructive" class="cursor-pointer" size="sm" @click="submitDelete">Yes, delete </Button>
                  <Button variant="outline" class="cursor-pointer" size="sm" @click="showDeleteConfirm = false">Cancel </Button>
                </div>
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>
  </AppLayout>
</template>
