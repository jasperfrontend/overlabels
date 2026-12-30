<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';

interface JourneyEvent {
  id: number;
  at: string;
  offset: number;
  kind: 'view' | 'click' | 'scroll' | 'hidden' | 'visible' | 'leave';
  route: string | null;
  target: string | null;
  href: string | null;
  value: number | null;
}

const props = defineProps<{
  journey: {
    id: number;
    user: { id: number; name: string } | null;
    status: 'void' | 'active' | 'built' | 'installed';
    furthest: 'dashboard' | 'listing' | 'product' | 'install_page';
    product_slug: string | null;
    signed_up_at: string;
    installed_at: string | null;
    last_seen_at: string | null;
    left_at: string | null;
    active_seconds: number;
    event_count: number;
    capped: boolean;
  };
  events: JourneyEvent[];
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Void users', href: route('admin.void-users.index') },
  { title: `#${props.journey.id}`, href: route('admin.void-users.show', props.journey.id) },
];

const STATUS_LABELS = { void: 'Void', active: 'Still here', built: 'Built an overlay', installed: 'Installed' } as const;
const STEP_LABELS = { dashboard: 'Dashboard only', listing: 'Products listing', product: 'A product page', install_page: 'An install page' } as const;

function clock(seconds: number): string {
  const m = Math.floor(seconds / 60);
  const s = seconds % 60;
  return m < 60 ? `${m}:${String(s).padStart(2, '0')}` : `${Math.floor(m / 60)}h ${m % 60}m`;
}

function when(iso: string | null): string {
  return iso ? new Date(iso).toLocaleString() : '-';
}

function describe(event: JourneyEvent): string {
  switch (event.kind) {
    case 'view':
      return `Opened ${event.route ?? 'a page'}`;
    case 'click':
      return `Clicked "${event.target ?? event.href ?? 'something'}"${event.href ? ` (${event.href})` : ''}`;
    case 'scroll':
      return `Scrolled ${event.value ?? 0}% down ${event.route ?? 'the page'}`;
    case 'hidden':
      return 'Switched away from the tab';
    case 'visible':
      return 'Came back to the tab';
    case 'leave':
      return 'Closed the page';
  }
}
</script>

<template>
  <Head
    ><title>Admin - Void user #{{ journey.id }}</title></Head
  >
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex max-w-4xl flex-col gap-6 p-4">
      <PageHeader :title="journey.user ? journey.user.name : 'Deleted account'" title-class="text-2xl font-bold" />

      <dl class="grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3">
        <div>
          <dt class="text-muted-foreground">Status</dt>
          <dd>{{ STATUS_LABELS[journey.status] }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">Got as far as</dt>
          <dd>
            {{ STEP_LABELS[journey.furthest] }}<span v-if="journey.product_slug"> ({{ journey.product_slug }})</span>
          </dd>
        </div>
        <div>
          <dt class="text-muted-foreground">Attention</dt>
          <dd class="tabular-nums">{{ clock(journey.active_seconds) }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">Signed up</dt>
          <dd>{{ when(journey.signed_up_at) }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">Last seen</dt>
          <dd>{{ when(journey.last_seen_at) }}</dd>
        </div>
        <div>
          <dt class="text-muted-foreground">Account</dt>
          <dd>
            <Link v-if="journey.user" :href="route('admin.users.show', journey.user.id)" class="hover:underline">Open in Users</Link>
            <span v-else class="text-muted-foreground">Deleted</span>
          </dd>
        </div>
      </dl>

      <section class="rounded-lg border border-sidebar">
        <header class="flex items-baseline justify-between gap-2 border-b border-sidebar px-4 py-3">
          <h2 class="font-semibold">Timeline</h2>
          <p class="text-xs text-muted-foreground">{{ journey.event_count }} events<span v-if="journey.capped">, the rest not stored</span></p>
        </header>
        <ol v-if="events.length" class="flex flex-col py-2 text-sm">
          <li v-for="event in events" :key="event.id" class="grid grid-cols-[4.5rem_minmax(0,1fr)] gap-3 px-4 py-1.5">
            <span class="font-mono text-xs text-muted-foreground tabular-nums" :title="when(event.at)">{{ clock(event.offset) }}</span>
            <span class="min-w-0 break-words" :class="event.kind === 'leave' || event.kind === 'hidden' ? 'text-muted-foreground' : ''">{{
              describe(event)
            }}</span>
          </li>
        </ol>
        <p v-else class="px-4 py-3 text-sm text-muted-foreground">No events. The page never reported before they left, or the browser blocked it.</p>
      </section>
    </div>
  </AppLayout>
</template>
