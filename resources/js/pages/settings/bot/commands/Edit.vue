<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import SettingSwitch from '@/components/SettingSwitch.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { type BreadcrumbItem } from '@/types';
import { ChevronLeft, Sparkles, AlertTriangle, Clock } from '@lucide/vue';

interface BotCommand {
  id: number;
  command: string;
  permission_level: string;
  cooldown_seconds: number;
  reply: string;
  enabled: boolean;
  last_fired_at: string | null;
  destroy_at: string | null;
}

const props = defineProps<{
  command: BotCommand | null;
  permissionLevels: string[];
  reservedCommands: string[];
  availableControlKeys: string[];
}>();

const isEdit = computed(() => props.command !== null);

// The destroy timer is stored as an absolute timestamp but authored as
// "hours from now" (mirroring the !ol cmd options ... destroy <hours> chat
// command). Pre-fill the input with the remaining whole hours so an
// incidental save preserves a pending timer rather than silently resetting
// it; a timer already in the past pre-fills empty (the sweep will clear it).
function remainingHours(iso: string | null | undefined): number | null {
  if (!iso) return null;
  const ms = new Date(iso).getTime() - Date.now();
  if (ms <= 0) return null;
  return Math.max(1, Math.ceil(ms / 3_600_000));
}

// Human-readable countdown for the "currently self-destructs in ..." note.
function expiresIn(iso: string): string {
  const ms = new Date(iso).getTime() - Date.now();
  if (ms <= 0) return 'any moment';

  const minutes = Math.floor(ms / 60000);
  const days = Math.floor(minutes / 1440);
  const hours = Math.floor((minutes % 1440) / 60);
  const mins = minutes % 60;

  if (days > 0) return hours > 0 ? `${days}d ${hours}h` : `${days}d`;
  if (hours > 0) return mins > 0 ? `${hours}h ${mins}m` : `${hours}h`;
  return `${mins}m`;
}

const breadcrumbItems: BreadcrumbItem[] = [
  { title: 'Dashboard', href: '/dashboard' },
  { title: 'Integrations', href: '/settings/integrations' },
  { title: 'Bot commands', href: '/settings/bot/commands' },
  {
    title: isEdit.value ? `Edit !${props.command?.command}` : 'New command',
    href: '#',
  },
];

const form = useForm({
  command: props.command?.command ?? '',
  permission_level: props.command?.permission_level ?? 'everyone',
  cooldown_seconds: props.command?.cooldown_seconds ?? 0,
  reply: props.command?.reply ?? '',
  enabled: props.command?.enabled ?? true,
  destroy_hours: remainingHours(props.command?.destroy_at),
});

function submit() {
  if (isEdit.value) {
    form.patch(`/settings/bot/commands/${props.command!.id}`, {
      preserveScroll: true,
    });
  } else {
    form.post('/settings/bot/commands', {
      preserveScroll: true,
    });
  }
}

// Live preview
const previewOutput = ref('');
const previewLength = ref(0);
const previewLoading = ref(false);
const previewError = ref<string | null>(null);
let previewTimer: ReturnType<typeof setTimeout> | null = null;

// The auto-update resolves on every keystroke (debounced), errors and all,
// which some authors find distracting while mid-edit. Let them switch it off
// and render on demand instead. The choice is per-browser so it sticks across
// commands and sessions; default on so existing behaviour is unchanged.
// The storage key keeps its old wording deliberately: a renamed key reads as
// "no preference set" and would silently flip every existing author back on.
const LIVE_PREVIEW_KEY = 'ol:bot-expr-live-preview';
const livePreview = ref(readLivePreviewPref());
// True when the reply changed since the last render while live preview
// is off, so the shown output is stale and worth a manual refresh.
const previewStale = ref(false);
// What the pretend chatter typed after the command. Editing it is how an
// author walks through every branch of a conditional reply.
const previewArgs = ref('sample arg one two');

function readLivePreviewPref(): boolean {
  try {
    return localStorage.getItem(LIVE_PREVIEW_KEY) !== 'off';
  } catch {
    return true;
  }
}

async function refreshPreview() {
  previewStale.value = false;

  if (!form.reply) {
    previewOutput.value = '';
    previewLength.value = 0;
    previewError.value = null;
    return;
  }

  previewLoading.value = true;
  previewError.value = null;

  try {
    const { data } = await axios.post('/settings/bot/commands/preview', {
      reply: form.reply,
      args: previewArgs.value,
    });
    previewOutput.value = data.resolved;
    previewLength.value = data.length;
  } catch (e: any) {
    previewError.value = e.response?.data?.message ?? 'Preview failed.';
  } finally {
    previewLoading.value = false;
  }
}

// Render once on load so the panel isn't blank, regardless of the toggle.
refreshPreview();

watch(
  () => [form.reply, previewArgs.value],
  () => {
    if (!livePreview.value) {
      previewStale.value = true;
      return;
    }
    if (previewTimer) clearTimeout(previewTimer);
    previewTimer = setTimeout(refreshPreview, 250);
  },
);

watch(livePreview, (on) => {
  try {
    localStorage.setItem(LIVE_PREVIEW_KEY, on ? 'on' : 'off');
  } catch {
    // Private-mode or blocked storage - the toggle still works this session.
  }
  // Catch up immediately when re-enabling so the panel reflects current input.
  if (on) {
    if (previewTimer) clearTimeout(previewTimer);
    refreshPreview();
  }
});

const charsLeft = computed(() => 500 - previewLength.value);

function insertSnippet(snippet: string) {
  // Append at end if no selection.
  form.reply = (form.reply ?? '') + snippet;
}

// Slash commands never make it out of the bot: the Send Chat Message API
// transmits literal text, so Twitch drops a leading `/timeout` (or any slash
// command) and posts the rest as plain chat. The server validator rejects
// these too - this just warns the author live, before they submit, rather
// than bouncing them off a save error.
const startsWithSlash = computed(() => (form.reply ?? '').trimStart().startsWith('/'));
</script>

<template>
  <Head>
    <title>{{ isEdit ? `Edit !${props.command?.command}` : 'New bot command' }}</title>
  </Head>

  <AppLayout :breadcrumbs="breadcrumbItems">
    <SettingsLayout>
      <div class="space-y-6">
        <div>
          <Link href="/settings/bot/commands" class="mb-2 inline-flex cursor-pointer items-center text-sm text-foreground/70 hover:text-foreground">
            <ChevronLeft class="mr-1 size-4" />
            Back to bot commands
          </Link>
          <HeadingSmall
            :title="isEdit ? `Edit !${props.command?.command}` : 'New bot command'"
            description="Build a chat command. The bot replies with whatever you template here."
          />
        </div>

        <form class="space-y-6" @submit.prevent="submit">
          <!-- Command -->
          <div class="space-y-2">
            <label for="command" class="mb-1 block w-full text-sm">Command</label>
            <div class="flex items-center gap-1">
              <span class="text-foreground/60">!</span>
              <input id="command" v-model="form.command" placeholder="distance" maxlength="30" class="input-border font-mono" />
            </div>
            <p v-if="form.errors.command" class="text-sm text-rose-400">{{ form.errors.command }}</p>
            <p v-else class="text-xs text-foreground/60">
              Letters, numbers, hyphens, underscores. Cannot collide with built-ins:
              <code class="text-foreground/80">{{ props.reservedCommands.join(', ') }}</code>
            </p>
          </div>

          <!-- Reply -->
          <div class="space-y-2">
            <div class="flex items-center justify-between">
              <label for="reply" class="mb-1 block w-full text-sm">Reply</label>
              <span class="text-xs whitespace-nowrap" :class="charsLeft < 0 ? 'text-rose-400' : 'text-foreground/60'">
                {{ previewLength }} / 500 chars
              </span>
            </div>
            <textarea
              id="reply"
              v-model="form.reply"
              :rows="4"
              class="input-border w-full font-mono text-sm"
              placeholder="Hi [[[bot:from_user]]], the count is [[[c:my_counter]]]"
            />
            <p v-if="form.errors.reply" class="text-sm text-rose-400">{{ form.errors.reply }}</p>
            <div v-if="startsWithSlash" class="flex items-start gap-2 border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-200">
              <AlertTriangle class="mt-0.5 size-4 shrink-0" />
              <span>
                Slash commands like <code class="text-amber-100">/timeout</code>, <code class="text-amber-100">/ban</code> or
                <code class="text-amber-100">/me</code> don't work here. The overlabels bot sends plain chat text, so Twitch drops the leading
                <code class="text-amber-100">/</code> and posts the rest as a message. The bot powers your overlays, it isn't a chat moderator - use
                your mod tools for that.
              </span>
            </div>
          </div>

          <!-- Preview -->
          <div class="border border-sidebar-border bg-sidebar-accent/30 p-4">
            <div class="mb-2 flex items-center justify-between gap-2">
              <div class="flex items-center gap-2 text-xs tracking-wide text-foreground/60 uppercase">
                <Sparkles class="size-3.5" />
                Preview
                <span v-if="previewLoading" class="text-foreground/40 normal-case italic">resolving...</span>
              </div>
              <label class="flex cursor-pointer items-center gap-2 text-xs text-foreground/70">
                <SettingSwitch v-model="livePreview" />
                Live preview
              </label>
            </div>
            <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
              <label for="preview_args" class="text-xs text-foreground/60">CoolChatter types</label>
              <span class="font-mono text-foreground/60">!{{ form.command || 'command' }}</span>
              <input id="preview_args" v-model="previewArgs" maxlength="500" placeholder="(nothing)" class="input-border min-w-0 flex-1 font-mono" />
            </div>
            <!--
              The content stays mounted across refreshes - we never swap it for
              a "Resolving..." line. Collapsing multi-line output to one line and
              back is what made the panel jump; instead the last output stays put
              (dimmed) while a new one resolves, so height changes only ever go
              directly from old content to new. min-height floors the empty/error
              states so they don't collapse either.
            -->
            <div class="min-h-16 text-sm">
              <div v-if="previewError" class="flex items-center gap-2 text-rose-400">
                <AlertTriangle class="size-4" />
                {{ previewError }}
              </div>
              <div v-else-if="!previewOutput" class="text-foreground/50 italic">(empty)</div>
              <div v-else class="wrap-break-word whitespace-pre-wrap transition-opacity duration-150" :class="{ 'opacity-50': previewLoading }">
                {{ previewOutput }}
              </div>
            </div>
            <div class="mt-3 flex flex-wrap items-end justify-between gap-2">
              <p class="text-xs text-foreground/60">
                Change what CoolChatter types to try each branch. Twitch tags resolve to empty in preview, and
                <code class="text-foreground/80">_is_user</code> only checks that a name could be a Twitch login.
              </p>
              <div v-if="!livePreview" class="flex items-center gap-2">
                <span v-if="previewStale" class="text-xs text-amber-400">edited</span>
                <button
                  type="button"
                  class="inline-flex cursor-pointer items-center gap-1 bg-foreground/10 px-2 py-1 text-xs hover:bg-foreground/15"
                  @click="refreshPreview"
                >
                  <Sparkles class="size-3" />
                  Render preview
                </button>
              </div>
            </div>
          </div>

          <!-- Available tags helper -->
          <details class="border border-green-500 p-4 text-sm">
            <summary class="cursor-pointer font-medium text-green-500">Click to show all available tags you can use in your bot command</summary>
            <div class="mt-3 space-y-3 text-xs text-foreground/80">
              <div>
                <p class="mb-1 font-semibold text-foreground">Bot context</p>
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-for="tag in [
                      'bot:from_user',
                      'bot:from_user_login',
                      'bot:from_user_id',
                      'bot:command',
                      'bot:args',
                      'bot:args.0',
                      'bot:args.1',
                      'bot:args.0_is_sender',
                      'bot:args.0_is_user',
                      'bot:channel',
                    ]"
                    :key="tag"
                    type="button"
                    class="cursor-pointer bg-muted px-1.5 py-0.5 font-mono hover:bg-foreground/10"
                    @click="insertSnippet(`[[[${tag}]]]`)"
                  >
                    [[[{{ tag }}]]]
                  </button>
                </div>
              </div>
              <div v-if="props.availableControlKeys.length > 0">
                <p class="mb-1 font-semibold text-foreground">Your controls</p>
                <div class="flex flex-wrap gap-1.5">
                  <button
                    v-for="key in props.availableControlKeys"
                    :key="key"
                    type="button"
                    class="cursor-pointer bg-muted px-1.5 py-0.5 font-mono hover:bg-foreground/10"
                    @click="insertSnippet(`[[[c:${key}]]]`)"
                  >
                    [[[c:{{ key }}]]]
                  </button>
                </div>
              </div>
              <p class="text-foreground/60">
                Twitch tags use bare names like
                <code class="text-foreground/80">[[[followers_total]]]</code>. They resolve at fire time, not in preview.
              </p>
              <p class="text-foreground/60">
                Pipe formatters: <code class="text-foreground/80">|number</code>, <code class="text-foreground/80">|distance:mi</code>,
                <code class="text-foreground/80">|round:2</code>, <code class="text-foreground/80">|uppercase</code>,
                <code class="text-foreground/80">|date:HH:mm</code>.
              </p>
              <p class="text-foreground/60">
                For shoutouts: <code class="text-foreground/80">|mention</code> keeps the <code class="text-foreground/80">@</code> so it pings,
                <code class="text-foreground/80">|login</code> strips it and lowercases for URLs like
                <code class="text-foreground/80">twitch.tv/[[[bot:args.0|login]]]</code>.
              </p>
              <p class="text-foreground/60">
                Default value: add <code class="text-foreground/80">?? something</code> to show literal text when a tag is empty, e.g.
                <code class="text-foreground/80">[[[bot:args.0 ?? everyone]]]</code> or
                <code class="text-foreground/80">[[[c:donations|number ?? 0]]]</code>. It only fills in for a missing value; a value that's present is
                shown as-is.
              </p>
            </div>
          </details>

          <!-- Permission + cooldown row -->
          <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
              <label for="permission_level" class="mb-1 block w-full text-sm">Who can fire it</label>
              <select id="permission_level" v-model="form.permission_level" class="input-border h-9 w-full">
                <option v-for="lvl in props.permissionLevels" :key="lvl" :value="lvl">
                  {{ lvl }}
                </option>
              </select>
              <p v-if="form.errors.permission_level" class="text-sm text-rose-400">{{ form.errors.permission_level }}</p>
            </div>

            <div class="space-y-2">
              <label for="cooldown_seconds" class="mb-1 block w-full text-sm">Cooldown (seconds)</label>
              <input id="cooldown_seconds" v-model.number="form.cooldown_seconds" type="number" min="0" max="86400" class="input-border h-9 w-full" />
              <p class="text-xs text-foreground/60">Per channel. Broadcaster bypasses cooldown.</p>
            </div>
          </div>

          <!-- Self-destruct timer -->
          <div class="space-y-2">
            <label for="destroy_hours" class="mb-1 block w-full text-sm">Self-destruct timer (hours)</label>
            <input
              id="destroy_hours"
              v-model.number="form.destroy_hours"
              type="number"
              min="0"
              max="8760"
              placeholder="Leave empty to keep it forever"
              class="input-border w-full"
            />
            <p v-if="form.errors.destroy_hours" class="text-sm text-rose-400">{{ form.errors.destroy_hours }}</p>
            <p v-else class="text-xs text-foreground/60">
              Automatically deletes this command after a set number of whole hours (max 8760 = one year). Leave empty to keep it forever. Saving
              restarts the countdown from now.
            </p>
            <p v-if="isEdit && props.command?.destroy_at" class="inline-flex items-center gap-1 text-xs text-amber-400">
              <Clock class="size-3" />
              Currently self-destructs in {{ expiresIn(props.command.destroy_at) }}
            </p>
          </div>

          <!-- Toggles -->
          <div class="space-y-3">
            <label class="flex cursor-pointer items-start gap-3">
              <SettingSwitch v-model="form.enabled" class="mt-0.5" />
              <div>
                <p class="text-sm font-medium">Enabled</p>
                <p class="text-xs text-foreground/60">Disabled commands stay in your library but don't fire.</p>
              </div>
            </label>
          </div>

          <!-- Actions -->
          <div class="flex items-center justify-end gap-2 pt-2">
            <Link href="/settings/bot/commands" class="btn btn-sm btn-chill">Cancel</Link>
            <button type="submit" :disabled="form.processing" class="btn btn-sm btn-primary">
              {{ isEdit ? 'Save changes' : 'Create command' }}
            </button>
          </div>
        </form>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
