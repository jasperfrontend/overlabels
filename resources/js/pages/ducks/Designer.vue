<script setup lang="ts">
// Duck Designer (/ducks): a viewer designs their own Duck'n Quack duck from the
// shared duck template - colours and switches only, never pixels - saves up to
// `maxSaved`, and picks the one that swims when they type !duck ("Use this
// duck"). Saving never changes the active duck. Laid out like the product
// designer (controls left, preview right) without the app chrome: viewers are
// not streamers, so there is no app around it to show them.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { DESIGNER_PREVIEW_SCALE } from '@/ducks/duckDesignCanvas';
import { DESIGN_PATCHES, type DuckDesign, type Patch, SPECIES, speciesDesign } from '@/ducks/duckSprites';

interface SavedDuck {
  id: string;
  design: DuckDesign;
  active: boolean;
}

const props = defineProps<{
  loggedIn: boolean;
  viewer: { name: string; avatar: string | null } | null;
  designs: SavedDuck[];
  maxSaved: number;
}>();

const MALLARD = SPECIES.findIndex((s) => s.key === 'mallard');

/** Start from a preset given as ?from=<key> (the 27-ducks gallery links here), else the Mallard. */
function startingDesign(): DuckDesign {
  const from = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('from') : null;
  const index = SPECIES.findIndex((s) => s.key === from);
  return speciesDesign(index >= 0 ? index : MALLARD);
}

const design = ref<DuckDesign>(startingDesign());

type ColourRegion = 'H' | 'K' | 'E' | 'P' | 'N' | 'R' | 'W' | 'F' | 'S' | 'T' | 'B';

const COLOUR_GROUPS: { title: string; regions: { key: ColourRegion; label: string }[] }[] = [
  {
    title: 'Head',
    regions: [
      { key: 'H', label: 'Head' },
      { key: 'K', label: 'Crown' },
      { key: 'E', label: 'Eye' },
      { key: 'B', label: 'Bill' },
    ],
  },
  {
    title: 'Body',
    regions: [
      { key: 'N', label: 'Neck ring' },
      { key: 'R', label: 'Breast' },
      { key: 'W', label: 'Back' },
      { key: 'F', label: 'Flank' },
      { key: 'S', label: 'Wing mark' },
      { key: 'T', label: 'Tail' },
    ],
  },
];

const PATCH_LABELS: Record<Patch, string> = {
  eyeband: 'Eye band',
  crescent: 'Crescent',
  bigwhite: 'Big white cheek',
  spot: 'Cheek spot',
  nape: 'Nape',
  harlequin: 'Harlequin marks',
  hood: 'Hood',
  cheekdark: 'Dark cheek',
  mandarin: 'Mandarin stripe',
  face: 'Face mask',
  neckstripe: 'Neck stripe',
  whitecheek: 'White cheek',
  wood: 'Wood duck stripes',
};

/** A region's colour as the picker shows it; the eye and patch have defaults when unset. */
function colourOf(region: ColourRegion): string {
  if (region === 'E') return design.value.E ?? '#111111';
  if (region === 'P') return design.value.P ?? '#ffffff';
  return design.value[region];
}

function setColour(region: ColourRegion, value: string): void {
  const hex = value.trim().toLowerCase();
  if (!/^#[0-9a-f]{6}$/.test(hex)) return;
  design.value = { ...design.value, [region]: hex };
}

type Bill = 'normal' | 'bigbill' | 'longbill' | 'knob';

const bill = computed<Bill>({
  get: () => (design.value.bigbill ? 'bigbill' : design.value.longbill ? 'longbill' : design.value.knob ? 'knob' : 'normal'),
  set: (value) => {
    design.value = { ...design.value, bigbill: value === 'bigbill', longbill: value === 'longbill', knob: value === 'knob' };
  },
});

function setSwitch<K extends 'patch' | 'crest' | 'tail'>(key: K, value: string): void {
  design.value = { ...design.value, [key]: value === '' ? undefined : value };
}

/** The design as it is saved: unset switches and false flags left out, the patch colour only with a patch. */
function cleanDesign(): DuckDesign {
  const d = design.value;
  const out: DuckDesign = { H: d.H, K: d.K, N: d.N, R: d.R, F: d.F, W: d.W, S: d.S, T: d.T, B: d.B };
  if (d.E) out.E = d.E;
  if (d.patch) {
    out.patch = d.patch;
    out.P = d.P ?? '#ffffff';
  }
  if (d.crest) out.crest = d.crest;
  if (d.tail) out.tail = d.tail;
  for (const flag of ['big', 'knob', 'longbill', 'bigbill', 'sail'] as const) if (d[flag]) out[flag] = true;
  if (d.preset) out.preset = d.preset;
  return out;
}

const atCap = computed(() => props.designs.length >= props.maxSaved);
const busy = ref(false);
const page = usePage();
const saveError = computed(() => (page.props.errors as Record<string, string> | undefined)?.design ?? null);

function save(): void {
  if (!props.loggedIn || atCap.value) return;
  busy.value = true;
  // A design is only strings and booleans: safe as form data.
  const payload = { ...cleanDesign() } as Record<string, string | boolean>;
  router.post('/ducks/designs', { design: payload }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

function useDuck(id: string | null): void {
  busy.value = true;
  router.post('/ducks/active', { id }, { preserveScroll: true, onFinish: () => (busy.value = false) });
}

const confirmingDelete = ref<string | null>(null);

function remove(id: string): void {
  busy.value = true;
  router.delete(`/ducks/designs/${id}`, {
    preserveScroll: true,
    onFinish: () => {
      busy.value = false;
      confirmingDelete.value = null;
    },
  });
}

function load(saved: SavedDuck): void {
  design.value = { ...saved.design };
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

const presetName = computed(() => SPECIES.find((s) => s.key === design.value.preset)?.name ?? null);
</script>

<template>
  <Head title="Duck Designer" />

  <div class="min-h-screen bg-background text-foreground">
    <header class="border-b border-sidebar-border">
      <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
        <p class="font-semibold">Duck Designer</p>
        <nav class="flex flex-wrap items-center gap-4 text-sm">
          <template v-if="loggedIn">
            <a href="#saved" class="cursor-pointer text-muted-foreground hover:text-foreground"
              >Your saved ducks ({{ designs.length }}/{{ maxSaved }})</a
            >
            <span v-if="viewer" class="flex items-center gap-2">
              <img v-if="viewer.avatar" :src="viewer.avatar" alt="" class="h-6 w-6 rounded-full" />
              {{ viewer.name }}
            </span>
            <Link href="/logout" method="post" as="button" class="btn btn-sm btn-cancel cursor-pointer">Log out</Link>
          </template>
          <a v-else href="/ducks/login" class="btn btn-sm btn-primary cursor-pointer">Log in with Twitch</a>
        </nav>
      </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-8">
      <h1 class="mb-2 text-3xl font-bold tracking-tight">Design your own duck</h1>
      <p class="mb-8 max-w-2xl text-muted-foreground">
        Whenever you type <code class="font-mono">!duck</code> in a channel that plays Duck'n Quack, the duck you pick here swims in. Start from one
        of the 27 ducks, make it yours, save it, and press "Use this duck".
      </p>

      <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]">
        <!-- Controls -->
        <div class="flex flex-col gap-6">
          <section v-for="group in COLOUR_GROUPS" :key="group.title" class="flex flex-col gap-2">
            <h2 class="text-sm font-semibold">{{ group.title }}</h2>
            <div class="grid grid-cols-2 gap-2">
              <label v-for="region in group.regions" :key="region.key" class="flex items-center gap-2 text-sm">
                <input
                  type="color"
                  :value="colourOf(region.key)"
                  :aria-label="`${region.label} colour`"
                  class="h-8 w-10 shrink-0 cursor-pointer border border-border bg-transparent"
                  @input="setColour(region.key, ($event.target as HTMLInputElement).value)"
                />
                {{ region.label }}
              </label>
            </div>
          </section>

          <section class="flex flex-col gap-3">
            <h2 class="text-sm font-semibold">Shape</h2>
            <label class="flex flex-col gap-1 text-sm">
              Head patch
              <div class="flex items-center gap-2">
                <select
                  class="min-w-0 flex-1 cursor-pointer rounded-sm border border-border bg-background px-2 py-1.5"
                  :value="design.patch ?? ''"
                  @change="setSwitch('patch', ($event.target as HTMLSelectElement).value)"
                >
                  <option value="">None</option>
                  <option v-for="patch in DESIGN_PATCHES" :key="patch" :value="patch">{{ PATCH_LABELS[patch] }}</option>
                </select>
                <input
                  v-if="design.patch"
                  type="color"
                  :value="colourOf('P')"
                  aria-label="Patch colour"
                  class="h-8 w-10 shrink-0 cursor-pointer border border-border bg-transparent"
                  @input="setColour('P', ($event.target as HTMLInputElement).value)"
                />
              </div>
            </label>
            <label class="flex flex-col gap-1 text-sm">
              Crest
              <select
                class="cursor-pointer rounded-sm border border-border bg-background px-2 py-1.5"
                :value="design.crest ?? ''"
                @change="setSwitch('crest', ($event.target as HTMLSelectElement).value)"
              >
                <option value="">None</option>
                <option value="tuft">Tuft</option>
                <option value="slick">Slicked back</option>
                <option value="big">Big fan</option>
              </select>
            </label>
            <label class="flex flex-col gap-1 text-sm">
              Bill
              <select v-model="bill" class="cursor-pointer rounded-sm border border-border bg-background px-2 py-1.5">
                <option value="normal">Normal</option>
                <option value="bigbill">Wide</option>
                <option value="longbill">Long</option>
                <option value="knob">Knob</option>
              </select>
            </label>
            <label class="flex flex-col gap-1 text-sm">
              Tail
              <select
                class="cursor-pointer rounded-sm border border-border bg-background px-2 py-1.5"
                :value="design.tail ?? ''"
                @change="setSwitch('tail', ($event.target as HTMLSelectElement).value)"
              >
                <option value="">Normal</option>
                <option value="long">Long</option>
                <option value="stiff">Stiff</option>
              </select>
            </label>
            <label class="flex cursor-pointer items-center gap-2 text-sm">
              <input
                type="checkbox"
                class="cursor-pointer"
                :checked="!!design.big"
                @change="design = { ...design, big: ($event.target as HTMLInputElement).checked }"
              />
              Big head
            </label>
            <label class="flex cursor-pointer items-center gap-2 text-sm">
              <input
                type="checkbox"
                class="cursor-pointer"
                :checked="!!design.sail"
                @change="design = { ...design, sail: ($event.target as HTMLInputElement).checked }"
              />
              Wing sail
            </label>
          </section>
        </div>

        <!-- Preview, presets, save -->
        <div class="flex flex-col gap-6">
          <section>
            <div class="flex justify-center border-b-4 border-sky-500/40 bg-sky-500/10 px-4 pt-10 pb-2">
              <DuckCanvas :design="design" :scale="DESIGNER_PREVIEW_SCALE" label="Your duck" />
            </div>
            <p class="mt-2 text-sm text-muted-foreground">
              <template v-if="presetName">Started from the {{ presetName }}.</template>
            </p>
          </section>

          <section class="flex flex-col gap-2">
            <template v-if="loggedIn">
              <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-primary cursor-pointer" :disabled="busy || atCap" @click="save">Save this duck</button>
                <span class="text-sm text-muted-foreground">
                  <template v-if="atCap">{{ maxSaved }} ducks saved, which is the most there is room for. Delete one to save another.</template>
                  <template v-else>Saving keeps it in your saved ducks. It swims once you press "Use this duck".</template>
                </span>
              </div>
              <p v-if="saveError" class="text-sm text-red-600 dark:text-red-400">{{ saveError }}</p>
            </template>
            <div v-else class="flex flex-wrap items-center gap-3">
              <a href="/ducks/login" class="btn btn-primary cursor-pointer">Log in with Twitch to save it</a>
              <span class="text-sm text-muted-foreground">Twitch tells us who you are. We ask for nothing else.</span>
            </div>
          </section>

          <section class="flex flex-col gap-2">
            <h2 class="text-sm font-semibold">Start from one of the 27</h2>
            <div class="grid grid-cols-[repeat(auto-fill,minmax(5.5rem,1fr))] gap-2">
              <button
                v-for="(species, i) in SPECIES"
                :key="species.key"
                type="button"
                class="flex cursor-pointer flex-col items-center gap-1 border px-1 py-2 text-center text-xs leading-tight"
                :class="design.preset === species.key ? 'border-sky-500 bg-sky-500/10' : 'border-border hover:border-foreground/40'"
                :title="species.name"
                @click="design = speciesDesign(i)"
              >
                <DuckCanvas :design="speciesDesign(i)" :scale="2" :label="species.name" />
                {{ species.name }}
              </button>
            </div>
          </section>
        </div>
      </div>

      <section v-if="loggedIn" id="saved" class="mt-12 scroll-mt-6">
        <h2 class="mb-1 text-xl font-bold">Your saved ducks</h2>
        <p class="mb-4 text-sm text-muted-foreground">
          {{ designs.length }} of {{ maxSaved }}. The one marked "Swimming" is the duck you get when you type <code class="font-mono">!duck</code>.
        </p>
        <p v-if="!designs.length" class="text-sm text-muted-foreground">Nothing saved yet. Design a duck above and press "Save this duck".</p>
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(12rem,1fr))] gap-3">
          <li
            v-for="saved in designs"
            :key="saved.id"
            class="flex flex-col gap-3 border p-3"
            :class="saved.active ? 'border-sky-500' : 'border-border'"
          >
            <div class="flex justify-center py-2">
              <DuckCanvas :design="saved.design" :scale="4" label="A saved duck" />
            </div>
            <p v-if="saved.active" class="text-sm font-semibold text-sky-600 dark:text-sky-400">Swimming</p>
            <div class="flex flex-wrap gap-1.5">
              <button v-if="!saved.active" type="button" class="btn btn-sm btn-secondary cursor-pointer" :disabled="busy" @click="useDuck(saved.id)">
                Use this duck
              </button>
              <button v-else type="button" class="btn btn-sm btn-cancel cursor-pointer" :disabled="busy" @click="useDuck(null)">Stop using it</button>
              <button type="button" class="btn btn-sm btn-cancel cursor-pointer" :disabled="busy" @click="load(saved)">Load</button>
              <template v-if="confirmingDelete === saved.id">
                <button type="button" class="btn btn-sm btn-danger cursor-pointer" :disabled="busy" @click="remove(saved.id)">Delete it</button>
                <button type="button" class="btn btn-sm btn-cancel cursor-pointer" @click="confirmingDelete = null">Keep</button>
              </template>
              <button v-else type="button" class="btn btn-sm btn-cancel cursor-pointer" :disabled="busy" @click="confirmingDelete = saved.id">
                Delete
              </button>
            </div>
          </li>
        </ul>
      </section>
    </main>
  </div>
</template>
