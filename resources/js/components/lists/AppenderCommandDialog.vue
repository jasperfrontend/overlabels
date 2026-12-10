<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { WandSparkles } from '@lucide/vue';
import ReplyCrafterDialog from '@/components/bot/ReplyCrafterDialog.vue';
import { plural } from '@/utils/plural';
import type { AppenderRow, ToastType } from '@/types/lists';

const props = defineProps<{
  open: boolean;
  listId: number;
  listSlug: string;
  /** The appender being edited, or null to create a new one. */
  appender: AppenderRow | null;
  /** For the reply crafter: the account's List slugs and control tag identifiers. */
  lists?: string[];
  controls?: string[];
}>();

const emit = defineEmits<{
  'update:open': [value: boolean];
  saved: [appender: AppenderRow, created: boolean];
  toast: [message: string, type: ToastType];
}>();

const form = ref({
  command: '',
  permission_level: 'everyone',
  cooldown_seconds: 0,
  value_template: '[[[bot:from_user]]]',
  args_empty_reply: '' as string,
  success_reply: '' as string,
  dedup_policy: 'per_chatter' as 'none' | 'per_chatter' | 'per_chatter_per_stream' | 'once_in_list',
  max_size: null as number | null,
  enabled: true,
});
const errors = ref<Record<string, string>>({});
const saving = ref(false);

// Re-seed the form every time the dialog opens so a cancelled edit never
// leaks into the next open.
watch(
  () => props.open,
  (open) => {
    if (!open) return;
    const a = props.appender;
    form.value = a
      ? {
          command: a.command,
          permission_level: a.permission_level,
          cooldown_seconds: a.cooldown_seconds,
          value_template: a.value_template,
          args_empty_reply: a.args_empty_reply ?? '',
          success_reply: a.success_reply ?? '',
          dedup_policy: a.dedup_policy,
          max_size: a.max_size,
          enabled: a.enabled,
        }
      : {
          command: '',
          permission_level: 'everyone',
          cooldown_seconds: 0,
          value_template: '[[[bot:from_user]]]',
          args_empty_reply: '',
          success_reply: successExample(props.listSlug),
          dedup_policy: 'per_chatter',
          max_size: null,
          enabled: true,
        };
    errors.value = {};
  },
);

// ── Examples ────────────────────────────────────────────────────────────────

function successExample(slug: string): string {
  const count = `c:list:${slug}:count`;
  return `[[[bot:from_user|mention]]] you're in! The list now has [[[${count}]]] [[[if:${count} = 1]]]entry[[[else]]]entries[[[endif]]].`;
}

function emptyArgsExample(command: string): string {
  return `[[[bot:from_user|mention]]] add something after !${command || 'yourcommand'}`;
}

type TemplateField = 'value_template' | 'success_reply' | 'args_empty_reply';

interface FieldSpec {
  key: TemplateField;
  label: string;
  optional: boolean;
  hint: string;
  example: string;
}

const fields = computed<FieldSpec[]>(() => {
  const command = `!${form.value.command || 'yourcommand'}`;
  return [
    {
      key: 'value_template',
      label: 'What gets added to the list',
      optional: false,
      hint: `The entry written to the list each time someone types ${command}.`,
      example: '[[[bot:from_user]]]',
    },
    {
      key: 'success_reply',
      label: "Reply when it's added",
      optional: true,
      hint: 'The bot says this in chat after a successful add. The list numbers already count the new entry. Leave it empty to stay silent.',
      example: successExample(props.listSlug),
    },
    {
      key: 'args_empty_reply',
      label: `Reply when they type ${command} with nothing after it`,
      optional: true,
      hint: 'Only used when the entry above includes what they typed. Leave it empty to stay silent.',
      example: emptyArgsExample(form.value.command),
    },
  ];
});

// ── Reply crafter ───────────────────────────────────────────────────────────

const crafting = ref<FieldSpec | null>(null);
const crafterOpen = computed({
  get: () => crafting.value !== null,
  set: (open: boolean) => {
    if (!open) crafting.value = null;
  },
});
const crafterText = computed({
  get: () => (crafting.value ? form.value[crafting.value.key] : ''),
  set: (text: string) => {
    if (crafting.value) form.value[crafting.value.key] = text;
  },
});

// ── Cooldown ────────────────────────────────────────────────────────────────

const COOLDOWN_PRESETS = [
  { label: 'Off', seconds: 0 },
  { label: '1 min', seconds: 60 },
  { label: '5 min', seconds: 300 },
  { label: '1 hour', seconds: 3600 },
  { label: '1 day', seconds: 86400 },
];

function duration(total: number): string {
  const parts: string[] = [];
  const hours = Math.floor(total / 3600);
  const minutes = Math.floor((total % 3600) / 60);
  const seconds = total % 60;
  if (hours) parts.push(plural(hours, 'hour'));
  if (minutes) parts.push(plural(minutes, 'minute'));
  if (seconds) parts.push(plural(seconds, 'second'));
  return parts.join(' ');
}

const cooldownText = computed(() => {
  const s = Number(form.value.cooldown_seconds) || 0;
  if (s <= 0) return 'No cooldown: chat can use it back to back.';
  return `Once anyone uses it, the whole chat waits ${duration(s)} before it works again.`;
});

async function save() {
  saving.value = true;
  errors.value = {};

  const body = {
    command: form.value.command,
    permission_level: form.value.permission_level,
    cooldown_seconds: form.value.cooldown_seconds,
    value_template: form.value.value_template,
    args_empty_reply: form.value.args_empty_reply || null,
    success_reply: form.value.success_reply || null,
    dedup_policy: form.value.dedup_policy,
    max_size: form.value.max_size || null,
    enabled: form.value.enabled,
  };

  try {
    if (props.appender) {
      const res = await axios.put(`/lists/${props.listId}/appenders/${props.appender.id}`, body);
      emit('saved', res.data.appender, false);
    } else {
      const res = await axios.post(`/lists/${props.listId}/appenders`, body);
      emit('saved', res.data.appender, true);
    }
    emit('update:open', false);
  } catch (err: any) {
    if (err?.response?.status === 422 && err.response?.data?.errors) {
      const next: Record<string, string> = {};
      for (const [field, msgs] of Object.entries(err.response.data.errors as Record<string, string[]>)) {
        next[field] = msgs[0];
      }
      errors.value = next;
    } else {
      emit('toast', 'Failed to save command.', 'error');
    }
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="max-h-[90dvh] gap-0 overflow-y-auto p-0 sm:max-w-[1000px]">
      <!-- Header: title + live command chip, enabled switch on the right -->
      <DialogHeader class="flex-row flex-wrap items-center justify-between gap-3 border-b border-sidebar-border px-5 py-4 text-left md:px-7 md:py-5">
        <DialogTitle class="flex flex-wrap items-baseline gap-2.5 tracking-tight">
          {{ appender ? 'Edit command' : 'New list command' }}
          <code
            v-if="form.command"
            class="rounded-xs bg-violet-500/15 px-2 py-0.5 font-mono text-[15px] font-normal text-violet-700 dark:text-violet-400"
          >
            !{{ form.command }}
          </code>
        </DialogTitle>
        <div class="flex items-center gap-2 text-[13px] text-foreground/80">
          <span class="font-medium">Enabled</span>
          <button
            role="switch"
            :aria-checked="form.enabled"
            aria-label="Enabled"
            class="relative h-[17px] w-[30px] shrink-0 cursor-pointer rounded-full border"
            :class="form.enabled ? 'border-green-500/60 bg-green-500/25' : 'border-black/15 bg-black/5 dark:border-white/15 dark:bg-white/6'"
            @click="form.enabled = !form.enabled"
          >
            <span
              class="absolute top-[2px] h-[11px] w-[11px] rounded-full transition-all"
              :class="form.enabled ? 'left-[16px] bg-green-600 dark:bg-green-400' : 'left-[2px] bg-black/40 dark:bg-white/40'"
            ></span>
          </button>
        </div>
      </DialogHeader>

      <div class="grid md:grid-cols-[320px_minmax(0,1fr)]">
        <!-- Behavior column -->
        <div class="flex flex-col gap-5 border-b border-sidebar-border p-5 md:border-r md:border-b-0 md:px-7 md:py-6">
          <div class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">Behavior</div>

          <div class="flex flex-col gap-1.5">
            <Label for="ap-command">Command</Label>
            <div class="flex items-center gap-1">
              <span class="font-mono text-muted-foreground">!</span>
              <input id="ap-command" v-model="form.command" placeholder="raffle" class="input-border w-full font-mono" />
            </div>
            <p v-if="errors.command" class="text-xs text-destructive">{{ errors.command }}</p>
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="ap-perm">Who can use it</Label>
            <select id="ap-perm" v-model="form.permission_level" class="input-border w-full cursor-pointer">
              <option value="everyone">Everyone</option>
              <option value="subscriber">Subscribers</option>
              <option value="vip">VIPs</option>
              <option value="moderator">Moderators</option>
              <option value="broadcaster">Broadcaster</option>
            </select>
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="ap-cooldown">Cooldown</Label>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="preset in COOLDOWN_PRESETS"
                :key="preset.seconds"
                type="button"
                class="cursor-pointer border px-2 py-1 text-xs"
                :class="
                  Number(form.cooldown_seconds) === preset.seconds
                    ? 'border-violet-400 bg-violet-500/15 text-foreground'
                    : 'border-sidebar-border text-muted-foreground hover:border-violet-400/60 hover:text-foreground'
                "
                :aria-pressed="Number(form.cooldown_seconds) === preset.seconds"
                @click="form.cooldown_seconds = preset.seconds"
              >
                {{ preset.label }}
              </button>
            </div>
            <div class="flex items-center gap-2">
              <input
                id="ap-cooldown"
                v-model.number="form.cooldown_seconds"
                type="number"
                min="0"
                max="86400"
                class="input-border w-28 flex-none font-mono"
              />
              <span class="text-xs text-muted-foreground">seconds</span>
            </div>
            <p class="text-xs text-muted-foreground">{{ cooldownText }}</p>
            <p v-if="errors.cooldown_seconds" class="text-xs text-destructive">{{ errors.cooldown_seconds }}</p>
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="ap-max">Most entries in the list</Label>
            <input id="ap-max" v-model.number="form.max_size" type="number" min="1" placeholder="No limit" class="input-border w-full font-mono" />
            <p class="text-xs text-muted-foreground">When the list is full, the command quietly adds nothing. Leave empty for no limit.</p>
          </div>

          <div class="flex flex-col gap-1.5">
            <Label for="ap-dedup">Can someone add more than once?</Label>
            <select id="ap-dedup" v-model="form.dedup_policy" class="input-border w-full cursor-pointer">
              <option value="none">Yes, as often as they like</option>
              <option value="per_chatter">No, once per chatter</option>
              <option value="per_chatter_per_stream">Once per chatter per stream</option>
              <option value="once_in_list">Not while their entry is still in the list</option>
            </select>
          </div>
        </div>

        <!-- Templates & replies column -->
        <div class="flex flex-col gap-6 p-5 md:px-7 md:py-6">
          <div class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">What it adds and says</div>

          <div v-for="field in fields" :key="field.key" class="flex flex-col gap-1.5">
            <div class="flex items-end justify-between gap-3">
              <Label :for="`ap-${field.key}`" class="leading-snug">
                {{ field.label }}
                <span v-if="field.optional" class="font-normal text-muted-foreground">(optional)</span>
              </Label>
              <button type="button" class="btn btn-chill btn-sm flex-none" @click="crafting = field">
                <WandSparkles class="size-3.5" />
                Craft
              </button>
            </div>
            <textarea
              :id="`ap-${field.key}`"
              v-model="form[field.key]"
              rows="2"
              class="input-border w-full flex-none resize-y font-mono text-sm"
              :placeholder="field.example"
            ></textarea>
            <p v-if="errors[field.key]" class="text-xs text-destructive">{{ errors[field.key] }}</p>
            <p class="text-xs text-muted-foreground">
              {{ field.hint }}
              <button
                v-if="field.optional && !form[field.key]"
                type="button"
                class="cursor-pointer text-violet-700 underline-offset-2 hover:underline dark:text-violet-400"
                @click="form[field.key] = field.example"
              >
                Use the example
              </button>
            </p>
          </div>
        </div>
      </div>

      <DialogFooter class="gap-2.5 border-t border-sidebar-border px-5 py-3.5 md:px-7 md:py-4">
        <button class="btn btn-chill btn-sm" @click="emit('update:open', false)">Cancel</button>
        <button class="btn btn-primary btn-sm" :disabled="saving" @click="save">
          {{ saving ? 'Saving…' : 'Save' }}
        </button>
      </DialogFooter>
    </DialogContent>
  </Dialog>

  <ReplyCrafterDialog
    v-model:open="crafterOpen"
    v-model="crafterText"
    :title="crafting?.label ?? ''"
    :hint="crafting?.hint ?? ''"
    :list-slug="listSlug"
    :lists="lists ?? []"
    :controls="controls ?? []"
  />
</template>
