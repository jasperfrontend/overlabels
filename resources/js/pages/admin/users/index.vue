<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head, router } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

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
  /** Null = never refreshed, or Twitch would not say. Renders as nothing, never as 0. */
  twitch_followers_total: number | null;
  /** 1 when an earlier, erased account with this Twitch id was warned or banned. */
  warned_before: number | null;
  /** An admin has looked at their Twitch channel. Means nothing anywhere else. */
  seen: boolean;
}

function setSeen(user: User, seen: boolean) {
  router.patch(route('admin.users.seen', user.id), { seen }, { preserveScroll: true, preserveState: true });
}

defineProps<{
  rows: AdminPaginator<User>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Users', href: route('admin.users.index') },
];
</script>

<template>
  <Head><title>Admin - Users</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Users" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} total</span>
        </template>
      </PageHeader>

      <AdminTable
        :table="table"
        :rows="rows"
        empty-message="No users found."
        :row-class="(user) => ({ 'opacity-50': !!user.deleted_at, 'hover:bg-muted/50': true })"
      >
        <template #cell-name="{ row }">
          <a :href="route('admin.users.show', row.id)" class="font-medium hover:underline">{{ row.name }}</a>
        </template>
        <template #cell-role="{ row }">
          <div class="flex flex-wrap gap-1">
            <Badge :variant="row.role === 'admin' ? 'default' : 'secondary'">{{ row.role }}</Badge>
            <Badge v-if="row.is_system_user" variant="outline">system</Badge>
            <Badge v-if="row.deleted_at" variant="destructive">deleted</Badge>
            <Badge v-if="row.warned_before" variant="outline" class="border-orange-500 text-orange-500">warned before</Badge>
          </div>
        </template>
        <template #cell-seen="{ row }">
          <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs">
            <input type="checkbox" class="cursor-pointer" :checked="row.seen" @change="setSeen(row, ($event.target as HTMLInputElement).checked)" />
            Seen
          </label>
        </template>
        <template #actions="{ row }">
          <a :href="route('admin.users.show', row.id)" class="text-xs text-primary hover:underline">View</a>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
