<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import { Head, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { ref, watch } from 'vue';
import { CheckIcon } from '@lucide/vue';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';

const { formatDateTime } = useDateTimeFormat();

interface User {
  id: number;
  name: string;
  twitch_id: string | null;
  role: string;
  is_system_user: boolean;
  bot_enabled: boolean;
  deleted_at: string | null;
  created_at: string;
  overlay_templates_count: number;
  overlay_access_tokens_count: number;
  twitch_followers_total: number | null;
  twitch_followers_checked_at: string | null;
  /** 1 when an earlier, erased account with this Twitch id was warned or banned. */
  warned_before: number | null;
}

interface Paginator {
  data: User[];
  current_page: number;
  last_page: number;
  total: number;
  per_page: number;
  links: { url: string | null; label: string; active: boolean }[];
}

const props = defineProps<{
  users: Paginator;
  filters: {
    search?: string;
    role?: string;
    include_deleted?: boolean;
    sort?: string;
  };
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Users', href: route('admin.users.index') },
];

const search = ref(props.filters.search ?? '');
const role = ref(props.filters.role ?? '');
const includeDeleted = ref(props.filters.include_deleted ?? false);
const sortByFollowers = ref(props.filters.sort === 'followers');

/** Null = never refreshed, or Twitch would not say. Shown as a dash, never as 0. */
function followers(user: User): string {
  return user.twitch_followers_total === null ? '-' : user.twitch_followers_total.toLocaleString();
}

let debounce: ReturnType<typeof setTimeout>;

function applyFilters() {
  router.get(
    route('admin.users.index'),
    {
      search: search.value || undefined,
      role: role.value || undefined,
      include_deleted: includeDeleted.value || undefined,
      sort: sortByFollowers.value ? 'followers' : undefined,
    },
    { preserveState: true, replace: true },
  );
}

watch([search, role, includeDeleted, sortByFollowers], () => {
  clearTimeout(debounce);
  debounce = setTimeout(applyFilters, 400);
});
</script>

<template>
  <Head><title>Admin — Users</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Users" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ users.total }} total</span>
        </template>
      </PageHeader>

      <!-- Filters -->
      <div class="flex flex-wrap gap-2">
        <Input v-model="search" placeholder="Search name or twitch_id…" class="w-64" />
        <select v-model="role" class="rounded border border-sidebar bg-background px-3 py-1.5 text-sm">
          <option value="">All roles</option>
          <option value="user">user</option>
          <option value="admin">admin</option>
        </select>
        <label class="flex items-center gap-2 text-sm">
          <input type="checkbox" v-model="includeDeleted" />
          Include deleted
        </label>
        <label class="flex items-center gap-2 text-sm">
          <input type="checkbox" v-model="sortByFollowers" />
          Most followers first
        </label>
      </div>

      <!-- Card view (< lg) -->
      <div class="space-y-2 lg:hidden">
        <EmptyState v-if="users.data.length === 0" message="No users found." />
        <div
          v-for="user in users.data"
          :key="`card-${user.id}`"
          class="rounded border border-sidebar p-3 text-sm"
          :class="{ 'opacity-50': user.deleted_at }"
        >
          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="font-medium">{{ user.name }}</div>
              <div v-if="user.twitch_id" class="text-xs text-muted-foreground">Twitch: {{ user.twitch_id }}</div>
            </div>
            <a :href="route('admin.users.show', user.id)" class="shrink-0 text-xs text-primary hover:underline">View</a>
          </div>
          <div class="mt-2 flex flex-wrap gap-1.5">
            <Badge :variant="user.role === 'admin' ? 'default' : 'secondary'">{{ user.role }}</Badge>
            <Badge v-if="user.is_system_user" variant="outline">system</Badge>
            <Badge v-if="user.deleted_at" variant="destructive">deleted</Badge>
            <Badge v-if="user.warned_before" variant="outline" class="border-orange-500 text-orange-500">warned before</Badge>
          </div>
          <div class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            <span v-if="user.twitch_id">Twitch: {{ user.twitch_id }}</span>
            <span>{{ user.overlay_templates_count }} templates</span>
            <span>{{ user.overlay_access_tokens_count }} tokens</span>
            <span>{{ followers(user) }} followers</span>
            <span>Joined {{ formatDateTime(user.created_at) }}</span>
            <span v-if="user.bot_enabled">Bot enabled</span>
          </div>
        </div>
      </div>

      <!-- Table (≥ lg) -->
      <div class="hidden overflow-x-auto rounded border border-sidebar lg:block">
        <table class="w-full text-sm">
          <thead class="bg-card text-left text-muted-foreground">
            <tr>
              <th class="px-3 py-2">Name</th>
              <th class="px-3 py-2">Twitch ID</th>
              <th class="px-3 py-2">Role</th>
              <th class="px-3 py-2">Templates</th>
              <th class="px-3 py-2">Tokens</th>
              <th class="px-3 py-2">
                <button
                  type="button"
                  class="cursor-pointer hover:text-foreground"
                  :class="{ 'text-foreground': sortByFollowers }"
                  :title="sortByFollowers ? 'Sorted by followers. Click for newest first.' : 'Click to sort by followers'"
                  @click="sortByFollowers = !sortByFollowers"
                >
                  Followers{{ sortByFollowers ? ' ↓' : '' }}
                </button>
              </th>
              <th class="px-3 py-2">Joined</th>
              <th class="px-3 py-2">Bot</th>
              <th class="px-3 py-2">View</th>
            </tr>
          </thead>

          <tbody>
            <tr v-for="user in users.data" :key="user.id" class="border-t border-sidebar" :class="{ 'opacity-50': user.deleted_at }">
              <td class="px-3 py-2">
                <div class="font-medium">
                  <a :href="route('admin.users.show', user.id)" class="hover:underline">{{ user.name }}</a>
                </div>
              </td>
              <td class="px-3 py-2 text-muted-foreground">{{ user.twitch_id ?? '—' }}</td>
              <td class="px-3 py-2">
                <Badge :variant="user.role === 'admin' ? 'default' : 'secondary'">{{ user.role }}</Badge>
                <Badge v-if="user.is_system_user" variant="outline" class="ml-1">system</Badge>
                <Badge v-if="user.deleted_at" variant="destructive" class="ml-1">deleted</Badge>
                <Badge v-if="user.warned_before" variant="outline" class="ml-1 border-orange-500 text-orange-500">warned before</Badge>
              </td>
              <td class="px-3 py-2">{{ user.overlay_templates_count }}</td>
              <td class="px-3 py-2">{{ user.overlay_access_tokens_count }}</td>
              <td class="px-3 py-2 tabular-nums">{{ followers(user) }}</td>
              <td class="px-3 py-2 text-xs">{{ formatDateTime(user.created_at) }}</td>
              <td class="px-3 py-2">
                <span v-if="user.bot_enabled"><CheckIcon class="size-5 text-green-400" /></span>
                <span v-else>-</span>
              </td>
              <td class="px-3 py-2">
                <a :href="route('admin.users.show', user.id)" class="text-xs text-primary hover:underline">View</a>
              </td>
            </tr>
            <EmptyState v-if="users.data.length === 0" :colspan="9" message="No users found." />
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="flex gap-1">
        <template v-for="link in users.links" :key="link.label">
          <a
            v-if="link.url"
            :href="link.url"
            class="rounded border border-sidebar px-3 py-1 text-sm"
            :class="link.active ? 'bg-primary text-primary-foreground' : 'hover:bg-muted'"
            v-html="link.label"
          />
          <span v-else class="rounded border px-3 py-1 text-sm opacity-40" v-html="link.label" />
        </template>
      </div>
    </div>
  </AppLayout>
</template>
