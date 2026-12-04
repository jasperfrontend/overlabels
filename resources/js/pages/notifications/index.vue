<script setup lang="ts">
import CollectionList from '@/components/CollectionList.vue';
import Heading from '@/components/Heading.vue';
import NotificationToneIcon from '@/components/notifications/NotificationToneIcon.vue';
import Pagination from '@/components/Pagination.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { relativeTime, type AppNotification } from '@/utils/notifications';
import { Head, router } from '@inertiajs/vue3';
import { Bell, Trash2 } from '@lucide/vue';
import axios from 'axios';

interface Paginated<T> {
  data: T[];
  links: Array<{ url: string | null; label: string; active: boolean; page: number }>;
  from: number;
  to: number;
  total: number;
  last_page: number;
}

const props = defineProps<{
  notifications: Paginated<AppNotification>;
}>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Notifications', href: '/notifications' }];

function remove(item: AppNotification) {
  router.delete(route('notifications.destroy', { id: item.id }), { preserveScroll: true });
}

async function readAll() {
  await axios.post(route('notifications.read-all'));
  router.reload();
}
</script>

<template>
  <Head title="Notifications" />
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="p-4">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <Bell class="mr-2 size-6" />
          <Heading title="Notifications" description="Everything Overlabels told you, newest first. Ordinary ones go after 90 days." />
        </div>
        <button
          v-if="props.notifications.data.some((n) => !n.read && !n.kept)"
          type="button"
          class="btn btn-sm btn-secondary cursor-pointer"
          @click="readAll"
        >
          Mark all as read
        </button>
      </div>

      <CollectionList
        :items="props.notifications.data"
        :item-key="(n) => n.id"
        :href="(n) => route('notifications.open', { id: n.id })"
        :label="(n) => n.title"
        empty-message="Nothing here yet."
        empty-dashed
      >
        <template #item="{ item }">
          <div class="flex items-start gap-3">
            <NotificationToneIcon :tone="item.tone" class="mt-0.5" />
            <div class="min-w-0">
              <div class="text-sm" :class="item.read ? 'text-muted-foreground' : 'font-semibold text-foreground'">{{ item.title }}</div>
              <p v-if="item.body" class="mt-0.5 text-sm text-muted-foreground">{{ item.body }}</p>
              <div class="mt-1 text-xs text-muted-foreground">{{ relativeTime(item.created_at) }}</div>
            </div>
          </div>
        </template>
        <template #actions="{ item }">
          <button
            v-if="!item.kept"
            type="button"
            class="btn btn-sm btn-ghost cursor-pointer"
            :aria-label="`Delete ${item.title}`"
            title="Delete"
            @click="remove(item)"
          >
            <Trash2 class="size-4" />
          </button>
        </template>
      </CollectionList>

      <div v-if="props.notifications.last_page > 1" class="mt-6">
        <Pagination
          :links="props.notifications.links"
          :from="props.notifications.from"
          :to="props.notifications.to"
          :total="props.notifications.total"
        />
      </div>
    </div>
  </AppLayout>
</template>
