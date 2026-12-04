<script setup lang="ts">
import NoticeDetails from '@/components/notifications/NoticeDetails.vue';
import NoticeRedress from '@/components/notifications/NoticeRedress.vue';
import NotificationToneIcon from '@/components/notifications/NotificationToneIcon.vue';
import type { AppPageProps } from '@/types';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * The one page a banned account can reach (CheckBanned::BANNED_ROUTES): the
 * ban, its reason, the account's removal notices read-only, and the redress
 * routes. No app layout and no link into the app, because every other page
 * is a bare 404 for this account. No acknowledge box either: there is no app
 * left for it to unblock.
 */
interface Notice {
  id: string;
  kind: string;
  title: string;
  details: { action?: string; subject?: string; rule?: string; facts?: string; until?: string | null };
  created_at: string | null;
}

defineProps<{
  bans: Notice[];
  removals: Notice[];
  until: string | null;
  contact: { discord: string; email: string; issues: string };
}>();

const page = usePage<AppPageProps>();
const impersonating = computed(() => page.props.impersonating);

function when(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString() : '';
}
</script>

<template>
  <Head title="Your account has been banned" />
  <div class="flex min-h-svh flex-col items-center bg-background p-4 md:p-10">
    <div class="w-full max-w-2xl border border-red-500/60 bg-sidebar p-5 md:p-8">
      <div class="flex items-start gap-3">
        <NotificationToneIcon tone="removal" class="mt-1 size-6" />
        <h1 class="text-xl font-semibold text-foreground md:text-2xl">Your account has been banned</h1>
      </div>
      <p class="mt-2 text-sm text-foreground">
        {{ until ? `The ban ends on ${when(until)}.` : 'The ban is permanent.' }}
        Your overlays no longer load, and you cannot use Overlabels while it lasts.
      </p>

      <section v-for="ban in bans" :key="ban.id" class="mt-6 border-t border-sidebar-border pt-4">
        <p class="mb-3 text-xs text-muted-foreground">Banned {{ when(ban.created_at) }}</p>
        <NoticeDetails :details="ban.details" />
      </section>
      <p v-if="bans.length === 0" class="mt-6 border-t border-sidebar-border pt-4 text-sm text-foreground">
        This ban was made before Overlabels recorded a reason with every ban. Ask us below and we will tell you why.
      </p>

      <section v-if="removals.length" class="mt-6 border-t border-sidebar-border pt-4">
        <h2 class="text-sm font-semibold text-foreground">Your earlier notices</h2>
        <div v-for="notice in removals" :key="notice.id" class="mt-4 border border-sidebar-border p-4">
          <p class="font-medium text-foreground">{{ notice.title }}</p>
          <p class="mb-3 text-xs text-muted-foreground">Sent {{ when(notice.created_at) }}</p>
          <NoticeDetails :details="notice.details" />
        </div>
      </section>

      <NoticeRedress :contact="contact" class="mt-6 border-t border-sidebar-border pt-4" />

      <div class="mt-6 border-t border-sidebar-border pt-4">
        <!-- An admin looking in has no app layout (so no banner) here: give them the way back. -->
        <template v-if="impersonating">
          <p class="mb-2 text-sm text-orange-500">You are looking at this as {{ impersonating.target_name ?? 'this account' }}.</p>
          <Link :href="route('admin.impersonate.stop')" method="post" as="button" class="btn btn-ghost cursor-pointer">Stop impersonating</Link>
        </template>
        <Link v-else :href="route('logout')" method="post" as="button" class="btn btn-ghost cursor-pointer">Log out</Link>
      </div>
    </div>
  </div>
</template>
