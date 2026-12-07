<script setup lang="ts">
/**
 * "Prune X older than [period]", with a confirm step, for the admin list pages
 * that can clear out old rows (events, tokens, access log). The route does the
 * deleting and the audit entry; this only asks and sends `period` plus `data`.
 */
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';

const props = defineProps<{
  /** Named route that takes a DELETE with `period`. */
  action: string;
  /** "Prune {label} older than" */
  label: string;
  periods: { value: string; label: string }[];
  /** The confirmation sentence for a period, e.g. "Delete all twitch events older than 90 days?" */
  confirmText: (period: string) => string;
  /** Extra fields sent with the DELETE. */
  data?: Record<string, string>;
  initial?: string;
}>();

const period = ref(props.initial ?? props.periods[0]?.value ?? '');
const confirming = ref(false);

watch(period, () => (confirming.value = false));

function prune(): void {
  router.delete(route(props.action), {
    data: { ...(props.data ?? {}), period: period.value },
    preserveScroll: true,
    onSuccess: () => (confirming.value = false),
  });
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2 border border-red-500/30 bg-red-500/5 px-3 py-2">
    <label for="admin-prune-period" class="text-sm text-muted-foreground">Prune {{ label }} older than</label>
    <select id="admin-prune-period" v-model="period" class="input-border h-9 w-auto flex-none cursor-pointer">
      <option v-for="p in periods" :key="p.value" :value="p.value">{{ p.label }}</option>
    </select>
    <button v-if="!confirming" type="button" class="btn btn-sm btn-danger" @click="confirming = true">Prune</button>
    <template v-else>
      <span class="text-sm font-medium text-red-600 dark:text-red-400">{{ confirmText(period) }}</span>
      <button type="button" class="btn btn-sm btn-danger" @click="prune">Yes, prune</button>
      <button type="button" class="btn btn-sm btn-cancel" @click="confirming = false">Cancel</button>
    </template>
  </div>
</template>
