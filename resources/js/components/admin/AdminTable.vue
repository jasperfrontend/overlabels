<script setup lang="ts" generic="T extends { id: number | string }">
/**
 * The one admin list: filter bar, sortable table, phone cards and pagination,
 * all drawn from the column description App\Support\AdminTable sends. Search,
 * filters and sorting run on the server, so they reach every row, not only the
 * page on screen. Allowed as the third list component next to CollectionList
 * and GroupedCollection, for admin only (docs/private/archive/admin-lists-milestones.md).
 *
 * Slots, for what a description cannot say:
 * - `cell-<key>` ({ row, value }): a custom cell, used in the table and on the card
 * - `actions` ({ row }): per-row actions, last column on desktop, top right on a card
 * - `toolbar`: above the table (prune buttons, forms, stats)
 *
 * The page's props must be named `rows` and `table`: a filter change reloads only those.
 */
import { computed, useSlots } from 'vue';
import { router } from '@inertiajs/vue3';
import { Check, ChevronDown, ChevronUp, ChevronsUpDown } from '@lucide/vue';
import FilterBar from '@/components/FilterBar.vue';
import FilterSearchInput from '@/components/FilterSearchInput.vue';
import FilterSelect from '@/components/FilterSelect.vue';
import SettingSwitch from '@/components/SettingSwitch.vue';
import Pagination from '@/components/Pagination.vue';
import EmptyState from '@/components/EmptyState.vue';
import { useSearchFilters } from '@/composables/useSearchFilters';
import { useDateTimeFormat } from '@/composables/useDateTimeFormat';
import type { AdminColumn, AdminPaginator, AdminTableSpec, SortDirection } from '@/types/adminTable';

const props = withDefaults(
  defineProps<{
    table: AdminTableSpec;
    rows: AdminPaginator<T>;
    /** Shown when the list is empty with no filter on. */
    emptyMessage?: string;
    rowClass?: (row: T) => string | Record<string, boolean> | undefined;
  }>(),
  { emptyMessage: 'Nothing here yet.', rowClass: undefined },
);

const { formatDateTime } = useDateTimeFormat();

interface TableState {
  search: string;
  /** '' = the page's default order. */
  sort: string;
  dir: SortDirection;
  filters: Record<string, string>;
  toggles: Record<string, boolean>;
  ranges: Record<string, { from: string; to: string }>;
}

function normalize(spec?: AdminTableSpec): TableState {
  const s = spec?.state;
  return {
    search: s?.search ?? '',
    sort: s?.sort ?? '',
    dir: s?.dir ?? 'desc',
    filters: { ...(s?.filters ?? {}) },
    toggles: { ...(s?.toggles ?? {}) },
    ranges: Object.fromEntries((spec?.ranges ?? []).map((r) => [r.key, { from: s?.ranges?.[r.key]?.from ?? '', to: s?.ranges?.[r.key]?.to ?? '' }])),
  };
}

function filterDefault(key: string): string {
  return props.table.filters.find((f) => f.key === key)?.default ?? '';
}

function query(): Record<string, string> {
  const q: Record<string, string> = { ...props.table.keep };
  const s = state.value;
  if (s.search) q.search = s.search;
  if (s.sort) {
    q.sort = s.sort;
    q.dir = s.dir;
  }
  // A filter on its default stays out of the URL, like the default sort.
  for (const [key, value] of Object.entries(s.filters)) if (value && value !== filterDefault(key)) q[key] = value;
  for (const [key, on] of Object.entries(s.toggles)) if (on) q[key] = '1';
  for (const [key, range] of Object.entries(s.ranges)) {
    if (range.from) q[`${key}_from`] = range.from;
    if (range.to) q[`${key}_to`] = range.to;
  }
  return q;
}

// No page in the query: a new search, filter or sort starts at page 1.
function apply(): void {
  router.get(props.table.url, query(), { preserveState: true, preserveScroll: true, replace: true, only: ['rows', 'table'] });
}

const {
  filters: state,
  applyFilter,
  debounceSearch,
} = useSearchFilters<TableState, AdminTableSpec>({
  serverFilters: () => props.table,
  normalize,
  apply,
});

const filtering = computed(
  () =>
    state.value.search !== '' ||
    Object.entries(state.value.filters).some(([key, v]) => v !== filterDefault(key)) ||
    Object.values(state.value.toggles).some((on) => on) ||
    Object.values(state.value.ranges).some((r) => r.from !== '' || r.to !== ''),
);

/* ------------------------------ Sorting ------------------------------ */

function flip(dir: SortDirection): SortDirection {
  return dir === 'asc' ? 'desc' : 'asc';
}

// First click sorts in the column's natural direction, the second flips it,
// the third goes back to the page's default order.
function sortBy(column: AdminColumn): void {
  if (!column.sortable) return;
  if (state.value.sort !== column.key) {
    state.value.sort = column.key;
    state.value.dir = column.first_dir;
  } else if (state.value.dir === column.first_dir) {
    state.value.dir = flip(column.first_dir);
  } else {
    state.value.sort = '';
  }
  applyFilter();
}

function ariaSort(column: AdminColumn): 'ascending' | 'descending' | 'none' | undefined {
  if (!column.sortable) return undefined;
  if (state.value.sort !== column.key) return 'none';
  return state.value.dir === 'asc' ? 'ascending' : 'descending';
}

function directionLabel(column: AdminColumn, dir: SortDirection): string {
  const words: Record<AdminColumn['type'], [string, string]> = {
    number: ['low to high', 'high to low'],
    date: ['oldest first', 'newest first'],
    boolean: ['no first', 'yes first'],
    text: ['A to Z', 'Z to A'],
    user: ['A to Z', 'Z to A'],
    choice: ['A to Z', 'Z to A'],
  };
  return `${column.label}, ${words[column.type][dir === 'asc' ? 0 : 1]}`;
}

// Phones have no header row to click, so the cards sort from a select.
const hasFields = computed(
  () => props.table.search.enabled || props.table.filters.length > 0 || props.table.toggles.length > 0 || props.table.ranges.length > 0,
);

const sortOptions = computed(() => [
  { value: '', label: 'Default order' },
  ...props.table.columns
    .filter((c) => c.sortable)
    .flatMap((c) => [c.first_dir, flip(c.first_dir)].map((dir) => ({ value: `${c.key}:${dir}`, label: directionLabel(c, dir) }))),
]);

const sortChoice = computed({
  get: () => (state.value.sort ? `${state.value.sort}:${state.value.dir}` : ''),
  set: (value: string) => {
    const [key, dir] = value.split(':');
    state.value.sort = key ?? '';
    state.value.dir = dir === 'asc' ? 'asc' : 'desc';
  },
});

/* ------------------------------ Cells ------------------------------ */

function field(row: T, key: string): unknown {
  return (row as unknown as Record<string, unknown>)[key];
}

function value(row: T, column: AdminColumn): unknown {
  return column.type === 'user' ? field(row, `${column.key}_name`) : field(row, column.key);
}

/** A user column links to the account's admin page, while the account still exists. */
function userId(row: T, column: AdminColumn): number | null {
  const id = field(row, `${column.key}_id`);
  return column.type === 'user' && typeof id === 'number' && value(row, column) ? id : null;
}

/** Text for a cell with no slot. A missing value renders as nothing, never a dash. */
function display(row: T, column: AdminColumn): string {
  const v = value(row, column);
  if (v === null || v === undefined || v === '') return '';
  if (column.type === 'number' && typeof v === 'number') return v.toLocaleString();
  if (column.type === 'date') return formatDateTime(v as string, '');
  return String(v);
}

const titleColumn = computed(() => props.table.columns[0]);
const cardColumns = computed(() => props.table.columns.slice(1));
const slots = useSlots();
const colspan = computed(() => props.table.columns.length + (slots.actions ? 1 : 0));
</script>

<template>
  <div class="flex flex-col gap-4">
    <!-- With nothing to filter, the bar still carries the phone's Sort by, so it hides from lg up only. -->
    <FilterBar v-if="hasFields || sortOptions.length > 1" :class="{ 'lg:hidden': !hasFields }">
      <FilterSearchInput v-if="table.search.enabled" v-model="state.search" :placeholder="table.search.placeholder" @search="debounceSearch" />
      <FilterSelect
        v-for="filter in table.filters"
        :key="filter.key"
        v-model="state.filters[filter.key]"
        :label="filter.label"
        :select-id="`admin-filter-${filter.key}`"
        :options="[{ value: filter.all, label: `All` }, ...filter.options]"
        @change="applyFilter"
      />
      <div v-for="toggle in table.toggles" :key="toggle.key" class="flex flex-col gap-1">
        <label :for="`admin-toggle-${toggle.key}`">{{ toggle.label }}</label>
        <div class="flex h-10 items-center">
          <SettingSwitch
            :id="`admin-toggle-${toggle.key}`"
            :model-value="state.toggles[toggle.key] ?? false"
            @update:model-value="
              (on: boolean) => {
                state.toggles[toggle.key] = on;
                applyFilter();
              }
            "
          />
        </div>
      </div>
      <div v-for="range in table.ranges" :key="range.key" class="flex flex-col gap-1">
        <span :id="`admin-range-${range.key}`">{{ range.label }}</span>
        <div class="flex items-center gap-2">
          <input
            v-model="state.ranges[range.key].from"
            type="date"
            class="input-border h-10 min-w-0"
            :aria-label="`${range.label} from`"
            :max="state.ranges[range.key].to || undefined"
            @change="applyFilter"
          />
          <input
            v-model="state.ranges[range.key].to"
            type="date"
            class="input-border h-10 min-w-0"
            :aria-label="`${range.label} to`"
            :min="state.ranges[range.key].from || undefined"
            @change="applyFilter"
          />
        </div>
      </div>
      <FilterSelect
        v-if="sortOptions.length > 1"
        v-model="sortChoice"
        class="lg:hidden"
        label="Sort by"
        select-id="admin-sort"
        :options="sortOptions"
        @change="applyFilter"
      />
    </FilterBar>

    <slot name="toolbar" />

    <!-- Phones: one card per row, drawn from the same columns as the table -->
    <div class="space-y-2 lg:hidden">
      <EmptyState v-if="rows.data.length === 0" :message="filtering ? 'Nothing matches these filters.' : emptyMessage" />
      <div v-for="row in rows.data" :key="`card-${row.id}`" class="rounded border border-sidebar p-3 text-sm" :class="rowClass?.(row)">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0 font-medium">
            <slot :name="`cell-${titleColumn.key}`" :row="row" :value="value(row, titleColumn)"
              ><a
                v-if="userId(row, titleColumn) !== null"
                :href="route('admin.users.show', userId(row, titleColumn) as number)"
                class="hover:underline"
                >{{ display(row, titleColumn) }}</a
              ><template v-else>{{ display(row, titleColumn) }}</template></slot
            >
          </div>
          <div v-if="$slots.actions" class="shrink-0"><slot name="actions" :row="row" /></div>
        </div>
        <dl class="mt-2 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
          <template v-for="column in cardColumns" :key="column.key">
            <dt class="text-muted-foreground">{{ column.label }}</dt>
            <dd class="min-w-0">
              <slot :name="`cell-${column.key}`" :row="row" :value="value(row, column)">
                <Check v-if="column.type === 'boolean' && value(row, column)" class="size-4 text-green-400" />
                <a
                  v-else-if="userId(row, column) !== null"
                  :href="route('admin.users.show', userId(row, column) as number)"
                  class="hover:underline"
                  >{{ display(row, column) }}</a
                >
                <template v-else-if="column.type !== 'boolean'">{{ display(row, column) }}</template>
              </slot>
            </dd>
          </template>
        </dl>
      </div>
    </div>

    <!-- Wide screens: the table -->
    <div class="hidden overflow-x-auto rounded border border-sidebar lg:block">
      <table class="w-full text-sm">
        <thead class="bg-card text-left text-muted-foreground">
          <tr>
            <th
              v-for="column in table.columns"
              :key="column.key"
              class="px-3 py-2 font-medium"
              :aria-sort="ariaSort(column)"
              :title="column.hint ?? undefined"
            >
              <button
                v-if="column.sortable"
                type="button"
                class="inline-flex cursor-pointer items-center gap-1 hover:text-foreground"
                :class="{ 'text-foreground': state.sort === column.key }"
                @click="sortBy(column)"
              >
                {{ column.label }}
                <ChevronUp v-if="state.sort === column.key && state.dir === 'asc'" class="size-3.5" />
                <ChevronDown v-else-if="state.sort === column.key" class="size-3.5" />
                <ChevronsUpDown v-else class="size-3.5 opacity-40" />
              </button>
              <template v-else>{{ column.label }}</template>
            </th>
            <th v-if="$slots.actions" class="px-3 py-2"><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows.data" :key="row.id" class="border-t border-sidebar" :class="rowClass?.(row)">
            <td v-for="column in table.columns" :key="column.key" class="px-3 py-2" :class="{ 'tabular-nums': column.type === 'number' }">
              <slot :name="`cell-${column.key}`" :row="row" :value="value(row, column)">
                <Check v-if="column.type === 'boolean' && value(row, column)" class="size-5 text-green-400" />
                <a
                  v-else-if="userId(row, column) !== null"
                  :href="route('admin.users.show', userId(row, column) as number)"
                  class="hover:underline"
                  >{{ display(row, column) }}</a
                >
                <template v-else-if="column.type !== 'boolean'">{{ display(row, column) }}</template>
              </slot>
            </td>
            <td v-if="$slots.actions" class="px-3 py-2 text-right"><slot name="actions" :row="row" /></td>
          </tr>
          <EmptyState v-if="rows.data.length === 0" :colspan="colspan" :message="filtering ? 'Nothing matches these filters.' : emptyMessage" />
        </tbody>
      </table>
    </div>

    <Pagination v-if="rows.last_page > 1" :links="rows.links" :from="rows.from ?? 0" :to="rows.to ?? 0" :total="rows.total" />
  </div>
</template>
