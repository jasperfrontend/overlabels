<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, Copy, ExternalLink } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Separator } from '@/components/ui/separator';
import { type AppPageProps, type BreadcrumbItem } from '@/types';

// While a product install's next step is "switch the bot on" or "mod the
// bot", the box wears the fuchsia target edge (see ProductSetup::STEPS).
//
// The box is two steps, because that is the job: switching the bot on is
// ours, modding it is the streamer's, in another window. It used to say
// "Connected" in green the moment the first half was done, and nearly half
// of the Chat Checkin installs stopped right there.

interface BotInfo {
  enabled: boolean;
  command_count: number;
  alias_count: number;
  builtin_count: number;
}

const props = defineProps<{
  bot: BotInfo;
  setup_command: string | null;
  twitch_login: string | null;
  // Deferred: undefined until Twitch has been asked. Null while the bot is off.
  moderation?: 'modded' | 'not_modded' | 'unknown' | null;
}>();

const page = usePage<AppPageProps>();
const productSetup = computed(() => page.props.productSetup);

const ready = computed(() => props.bot.enabled && props.moderation === 'modded');
// Null means "the bot was off when last asked": right after Enable, until
// the deferred answer for the bot being on arrives.
const firstCheck = computed(() => props.moderation == null);

// Ask Twitch again every few seconds while step 2 is open and someone is
// looking, and straight away when they come back to this window, so the box
// turns green by itself after /mod overlabels. Stops after POLL_FOR_MS so a
// tab left open overnight does not keep asking; coming back starts it again.
const POLL_EVERY_MS = 5000;
const POLL_FOR_MS = 10 * 60 * 1000;
let pollTimer: number | undefined;
let pollUntil = 0;
let asking = false;

function askTwitch() {
  if (asking || !props.bot.enabled || ready.value) return;
  asking = true;
  router.reload({
    only: ['moderation'],
    onFinish: () => {
      asking = false;
    },
  });
}

function tick() {
  if (Date.now() > pollUntil || document.visibilityState !== 'visible') return;
  askTwitch();
}

function wake() {
  pollUntil = Date.now() + POLL_FOR_MS;
  if (props.moderation !== undefined) askTwitch();
}

onMounted(() => {
  pollUntil = Date.now() + POLL_FOR_MS;
  pollTimer = window.setInterval(tick, POLL_EVERY_MS);
  window.addEventListener('focus', wake);
});

onBeforeUnmount(() => {
  window.clearInterval(pollTimer);
  window.removeEventListener('focus', wake);
});

const MOD_COMMAND = '/mod overlabels';
const copied = ref(false);

async function copyModCommand() {
  try {
    await navigator.clipboard.writeText(MOD_COMMAND);
    copied.value = true;
    window.setTimeout(() => (copied.value = false), 2000);
  } catch {
    // No clipboard (insecure context, denied): the command is on screen to type.
  }
}

// The streamer's own chat from the Stream Manager, which has the message box
// even when they are offline. Opened as a small window beside this page, not
// a tab, so this page stays in view and turns green while they type.
const chatUrl = computed(() =>
  props.twitch_login ? `https://dashboard.twitch.tv/popout/u/${encodeURIComponent(props.twitch_login)}/stream-manager/chat` : null,
);

function openChat(event: MouseEvent) {
  if (!chatUrl.value) return;
  const width = 420;
  const height = 720;
  const left = Math.max(0, window.screenX + window.outerWidth - width - 40);
  const top = Math.max(0, window.screenY + 80);
  const popup = window.open(chatUrl.value, 'overlabels-twitch-chat', `popup,width=${width},height=${height},left=${left},top=${top}`);
  if (popup) {
    event.preventDefault();
    popup.opener = null;
  }
  // Blocked: the link's own target="_blank" goes ahead as a normal tab.
}

const breadcrumbItems: BreadcrumbItem[] = [
  { title: 'Dashboard', href: '/dashboard' },
  { title: 'Integrations', href: '/settings/integrations' },
  { title: 'Chat bot', href: '/settings/integrations/bot' },
];

const botLoading = ref(false);

function toggleBot() {
  botLoading.value = true;
  router.patch(
    '/settings/integrations/bot',
    { enabled: !props.bot.enabled },
    {
      preserveScroll: true,
      onFinish: () => {
        botLoading.value = false;
      },
    },
  );
}
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbItems">
    <Head title="Chat Bot Integration" />

    <SettingsLayout>
      <div class="space-y-6">
        <div class="flex items-center justify-between gap-2">
          <HeadingSmall
            title="Chat bot"
            description="The shared @overlabels Twitch account joins your chat, answers your commands and updates your overlay controls."
          />
        </div>

        <div>
          <!-- Lit up while a product install's next step is the bot. -->
          <div class="border border-sidebar-border" data-product-target="bot-toggle">
            <!-- Done: one green state, nothing left to read. -->
            <div v-if="ready" class="flex flex-wrap items-center justify-between gap-4 bg-green-600 p-5 text-white" role="status">
              <div class="flex items-center gap-4">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-white text-green-700">
                  <Check class="size-6" stroke-width="3" />
                </span>
                <div>
                  <p class="text-lg font-semibold">The bot is ready</p>
                  <p class="text-sm text-white/90">
                    It's a mod in your chat, so it can reply. Try
                    <code class="bg-white/20 px-1 py-0.5 text-xs">!ping</code> in your chat. The @overlabels bot should reply with: pong
                  </p>
                </div>
              </div>
              <Link
                v-if="productSetup"
                :href="productSetup.url"
                class="inline-flex cursor-pointer items-center gap-1.5 border border-white/60 bg-white px-3 py-1.5 text-sm font-semibold text-green-700 hover:bg-green-50"
              >
                <ArrowLeft class="size-4" />
                Back to {{ productSetup.name }}
              </Link>
            </div>

            <template v-else>
              <!-- Step 1: ours. -->
              <div class="flex flex-wrap items-center justify-between gap-4 p-5">
                <div class="flex items-center gap-4">
                  <span
                    v-if="bot.enabled"
                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-green-600 text-white"
                    aria-label="Done"
                  >
                    <Check class="size-5" stroke-width="3" />
                  </span>
                  <span v-else class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary font-semibold text-primary-foreground"
                    >1</span
                  >
                  <div>
                    <p class="font-semibold" :class="bot.enabled ? 'text-muted-foreground' : 'text-base'">
                      {{ bot.enabled ? 'The bot is on' : 'Switch the bot on' }}
                    </p>
                    <p v-if="!bot.enabled" class="text-sm text-muted-foreground">It joins your chat as @overlabels in a few seconds.</p>
                  </div>
                </div>
                <button v-if="!bot.enabled" class="btn btn-primary shrink-0 cursor-pointer" :disabled="botLoading" @click="toggleBot">
                  Switch it on
                </button>
              </div>

              <!-- Step 2: theirs, in another window. -->
              <div class="border-t border-sidebar-border p-5" :class="{ 'opacity-50': !bot.enabled }">
                <div class="flex items-start gap-4">
                  <span
                    class="flex size-8 shrink-0 items-center justify-center rounded-full font-semibold"
                    :class="bot.enabled ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground'"
                  >
                    2
                  </span>
                  <div class="min-w-0 flex-1 space-y-4">
                    <div>
                      <p class="text-base font-semibold">Make the bot a mod so it can reply in chat</p>
                      <p class="text-sm text-muted-foreground">
                        Without it the bot can't
                        <template v-if="setup_command">confirm a {{ setup_command }}.</template>
                        <template v-else>answer commands.</template>
                        It won't spam, promised!
                      </p>
                    </div>

                    <div v-if="bot.enabled" class="flex flex-wrap items-center gap-3">
                      <button
                        type="button"
                        class="inline-flex cursor-pointer items-center gap-3 border border-sidebar-border bg-sidebar-accent px-4 py-2 hover:border-primary"
                        :aria-label="`Copy ${MOD_COMMAND}`"
                        @click="copyModCommand"
                      >
                        <code class="font-mono text-base font-semibold">{{ MOD_COMMAND }}</code>
                        <span class="inline-flex items-center gap-1 text-xs text-muted-foreground">
                          <Check v-if="copied" class="size-4 text-green-500" />
                          <Copy v-else class="size-4" />
                          {{ copied ? 'Copied' : 'Copy' }}
                        </span>
                      </button>
                      <a
                        v-if="chatUrl"
                        :href="chatUrl"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-primary inline-flex cursor-pointer items-center gap-2"
                        @click="openChat"
                      >
                        Open my Twitch chat
                        <ExternalLink class="size-4" />
                      </a>
                    </div>

                    <p v-if="bot.enabled" class="flex items-center gap-2 text-sm" role="status">
                      <template v-if="firstCheck">
                        <span class="size-2 animate-pulse rounded-full bg-muted-foreground" />
                        <span class="text-muted-foreground">Checking with Twitch...</span>
                      </template>
                      <template v-else-if="moderation === 'not_modded'">
                        <span class="size-2 animate-pulse rounded-full bg-cyan-400" />
                        <span>Waiting for you to mod the bot. This turns green by itself.</span>
                      </template>
                      <template v-else>
                        <span class="size-2 rounded-full bg-muted-foreground" />
                        <span class="text-muted-foreground">Couldn't check with Twitch. If you typed it, you're done.</span>
                      </template>
                    </p>
                  </div>
                </div>
              </div>
            </template>
          </div>

          <div v-if="bot.enabled" class="mt-2 text-right">
            <button class="cursor-pointer text-xs text-muted-foreground underline hover:text-foreground" :disabled="botLoading" @click="toggleBot">
              Switch the bot off
            </button>
          </div>
        </div>

        <Separator />

        <div class="space-y-3">
          <div>
            <p class="text-sm font-medium">What the bot answers</p>
            <p class="text-sm text-muted-foreground">Counts are what is switched on, which is what the bot actually responds to in chat.</p>
          </div>

          <div class="flex items-center justify-between gap-4 border border-sidebar-border p-4">
            <div class="space-y-1">
              <p class="text-sm font-medium">{{ bot.command_count }} chat command{{ bot.command_count === 1 ? '' : 's' }}</p>
              <p class="text-sm text-muted-foreground">
                Custom <code class="rounded bg-muted px-1 py-0.5 text-xs">!command</code> replies, templated against your controls and Twitch data.
              </p>
            </div>
            <Link href="/settings/bot/commands" class="btn btn-sm btn-plain shrink-0 cursor-pointer">Commands</Link>
          </div>

          <div class="flex items-center justify-between gap-4 border border-sidebar-border p-4">
            <div class="space-y-1">
              <p class="text-sm font-medium">{{ bot.alias_count }} alias{{ bot.alias_count === 1 ? '' : 'es' }}</p>
              <p class="text-sm text-muted-foreground">
                Short names that rewrite to longer commands. <code class="rounded bg-muted px-1 py-0.5 text-xs">!w 2</code> -&gt;
                <code class="rounded bg-muted px-1 py-0.5 text-xs">!increment wins 2</code>.
              </p>
            </div>
            <Link href="/settings/bot/aliases" class="btn btn-sm btn-plain shrink-0 cursor-pointer">Aliases</Link>
          </div>

          <div class="flex items-center justify-between gap-4 border border-sidebar-border p-4">
            <div class="space-y-1">
              <p class="text-sm font-medium">{{ bot.builtin_count }} built-in command{{ bot.builtin_count === 1 ? '' : 's' }}</p>
              <p class="text-sm text-muted-foreground">
                The verbs Overlabels ships, like !set and !increment. Switch them off or change who may run them.
              </p>
            </div>
            <Link href="/settings/bot/builtins" class="btn btn-sm btn-plain shrink-0 cursor-pointer">Built-ins</Link>
          </div>
        </div>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
