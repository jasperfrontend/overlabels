<script setup lang="ts">
import NotificationToneIcon from '@/components/notifications/NotificationToneIcon.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AppPageProps, BreadcrumbItem } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * A removal or ban notice (DSA Art. 17, statement of reasons). A pending
 * removal notice blocks the app until its owner ticks the box; ticking it
 * acknowledges the notice and never waives an objection.
 *
 * WORDING PENDING (Jasper): the warning line and the outside redress line are
 * drafts from docs/private/in-app-notifications.md and carry a visible
 * "Draft wording" tag until he writes them.
 */
const props = defineProps<{
  notice: {
    id: string;
    kind: string;
    title: string;
    details: { action?: string; subject?: string; rule?: string; facts?: string; until?: string | null };
    created_at: string | null;
    acknowledged_at: string | null;
  };
  contact: { discord: string; email: string; issues: string };
}>();

const page = usePage<AppPageProps>();
const impersonating = computed(() => page.props.impersonating);

const isRemoval = computed(() => props.notice.kind === 'removal_notice');
const pending = computed(() => isRemoval.value && !props.notice.acknowledged_at);

const whatWeDid = computed(() => {
  const { action, subject } = props.notice.details;
  if (!action || !subject) return null;
  return `${action.charAt(0).toUpperCase()}${action.slice(1)} ${subject}`;
});

const sentOn = computed(() => (props.notice.created_at ? new Date(props.notice.created_at).toLocaleString() : ''));
const acknowledgedOn = computed(() => (props.notice.acknowledged_at ? new Date(props.notice.acknowledged_at).toLocaleString() : ''));

const form = useForm({ understood: false });

function submit() {
  form.post(route('notices.acknowledge', { id: props.notice.id }));
}

const breadcrumbs: BreadcrumbItem[] = [
  { title: 'Notifications', href: '/notifications' },
  { title: 'Notice', href: `/notices/${props.notice.id}` },
];
</script>

<template>
  <Head title="Notice" />
  <AppLayout :breadcrumbs="breadcrumbs">
    <div class="mx-auto w-full max-w-2xl p-4 md:py-10">
      <div class="border border-red-500/60 bg-sidebar p-5 md:p-8">
        <div class="flex items-start gap-3">
          <NotificationToneIcon tone="removal" class="mt-1 size-6" />
          <h1 class="text-xl font-semibold text-foreground md:text-2xl">{{ notice.title }}</h1>
        </div>
        <p class="mt-2 text-xs text-muted-foreground">Sent {{ sentOn }}</p>

        <dl class="mt-6 grid gap-4 text-sm md:grid-cols-[9rem_1fr]">
          <template v-if="whatWeDid">
            <dt class="font-semibold text-foreground">What we did</dt>
            <dd class="text-foreground">{{ whatWeDid }}</dd>
          </template>
          <dt class="font-semibold text-foreground">Why</dt>
          <dd class="text-foreground">{{ notice.details.rule }}</dd>
          <dt class="font-semibold text-foreground">The facts</dt>
          <dd class="whitespace-pre-line text-foreground">{{ notice.details.facts }}</dd>
        </dl>

        <p v-if="isRemoval" class="mt-6 text-sm font-semibold text-foreground">
          Doing this again will get your account banned. This is your final warning.
          <span class="ml-1 border border-dashed border-muted-foreground px-1 text-xs font-normal text-muted-foreground">Draft wording</span>
        </p>

        <div class="mt-6 border-t border-sidebar-border pt-4 text-sm text-foreground">
          <p class="font-semibold">Disagree?</p>
          <p class="mt-1">
            Tell us on
            <a :href="contact.discord" target="_blank" rel="noopener noreferrer" class="text-violet-400 hover:underline">Discord</a>, by email at
            <a :href="`mailto:${contact.email}`" class="text-violet-400 hover:underline">{{ contact.email }}</a
            >, or in a <a :href="contact.issues" target="_blank" rel="noopener noreferrer" class="text-violet-400 hover:underline">GitHub issue</a>.
          </p>
          <p class="mt-2 text-muted-foreground">
            You can also take this decision to a certified out-of-court dispute settlement body, or to the courts.
            <span class="ml-1 border border-dashed border-muted-foreground px-1 text-xs">Draft wording</span>
          </p>
        </div>

        <form v-if="pending" class="mt-6 border-t border-sidebar-border pt-4" @submit.prevent="submit">
          <p v-if="impersonating" class="mb-3 text-sm text-orange-500">
            Only {{ impersonating.target_name ?? 'the account owner' }} can acknowledge this notice.
          </p>
          <label class="flex cursor-pointer items-center gap-2 text-sm text-foreground">
            <input v-model="form.understood" type="checkbox" class="size-4 cursor-pointer" :disabled="!!impersonating" />
            I have read and understood this notice
          </label>
          <p v-if="form.errors.understood" class="mt-1 text-xs text-red-500">{{ form.errors.understood }}</p>
          <button type="submit" class="btn btn-primary mt-4 cursor-pointer" :disabled="!form.understood || form.processing || !!impersonating">
            Continue
          </button>
        </form>

        <p v-else-if="isRemoval" class="mt-6 border-t border-sidebar-border pt-4 text-xs text-muted-foreground">
          You acknowledged this notice on {{ acknowledgedOn }}.
        </p>
      </div>
    </div>
  </AppLayout>
</template>
