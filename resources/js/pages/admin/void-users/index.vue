<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import AdminTable from '@/components/admin/AdminTable.vue';
import AdminPruneBar from '@/components/admin/AdminPruneBar.vue';
import type { AdminPaginator, AdminTableSpec } from '@/types/adminTable';

interface JourneyRow {
  id: number;
  user_id: number | null;
  user_name: string | null;
  status: 'void' | 'active' | 'built' | 'installed';
  furthest: 'dashboard' | 'listing' | 'product' | 'install_page';
  product_slug: string | null;
  active_seconds: number;
  event_count: number;
  signed_up_at: string;
  last_seen_at: string | null;
}

interface Summary {
  days: number;
  followed: number;
  installed: number;
  active: number;
  void: number;
  void_by_step: { dashboard: number; listing: number; product: number; install_page: number };
  void_never_seen: number;
  void_never_clicked: number;
  median_attention_seconds: number | null;
  median_stay_seconds: number | null;
  last_actions: Array<{ label: string; count: number }>;
}

const props = defineProps<{
  rows: AdminPaginator<JourneyRow>;
  table: AdminTableSpec;
  summary: Summary;
  quietMinutes: number;
  windowHours: number;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Void users', href: route('admin.void-users.index') },
];

const STATUS_LABELS: Record<JourneyRow['status'], string> = { void: 'Void', active: 'Still here', built: 'Built an overlay', installed: 'Installed' };
const STEP_LABELS: Record<JourneyRow['furthest'], string> = {
  dashboard: 'Dashboard only',
  listing: 'Products listing',
  product: 'A product page',
  install_page: 'An install page',
};

const PERIODS = [
  { value: '30', label: '30 days' },
  { value: '60', label: '60 days' },
  { value: '90', label: '90 days' },
  { value: 'all', label: 'All deleted accounts' },
];

function confirmPrune(period: string): string {
  const what = period === 'all' ? 'ALL deleted accounts' : `deleted accounts that signed up over ${period} days ago`;
  return `Remove ${what}? The funnel stops counting them too.`;
}

function duration(seconds: number | null): string {
  if (seconds === null) return '-';
  if (seconds < 60) return `${seconds}s`;
  const minutes = Math.floor(seconds / 60);
  return minutes < 60 ? `${minutes}m ${seconds % 60}s` : `${Math.floor(minutes / 60)}h ${minutes % 60}m`;
}

function share(part: number, whole: number): string {
  return whole === 0 ? '-' : `${Math.round((part / whole) * 100)}%`;
}

const kpis = computed(() => {
  const s = props.summary;
  return [
    { label: 'Followed sign-ups', value: s.followed, note: `last ${s.days} days` },
    { label: 'Void', value: s.void, note: `${share(s.void, s.followed)} left with nothing` },
    { label: 'Median attention', value: duration(s.median_attention_seconds), note: 'tab in front, per void user' },
    { label: 'Median stay', value: duration(s.median_stay_seconds), note: 'first page to leaving, per void user' },
  ];
});

const steps = computed(() => {
  const s = props.summary;
  return [
    { label: 'Never left the dashboard', value: s.void_by_step.dashboard },
    { label: 'Reached the products listing', value: s.void_by_step.listing },
    { label: 'Opened a product page', value: s.void_by_step.product },
    { label: 'Opened an install page', value: s.void_by_step.install_page },
    { label: 'Clicked nothing at all', value: s.void_never_clicked },
    { label: 'Gone before the page reported', value: s.void_never_seen },
  ];
});
</script>

<template>
  <Head><title>Admin - Void users</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <PageHeader title="Void users" title-class="text-2xl font-bold" />

      <p class="max-w-3xl text-sm text-muted-foreground">
        New accounts are followed for their first {{ windowHours }} hours, until they install something. Void means no product installed, no overlay
        built, and no page load or click for {{ quietMinutes }} minutes (or the account is already deleted). Still here means seen in the last
        {{ quietMinutes }} minutes. The list leaves out deleted accounts; the numbers count them until they are pruned, or a year after they signed
        up.
      </p>

      <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div v-for="kpi in kpis" :key="kpi.label" class="flex flex-col gap-2 rounded-lg border border-sidebar bg-card/40 p-4">
          <div class="text-sm text-muted-foreground">{{ kpi.label }}</div>
          <div class="text-3xl font-bold tabular-nums sm:text-4xl">{{ kpi.value }}</div>
          <div class="text-xs text-muted-foreground">{{ kpi.note }}</div>
        </div>
      </div>

      <div class="grid gap-3 lg:grid-cols-2">
        <section class="rounded-lg border border-sidebar">
          <header class="border-b border-sidebar px-4 py-3">
            <h2 class="font-semibold">How far void users got</h2>
          </header>
          <dl class="flex flex-col py-2 text-sm">
            <div v-for="step in steps" :key="step.label" class="flex items-baseline justify-between gap-4 px-4 py-1.5">
              <dt>{{ step.label }}</dt>
              <dd class="flex items-baseline gap-2 tabular-nums">
                <span class="font-semibold">{{ step.value }}</span>
                <span class="w-10 text-right text-xs text-muted-foreground">{{ share(step.value, summary.void) }}</span>
              </dd>
            </div>
          </dl>
        </section>

        <section class="rounded-lg border border-sidebar">
          <header class="border-b border-sidebar px-4 py-3">
            <h2 class="font-semibold">The last thing they did</h2>
          </header>
          <ol v-if="summary.last_actions.length" class="flex flex-col py-2 text-sm">
            <li v-for="action in summary.last_actions" :key="action.label" class="flex items-baseline justify-between gap-4 px-4 py-1.5">
              <span class="min-w-0 break-words">{{ action.label }}</span>
              <span class="font-semibold tabular-nums">{{ action.count }}</span>
            </li>
          </ol>
          <p v-else class="px-4 py-3 text-sm text-muted-foreground">Nothing yet.</p>
        </section>
      </div>

      <AdminTable :table="table" :rows="rows" empty-message="No sign-ups to show.">
        <template #toolbar>
          <AdminPruneBar action="admin.void-users.prune" label="deleted accounts" :periods="PERIODS" initial="90" :confirm-text="confirmPrune" />
        </template>
        <template #cell-user="{ row }">
          <Link v-if="row.user_id" :href="route('admin.users.show', row.user_id)" class="hover:underline">{{ row.user_name }}</Link>
          <span v-else class="text-muted-foreground">Deleted account</span>
        </template>
        <template #cell-status="{ row }">
          <span>{{ STATUS_LABELS[row.status] }}</span>
        </template>
        <template #cell-furthest="{ row }">
          <span
            >{{ STEP_LABELS[row.furthest] }}<span v-if="row.product_slug" class="text-muted-foreground"> ({{ row.product_slug }})</span></span
          >
        </template>
        <template #actions="{ row }">
          <div class="flex justify-end">
            <Link :href="route('admin.void-users.show', row.id)" class="text-xs whitespace-nowrap text-primary hover:underline">Timeline</Link>
          </div>
        </template>
      </AdminTable>
    </div>
  </AppLayout>
</template>
