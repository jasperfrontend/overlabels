<script setup lang="ts">
import { reactive, ref } from 'vue';
import { Head, usePage, router } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { type BreadcrumbItem, type ForeachCaps } from '@/types';
import type { AppPageProps } from '@/types';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { useConfirm } from '@/composables/useConfirm';
import { Save } from '@lucide/vue';

const { confirm } = useConfirm();
const breadcrumbItems: BreadcrumbItem[] = [
  {
    title: 'Dashboard',
    href: '/dashboard',
  },
  {
    title: 'Account settings',
    href: '/settings/account',
  },
];

const FOREACH_CAP_MAX = 50;
const FOREACH_CAP_DEFAULTS: ForeachCaps = {
  subscribers: 10,
  goals: 3,
  followers: 5,
  followed: 5,
  chat: 50,
  checkins: 50,
};

const page = usePage<AppPageProps>();
const locale = ref(page.props.auth.user.locale ?? 'en-US');
const foreachCaps = reactive<ForeachCaps>({
  ...FOREACH_CAP_DEFAULTS,
  ...(page.props.auth.user.foreach_caps ?? {}),
});
const showConfirmation = ref(false);
const confirmationTitle = ref('');
const foreachSaving = ref(false);
const foreachConfirmation = ref('');

const deleteInput = ref('');
const deleteSubmitting = ref(false);
const deleteError = ref('');
const DELETE_PHRASE = 'DELETE ACCOUNT';

async function submitDeleteAccount() {
  deleteError.value = '';
  if (deleteInput.value !== DELETE_PHRASE) {
    deleteError.value = `You must type ${DELETE_PHRASE} exactly to confirm.`;
    return;
  }
  if (
    !(await confirm({
      title: 'Last chance',
      message: 'This permanently deletes your account, all your overlays, access tokens, integrations, tags, and history. There is no undo.',
      confirmLabel: 'Delete my account',
    }))
  ) {
    return;
  }
  deleteSubmitting.value = true;
  router.delete(route('settings.account.destroy'), {
    data: { confirmation: deleteInput.value },
    preserveScroll: true,
    onError: (errors) => {
      deleteError.value = errors.confirmation ?? 'Account deletion failed. Please try again.';
      deleteSubmitting.value = false;
    },
  });
}

const LOCALES = [
  { value: 'en-US', label: 'English (US)' },
  { value: 'en-GB', label: 'English (UK)' },
  { value: 'nl-NL', label: 'Nederlands' },
  { value: 'nl-BE', label: 'Nederlands (België)' },
  { value: 'de-DE', label: 'Deutsch' },
  { value: 'fr-FR', label: 'Français' },
  { value: 'es-ES', label: 'Español' },
  { value: 'pt-BR', label: 'Português (Brasil)' },
  { value: 'ja-JP', label: 'Japanese' },
  { value: 'ko-KR', label: 'Korean' },
] as const;

function updateLocale(newLocale: string) {
  locale.value = newLocale;
  showConfirmation.value = false; // close any previous confirmation first
  try {
    router.patch(
      route('settings.locale'),
      { locale: newLocale },
      {
        preserveScroll: true,
      },
    );
  } catch (error) {
    showConfirmation.value = true;
    confirmationTitle.value = `Locale updated failed. Please try again. If the error: ${error} persists, log out and back in again.`;
  } finally {
    showConfirmation.value = true;
    confirmationTitle.value = `locale updated to ${newLocale}`;
    setTimeout(() => {
      showConfirmation.value = false;
    }, 5000);
  }
}

// Format examples based on current locale
function exampleNumber(): string {
  try {
    return new Intl.NumberFormat(locale.value).format(1234567.89);
  } catch {
    return '1,234,567.89';
  }
}

// A bare |currency prints a plain two-decimal number: the locale says how to
// write money, not which money arrived. The preview shows the pipe with a code,
// which is the form that gets a symbol and this locale's separators.
function exampleCurrency(): string {
  try {
    return new Intl.NumberFormat(locale.value, { style: 'currency', currency: 'EUR' }).format(42.5);
  } catch {
    return '€42.50';
  }
}

function exampleDate(): string {
  try {
    return new Intl.DateTimeFormat(locale.value, {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    }).format(new Date());
  } catch {
    return 'Apr 5, 2026';
  }
}

const FOREACH_CAP_FIELDS: { key: keyof ForeachCaps; label: string; hint: string }[] = [
  { key: 'subscribers', label: 'Subscribers', hint: 'Items available in [[[foreach:subscribers as s]]]' },
  { key: 'goals', label: 'Goals', hint: 'Items available in [[[foreach:goals as g]]]' },
  { key: 'followers', label: 'Followers', hint: 'Items available in [[[foreach:channel_followers as f]]]' },
  { key: 'followed', label: 'Followed channels', hint: 'Items available in [[[foreach:followed_channels as f]]]' },
  { key: 'chat', label: 'Chat messages', hint: 'Messages kept in [[[foreach:chat as msg]]]. Reload your overlay in OBS to apply.' },
  { key: 'checkins', label: 'Checkin pins', hint: 'Pins kept in [[[foreach:checkins as pin]]]. Reload your overlay in OBS to apply.' },
];

function clampCap(value: number | string): number {
  const n = typeof value === 'string' ? parseInt(value, 10) : value;
  if (!Number.isFinite(n)) return 1;
  return Math.max(1, Math.min(FOREACH_CAP_MAX, Math.trunc(n)));
}

function saveForeachCaps() {
  for (const field of FOREACH_CAP_FIELDS) {
    foreachCaps[field.key] = clampCap(foreachCaps[field.key]);
  }

  foreachSaving.value = true;
  foreachConfirmation.value = '';

  router.patch(
    route('settings.foreach-caps'),
    { ...foreachCaps },
    {
      preserveScroll: true,
      onSuccess: () => {
        foreachConfirmation.value = 'Foreach loop limits updated.';
        setTimeout(() => {
          foreachConfirmation.value = '';
        }, 5000);
      },
      onError: () => {
        foreachConfirmation.value = 'Saving failed. Values must be 1 to 50.';
      },
      onFinish: () => {
        foreachSaving.value = false;
      },
    },
  );
}
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbItems">
    <Head title="Account settings" />

    <SettingsLayout>
      <div class="space-y-6">
        <HeadingSmall title="Appearance" description="Theme controls for the Overlabels dashboard." />
        <AppearanceTabs />
      </div>

      <div class="space-y-6">
        <HeadingSmall title="Formatting locale" description="Controls how numbers, currencies, and dates are formatted in your overlays." />

        <div class="space-y-3">
          <select :value="locale" @change="updateLocale(($event.target as HTMLSelectElement).value)" class="input-border h-10 w-full max-w-xs">
            <option v-for="loc in LOCALES" :key="loc.value" :value="loc.value">
              {{ loc.label }}
            </option>
          </select>
          <div class="flex flex-wrap gap-x-6 gap-y-1 text-xs text-muted-foreground">
            <span
              >Number: <strong class="text-foreground">{{ exampleNumber() }}</strong></span
            >
            <span
              >Currency with |currency:EUR: <strong class="text-foreground">{{ exampleCurrency() }}</strong></span
            >
            <span
              >Date: <strong class="text-foreground">{{ exampleDate() }}</strong></span
            >
          </div>
        </div>
        <div v-if="showConfirmation" class="inline-flex w-auto items-center gap-2 p-1">
          <p class="text-sm text-green-600 dark:text-green-300">{{ confirmationTitle }}</p>
        </div>
      </div>

      <div class="space-y-6">
        <HeadingSmall
          title="Foreach loop limits"
          description="How many items each [[[foreach:...]]] loop expands to in your overlays. Hard maximum is 50 per loop."
        />

        <div class="grid max-w-xl gap-4 sm:grid-cols-2">
          <div v-for="field in FOREACH_CAP_FIELDS" :key="field.key" class="space-y-1">
            <label :for="`cap-${field.key}`" class="text-sm text-foreground">
              {{ field.label }}
            </label>
            <input
              :id="`cap-${field.key}`"
              v-model.number="foreachCaps[field.key]"
              type="number"
              min="1"
              :max="FOREACH_CAP_MAX"
              :placeholder="String(FOREACH_CAP_DEFAULTS[field.key])"
              class="input-border h-10 w-full px-3"
            />
            <p class="text-xs text-muted-foreground">{{ field.hint }}</p>
          </div>
        </div>

        <div class="flex items-center gap-3">
          <button
            type="button"
            :disabled="foreachSaving"
            class="btn btn-primary disabled:cursor-not-allowed disabled:opacity-50"
            @click="saveForeachCaps"
          >
            <Save class="mr-2 size-4" />
            {{ foreachSaving ? 'Saving...' : 'Save loop limits' }}
          </button>
          <p v-if="foreachConfirmation" class="text-sm text-green-600 dark:text-green-300">
            {{ foreachConfirmation }}
          </p>
        </div>
      </div>

      <div class="space-y-6 border border-destructive/40 bg-destructive/5 p-6">
        <HeadingSmall
          title="Delete your account"
          description="Permanently erases your account, every overlay you own, all access tokens, every integration, your tags, your bot commands, and your event history. This cannot be undone and your data cannot be restored."
        />

        <ul class="list-disc space-y-1 pl-5 text-sm text-foreground">
          <li>All your overlay templates and alert templates are deleted.</li>
          <li>All your access tokens stop working immediately and any OBS browser source using them goes blank.</li>
          <li>Ko-fi, Streamlabs, Fourthwall, Buy Me a Coffee, and other integrations are disconnected.</li>
          <li>Your bot commands, custom controls, custom tags, and stream history are erased.</li>
          <li>If you re-authenticate with Twitch later, you will start from scratch as a brand-new account.</li>
          <li>We cannot restore your old data once you have deleted your account, everything will be gone.</li>
          <li>
            You still have to manually disconnect Overlabels from your
            <a
              href="https://www.twitch.tv/settings/connections"
              target="_blank"
              rel="noopener noreferrer"
              class="underline hover:text-red-400 dark:hover:text-red-300"
              >Twitch Connections</a
            >. Look for Overlabels and Overlabels Bot Service.
          </li>
        </ul>

        <div class="space-y-2">
          <label for="delete-account-confirm" class="block text-sm text-foreground">
            Are you sure you want to leave? Type <strong>{{ DELETE_PHRASE }}</strong> in the box below to enable the delete button.
          </label>
          <input
            id="delete-account-confirm"
            v-model="deleteInput"
            type="text"
            autocomplete="off"
            spellcheck="false"
            placeholder="DELETE ACCOUNT"
            class="input-border h-10 w-full max-w-sm px-3"
          />
        </div>

        <div class="flex items-center gap-3">
          <button
            type="button"
            :disabled="deleteInput !== DELETE_PHRASE || deleteSubmitting"
            class="h-10 cursor-pointer border border-destructive bg-destructive px-4 text-sm text-destructive-foreground hover:bg-destructive/90 disabled:cursor-not-allowed disabled:opacity-50"
            @click="submitDeleteAccount"
          >
            {{ deleteSubmitting ? 'Deleting...' : 'I am sure, delete my account and all my data' }}
          </button>
          <p v-if="deleteError" class="text-sm text-destructive">{{ deleteError }}</p>
        </div>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
