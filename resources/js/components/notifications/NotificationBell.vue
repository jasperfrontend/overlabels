<script setup lang="ts">
import NotificationToneIcon from '@/components/notifications/NotificationToneIcon.vue';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import type { AppPageProps } from '@/types';
import { relativeTime, unreadBadge, type AppNotification } from '@/utils/notifications';
import { Link, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import axios from 'axios';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * The bell in the app header: an unread count, and a panel with the latest
 * notifications. Live over the session-only App.Models.User.{id} channel; the
 * push carries id, title and tone only, so the panel fetches the rest when it
 * opens. Render it ONCE per page.
 */
const page = usePage<AppPageProps>();
const userId = computed(() => page.props.auth.user?.id);

const unread = ref(page.props.notificationsUnread ?? 0);
const open = ref(false);
const loading = ref(false);
const items = ref<AppNotification[]>([]);

// A page load is the server's word on the count; between loads the bell keeps it.
watch(
  () => page.props.notificationsUnread,
  (count) => {
    unread.value = count ?? 0;
  },
);

const badge = computed(() => unreadBadge(unread.value));
// A removal notice is only read once acknowledged, so it never makes this worth showing.
const canMarkAll = computed(() => items.value.some((item) => !item.read && !item.kept));
const buttonLabel = computed(() => (unread.value > 0 ? `Notifications, ${unread.value} unread` : 'Notifications'));

async function load() {
  loading.value = true;
  try {
    const { data } = await axios.get(route('notifications.latest'));
    items.value = data.items;
    unread.value = data.unread;
  } finally {
    loading.value = false;
  }
}

watch(open, (isOpen) => {
  if (isOpen) load();
});

async function markAllRead() {
  const { data } = await axios.post(route('notifications.read-all'));
  unread.value = data.unread;
  items.value = items.value.map((item) => (item.kept ? item : { ...item, read: true }));
}

function onPushed() {
  unread.value += 1;
  if (open.value) load();
}

let channel: any = null;

onMounted(() => {
  const echo = (window as any).Echo;
  if (!echo || !userId.value) return;
  // Laravel's own per-user channel, which only a logged-in session can join.
  // Never alerts.{twitch_id}: overlay tokens can join that one.
  channel = echo.private(`App.Models.User.${userId.value}`);
  channel.listen('.notification.created', onPushed);
});

onBeforeUnmount(() => {
  channel?.stopListening('.notification.created', onPushed);
  channel = null;
});
</script>

<template>
  <Popover v-model:open="open">
    <PopoverTrigger as-child>
      <button type="button" class="btn btn-sm btn-ghost relative h-9 w-9 cursor-pointer p-0" :aria-label="buttonLabel">
        <Bell class="size-4" />
        <span
          v-if="badge"
          class="absolute -top-0.5 -right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-violet-600 px-1 text-[10px] leading-none font-semibold text-white"
          aria-hidden="true"
        >
          {{ badge }}
        </span>
      </button>
    </PopoverTrigger>

    <PopoverContent align="end" class="w-80 max-w-[calc(100vw-1rem)] p-0">
      <div class="flex items-center justify-between border-b border-sidebar-border px-3 py-2">
        <span class="text-sm font-semibold">Notifications</span>
        <button v-if="canMarkAll" type="button" class="cursor-pointer text-xs text-violet-400 hover:underline" @click="markAllRead">
          Mark all as read
        </button>
      </div>

      <div class="max-h-96 overflow-y-auto">
        <p v-if="loading && items.length === 0" class="px-3 py-6 text-center text-sm text-muted-foreground">Loading...</p>
        <p v-else-if="items.length === 0" class="px-3 py-6 text-center text-sm text-muted-foreground">Nothing here yet.</p>
        <ul v-else>
          <li v-for="item in items" :key="item.id" class="border-b border-sidebar-border/60 last:border-b-0">
            <!-- The open route marks it read and lands on its link; the next page load brings the count. -->
            <Link
              :href="route('notifications.open', { id: item.id })"
              class="flex w-full cursor-pointer items-start gap-3 px-3 py-2.5 text-left hover:bg-accent"
              @click="open = false"
            >
              <NotificationToneIcon :tone="item.tone" class="mt-0.5" />
              <span class="min-w-0 flex-1">
                <span class="block text-sm" :class="item.read ? 'text-muted-foreground' : 'font-semibold text-foreground'">{{ item.title }}</span>
                <span v-if="item.body" class="mt-0.5 line-clamp-2 block text-xs text-muted-foreground">{{ item.body }}</span>
                <span class="mt-0.5 block text-xs text-muted-foreground">{{ relativeTime(item.created_at) }}</span>
              </span>
              <span v-if="!item.read" class="mt-1.5 size-2 shrink-0 rounded-full bg-violet-500" aria-label="Unread" role="img" />
            </Link>
          </li>
        </ul>
      </div>

      <div class="border-t border-sidebar-border px-3 py-2 text-center">
        <Link :href="route('notifications.index')" class="text-xs text-violet-400 hover:underline" @click="open = false">See all</Link>
      </div>
    </PopoverContent>
  </Popover>
</template>
