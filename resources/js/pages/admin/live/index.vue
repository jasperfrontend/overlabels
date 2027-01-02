<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import { Head } from '@inertiajs/vue3';
import { ExternalLink } from '@lucide/vue';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface LiveStream {
  id: number;
  streamer_id: number | null;
  streamer_name: string | null;
  twitch_login: string | null;
  live_since: string | null;
  last_verified_at: string | null;
}

defineProps<{
  rows: AdminPaginator<LiveStream>;
  table: AdminTableSpec;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Live right now', href: route('admin.live.index') },
];
</script>

<template>
  <Head><title>Admin - Live right now</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-4 p-4">
      <PageHeader title="Live right now" title-class="text-2xl font-bold">
        <template #actions>
          <span class="text-sm text-muted-foreground">{{ rows.total }} live</span>
        </template>
      </PageHeader>

      <AdminTable :table="table" :rows="rows" empty-message="Nobody is live right now.">
        <template #cell-twitch_login="{ row }">
          <span>
            <a
              v-if="row.twitch_login"
              :href="`https://www.twitch.tv/${row.twitch_login}`"
              target="_blank"
              rel="noopener noreferrer"
              class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-muted-foreground hover:bg-muted hover:text-foreground"
              :aria-label="`Open ${row.twitch_login} on Twitch`"
              :title="`twitch.tv/${row.twitch_login}`"
            >
              <ExternalLink class="size-4" />
            </a>
          </span>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
