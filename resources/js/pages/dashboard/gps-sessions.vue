<script setup lang="ts">
import { computed, defineAsyncComponent, ref, toRef } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import Heading from '@/components/Heading.vue';
import RekaToast from '@/components/RekaToast.vue';
import Pagination from '@/components/Pagination.vue';
import FilterBar from '@/components/FilterBar.vue';
import FilterSearchInput from '@/components/FilterSearchInput.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import { useSearchFilters } from '@/composables/useSearchFilters';
import { Badge } from '@/components/ui/badge';
import { MapPin, Clock, Gauge, Mountain, Battery, Radio, Map, Trash2, ExternalLink } from '@lucide/vue';
import type { BreadcrumbItem } from '@/types';
import { useSessionDataFormatter } from '@/composables/useSessionDataFormatter';
import { useConfirm } from '@/composables/useConfirm';

const { confirm } = useConfirm();
const SessionMapInline = defineAsyncComponent(() => import('@/components/SessionMapInline.vue'));

interface GpsSession {
  session_id: string;
  started_at: string;
  ended_at: string;
  completed: boolean;
  ping_count: number;
  max_speed_ms: number | null;
  avg_speed_ms: number | null;
  min_altitude: number | null;
  max_altitude: number | null;
  battery_start: number | null;
  battery_end: number | null;
  distance_km: number;
}

interface Paginated<T> {
  data: T[];
  links: Array<{ url: string | null; label: string; active: boolean; page: number | null }>;
  from: number;
  to: number;
  total: number;
  last_page: number;
}

interface FiltersShape {
  search?: string;
  from?: string;
  to?: string;
  sort?: string;
}

const props = defineProps<{
  sessions: Paginated<GpsSession>;
  filters?: FiltersShape;
  place: { label: string; radius_km: number } | null;
  speedUnit: string;
  mapSharingEnabled: boolean;
  mapSlug: string;
}>();

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Dashboard', href: '/dashboard' },
  { title: 'GPS Sessions', href: '/dashboard/gps-sessions' },
];

const { userLocale, formatDate, formatTime, formatDuration, formatSpeed, formatAltitude, formatDistance, batteryDelta, batteryColor } =
  useSessionDataFormatter({ speedUnit: toRef(props, 'speedUnit') });

function normalizeFilters(input?: FiltersShape) {
  return {
    search: input?.search || '',
    from: input?.from || '',
    to: input?.to || '',
    sort: input?.sort || 'newest',
  };
}

function buildQuery(): Record<string, string> {
  const params: Record<string, string> = {};
  if (filters.value.search) params.search = filters.value.search;
  if (filters.value.from) params.from = filters.value.from;
  if (filters.value.to) params.to = filters.value.to;
  if (filters.value.sort !== 'newest') params.sort = filters.value.sort;
  return params;
}

const { filters, applyFilter, debounceSearch } = useSearchFilters({
  serverFilters: () => props.filters,
  normalize: normalizeFilters,
  apply: () => router.get(route('dashboard.gps-sessions'), buildQuery(), { preserveState: true, preserveScroll: true }),
  debounceMs: 500,
});

const sortOptions = [
  { value: 'newest', label: 'Newest first' },
  { value: 'oldest', label: 'Oldest first' },
  { value: 'distance', label: 'Longest distance' },
  { value: 'duration', label: 'Longest duration' },
];

const sessionList = computed(() => props.sessions.data);
// Any filter in the URL. With none, an empty list means the account has no
// sessions at all, and the page explains the app instead of the filters.
const filtering = computed(() => Boolean(props.filters?.search || props.filters?.from || props.filters?.to));

function clearFilters() {
  debounceSearch.cancel();
  filters.value = normalizeFilters({ sort: filters.value.sort });
  applyFilter();
}

const speedLabel = computed(() => (props.speedUnit === 'mph' ? 'mph' : 'km/h'));
const toastMessage = ref<string | null>(null);
const toastType = ref<'info' | 'success' | 'warning' | 'error'>('info');
const deleting = ref<string | null>(null);

async function deleteSession(sessionId: string) {
  if (!(await confirm({ message: 'Delete this session and all its GPS data? This cannot be undone.', confirmLabel: 'Delete' }))) return;
  deleting.value = sessionId;
  try {
    const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch(`/dashboard/gps-sessions/${sessionId}`, {
      method: 'DELETE',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrfToken },
      credentials: 'same-origin',
    });
    const data = await res.json();
    if (res.ok) {
      toastMessage.value = `Session deleted (${data.deleted} events removed).`;
      toastType.value = 'success';
      router.reload({ only: ['sessions'] });
    } else {
      toastMessage.value = data.error ?? 'Failed to delete session.';
      toastType.value = 'error';
    }
  } catch {
    toastMessage.value = 'Failed to delete session.';
    toastType.value = 'error';
  } finally {
    deleting.value = null;
  }
}

const expandedSessions = ref<Set<string>>(new Set());

function toggleMap(sessionId: string) {
  if (expandedSessions.value.has(sessionId)) {
    expandedSessions.value.delete(sessionId);
  } else {
    expandedSessions.value.add(sessionId);
  }
  // Force reactivity
  expandedSessions.value = new Set(expandedSessions.value);
}
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbs">
    <Head title="GPS Sessions" />

    <div class="flex h-full flex-1 flex-col gap-6 p-4">
      <div class="flex items-center gap-3">
        <MapPin class="h-6 w-6" />
        <Heading title="GPS Sessions" />
      </div>

      <template v-if="sessions.total > 0 || filtering">
        <FilterBar>
          <FilterSearchInput
            v-model="filters.search"
            label="Search place"
            placeholder="Full town or city name, e.g. Amsterdam"
            @search="debounceSearch"
          />
          <div class="flex flex-col gap-1">
            <label for="filter-from">From</label>
            <input id="filter-from" v-model="filters.from" type="date" class="input-border h-10 w-full" @change="applyFilter" />
          </div>
          <div class="flex flex-col gap-1">
            <label for="filter-to">To</label>
            <input id="filter-to" v-model="filters.to" type="date" class="input-border h-10 w-full" @change="applyFilter" />
          </div>
          <FilterSelect v-model="filters.sort" label="Order" select-id="filter-sort" :options="sortOptions" @change="applyFilter" />
        </FilterBar>

        <p v-if="place" class="-mt-3 text-sm text-foreground">
          Sessions that came within {{ place.radius_km }} km of <span class="font-medium">{{ place.label }}</span
          >. Place data by <a href="https://www.geonames.org/" target="_blank" rel="noopener" class="underline">GeoNames</a> (CC BY 4.0).
        </p>
        <p v-else-if="props.filters?.search" class="-mt-3 text-sm text-foreground">
          No town or city called "{{ props.filters.search }}" found. Search is by town or city name.
        </p>

        <div v-if="sessions.total === 0" class="flex flex-col items-center gap-3 border border-sidebar-border bg-card p-8 text-sm text-foreground">
          <p>No sessions match these filters.</p>
          <button type="button" class="btn btn-secondary btn-sm" @click="clearFilters">Clear filters</button>
        </div>
      </template>

      <div v-if="sessions.total === 0 && !filtering" class="flex max-w-2xl flex-col gap-2 text-sm text-foreground">
        <p>No GPS sessions yet. Connect the Overlabels GPS app and start tracking to see your sessions here.</p>
        <h3 class="mt-4 text-xl font-bold">How to connect the app</h3>
        <ul>
          <li>Step 1: you can't yet.</li>
        </ul>

        <h3 class="mt-4 text-xl font-bold">Why? What's wrong?</h3>
        <p>
          The app is great, it's stable and works well. It's pretty efficient on your battery and has all kinds of stuff built in to keep your map
          logging as efficient and perfect as we possibly can. But&hellip;
        </p>
        <p>
          I can't submit the app to the Google Play Store without either verifying my business through a US-based third party or have my full home
          address leaked on the app page in the Play Store - And neither of those two things are going to happen anytime soon.
        </p>
        <p>So yeah, you're out of luck until Google changes their store policies - which they won't.</p>
      </div>

      <div class="space-y-4" data-tab-start>
        <div v-for="session in sessionList" :key="session.session_id" class="space-y-3 border border-sidebar-border bg-card p-4">
          <!-- Header: date + status -->
          <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-2">
              <span class="font-medium text-foreground">{{ formatDate(session.started_at) }}</span>
              <span class="text-sm text-foreground">{{ formatTime(session.started_at) }}</span>
              <span class="text-sm text-foreground">-</span>
              <span class="text-sm text-foreground">{{ formatTime(session.ended_at) }}</span>
            </div>
            <div class="flex items-center gap-2">
              <Badge v-if="session.completed" variant="default" class="bg-green-400 hover:bg-green-400 dark:bg-green-700 dark:hover:bg-green-700"
                >Completed</Badge
              >
              <Badge v-else variant="secondary" class="bg-amber-400 text-primary-foreground hover:bg-amber-400">In progress</Badge>
            </div>
          </div>

          <!-- Stats grid -->
          <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <!-- Duration -->
            <div class="space-y-1">
              <div class="flex items-center gap-1.5 text-xs text-foreground"><Clock class="h-3 w-3" /> Duration</div>
              <p class="text-sm font-medium text-foreground">{{ formatDuration(session.started_at, session.ended_at) }}</p>
            </div>

            <!-- Distance -->
            <div class="space-y-1">
              <div class="flex items-center gap-1.5 text-xs text-foreground"><MapPin class="h-3 w-3" /> Distance</div>
              <p class="text-sm font-medium text-foreground">{{ formatDistance(session.distance_km) }}</p>
            </div>

            <!-- Speed -->
            <div class="space-y-1">
              <div class="flex items-center gap-1.5 text-xs text-foreground"><Gauge class="h-3 w-3" /> Speed</div>
              <p class="text-sm font-medium text-foreground">
                <span class="text-xs text-foreground">avg</span> {{ formatSpeed(session.avg_speed_ms) }}
                <span class="ml-1 text-xs text-foreground">max</span> {{ formatSpeed(session.max_speed_ms) }}
                <span class="ml-0.5 text-xs text-foreground">{{ speedLabel }}</span>
              </p>
            </div>

            <!-- Elevation -->
            <div class="space-y-1">
              <div class="flex items-center gap-1.5 text-xs text-foreground"><Mountain class="h-3 w-3" /> Elevation</div>
              <p class="text-sm font-medium text-foreground">
                {{ formatAltitude(session.min_altitude) }}
                <span v-if="session.min_altitude !== session.max_altitude" class="mx-0.5 text-xs text-foreground">-</span>
                <span v-if="session.min_altitude !== session.max_altitude">{{ formatAltitude(session.max_altitude) }}</span>
              </p>
            </div>

            <!-- Battery -->
            <div class="space-y-1">
              <div class="flex items-center gap-1.5 text-xs text-foreground"><Battery class="h-3 w-3" /> Battery</div>
              <p v-if="session.battery_start !== null" class="text-sm font-medium">
                <span :class="batteryColor(session.battery_start)">{{ session.battery_start }}%</span>
                <span class="mx-1 text-foreground">&rarr;</span>
                <span :class="batteryColor(session.battery_end)">{{ session.battery_end }}%</span>
                <span class="ml-1 text-xs text-foreground">({{ batteryDelta(session.battery_start, session.battery_end) }})</span>
              </p>
              <p v-else class="text-sm text-foreground">-</p>
            </div>

            <!-- Pings -->
            <div class="space-y-1">
              <div class="flex items-center gap-1.5 text-xs text-foreground"><Radio class="h-3 w-3" /> Pings</div>
              <p class="text-sm font-medium text-foreground">{{ session.ping_count.toLocaleString(userLocale) }}</p>
            </div>
          </div>

          <!-- Actions -->
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn btn-secondary btn-sm" @click="toggleMap(session.session_id)">
              <Map class="h-3.5 w-3.5" />
              {{ expandedSessions.has(session.session_id) ? 'Hide map' : 'View map' }}
            </button>
            <a
              v-if="mapSharingEnabled"
              :href="`/map/${mapSlug}/${session.session_id}`"
              target="_blank"
              rel="noopener"
              class="btn btn-chill btn-sm"
              title="Open this session on the public full-view map in a new tab"
            >
              <ExternalLink class="h-3.5 w-3.5" />
              Open full view
            </a>
            <button
              type="button"
              class="btn btn-danger btn-sm"
              :disabled="deleting === session.session_id"
              @click="deleteSession(session.session_id)"
            >
              <Trash2 class="h-3.5 w-3.5" />
              {{ deleting === session.session_id ? 'Deleting...' : 'Delete' }}
            </button>
          </div>

          <!-- Inline map -->
          <SessionMapInline v-if="expandedSessions.has(session.session_id)" :session-id="session.session_id" />
        </div>
      </div>

      <Pagination v-if="sessions.last_page > 1" :links="sessions.links" :from="sessions.from" :to="sessions.to" :total="sessions.total" />
    </div>

    <RekaToast v-if="toastMessage" :message="toastMessage" :type="toastType" @dismiss="toastMessage = null" />
  </AppLayout>
</template>
