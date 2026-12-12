<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import NotificationToneIcon from '@/components/notifications/NotificationToneIcon.vue';
import SettingSwitch from '@/components/SettingSwitch.vue';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Save } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

/**
 * Where each kind of notification goes (Part N, N5): kinds down the side,
 * destinations across the top. In-app is on for everything by default;
 * Discord starts off for everything, even once a webhook is saved. Removal and
 * ban notices in-app are locked on: they are the proof a notice was delivered.
 *
 * The webhook URL is never sent back to the page; it only learns whether one
 * is saved and whether Discord has said it is gone.
 */
interface KindRow {
  kind: string;
  label: string;
  tone: string;
  locked: string[];
  routes: Record<string, boolean>;
}

const props = defineProps<{
  kinds: KindRow[];
  destinations: string[];
  discord: { saved: boolean; failed_at: string | null };
}>();

const breadcrumbItems: BreadcrumbItem[] = [
  { title: 'Dashboard', href: '/dashboard' },
  { title: 'Notifications', href: '/settings/notifications' },
];

const DESTINATION_LABELS: Record<string, string> = { in_app: 'In Overlabels', discord: 'Discord' };
/** Kinds that carry the reasons for a removal or a ban: public in a Discord channel. */
const SENSITIVE = ['removal_notice', 'ban_notice'];

const routes = ref<Record<string, Record<string, boolean>>>({});
function load() {
  routes.value = Object.fromEntries(props.kinds.map((row) => [row.kind, { ...row.routes }]));
}
load();
watch(() => props.kinds, load);

const sensitiveToDiscord = computed(() => SENSITIVE.some((kind) => routes.value[kind]?.discord));

function isLocked(row: KindRow, destination: string): boolean {
  return row.locked.includes(destination);
}

function isUnavailable(destination: string): boolean {
  return destination === 'discord' && (!props.discord.saved || props.discord.failed_at !== null);
}

const saving = ref(false);
function saveRoutes() {
  saving.value = true;
  router.patch(route('settings.notifications.update'), { routes: routes.value }, { preserveScroll: true, onFinish: () => (saving.value = false) });
}

const url = ref('');
const errors = ref<Record<string, string>>({});
const busy = ref(false);

function webhookRequest(method: 'put' | 'delete' | 'post', name: string, data: Record<string, string> = {}) {
  busy.value = true;
  errors.value = {};
  router.visit(route(name), {
    method,
    data,
    preserveScroll: true,
    onSuccess: () => {
      if (method === 'put') url.value = '';
    },
    onError: (fieldErrors) => (errors.value = fieldErrors),
    onFinish: () => (busy.value = false),
  });
}

const failedOn = computed(() => (props.discord.failed_at ? new Date(props.discord.failed_at).toLocaleString() : ''));
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbItems">
    <Head title="Notification settings" />

    <SettingsLayout>
      <div class="space-y-8">
        <HeadingSmall title="Notifications" description="Choose where each kind of notification goes. Nothing is ever sent by email." />

        <section class="space-y-3">
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="text-left text-muted-foreground">
                  <th class="py-2 pr-4 font-medium">Kind</th>
                  <th v-for="destination in destinations" :key="destination" class="px-3 py-2 text-center font-medium">
                    {{ DESTINATION_LABELS[destination] ?? destination }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in kinds" :key="row.kind" class="border-t border-sidebar-border">
                  <td class="py-2 pr-4">
                    <span class="flex items-center gap-2 text-foreground">
                      <NotificationToneIcon :tone="row.tone" class="size-4 shrink-0" />
                      {{ row.label }}
                    </span>
                  </td>
                  <td v-for="destination in destinations" :key="destination" class="px-3 py-2 text-center">
                    <SettingSwitch
                      v-if="isLocked(row, destination)"
                      :model-value="true"
                      disabled
                      class="align-middle disabled:cursor-not-allowed disabled:opacity-60"
                      :label="`${row.label} in ${DESTINATION_LABELS[destination]}: always on`"
                      title="Always on: this is the proof the notice reached you"
                    />
                    <SettingSwitch
                      v-else
                      v-model="routes[row.kind][destination]"
                      class="align-middle disabled:cursor-not-allowed disabled:opacity-40"
                      :disabled="isUnavailable(destination)"
                      :label="`${row.label} to ${DESTINATION_LABELS[destination]}`"
                    />
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <p v-if="sensitiveToDiscord" class="text-sm text-orange-500">
            Removal and ban notices sent to Discord are visible to everyone who can read that Discord channel, reasons and all.
          </p>
          <p v-if="!discord.saved" class="text-sm text-muted-foreground">Save a Discord webhook below to send notifications there.</p>

          <button
            type="button"
            :disabled="saving"
            class="btn btn-primary cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
            @click="saveRoutes"
          >
            <Save class="mr-2 size-4" />
            {{ saving ? 'Saving...' : 'Save notification settings' }}
          </button>
        </section>

        <section class="space-y-3">
          <HeadingSmall
            title="Discord"
            description="Paste a webhook from your own Discord server. In Discord: channel settings, Integrations, Webhooks, New Webhook, Copy Webhook URL."
          />

          <p v-if="discord.failed_at" class="text-sm text-orange-500">
            On {{ failedOn }} Discord said this webhook no longer exists, so nothing is sent there. Save a new webhook URL to start again.
          </p>
          <p v-else-if="discord.saved" class="text-sm text-foreground">A webhook is saved. Only the kinds switched on above go there.</p>

          <div class="space-y-2">
            <Label for="discord-url">{{ discord.saved ? 'Replace the webhook URL' : 'Webhook URL' }}</Label>
            <input
              id="discord-url"
              v-model="url"
              type="url"
              autocomplete="off"
              placeholder="https://discord.com/api/webhooks/..."
              class="input-border w-full"
            />
            <p v-if="errors.url" class="text-sm text-destructive">{{ errors.url }}</p>
          </div>

          <div class="flex flex-wrap gap-2">
            <button
              type="button"
              class="btn btn-primary cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="busy || url.trim() === ''"
              @click="webhookRequest('put', 'settings.notifications.discord', { url })"
            >
              Save webhook
            </button>
            <template v-if="discord.saved">
              <button
                type="button"
                class="btn btn-secondary cursor-pointer disabled:opacity-60"
                :disabled="busy"
                @click="webhookRequest('post', 'settings.notifications.discord.test')"
              >
                Send a test
              </button>
              <button
                type="button"
                class="btn btn-ghost cursor-pointer disabled:opacity-60"
                :disabled="busy"
                @click="webhookRequest('delete', 'settings.notifications.discord.destroy')"
              >
                Remove webhook
              </button>
            </template>
          </div>
        </section>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
