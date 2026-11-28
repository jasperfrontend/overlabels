<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { FlaskConical } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { type BreadcrumbItem } from '@/types';

interface Round {
  state: 'resting' | 'starting' | 'live' | 'champion';
  until: number | null;
  number: number;
  championId: number | null;
}

interface DucksData {
  enabled: boolean;
  test_mode: boolean;
  spawn_pops: number;
  auto_default: { count: number; interval: number };
  auto: { count: number; interval: number } | null;
  round: Round | null;
  paused: boolean;
  ducks_in_play: number;
  fakes_in_play: number;
  commands_taken: string[];
  command_words: Partial<Record<'duck' | 'pop' | 'quack', string>>;
  max_fakes: number;
  auto_interval_min: number;
  spawn_pops_max: number;
}

const props = defineProps<{ ducks: DucksData }>();

const breadcrumbItems: BreadcrumbItem[] = [
  { title: 'Dashboard', href: '/dashboard' },
  { title: 'Integrations', href: '/settings/integrations' },
  { title: "Duck'n Quack", href: '/settings/integrations/ducks' },
];

const form = useForm({
  spawn_pops: props.ducks.spawn_pops,
  auto_count: props.ducks.auto_default.count,
  auto_interval: props.ducks.auto_default.interval,
});

function save() {
  form.post('/settings/integrations/ducks', { preserveScroll: true });
}

const saving = ref(false);

function patch(url: string, body: Record<string, boolean>) {
  if (saving.value) return;
  saving.value = true;
  router.patch(url, body, { preserveScroll: true, onFinish: () => (saving.value = false) });
}

const toggleTestMode = () => patch('/settings/integrations/ducks/test-mode', { test_mode: !props.ducks.test_mode });
const toggleAuto = () => patch('/settings/integrations/ducks/auto', { on: props.ducks.auto === null });

const verbs = ['duck', 'pop', 'quack'] as const;
const commandForm = useForm({
  duck: props.ducks.command_words.duck ?? '',
  pop: props.ducks.command_words.pop ?? '',
  quack: props.ducks.command_words.quack ?? '',
});

function saveCommands() {
  commandForm.post('/settings/integrations/ducks/commands', { preserveScroll: true });
}

const roundLine = computed(() => {
  const r = props.ducks.round;
  if (!props.ducks.enabled) return "Duck'n Quack is switched off (!ol duck enable switches it back on).";
  if (props.ducks.paused) return 'The pond rests until !ol duck start.';
  if (!r || r.state === 'resting') return 'Resting: a round starts by itself once two ducks are in the pond.';
  if (r.state === 'starting') return `Round ${r.number + 1} is counting down.`;
  if (r.state === 'live') return `Round ${r.number} is on.`;
  return `Round ${r.number} just ended.`;
});
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbItems">
    <Head title="Duck'n Quack Settings" />

    <SettingsLayout>
      <div class="space-y-6">
        <div class="flex items-center justify-between gap-2">
          <HeadingSmall
            title="Duck'n Quack"
            description="Chat joins the pond with !duck, lobs snowballs with !pop and buys time with !quack. Follows, subs and raids fill everyone's pops, and the last duck in the water wins the round."
          />
          <Badge v-if="ducks.enabled" variant="success">On</Badge>
          <Badge v-else variant="secondary">Off</Badge>
        </div>

        <div class="space-y-1 border border-sidebar-border bg-sidebar-accent p-4 text-sm text-foreground">
          <p class="font-medium">Right now</p>
          <p>{{ roundLine }}</p>
          <p class="text-muted-foreground">
            {{ ducks.ducks_in_play }} {{ ducks.ducks_in_play === 1 ? 'duck' : 'ducks' }} in the pond<template v-if="ducks.fakes_in_play > 0">
              , {{ ducks.fakes_in_play }} of them fake</template
            >.
          </p>
        </div>

        <div v-if="ducks.commands_taken.length > 0" class="border border-sidebar-border p-4 text-sm text-foreground">
          <p class="font-medium">Some commands are yours already</p>
          <p class="mt-1 text-muted-foreground">
            You had your own
            <template v-for="(cmd, i) in ducks.commands_taken" :key="cmd">
              <code class="rounded bg-black/10 px-1 dark:bg-white/10">!{{ cmd }}</code
              ><template v-if="i < ducks.commands_taken.length - 1">, </template>
            </template>
            when you installed, so we left {{ ducks.commands_taken.length === 1 ? 'it' : 'them' }} alone. Delete yours on the
            <Link href="/settings/bot/commands" class="underline">bot commands page</Link> and reinstall to use the duck version.
          </p>
        </div>

        <!-- Test mode -->
        <div class="space-y-3">
          <div class="flex items-center gap-3">
            <button
              type="button"
              role="switch"
              :aria-checked="ducks.test_mode"
              :disabled="saving"
              class="relative inline-flex h-6 w-10 shrink-0 cursor-pointer items-center rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50"
              :class="ducks.test_mode ? 'bg-yellow-500' : 'bg-muted-foreground/30'"
              @click="toggleTestMode"
            >
              <span
                class="pointer-events-none block h-5 w-5 rounded-full bg-white shadow-sm ring-0 transition-transform"
                :class="ducks.test_mode ? 'translate-x-4.5' : 'translate-x-0.5'"
              />
            </button>
            <button
              type="button"
              class="flex cursor-pointer items-center gap-1.5 text-sm font-medium text-foreground"
              :disabled="saving"
              @click="toggleTestMode"
            >
              <FlaskConical class="size-4 shrink-0" :class="ducks.test_mode ? 'text-yellow-500' : 'text-muted-foreground'" aria-hidden="true" />
              Test mode is {{ ducks.test_mode ? 'on' : 'off' }}
            </button>
          </div>
          <p class="text-sm text-foreground">
            Rounds only start while you are live and the pond is open in OBS. Test mode lets them start while you are offline too, so you can try the
            game with a few friends or a handful of fake ducks.
          </p>
        </div>

        <Separator />

        <!-- Fake ducks -->
        <form class="space-y-6" @submit.prevent="save">
          <div>
            <p class="text-sm font-medium text-foreground">Fake ducks</p>
            <p class="mt-1 text-sm text-muted-foreground">
              A quiet chat? Fill the pond with fake ducks so the real ones have company. They waddle, quack and pop like anyone, and never more than
              {{ ducks.max_fakes }} at once. From chat: <code class="rounded bg-black/10 px-1 dark:bg-white/10">!ol duck spawn 3</code>.
            </p>
          </div>

          <div class="space-y-2">
            <Label for="spawn_pops">Pops a fake duck starts with</Label>
            <p class="text-sm text-muted-foreground">0 gives your viewers something to aim at. Higher makes the fakes fight back.</p>
            <Input id="spawn_pops" v-model.number="form.spawn_pops" type="number" min="0" :max="ducks.spawn_pops_max" class="w-32" />
            <p v-if="form.errors.spawn_pops" class="text-sm text-destructive">{{ form.errors.spawn_pops }}</p>
          </div>

          <div class="space-y-2">
            <Label>Auto-spawn</Label>
            <p class="text-sm text-muted-foreground">
              Add fake ducks on a timer. Each time, it only tops the pond up to {{ ducks.max_fakes }}, so it can never flood it.
            </p>
            <div class="flex flex-wrap items-center gap-2 text-sm">
              <Input
                id="auto_count"
                v-model.number="form.auto_count"
                type="number"
                min="1"
                :max="ducks.max_fakes"
                class="w-20"
                aria-label="Ducks each time"
              />
              <span>ducks every</span>
              <Input
                id="auto_interval"
                v-model.number="form.auto_interval"
                type="number"
                :min="ducks.auto_interval_min"
                class="w-24"
                aria-label="Seconds between"
              />
              <span>seconds</span>
            </div>
            <p v-if="form.errors.auto_count || form.errors.auto_interval" class="text-sm text-destructive">
              {{ form.errors.auto_count || form.errors.auto_interval }}
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button type="submit" class="btn btn-primary" :disabled="form.processing">Save</button>
            <button type="button" class="btn btn-chill" :disabled="saving" @click="toggleAuto">
              {{ ducks.auto ? 'Stop auto-spawn' : 'Start auto-spawn' }}
            </button>
            <span v-if="ducks.auto" class="text-sm text-muted-foreground">
              Running: {{ ducks.auto.count }} every {{ ducks.auto.interval }} seconds.
            </span>
          </div>
        </form>

        <Separator />

        <!-- Command words -->
        <form class="space-y-4" @submit.prevent="saveCommands">
          <div>
            <p class="text-sm font-medium text-foreground">Your own command words</p>
            <p class="mt-1 text-sm text-muted-foreground">
              Another bot in your channel already uses <code class="rounded bg-black/10 px-1 dark:bg-white/10">!pop</code>? Give the duck commands a
              word of your own. The originals keep working too. Leave a field empty to keep just the original.
            </p>
          </div>
          <div class="grid gap-3 sm:grid-cols-3">
            <div v-for="verb in verbs" :key="verb" class="space-y-1">
              <Label :for="`word_${verb}`">Instead of !{{ verb }}</Label>
              <Input :id="`word_${verb}`" v-model="commandForm[verb]" :placeholder="verb" maxlength="31" />
              <p v-if="commandForm.errors[verb]" class="text-sm text-destructive">{{ commandForm.errors[verb] }}</p>
            </div>
          </div>
          <button type="submit" class="btn btn-primary" :disabled="commandForm.processing">Save words</button>
        </form>

        <Separator />

        <div class="space-y-2 text-sm">
          <p class="font-medium text-foreground">From chat</p>
          <p class="text-muted-foreground">
            You and your mods run the pond with
            <code class="rounded bg-black/10 px-1 dark:bg-white/10">!ol duck start</code>,
            <code class="rounded bg-black/10 px-1 dark:bg-white/10">stop</code>, <code class="rounded bg-black/10 px-1 dark:bg-white/10">reset</code>,
            <code class="rounded bg-black/10 px-1 dark:bg-white/10">spawn</code>,
            <code class="rounded bg-black/10 px-1 dark:bg-white/10">disable</code> and
            <code class="rounded bg-black/10 px-1 dark:bg-white/10">enable</code>.
            <Link href="/help/duckn-quack" class="underline">How the game works</Link>
          </p>
        </div>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
