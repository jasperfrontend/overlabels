<script setup lang="ts">
import { Link, usePage, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { AppPageProps } from '@/types';

const page = usePage<AppPageProps>();
const impersonating = computed(() => page.props.impersonating);

function stopImpersonating() {
  router.post(route('admin.impersonate.stop'));
}
</script>

<template>
  <div v-if="impersonating" class="flex items-center justify-between bg-yellow-400 px-4 py-2 text-sm font-medium text-yellow-900">
    <span>
      You are impersonating <strong>{{ impersonating?.target_name }}</strong
      >. Actions you take affect their account.
      <template v-if="impersonating?.pending_notice">
        This account has a removal notice it has not acknowledged, so the app is blocked for them.
        <Link :href="route('notices.show', { id: impersonating.pending_notice })" class="underline">Read the notice</Link>.
      </template>
    </span>
    <button
      @click="stopImpersonating"
      class="ml-4 rounded border border-yellow-700 bg-yellow-300 px-3 py-1 text-xs font-semibold hover:bg-yellow-200"
    >
      Stop impersonating
    </button>
  </div>
</template>
