<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import PageHeader from '@/components/PageHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import Pagination from '@/components/Pagination.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Hourglass, PackageCheck, PackageX, Radio, Unlink, UserPlus } from '@lucide/vue';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';

const { formatDateTime } = useDateTimeFormat();

// Timestamps are Unix seconds, null = the account never reached that step.
interface FunnelRow {
  id: number;
  name: string;
  avatar: string | null;
  signed_up_at: number;
  welcomed_at: number | null;
  listing_at: number | null;
  listing_from: string | null;
  banner_at: number | null;
  dialog_at: number | null;
  dialog_card_at: number | null;
  dialog_card_slug: string | null;
  dialog_dismissed_at: number | null;
  product_at: number | null;
  product_slug: string | null;
  install_page_at: number | null;
  installed_at: number | null;
  installed_slug: string | null;
  on_stream_at: number | null;
  all_removed: boolean;
  path: 'install' | 'dashboard' | 'unknown';
  came_for: string | null;
}

type InstallState = 'on_stream' | 'waiting' | 'broken' | 'uninstalled';

interface InstallRow {
  id: number;
  user_id: number;
  name: string;
  avatar: string | null;
  product_slug: string;
  installed_at: number;
  first_loaded_at: number | null;
  uninstalled_at: number | null;
  state: InstallState;
  overlay_deleted: boolean;
  no_links: boolean;
}

interface Totals {
  signed_up: number;
  // Of those, how many accounts no longer exist.
  deleted: number;
  installed: number;
  on_stream: number;
}

// How many signups of one path reached each step before their first install.
interface PathTotals {
  signed_up: number;
  welcomed: number;
  listing: number;
  banner: number;
  dialog: number;
  dialog_card: number;
  dialog_dismissed: number;
  product: number;
  install_page: number;
  installed: number;
  on_stream: number;
}

interface InstallTotals {
  installed: number;
  on_stream: number;
  waiting: number;
  broken: number;
  uninstalled: number;
  uninstalled_after_showing: number;
}

// One page of a list. The totals still count the whole window.
interface Paged<T> {
  data: T[];
  links: { url: string | null; label: string; page: number | null; active: boolean }[];
  from: number | null;
  to: number | null;
  total: number;
  last_page: number;
}

const props = defineProps<{
  rows: Paged<FunnelRow>;
  totals: Totals;
  paths: Record<'install' | 'dashboard' | 'unknown', PathTotals>;
  came_for: { slug: string | null; count: number }[];
  dialog_cards: { slug: string; count: number }[];
  installs: Paged<InstallRow>;
  install_totals: InstallTotals;
  products: Record<string, string>;
  days: number;
  windows: number[];
  // The window is before or since the welcome dialog became a product picker.
  picker: 'before' | 'since' | null;
  picker_since: string;
  before_picker_from: string;
  limited: boolean;
}>();

const breadcrumbs = [
  { title: 'Admin', href: route('admin.dashboard') },
  { title: 'Funnel', href: route('admin.funnel.index') },
];

// The two doors, each with its own steps. Only the numbered steps are ones
// everybody on that path has to pass, so only they carry a loss. The others
// are places people may or may not come by on the way.
const paths = computed(() => {
  const install = props.paths.install;
  const dashboard = props.paths.dashboard;

  return [
    {
      key: 'install',
      title: 'Came to install a product',
      note: 'Read a product page first, then logged in and landed on its install page',
      total: install.signed_up,
      steps: numbered([
        { label: 'Signed up', count: install.signed_up },
        { label: 'Opened the install page', count: install.install_page },
        { label: 'Installed a product', count: install.installed },
        { label: 'Shown on stream', count: install.on_stream, goal: true },
      ]),
    },
    {
      key: 'dashboard',
      title: 'Came in through the dashboard',
      note: 'Logged in first, then had to find a product',
      total: dashboard.signed_up,
      steps: numbered([
        { label: 'Signed up', count: dashboard.signed_up },
        { label: 'saw the welcome dialog', count: dashboard.welcomed, sub: true },
        { label: 'picked a product in the dialog', count: dashboard.dialog_card, sub: true },
        { label: 'went from the dialog to all products', count: dashboard.dialog, sub: true },
        { label: 'closed the dialog', count: dashboard.dialog_dismissed, sub: true },
        { label: 'clicked the banner', count: dashboard.banner, sub: true },
        { label: 'reached the products page', count: dashboard.listing, sub: true },
        { label: 'opened a product page', count: dashboard.product, sub: true },
        { label: 'Opened the install page', count: dashboard.install_page },
        { label: 'Installed a product', count: dashboard.installed },
        { label: 'Shown on stream', count: dashboard.on_stream, goal: true },
      ]),
    },
  ];
});

const unknownCount = computed(() => props.paths.unknown.signed_up);

interface Step {
  label: string;
  count: number;
  sub?: boolean;
  goal?: boolean;
}

function numbered(steps: Step[]) {
  let previous: number | null = null;
  let n = 0;
  return steps.map((step) => {
    if (step.sub) return { ...step, n: null, lost: 0 };
    n += 1;
    const lost = previous === null ? 0 : previous - step.count;
    previous = step.count;
    return { ...step, n, lost };
  });
}

function percent(count: number, of = props.totals.signed_up): string {
  if (of === 0) return '-';
  return `${Math.round((count / of) * 100)}%`;
}

function width(count: number, of = props.totals.signed_up): string {
  return of ? `${(count / of) * 100}%` : '0%';
}

function windowLabel(days: number): string {
  return days === 0 ? 'All time' : `${days} days`;
}

function day(iso: string): string {
  return new Intl.DateTimeFormat('en-US', { month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC' }).format(new Date(iso));
}

const windowChoices = computed(() => [
  ...props.windows.map((w) => ({ label: windowLabel(w), query: { days: w }, active: props.picker === null && w === props.days })),
  { label: 'Before picker', query: { picker: 'before' }, active: props.picker === 'before' },
  { label: 'Since picker', query: { picker: 'since' }, active: props.picker === 'since' },
]);

const periodNote = computed(() => {
  if (props.picker === 'before') return `${day(props.before_picker_from)} up to ${day(props.picker_since)}`;
  if (props.picker === 'since') return `since ${day(props.picker_since)}`;
  return windowLabel(props.days).toLowerCase();
});

function productName(slug: string | null): string | null {
  if (!slug) return null;
  return props.products[slug] ?? slug;
}

// How long after a starting moment a step happened, as one short unit.
function since(from: number, seconds: number | null): string | null {
  if (seconds === null) return null;
  const delta = Math.max(0, seconds - from);
  if (delta < 60) return `+${delta}s`;
  if (delta < 3600) return `+${Math.round(delta / 60)}m`;
  if (delta < 86400) return `+${Math.round(delta / 3600)}h`;
  return `+${Math.round(delta / 86400)}d`;
}

function after(row: FunnelRow, seconds: number | null): string | null {
  return since(row.signed_up_at, seconds);
}

function sourceLabel(from: string | null): string | null {
  if (from === 'welcome-banner') return 'via banner';
  if (from === 'welcome-dialog') return 'via dialog';
  if (from === 'direct') return 'other link';
  return null;
}

// Which door an account came in through, under its signup date.
function entrance(row: FunnelRow): string | null {
  if (row.path === 'dashboard') return 'via the dashboard';
  if (row.path === 'install') return `came for ${productName(row.came_for) ?? 'a product'}`;
  return null;
}

// Where an account stands now, as one badge.
function status(row: FunnelRow): { label: string; tone: string } {
  if (row.all_removed) return { label: 'Uninstalled', tone: 'removed' };
  if (row.on_stream_at !== null) return { label: 'On stream', tone: 'goal' };
  if (row.installed_at !== null) return { label: 'Installed', tone: 'reached' };
  if (row.install_page_at !== null) return { label: 'Opened install page', tone: 'plain' };
  if (row.product_at !== null) return { label: 'Opened a product', tone: 'plain' };
  if (row.listing_at !== null) return { label: 'Reached products', tone: 'plain' };
  if (row.welcomed_at !== null) return { label: 'Saw the dialog', tone: 'plain' };
  return { label: 'Signed up', tone: 'plain' };
}

type StepState = 'reached' | 'skipped' | 'not_reached';

// A step nobody has to pass (the dialog, the products page, a product page)
// was skipped, not missed, by someone who got to an install page.
function optionalStep(row: FunnelRow, at: number | null): StepState {
  if (at !== null) return 'reached';
  return row.install_page_at !== null || row.installed_at !== null ? 'skipped' : 'not_reached';
}

// The journey as a row of segments for the card view.
function journey(row: FunnelRow): StepState[] {
  return [
    ...[row.welcomed_at, row.listing_at, row.product_at].map((at) => optionalStep(row, at)),
    ...[row.installed_at, row.on_stream_at].map((at): StepState => (at !== null ? 'reached' : 'not_reached')),
  ];
}

// What someone did with the welcome dialog; a pick says the most.
function dialogChoice(row: FunnelRow): string | null {
  if (row.dialog_card_at !== null) return `picked ${productName(row.dialog_card_slug)}`;
  if (row.dialog_at !== null) return 'to all products';
  if (row.dialog_dismissed_at !== null) return 'closed it';
  return null;
}

const toneClass: Record<string, string> = {
  goal: 'border-cyan-400/60 text-cyan-600 dark:text-cyan-300',
  reached: 'border-foreground/30 text-foreground',
  removed: 'border-red-400/60 text-red-600 dark:text-red-400',
  plain: 'border-sidebar text-muted-foreground',
};

const installStates: Record<InstallState, { label: string; icon: typeof Radio; badge: string; dot: string }> = {
  on_stream: { label: 'On stream', icon: Radio, badge: 'border-cyan-400/60 text-cyan-600 dark:text-cyan-300', dot: 'bg-cyan-400' },
  waiting: { label: 'Not shown yet', icon: Hourglass, badge: 'border-sidebar text-muted-foreground', dot: 'bg-foreground/50' },
  broken: { label: 'Broken', icon: Unlink, badge: 'border-pink-400/60 text-pink-600 dark:text-pink-400', dot: 'bg-pink-400' },
  uninstalled: { label: 'Uninstalled', icon: PackageX, badge: 'border-red-400/60 text-red-600 dark:text-red-400', dot: 'bg-red-400' },
};

const kpis = computed(() => [
  {
    label: 'Signed up',
    value: props.totals.signed_up,
    note: `${periodNote.value}, ${props.totals.deleted} deleted by now`,
    icon: UserPlus,
    goal: false,
  },
  {
    label: 'Installed a product',
    value: props.totals.installed,
    note: `${percent(props.totals.installed)} of signups`,
    icon: PackageCheck,
    goal: false,
  },
  { label: 'Shown on stream', value: props.totals.on_stream, note: `${percent(props.totals.on_stream)} of signups`, icon: Radio, goal: true },
  {
    label: 'Uninstalls',
    value: props.install_totals.uninstalled,
    note: `${props.install_totals.uninstalled_after_showing} after being on stream`,
    icon: PackageX,
    goal: false,
  },
]);

const installSummary = computed(() =>
  (['on_stream', 'waiting', 'broken', 'uninstalled'] as InstallState[]).map((state) => ({
    state,
    count: props.install_totals[state],
    ...installStates[state],
  })),
);

function brokenReason(install: InstallRow): string | null {
  const reasons = [install.overlay_deleted ? 'overlay deleted' : null, install.no_links ? 'no overlay links left' : null].filter(Boolean);
  return reasons.length ? reasons.join(', ') : null;
}
</script>

<template>
  <Head><title>Admin - Funnel</title></Head>
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="flex flex-col gap-6 p-4">
      <PageHeader title="Welcome funnel" title-class="text-2xl font-bold">
        <template #actions>
          <div class="flex flex-wrap overflow-hidden rounded-md border border-sidebar">
            <Link
              v-for="choice in windowChoices"
              :key="choice.label"
              :href="route('admin.funnel.index', choice.query)"
              preserve-scroll
              class="cursor-pointer border-l border-sidebar px-3 py-1.5 text-sm first:border-l-0"
              :class="choice.active ? 'bg-foreground text-background' : 'hover:bg-card'"
            >
              {{ choice.label }}
            </Link>
          </div>
        </template>
      </PageHeader>

      <!-- Headline numbers -->
      <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div
          v-for="kpi in kpis"
          :key="kpi.label"
          class="flex flex-col gap-2 rounded-lg border bg-card/40 p-4"
          :class="kpi.goal ? 'border-cyan-400/60' : 'border-sidebar'"
        >
          <div class="flex items-center gap-2 text-sm text-muted-foreground">
            <span
              class="flex size-7 items-center justify-center rounded-md border"
              :class="kpi.goal ? 'border-cyan-400/60 text-cyan-500' : 'border-sidebar'"
            >
              <component :is="kpi.icon" class="size-4" />
            </span>
            {{ kpi.label }}
          </div>
          <div class="text-3xl font-bold tabular-nums sm:text-4xl">{{ kpi.value }}</div>
          <div class="text-xs text-muted-foreground">{{ kpi.note }}</div>
        </div>
      </div>

      <!-- Step totals -->
      <section class="rounded-lg border border-sidebar">
        <header class="flex flex-wrap items-baseline justify-between gap-2 border-b border-sidebar px-4 py-3">
          <h2 class="font-semibold">From signup to stream</h2>
          <p class="text-xs text-muted-foreground">Share of each group that got there, looking only at what they did before their first install</p>
        </header>
        <div v-for="path in paths" :key="path.key" class="flex flex-col border-b border-sidebar py-3 last-of-type:border-b-0">
          <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-4 pb-2">
            <h3 class="font-medium">
              {{ path.title }}
              <span class="ml-1 text-sm font-normal text-muted-foreground tabular-nums">{{ path.total }} of {{ totals.signed_up }}</span>
            </h3>
            <p class="text-xs text-muted-foreground">{{ path.note }}</p>
          </div>
          <div
            v-for="step in path.steps"
            :key="step.label"
            class="grid grid-cols-[1.75rem_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1.5 px-4 py-2 text-sm sm:grid-cols-[1.75rem_minmax(0,16rem)_minmax(0,1fr)_7rem]"
          >
            <span
              v-if="step.n !== null"
              class="flex size-6 items-center justify-center rounded-full border text-xs font-semibold tabular-nums"
              :class="step.goal ? 'border-cyan-400 text-cyan-500' : 'border-sidebar text-muted-foreground'"
            >
              {{ step.n }}
            </span>
            <span v-else class="ml-3 h-4 w-3 rounded-bl border-b border-l border-sidebar" />

            <span class="min-w-0 truncate" :class="step.sub ? 'text-muted-foreground' : 'font-medium'">{{ step.label }}</span>

            <div class="col-span-2 col-start-2 row-start-2 h-2.5 rounded-full bg-card sm:col-span-1 sm:col-start-3 sm:row-start-1">
              <div
                class="h-2.5 rounded-full"
                :class="step.sub ? 'bg-cyan-400/35' : step.goal ? 'bg-cyan-400' : 'bg-cyan-400/75'"
                :style="{ width: width(step.count, path.total) }"
                :title="`${step.count} of ${path.total}`"
              />
            </div>

            <span class="col-start-3 row-start-1 flex items-baseline justify-end gap-2 tabular-nums sm:col-start-4">
              <span class="font-semibold">{{ step.count }}</span>
              <span class="w-10 text-right text-xs text-muted-foreground">{{ percent(step.count, path.total) }}</span>
              <span
                class="hidden w-8 text-right text-xs text-red-500/80 sm:inline"
                :title="step.lost > 0 ? `${step.lost} fewer than the numbered step before` : undefined"
              >
                {{ step.lost > 0 ? `-${step.lost}` : '' }}
              </span>
            </span>
          </div>
          <div v-if="path.key === 'dashboard' && dialog_cards.length > 0" class="flex flex-wrap items-center gap-2 px-4 pt-2 text-xs">
            <span class="text-muted-foreground">Picked in the dialog</span>
            <span
              v-for="item in dialog_cards"
              :key="item.slug"
              class="inline-flex items-center gap-1.5 rounded-full border border-sidebar px-2.5 py-1"
            >
              <span class="font-semibold tabular-nums">{{ item.count }}</span>
              {{ productName(item.slug) }}
            </span>
          </div>
          <div v-if="path.key === 'install' && came_for.length > 0" class="flex flex-wrap items-center gap-2 px-4 pt-2 text-xs">
            <span class="text-muted-foreground">Came for</span>
            <span
              v-for="item in came_for"
              :key="item.slug ?? 'unknown'"
              class="inline-flex items-center gap-1.5 rounded-full border border-sidebar px-2.5 py-1"
            >
              <span class="font-semibold tabular-nums">{{ item.count }}</span>
              {{ productName(item.slug) ?? 'not recorded' }}
            </span>
          </div>
        </div>
        <div class="flex flex-col gap-2 px-4 py-3 text-xs text-muted-foreground">
          <p>
            The welcome dialog lets people pick a product since {{ day(picker_since) }}. A pick opens the install page right away, so the products
            page and a product page are steps people can skip, not steps where they left. Picks and closing the dialog are recorded from that day on.
            Before it, the dialog only had a button to all products.
          </p>
          <p v-if="unknownCount > 0">
            {{ unknownCount }} more signed up without leaving a trace of how they came in. They count in the totals on top, not in either group.
          </p>
          <p>
            The page someone was heading to is recorded from December 30th 2026 on. Before that it is worked out from what they did first. Deleted
            accounts are counted from December 13th 2026 on, without their banner clicks or whether they got on stream.
          </p>
        </div>
      </section>

      <!-- Product installs -->
      <section id="installs" class="scroll-mt-4 rounded-lg border border-sidebar">
        <header class="flex flex-col gap-3 border-b border-sidebar px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="font-semibold">Product installs</h2>
            <p class="text-xs text-muted-foreground">Every install in this window, not just an account's first, and where it stands now</p>
          </div>
          <div class="flex flex-wrap gap-2">
            <span
              v-for="item in installSummary"
              :key="item.state"
              class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs"
              :class="item.badge"
            >
              <component :is="item.icon" class="size-3.5" />
              <span class="font-semibold tabular-nums">{{ item.count }}</span>
              {{ item.label.toLowerCase() }}
            </span>
          </div>
        </header>

        <EmptyState v-if="installs.total === 0" message="Nothing was installed in this window." class="m-4" />

        <ul v-else class="divide-y divide-sidebar">
          <li
            v-for="install in installs.data"
            :key="install.id"
            class="grid grid-cols-1 gap-3 px-4 py-3 text-sm md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] md:items-center"
          >
            <div class="flex min-w-0 items-center gap-2.5">
              <img v-if="install.avatar" :src="install.avatar" alt="" class="size-8 shrink-0 rounded-full object-cover" />
              <span v-else class="size-8 shrink-0 rounded-full border border-sidebar" />
              <div class="min-w-0">
                <Link :href="route('admin.users.show', install.user_id)" class="block cursor-pointer truncate font-medium hover:underline">
                  {{ install.name }}
                </Link>
                <span class="block truncate text-xs text-muted-foreground">{{ productName(install.product_slug) }}</span>
              </div>
            </div>

            <!-- Installed, on stream, uninstalled: three stops on one line -->
            <ol class="flex min-w-0 items-center text-xs">
              <li class="flex shrink-0 items-center gap-1.5" :title="formatDateTime(install.installed_at)">
                <span class="size-2.5 rounded-full bg-foreground/70" />
                <span>Installed</span>
                <span class="text-muted-foreground">{{ formatDateTime(install.installed_at) }}</span>
              </li>

              <li class="mx-2 h-px max-w-24 min-w-4 flex-1" :class="install.first_loaded_at !== null ? 'bg-cyan-400/70' : 'bg-sidebar'" />
              <li
                class="flex shrink-0 items-center gap-1.5"
                :title="install.first_loaded_at !== null ? formatDateTime(install.first_loaded_at) : 'No overlay link has shown it yet'"
              >
                <span class="size-2.5 rounded-full" :class="install.first_loaded_at !== null ? 'bg-cyan-400' : 'border border-muted-foreground/50'" />
                <span :class="install.first_loaded_at !== null ? '' : 'text-muted-foreground'">On stream</span>
                <span v-if="install.first_loaded_at !== null" class="text-muted-foreground">{{
                  since(install.installed_at, install.first_loaded_at)
                }}</span>
              </li>

              <template v-if="install.state === 'uninstalled'">
                <li class="mx-2 h-px max-w-24 min-w-4 flex-1 bg-red-400/60" />
                <li
                  class="flex shrink-0 items-center gap-1.5"
                  :title="install.uninstalled_at !== null ? formatDateTime(install.uninstalled_at) : 'Uninstalled before this was recorded'"
                >
                  <span class="size-2.5 rounded-full bg-red-400" />
                  <span>Uninstalled</span>
                  <span class="text-muted-foreground">{{
                    install.uninstalled_at !== null ? since(install.installed_at, install.uninstalled_at) : 'date unknown'
                  }}</span>
                </li>
              </template>
            </ol>

            <div class="flex flex-col items-start gap-1 md:items-end">
              <span
                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-medium"
                :class="installStates[install.state].badge"
              >
                <component :is="installStates[install.state].icon" class="size-3.5" />
                {{ installStates[install.state].label }}
              </span>
              <span v-if="brokenReason(install)" class="text-xs text-muted-foreground">{{ brokenReason(install) }}</span>
            </div>
          </li>
        </ul>

        <div v-if="installs.last_page > 1" class="border-t border-sidebar px-4 py-3">
          <Pagination
            :links="installs.links"
            :from="installs.from ?? 0"
            :to="installs.to ?? 0"
            :total="installs.total"
            page-name="installs_page"
            anchor="installs"
          />
        </div>
      </section>

      <!-- Signups -->
      <section id="signups" class="flex scroll-mt-4 flex-col gap-3">
        <h2 class="font-semibold">Signups</h2>
        <p v-if="totals.deleted > 0" class="text-sm text-muted-foreground">
          The {{ totals.deleted }} deleted accounts are not in this list. What they did is on
          <Link :href="route('admin.void-users.index', { include_deleted: 1 })" class="cursor-pointer underline">Void users</Link>.
        </p>
        <p v-if="limited" class="text-sm text-muted-foreground">Showing the newest {{ rows.total }} accounts only.</p>

        <!-- Card view (< lg) -->
        <div class="space-y-2 lg:hidden">
          <EmptyState v-if="rows.total === 0" message="Nobody signed up in this window." />
          <div v-for="row in rows.data" :key="`card-${row.id}`" class="rounded-lg border border-sidebar p-3 text-sm">
            <div class="flex items-center justify-between gap-2">
              <Link :href="route('admin.users.show', row.id)" class="flex min-w-0 cursor-pointer items-center gap-2 font-medium hover:underline">
                <img v-if="row.avatar" :src="row.avatar" alt="" class="size-6 shrink-0 rounded-full object-cover" />
                <span class="truncate">{{ row.name }}</span>
              </Link>
              <span class="shrink-0 rounded-full border px-2 py-0.5 text-xs font-medium" :class="toneClass[status(row).tone]">{{
                status(row).label
              }}</span>
            </div>
            <div class="mt-2.5 flex gap-1" :title="'Dialog, products page, product page, installed, on stream. An outline is a step they skipped.'">
              <span
                v-for="(state, i) in journey(row)"
                :key="i"
                class="h-1.5 flex-1 rounded-full"
                :class="
                  state === 'reached' ? (i === 4 ? 'bg-cyan-400' : 'bg-cyan-400/60') : state === 'skipped' ? 'border border-cyan-400/60' : 'bg-card'
                "
              />
            </div>
            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
              <span>Signed up {{ formatDateTime(row.signed_up_at) }}{{ entrance(row) ? `, ${entrance(row)}` : '' }}</span>
              <span v-if="dialogChoice(row)">Dialog: {{ dialogChoice(row) }}</span>
              <span v-if="row.listing_at !== null">Products {{ after(row, row.listing_at) }} {{ sourceLabel(row.listing_from) }}</span>
              <span v-if="row.product_slug">Opened {{ productName(row.product_slug) }}</span>
              <span v-if="row.installed_at !== null">Installed {{ productName(row.installed_slug) ?? '' }} {{ after(row, row.installed_at) }}</span>
              <span v-if="row.on_stream_at !== null">On stream {{ after(row, row.on_stream_at) }}</span>
            </div>
          </div>
        </div>

        <!-- Table (>= lg) -->
        <div class="hidden overflow-x-auto rounded-lg border border-sidebar lg:block">
          <table class="w-full text-sm">
            <thead class="bg-card text-left text-xs tracking-wide text-muted-foreground uppercase">
              <tr>
                <th class="px-3 py-2.5 font-medium">Account</th>
                <th class="px-3 py-2.5 font-medium">Signed up</th>
                <th class="px-3 py-2.5 font-medium">Dialog</th>
                <th class="px-3 py-2.5 font-medium">Products page</th>
                <th class="px-3 py-2.5 font-medium">Banner</th>
                <th class="px-3 py-2.5 font-medium">Product page</th>
                <th class="px-3 py-2.5 font-medium">Installed</th>
                <th class="px-3 py-2.5 font-medium">On stream</th>
                <th class="px-3 py-2.5 text-right font-medium">Now</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows.data" :key="row.id" class="border-t border-sidebar hover:bg-card/50">
                <td class="px-3 py-2.5">
                  <Link :href="route('admin.users.show', row.id)" class="flex cursor-pointer items-center gap-2 font-medium hover:underline">
                    <img v-if="row.avatar" :src="row.avatar" alt="" class="size-6 shrink-0 rounded-full object-cover" />
                    {{ row.name }}
                  </Link>
                </td>
                <td class="px-3 py-2.5 text-xs whitespace-nowrap text-muted-foreground">
                  {{ formatDateTime(row.signed_up_at) }}
                  <span v-if="entrance(row)" class="block text-foreground">{{ entrance(row) }}</span>
                </td>
                <td
                  v-for="(cell, i) in [
                    { at: row.welcomed_at, note: dialogChoice(row), state: optionalStep(row, row.welcomed_at) },
                    { at: row.listing_at, note: sourceLabel(row.listing_from), state: optionalStep(row, row.listing_at) },
                    { at: row.banner_at, note: null, state: null },
                    { at: row.product_at, note: productName(row.product_slug), state: optionalStep(row, row.product_at) },
                    { at: row.installed_at, note: productName(row.installed_slug), state: null },
                  ]"
                  :key="i"
                  class="px-3 py-2.5 text-xs"
                >
                  <span v-if="cell.state === 'skipped'" class="text-muted-foreground">skipped</span>
                  <span
                    v-else
                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                    :title="cell.at !== null ? formatDateTime(cell.at) : undefined"
                  >
                    <span class="size-2 shrink-0 rounded-full" :class="cell.at !== null ? 'bg-cyan-400/70' : 'border border-muted-foreground/40'" />
                    <template v-if="cell.at !== null">
                      {{ after(row, cell.at) }}
                      <span v-if="cell.note" class="text-muted-foreground">{{ cell.note }}</span>
                    </template>
                  </span>
                </td>
                <td class="px-3 py-2.5 text-xs">
                  <span
                    class="inline-flex items-center gap-1.5 whitespace-nowrap"
                    :title="row.on_stream_at !== null ? formatDateTime(row.on_stream_at) : undefined"
                  >
                    <span
                      class="size-2 shrink-0 rounded-full"
                      :class="row.on_stream_at !== null ? 'bg-cyan-400' : 'border border-muted-foreground/40'"
                    />
                    <template v-if="row.on_stream_at !== null">{{ after(row, row.on_stream_at) }}</template>
                  </span>
                </td>
                <td class="px-3 py-2.5 text-right">
                  <span class="rounded-full border px-2 py-0.5 text-xs font-medium whitespace-nowrap" :class="toneClass[status(row).tone]">{{
                    status(row).label
                  }}</span>
                </td>
              </tr>
              <EmptyState v-if="rows.total === 0" :colspan="9" message="Nobody signed up in this window." />
            </tbody>
          </table>
        </div>

        <Pagination v-if="rows.last_page > 1" :links="rows.links" :from="rows.from ?? 0" :to="rows.to ?? 0" :total="rows.total" anchor="signups" />
      </section>
    </div>
  </AppLayout>
</template>
