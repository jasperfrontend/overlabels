<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import GrowthChart from '@/components/admin/GrowthChart.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { bucketSignups, type GrowthBucket, type GrowthUnit } from '@/utils/signupGrowth';

const props = defineProps<{
  /** [UTC hour start, sign-ups in that hour], Unix seconds. */
  hours: [number, number][];
  /** Accounts made before `since`. */
  before: number;
  /** Start of the window, Unix seconds; null when there are no accounts at all. */
  since: number | null;
  now: number;
  days: number;
  windows: number[];
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Growth', href: route('admin.growth.index') },
];

const DAY = 86400;

// Days up to three months; past that a column a day is too thin to read.
const unit = computed<GrowthUnit>(() => (props.days > 0 && props.days <= 90 ? 'day' : 'week'));
const averageOver = computed(() => (unit.value === 'day' ? 7 : 4));
const averageLabel = computed(() => (unit.value === 'day' ? '7-day average' : '4-week average'));

const buckets = computed<GrowthBucket[]>(() =>
  props.since === null ? [] : bucketSignups(props.hours, props.since, props.now, props.before, unit.value, averageOver.value, props.days > 0),
);

const locale = computed(() => (usePage().props as { auth?: { user?: { locale?: string } } })?.auth?.user?.locale || 'en-US');
const spansYears = computed(() => {
  const list = buckets.value;
  return list.length > 1 && new Date(list[0].start * 1000).getFullYear() !== new Date(list[list.length - 1].start * 1000).getFullYear();
});

function formatTick(start: number): string {
  const options: Intl.DateTimeFormatOptions =
    spansYears.value && unit.value === 'week' ? { month: 'short', year: 'numeric' } : { month: 'short', day: 'numeric' };
  return new Intl.DateTimeFormat(locale.value, options).format(new Date(start * 1000));
}

function formatBucket(bucket: GrowthBucket): string {
  const date = new Date(bucket.start * 1000);
  if (unit.value === 'day') {
    return new Intl.DateTimeFormat(locale.value, {
      weekday: 'short',
      month: 'short',
      day: 'numeric',
      year: spansYears.value ? 'numeric' : undefined,
    }).format(date);
  }
  return `Week of ${new Intl.DateTimeFormat(locale.value, { month: 'short', day: 'numeric', year: 'numeric' }).format(date)}`;
}

function windowLabel(days: number): string {
  if (days === 0) return 'All time';
  if (days === 365) return '1 year';
  return `${days} days`;
}

// Sign-ups between two moments, straight from the hours.
function signupsBetween(from: number, to: number): number {
  return props.hours.reduce((sum, [hour, count]) => (hour >= from && hour < to ? sum + count : sum), 0);
}

const inWindow = computed(() => buckets.value.reduce((sum, b) => sum + b.count, 0));
const total = computed(() => buckets.value.at(-1)?.cumulative ?? props.before);

const perDay = computed(() => {
  const first = buckets.value[0];
  if (!first) return null;
  const days = Math.max(1, (props.now - first.start) / DAY);
  return inWindow.value / days;
});

const lastWeek = computed(() => signupsBetween(props.now - 7 * DAY, props.now + 1));
const weekBefore = computed(() => signupsBetween(props.now - 14 * DAY, props.now - 7 * DAY));
// The week before only counts when the window reaches back that far.
const weekBeforeKnown = computed(() => props.since !== null && props.since <= props.now - 14 * DAY);

const best = computed(() => buckets.value.reduce<GrowthBucket | null>((top, b) => (b.count > 0 && (!top || b.count >= top.count) ? b : top), null));

const kpis = computed(() => [
  { label: 'Sign-ups', value: inWindow.value.toLocaleString(), note: windowLabel(props.days).toLowerCase() },
  { label: 'Per day', value: perDay.value === null ? '-' : perDay.value.toFixed(1), note: `average over ${windowLabel(props.days).toLowerCase()}` },
  {
    label: 'Last 7 days',
    value: lastWeek.value.toLocaleString(),
    note: weekBeforeKnown.value ? `${weekBefore.value.toLocaleString()} the 7 days before` : 'the window starts later than the week before',
  },
  {
    label: 'Accounts',
    value: total.value.toLocaleString(),
    note: best.value ? `busiest ${unit.value}: ${best.value.count}, ${formatBucket(best.value)}` : 'in total',
  },
]);

const newestFirst = computed(() => [...buckets.value].reverse());
</script>

<template>
  <Head><title>Admin - Growth</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <PageHeader title="Growth" title-class="text-2xl font-bold">
        <template #actions>
          <div class="inline-flex overflow-hidden rounded-md border border-sidebar">
            <Link
              v-for="w in windows"
              :key="w"
              :href="route('admin.growth.index', { days: w })"
              preserve-scroll
              class="cursor-pointer border-l border-sidebar px-3 py-1.5 text-sm first:border-l-0"
              :class="w === days ? 'bg-foreground text-background' : 'hover:bg-card'"
            >
              {{ windowLabel(w) }}
            </Link>
          </div>
        </template>
      </PageHeader>

      <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div v-for="kpi in kpis" :key="kpi.label" class="flex flex-col gap-2 rounded-lg border border-sidebar bg-card/40 p-4">
          <div class="text-sm text-muted-foreground">{{ kpi.label }}</div>
          <div class="text-3xl font-bold sm:text-4xl">{{ kpi.value }}</div>
          <div class="text-xs text-muted-foreground">{{ kpi.note }}</div>
        </div>
      </div>

      <EmptyState v-if="buckets.length === 0" message="Nobody has signed up yet." />

      <template v-else>
        <section class="rounded-lg border border-sidebar">
          <header class="flex flex-wrap items-center justify-between gap-2 border-b border-sidebar px-4 py-3">
            <h2 class="font-semibold">Sign-ups per {{ unit }}</h2>
            <div class="flex items-center gap-4 text-xs text-muted-foreground">
              <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm bg-cyan-600" />Sign-ups</span>
              <span class="inline-flex items-center gap-1.5"><span class="h-0.5 w-3 rounded-full bg-foreground" />{{ averageLabel }}</span>
            </div>
          </header>
          <div class="px-2 py-3 sm:px-4">
            <GrowthChart
              :buckets="buckets"
              mode="columns"
              :height="260"
              value-label="Sign-ups"
              :average-label="averageLabel"
              :format-tick="formatTick"
              :format-bucket="formatBucket"
            />
          </div>
        </section>

        <section class="rounded-lg border border-sidebar">
          <header class="border-b border-sidebar px-4 py-3">
            <h2 class="font-semibold">Total accounts</h2>
          </header>
          <div class="px-2 py-3 sm:px-4">
            <GrowthChart
              :buckets="buckets"
              mode="total"
              :height="200"
              value-label="Accounts"
              :format-tick="formatTick"
              :format-bucket="formatBucket"
            />
          </div>
        </section>

        <details class="rounded-lg border border-sidebar">
          <summary class="cursor-pointer px-4 py-3 text-sm font-medium">Show as a table</summary>
          <div class="overflow-x-auto border-t border-sidebar">
            <table class="w-full text-sm">
              <thead class="bg-card text-left text-xs tracking-wide text-muted-foreground uppercase">
                <tr>
                  <th class="px-3 py-2.5 font-medium">{{ unit === 'day' ? 'Day' : 'Week' }}</th>
                  <th class="px-3 py-2.5 text-right font-medium">Sign-ups</th>
                  <th class="px-3 py-2.5 text-right font-medium">{{ averageLabel }}</th>
                  <th class="px-3 py-2.5 text-right font-medium">Accounts</th>
                </tr>
              </thead>
              <tbody class="tabular-nums">
                <tr v-for="bucket in newestFirst" :key="bucket.start" class="border-t border-sidebar">
                  <td class="px-3 py-2">{{ formatBucket(bucket) }}<span v-if="bucket.partial" class="text-muted-foreground"> (so far)</span></td>
                  <td class="px-3 py-2 text-right">{{ bucket.count }}</td>
                  <td class="px-3 py-2 text-right text-muted-foreground">{{ bucket.average === null ? '-' : bucket.average.toFixed(1) }}</td>
                  <td class="px-3 py-2 text-right">{{ bucket.cumulative.toLocaleString() }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </details>
      </template>

      <p class="text-xs text-muted-foreground">
        Counts the accounts that are still here, the same ones the funnel counts. Accounts that were never used are erased 48 hours after signing up,
        so the last two days can still go down, and older weeks only show the sign-ups that stayed. Days are cut in your own timezone.
      </p>
    </div>
  </AppLayout>
</template>
