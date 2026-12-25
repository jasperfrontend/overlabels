<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, X } from '@lucide/vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import ProductNavStrip from '@/components/ProductNavStrip.vue';
import ProductSettingsBack from '@/components/ProductSettingsBack.vue';
import SettingSwitch from '@/components/SettingSwitch.vue';
import TestModeSwitch from '@/components/TestModeSwitch.vue';
import { ColorPicker } from '@/components/ui/color-picker';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { type BreadcrumbItem, type ProductNav } from '@/types';

interface Palette {
  id: string;
  name: string;
  colors: string[];
  own: boolean;
  warnings: string[];
}

interface Formation {
  id: string;
  name: string;
  rare: boolean;
  odds: number | null;
}

interface ArtData {
  test_mode: boolean;
  command: string | null;
  max_stack: number;
  multi_shape: boolean;
  max_per_chatter: number;
  budget: number;
  idle_seconds: number;
  cooldown_seconds: number;
  announce: boolean;
  palette_mode: 'random' | 'rotation' | 'fixed';
  palettes_enabled: string[];
  fixed_palette: string | null;
  palettes: Palette[];
  formations: Formation[];
  formations_enabled: string[];
  round: { state: 'collecting' | 'revealing' | 'cooldown'; number: number; shapes: number } | null;
  limits: {
    max_stack: number;
    per_chatter_min: number;
    budget_min: number;
    budget_max: number;
    idle_min: number;
    idle_max: number;
    cooldown_max: number;
    own_palettes: number;
    colors_min: number;
    colors_max: number;
  };
}

const props = defineProps<{ art: ArtData; back: { name: string; installer: string; designer: string | null } | null; nav: ProductNav | null }>();

const base = '/settings/integrations/chat-makes-art';

const breadcrumbItems: BreadcrumbItem[] = [
  { title: 'Dashboard', href: '/dashboard' },
  { title: 'Integrations', href: '/settings/integrations' },
  { title: 'Chat Makes Art', href: base },
];

const code = 'bg-black/10 px-1 dark:bg-white/10';

// Test mode
const testMode = ref(props.art.test_mode);
function setTestMode(on: boolean) {
  testMode.value = on;
  router.patch(`${base}/test-mode`, { test_mode: on }, { preserveScroll: true, onError: () => (testMode.value = !on) });
}

// Command word
const commandForm = useForm({ command: props.art.command ?? '' });
const saveCommand = () => commandForm.post(`${base}/command`, { preserveScroll: true });
const word = computed(() => props.art.command ?? 'shape');

// Game rules
const rulesForm = useForm({
  max_stack: props.art.max_stack,
  multi_shape: props.art.multi_shape,
  max_per_chatter: props.art.max_per_chatter,
  budget: props.art.budget,
  idle_seconds: props.art.idle_seconds,
  cooldown_seconds: props.art.cooldown_seconds,
});
const saveRules = () => rulesForm.post(`${base}/rules`, { preserveScroll: true });

const intro = computed(() => {
  const shapes = props.art.multi_shape ? `up to ${props.art.max_per_chatter} shapes` : 'one shape';
  const each = props.art.multi_shape ? 'each with ' : '';
  return `Every viewer adds ${shapes} with !${word.value}, ${each}a number of points and a color from the palette on screen. When the stack is full, or nobody adds a shape for a while, the shapes turn into art.`;
});

// Palettes
const choiceForm = useForm({
  palette_mode: props.art.palette_mode,
  palettes_enabled: [...props.art.palettes_enabled],
  fixed_palette: props.art.fixed_palette ?? props.art.palettes[0]?.id ?? null,
});
const saveChoice = () => choiceForm.post(`${base}/palette-choice`, { preserveScroll: true });

const modes = [
  { value: 'random', label: 'Random', hint: 'A different palette every round, from the ones switched on.' },
  { value: 'rotation', label: 'In order', hint: 'The palettes switched on, one after another, in the order below.' },
  { value: 'fixed', label: 'Always the same', hint: 'Every round uses the one palette you pick.' },
] as const;

const ownCount = computed(() => props.art.palettes.filter((p) => p.own).length);

// One editor at a time: a new palette, or an edit of one of the streamer's own.
const editing = ref<string | 'new' | null>(null);
const paletteForm = useForm<{ name: string; colors: string[] }>({ name: '', colors: [] });

function startNew() {
  paletteForm.clearErrors();
  paletteForm.name = '';
  paletteForm.colors = ['#ff006e', '#3a86ff', '#06d6a0'];
  editing.value = 'new';
}

function startEdit(palette: Palette) {
  paletteForm.clearErrors();
  paletteForm.name = palette.name;
  paletteForm.colors = [...palette.colors];
  editing.value = palette.id;
}

function savePalette() {
  const options = { preserveScroll: true, onSuccess: () => (editing.value = null) };
  if (editing.value === 'new') paletteForm.post(`${base}/palettes`, options);
  else if (editing.value) paletteForm.put(`${base}/palettes/${editing.value}`, options);
}

function deletePalette(palette: Palette) {
  router.delete(`${base}/palettes/${palette.id}`, { preserveScroll: true });
}

const paletteError = computed(() => {
  const errors = paletteForm.errors as Record<string, string | undefined>;
  return errors.palette ?? errors.name ?? errors.colors ?? Object.entries(errors).find(([key]) => key.startsWith('colors.'))?.[1] ?? null;
});

// Formations
const formationsForm = useForm({ formations_enabled: [...props.art.formations_enabled], announce: props.art.announce });

/** One switch per id in a list: on adds the id, off takes it out. */
function withMember(list: string[], id: string, on: boolean): string[] {
  const rest = list.filter((item) => item !== id);
  return on ? [...rest, id] : rest;
}
const saveFormations = () => formationsForm.post(`${base}/formations`, { preserveScroll: true });

const roundLine = computed(() => {
  const r = props.art.round;
  if (!r) return `Waiting for the first !${word.value} in chat.`;
  if (r.state === 'revealing') return `Round ${r.number} is turning into art right now.`;
  if (r.state === 'cooldown') return `Round ${r.number} starts after the break between rounds.`;
  if (r.shapes === 0) return `Round ${r.number} is waiting for the first shape.`;
  return `Round ${r.number} has ${r.shapes} ${r.shapes === 1 ? 'shape' : 'shapes'} in the stack.`;
});
</script>

<template>
  <AppLayout :breadcrumbs="breadcrumbItems">
    <ProductNavStrip v-if="nav" :nav="nav" active="settings" />
    <Head title="Chat Makes Art Settings" />

    <SettingsLayout>
      <div class="space-y-6">
        <HeadingSmall title="Chat Makes Art" :description="intro" />

        <ProductSettingsBack v-if="back" :back="back" />

        <div class="space-y-1 border border-sidebar-border bg-sidebar-accent p-4 text-sm text-foreground">
          <p class="font-medium">Right now</p>
          <p>{{ roundLine }}</p>
        </div>

        <!-- Test mode -->
        <div class="space-y-3">
          <TestModeSwitch :on="testMode" @toggle="setTestMode(!testMode)" />
          <p class="text-sm text-foreground">
            Chat can only add shapes while you are live and the overlay is open in OBS. Test mode lets them play while you are offline too, and lets
            one viewer add as many shapes as they like, so you can fill a whole stack on your own.
          </p>
        </div>

        <Separator />

        <!-- Command word -->
        <form class="space-y-3" @submit.prevent="saveCommand">
          <div>
            <Label for="command">Chat command</Label>
            <p class="mt-1 text-sm text-muted-foreground">
              The word your viewers type. With <code :class="code">!{{ word }} 5 3</code> a viewer adds a shape with 5 points in color 3. A third
              number from 5 to 100 sets how see-through it is.
            </p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-sm text-foreground">!</span>
            <input id="command" v-model="commandForm.command" class="input-border h-10 w-48 flex-none px-3" maxlength="25" placeholder="shape" />
            <button type="submit" class="btn btn-primary" :disabled="commandForm.processing">Save</button>
          </div>
          <p v-if="commandForm.errors.command" class="text-sm text-destructive">{{ commandForm.errors.command }}</p>
        </form>

        <Separator />

        <!-- Game rules -->
        <form class="space-y-5" @submit.prevent="saveRules">
          <p class="text-sm font-medium text-foreground">Game rules</p>

          <div class="space-y-2">
            <Label for="max_stack">Shapes per round</Label>
            <p class="text-sm text-muted-foreground">The art starts as soon as the stack has this many shapes.</p>
            <input
              id="max_stack"
              v-model.number="rulesForm.max_stack"
              type="number"
              min="1"
              :max="art.limits.max_stack"
              class="input-border h-10 w-32 px-3"
            />
            <p v-if="rulesForm.errors.max_stack" class="text-sm text-destructive">{{ rulesForm.errors.max_stack }}</p>
          </div>

          <div class="space-y-2">
            <div class="flex items-center gap-3">
              <SettingSwitch id="multi_shape" v-model="rulesForm.multi_shape" label="Allow more than 1 shape per stack" />
              <label for="multi_shape" class="cursor-pointer text-sm font-medium text-foreground">Allow more than 1 shape per stack</label>
            </div>
            <p class="text-sm text-muted-foreground">Switched off, every viewer adds one shape per round.</p>
          </div>

          <div v-if="rulesForm.multi_shape" class="space-y-2">
            <Label for="max_per_chatter">Shapes per viewer</Label>
            <p class="text-sm text-muted-foreground">The most one viewer can add to a stack. It has to be lower than Shapes per round.</p>
            <input
              id="max_per_chatter"
              v-model.number="rulesForm.max_per_chatter"
              type="number"
              :min="art.limits.per_chatter_min"
              :max="rulesForm.max_stack - 1"
              class="input-border h-10 w-32 px-3"
            />
            <p v-if="rulesForm.errors.max_per_chatter" class="text-sm text-destructive">{{ rulesForm.errors.max_per_chatter }}</p>
          </div>

          <div class="space-y-2">
            <Label for="budget">Point budget</Label>
            <p class="text-sm text-muted-foreground">
              How many points all the shapes in one round can add up to. When a shape would go over, it gets the points that are left, and the art
              starts. A higher budget makes bigger art, but every point is a triangle OBS has to draw, so a higher budget can lower your overlay's
              frame rate. 200 is the default and still looks smooth.
            </p>
            <input
              id="budget"
              v-model.number="rulesForm.budget"
              type="number"
              :min="art.limits.budget_min"
              :max="art.limits.budget_max"
              step="10"
              class="input-border h-10 w-32 px-3"
            />
            <p v-if="rulesForm.errors.budget" class="text-sm text-destructive">{{ rulesForm.errors.budget }}</p>
          </div>

          <div class="space-y-2">
            <Label for="idle_seconds">Seconds to wait for the next shape</Label>
            <p class="text-sm text-muted-foreground">
              After the last shape, the art starts when nobody adds one for this long. Every new shape starts the wait again.
            </p>
            <input
              id="idle_seconds"
              v-model.number="rulesForm.idle_seconds"
              type="number"
              :min="art.limits.idle_min"
              :max="art.limits.idle_max"
              class="input-border h-10 w-32 px-3"
            />
            <p v-if="rulesForm.errors.idle_seconds" class="text-sm text-destructive">{{ rulesForm.errors.idle_seconds }}</p>
          </div>

          <div class="space-y-2">
            <Label for="cooldown_seconds">Seconds between rounds</Label>
            <p class="text-sm text-muted-foreground">A break after each round before chat can start the next one. 0 starts the next round at once.</p>
            <input
              id="cooldown_seconds"
              v-model.number="rulesForm.cooldown_seconds"
              type="number"
              min="0"
              :max="art.limits.cooldown_max"
              class="input-border h-10 w-32 px-3"
            />
            <p v-if="rulesForm.errors.cooldown_seconds" class="text-sm text-destructive">{{ rulesForm.errors.cooldown_seconds }}</p>
          </div>

          <p class="text-sm text-muted-foreground">Changes apply from the next round. The round chat is building keeps its rules.</p>
          <button type="submit" class="btn btn-primary" :disabled="rulesForm.processing">Save rules</button>
        </form>

        <Separator />

        <!-- Palettes -->
        <div class="space-y-4">
          <div>
            <p class="text-sm font-medium text-foreground">Palettes</p>
            <p class="mt-1 text-sm text-muted-foreground">
              The colors chat picks from, numbered on the overlay. Each round shows its palette before the first shape, so chat always knows what the
              numbers mean.
            </p>
          </div>

          <fieldset class="space-y-2">
            <legend class="sr-only">How rounds pick a palette</legend>
            <label v-for="mode in modes" :key="mode.value" class="flex cursor-pointer items-start gap-2 text-sm">
              <input v-model="choiceForm.palette_mode" type="radio" name="palette_mode" :value="mode.value" class="mt-1 cursor-pointer" />
              <span>
                <span class="font-medium text-foreground">{{ mode.label }}</span>
                <span class="block text-muted-foreground">{{ mode.hint }}</span>
              </span>
            </label>
          </fieldset>

          <ul class="space-y-3">
            <li v-for="palette in art.palettes" :key="palette.id" class="border border-sidebar-border p-3">
              <div class="flex flex-wrap items-center gap-3">
                <label v-if="choiceForm.palette_mode === 'fixed'" class="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
                  <input v-model="choiceForm.fixed_palette" type="radio" name="fixed_palette" :value="palette.id" class="cursor-pointer" />
                  {{ palette.name }}
                </label>
                <label v-else class="flex cursor-pointer items-center gap-2 text-sm font-medium text-foreground">
                  <SettingSwitch
                    :model-value="choiceForm.palettes_enabled.includes(palette.id)"
                    @update:model-value="choiceForm.palettes_enabled = withMember(choiceForm.palettes_enabled, palette.id, $event)"
                  />
                  {{ palette.name }}
                </label>
                <span class="flex flex-wrap gap-1" aria-hidden="true">
                  <span v-for="(color, i) in palette.colors" :key="i" class="inline-flex flex-col items-center text-[10px] text-muted-foreground">
                    <span class="size-5 rounded-full border border-black/20 dark:border-white/20" :style="{ backgroundColor: color }" />
                    {{ i + 1 }}
                  </span>
                </span>
                <span v-if="palette.own" class="ml-auto flex gap-2">
                  <button type="button" class="btn btn-chill" @click="startEdit(palette)">Edit</button>
                  <button type="button" class="btn btn-chill" :aria-label="`Delete ${palette.name}`" @click="deletePalette(palette)">
                    <Trash2 class="size-4" aria-hidden="true" />
                  </button>
                </span>
              </div>
              <ul v-if="palette.own && palette.warnings.length" class="mt-2 space-y-1 text-sm text-foreground">
                <li v-for="warning in palette.warnings" :key="warning" class="border-l-2 border-cyan-500 pl-2">{{ warning }}</li>
              </ul>
            </li>
          </ul>

          <p
            v-if="choiceForm.errors.palette_mode || choiceForm.errors.palettes_enabled || choiceForm.errors.fixed_palette"
            class="text-sm text-destructive"
          >
            {{ choiceForm.errors.palette_mode || choiceForm.errors.palettes_enabled || choiceForm.errors.fixed_palette }}
          </p>
          <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="btn btn-primary" :disabled="choiceForm.processing" @click="saveChoice">Save palettes</button>
            <button v-if="editing === null && ownCount < art.limits.own_palettes" type="button" class="btn btn-chill" @click="startNew">
              <Plus class="size-4" aria-hidden="true" /> Make your own palette
            </button>
          </div>

          <!-- Own palette editor -->
          <form v-if="editing !== null" class="space-y-3 border border-sidebar-border p-4" @submit.prevent="savePalette">
            <p class="text-sm font-medium text-foreground">{{ editing === 'new' ? 'A palette of your own' : 'Edit your palette' }}</p>
            <div class="space-y-1">
              <Label for="palette_name">Name</Label>
              <input id="palette_name" v-model="paletteForm.name" class="input-border h-10 w-64 px-3" maxlength="30" />
            </div>
            <div class="space-y-1">
              <p class="text-sm text-foreground">Colors, numbered for chat in this order</p>
              <div class="flex flex-wrap items-center gap-2">
                <span v-for="(_, i) in paletteForm.colors" :key="i" class="flex items-center gap-1 text-sm">
                  <span class="w-5 text-right text-muted-foreground">{{ i + 1 }}</span>
                  <ColorPicker v-model="paletteForm.colors[i]" opaque-hex :label="`Color ${i + 1}`" />
                  <button
                    v-if="paletteForm.colors.length > art.limits.colors_min"
                    type="button"
                    class="cursor-pointer text-muted-foreground hover:text-foreground"
                    :aria-label="`Remove color ${i + 1}`"
                    @click="paletteForm.colors.splice(i, 1)"
                  >
                    <X class="size-4" aria-hidden="true" />
                  </button>
                </span>
                <button
                  v-if="paletteForm.colors.length < art.limits.colors_max"
                  type="button"
                  class="btn btn-chill"
                  @click="paletteForm.colors.push('#ffffff')"
                >
                  <Plus class="size-4" aria-hidden="true" /> Color
                </button>
              </div>
            </div>
            <p class="text-sm text-muted-foreground">
              Saving tells you if two colors look too much alike, or if your overlay's blend mode will hide dark colors. A new palette is switched on
              at once; an edit shows from the next round.
            </p>
            <p v-if="paletteError" class="text-sm text-destructive">{{ paletteError }}</p>
            <div class="flex gap-2">
              <button type="submit" class="btn btn-primary" :disabled="paletteForm.processing">Save palette</button>
              <button type="button" class="btn btn-chill" @click="editing = null">Cancel</button>
            </div>
          </form>
        </div>

        <Separator />

        <!-- Formations -->
        <form class="space-y-4" @submit.prevent="saveFormations">
          <div>
            <p class="text-sm font-medium text-foreground">Formations</p>
            <p class="mt-1 text-sm text-muted-foreground">
              The shapes the art flies into. Every round takes the next one, and chat sees each one before any comes back. The rare ones are a lucky
              find instead, with the odds shown.
            </p>
          </div>
          <div class="grid gap-2 sm:grid-cols-2">
            <label v-for="formation in art.formations" :key="formation.id" class="flex cursor-pointer items-center gap-2 text-sm text-foreground">
              <SettingSwitch
                :model-value="formationsForm.formations_enabled.includes(formation.id)"
                @update:model-value="formationsForm.formations_enabled = withMember(formationsForm.formations_enabled, formation.id, $event)"
              />
              {{ formation.name }}
              <span v-if="formation.rare" class="text-muted-foreground">rare, 1 in {{ formation.odds }}</span>
            </label>
          </div>

          <div class="flex items-center gap-3">
            <SettingSwitch id="announce" v-model="formationsForm.announce" label="Name the formation in chat" />
            <label for="announce" class="cursor-pointer text-sm font-medium text-foreground">Name the formation in chat</label>
          </div>
          <p class="text-sm text-foreground">
            The bot names each formation in chat as it shows, and makes a big deal of a rare one. It only speaks when it is a moderator in your
            channel: type <code :class="code">/mod overlabels</code> in your chat. The name on the overlay itself is a switch in the designer.
          </p>

          <p v-if="formationsForm.errors.formations_enabled" class="text-sm text-destructive">{{ formationsForm.errors.formations_enabled }}</p>
          <button type="submit" class="btn btn-primary" :disabled="formationsForm.processing">Save formations</button>
        </form>

        <Separator />

        <div class="space-y-2 text-sm">
          <p class="font-medium text-foreground">The look</p>
          <p class="text-muted-foreground">
            Blend mode, spin, the order the triangles fly in, how the art leaves and the text colors are in the
            <Link href="/products/chat-makes-art/design" class="underline">designer</Link>.
            <Link href="/help/chat-makes-art" class="underline">How the game works</Link>
          </p>
        </div>
      </div>
    </SettingsLayout>
  </AppLayout>
</template>
