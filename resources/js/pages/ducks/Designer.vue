<script setup lang="ts">
// Duck Designer (/ducks): a viewer designs their own Duck'n Quack duck from the
// shared duck template - colours and switches only, never pixels - saves up to
// `maxSaved`, and picks the one that swims when they type !duck ("Use this
// duck"). Saving never changes the active duck. Laid out like the product
// designer (controls left, preview right) without the app chrome: viewers are
// not streamers, so there is no app around it to show them.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import MintPanel, { type MintPicks, type MintSheen } from '@/components/ducks/MintPanel.vue';
import { ColorPicker } from '@/components/ui/color-picker';
import { DESIGNER_PREVIEW_SCALE } from '@/ducks/duckDesignCanvas';
import { decodeDesign, encodeDesign, readDraft, writeDraft } from '@/ducks/duckDesignLink';
import { DESIGN_PATCHES, type DuckDesign, type Patch, SPECIES, speciesDesign } from '@/ducks/duckSprites';

interface SavedDuck {
  id: string;
  design: DuckDesign;
  active: boolean;
  /** Its number once minted; a minted duck never changes. */
  number: number | null;
}

interface MintState {
  picks: MintPicks;
  pending: { design_id: string; number: number; expires_at: string } | null;
  left_today: number;
  /** The sheens the viewer can put on a duck, and the border colour to start from (E6). */
  closet: MintSheen[];
  default_color: string;
}

const props = defineProps<{
  loggedIn: boolean;
  viewer: { name: string; avatar: string | null } | null;
  designs: SavedDuck[];
  maxSaved: number;
  /** The saved duck a share link (?duck=<id>) names, if it still exists. */
  sharedDesign: DuckDesign | null;
  /** Minting (Part D): the viewer's number picks and pending mint. Null for a guest. */
  mint: MintState | null;
  /** After the switch-over (Part D, E7) only a minted duck swims. */
  mintRequired: boolean;
  /** A viewer account can delete itself here; a streamer's is deleted in its settings. */
  canDeleteAccount: boolean;
}>();

/** Whether "Use this duck" can make it swim: always, until the switch-over (E7); then only once minted. */
function canSwim(saved: SavedDuck): boolean {
  return !props.mintRequired || saved.number !== null;
}

const MALLARD = SPECIES.findIndex((s) => s.key === 'mallard');

/**
 * Where the bench starts, first match wins: a shared saved duck (?duck=, from
 * the server), a design link (?d=), a preset
 * from the 27-ducks gallery (?from=<key>), the duck this browser last had on
 * the bench (which is what survives the Twitch login: it returns to a bare
 * /ducks), else the Mallard.
 */
function startingDesign(): DuckDesign {
  if (typeof window === 'undefined') return speciesDesign(MALLARD);
  if (props.sharedDesign) return { ...props.sharedDesign };
  const params = new URLSearchParams(window.location.search);
  const shared = decodeDesign(params.get('d'));
  if (shared) return shared;
  const index = SPECIES.findIndex((s) => s.key === params.get('from'));
  if (index >= 0) return speciesDesign(index);
  const draft = readDraft();
  restoredDraft = draft !== null;
  return draft ?? speciesDesign(MALLARD);
}

/** True when the bench came back from this browser's draft, so its link is written at once. */
let restoredDraft = false;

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

/**
 * Every edit keeps this browser's draft at once and, once the edits settle,
 * rewrites the address bar to /ducks?d=<design>.
 *
 * Through router.replace (a client-side visit: no request, the same component
 * kept), never window.history.replaceState: Inertia writes history from its
 * own idea of the page URL, asynchronously, so a URL set behind its back is
 * put back to the old one (seen in Firefox, 2026-12-03). Replace, never push:
 * an edit is not a place you travelled to, so Back still leaves the page.
 */
const URL_SETTLE_MS = 300;
let urlTimer: ReturnType<typeof setTimeout> | null = null;

function rememberUrl(code: string): void {
  const url = new URL(window.location.href);
  url.searchParams.delete('from');
  url.searchParams.delete('duck');
  url.searchParams.set('d', code);
  router.replace({ url: url.pathname + url.search + url.hash, preserveState: true, preserveScroll: true });
}

function remember(): void {
  const code = encodeDesign(cleanDesign());
  writeDraft(code);
  if (urlTimer) clearTimeout(urlTimer);
  urlTimer = setTimeout(() => rememberUrl(code), URL_SETTLE_MS);
}

watch(design, remember, { deep: true });
// A restored draft on a bare /ducks: show its link now, so copying the
// address bar before the first edit does not share a Mallard.
onMounted(() => {
  if (restoredDraft) rememberUrl(encodeDesign(cleanDesign()));
});
onBeforeUnmount(() => {
  if (urlTimer) clearTimeout(urlTimer);
});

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

/**
 * A saved duck's share link. Only saved ducks have one: their preview card
 * (og:image) is drawn by the server, and saved ducks are the bounded set it
 * will draw (see DuckDesignController::sharedDuck). "Link copied" in the
 * button itself is the confirmation.
 */
const copiedShare = ref<string | null>(null);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;

function share(id: string): void {
  void navigator.clipboard.writeText(`${window.location.origin}/ducks?duck=${id}`).then(() => {
    copiedShare.value = id;
    if (copiedTimer) clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => (copiedShare.value = null), 2000);
  });
}

function load(saved: SavedDuck): void {
  design.value = { ...saved.design };
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

/** The saved duck whose mint step is open, if any. */
const minting = ref<string | null>(null);

function openMint(id: string): void {
  minting.value = id;
  window.setTimeout(() => document.getElementById('mint')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 0);
}

// A duck waiting to be minted gets minted on Twitch, in another tab: coming
// back here shows it minted without a reload.
function refreshAfterMint(): void {
  if (document.visibilityState === 'visible' && props.mint?.pending) router.reload({ only: ['designs', 'mint'] });
}
onMounted(() => document.addEventListener('visibilitychange', refreshAfterMint));
onBeforeUnmount(() => document.removeEventListener('visibilitychange', refreshAfterMint));

const pendingUntil = computed(() =>
  props.mint?.pending ? new Date(props.mint.pending.expires_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '',
);

// "Delete my account": two steps, the second a typed confirmation, as in the streamer settings.
const deletingAccount = ref(false);
const deleteConfirm = ref('');
const deleteError = computed(() => (page.props.errors as Record<string, string> | undefined)?.confirmation ?? null);

function deleteAccount(): void {
  busy.value = true;
  router.delete('/ducks/account', { data: { confirmation: deleteConfirm.value }, onFinish: () => (busy.value = false) });
}

function cancelDeleteAccount(): void {
  deletingAccount.value = false;
  deleteConfirm.value = '';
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
      <p class="mb-2 text-sm text-muted-foreground">
        The Duck Designer is part of our
        <a href="/products/duckn-quack" class="cursor-pointer text-foreground underline underline-offset-2 hover:no-underline"
          >Duck'n Quack Twitch Chat Game</a
        >.
      </p>
      <h1 class="mb-2 text-3xl font-bold tracking-tight">Design your own duck</h1>
      <p class="mb-8 max-w-2xl text-muted-foreground">
        Whenever you type <code class="font-mono">!duck</code> in a channel that plays Duck'n Quack, the duck you pick here swims in. Start from one
        of the 27 ducks, make it yours, save it, and
        <template v-if="mintRequired">mint it in the Duck'n Quack panel on Twitch.</template>
        <template v-else>press "Use this duck".</template>
      </p>

      <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,24rem)_minmax(0,1fr)]">
        <!-- Controls -->
        <div class="flex flex-col gap-6">
          <section v-for="group in COLOUR_GROUPS" :key="group.title" class="flex flex-col gap-2">
            <h2 class="text-sm font-semibold">{{ group.title }}</h2>
            <div class="grid grid-cols-2 gap-2">
              <div v-for="region in group.regions" :key="region.key" class="flex items-center gap-2 text-sm">
                <ColorPicker
                  opaque-hex
                  :model-value="colourOf(region.key)"
                  :label="region.label"
                  @update:model-value="setColour(region.key, $event)"
                />
                {{ region.label }}
              </div>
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
                <ColorPicker v-if="design.patch" opaque-hex :model-value="colourOf('P')" label="Patch" @update:model-value="setColour('P', $event)" />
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
                  <template v-else-if="mintRequired">Saving keeps it in your saved ducks. It swims once you mint it.</template>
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
        <p v-if="mint?.pending" class="mb-4 border border-sky-500 p-3 text-sm">
          Duck #{{ mint.pending.number.toLocaleString() }} is ready to mint until {{ pendingUntil }}. Open the Duck'n Quack panel in any channel on
          Twitch to mint it for 100 Bits.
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
            <a
              v-if="saved.number !== null"
              :href="`/ducks/minted/${saved.number}`"
              target="_blank"
              rel="noopener"
              class="text-sm font-semibold text-sky-600 underline-offset-4 hover:underline dark:text-sky-400"
            >
              Duck #{{ saved.number.toLocaleString() }}: see its card
            </a>
            <p v-else-if="mint?.pending?.design_id === saved.id" class="text-sm">Ready to mint as #{{ mint.pending.number.toLocaleString() }}</p>
            <p v-if="saved.active && canSwim(saved)" class="text-sm font-semibold text-sky-600 dark:text-sky-400">Swimming</p>
            <p v-else-if="saved.active" class="text-sm text-muted-foreground">Picked, but only a minted duck swims</p>
            <div class="flex flex-wrap gap-1.5">
              <button
                v-if="!saved.active && canSwim(saved)"
                type="button"
                class="btn btn-sm btn-secondary cursor-pointer"
                :disabled="busy"
                @click="useDuck(saved.id)"
              >
                Use this duck
              </button>
              <button v-else-if="saved.active" type="button" class="btn btn-sm btn-cancel cursor-pointer" :disabled="busy" @click="useDuck(null)">
                Stop using it
              </button>
              <button type="button" class="btn btn-sm btn-cancel cursor-pointer" :disabled="busy" @click="load(saved)">Load</button>
              <button
                v-if="mint && saved.number === null && mint.pending?.design_id !== saved.id"
                type="button"
                class="btn btn-sm btn-cancel cursor-pointer"
                :disabled="busy"
                @click="openMint(saved.id)"
              >
                Mint it
              </button>
              <button type="button" class="btn btn-sm btn-cancel cursor-pointer" @click="share(saved.id)">
                {{ copiedShare === saved.id ? 'Link copied' : 'Share' }}
              </button>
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

        <div v-if="mint && minting && designs.some((d) => d.id === minting)" id="mint" class="mt-6 scroll-mt-6">
          <MintPanel
            :design-id="minting"
            :viewer-name="viewer?.name ?? ''"
            :picks="mint.picks"
            :left-today="mint.left_today"
            :closet="mint.closet"
            :default-color="mint.default_color"
            @close="minting = null"
          />
        </div>
      </section>

      <section v-if="canDeleteAccount" class="mt-12 border-t pt-6" aria-labelledby="delete-account-heading">
        <h2 id="delete-account-heading" class="mb-1 text-base font-semibold">Delete my account</h2>
        <p class="mb-3 text-sm text-muted-foreground">
          Deletes your Overlabels account and every duck you saved. Minted ducks go too: their cards go offline, they stop swimming, and their numbers
          are never used again. Bits spent on them are not refunded.
        </p>
        <button v-if="!deletingAccount" type="button" class="btn btn-sm btn-danger cursor-pointer" @click="deletingAccount = true">
          Delete my account
        </button>
        <form v-else class="flex flex-col gap-2" @submit.prevent="deleteAccount">
          <label for="delete-account-confirm" class="text-sm">Type <strong>DELETE ACCOUNT</strong> to confirm.</label>
          <div class="flex flex-wrap items-center gap-2">
            <input id="delete-account-confirm" v-model="deleteConfirm" autocomplete="off" class="input-border w-56 flex-none" />
            <button
              type="submit"
              class="btn btn-sm btn-danger cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="busy || deleteConfirm !== 'DELETE ACCOUNT'"
            >
              Delete it for good
            </button>
            <button type="button" class="btn btn-sm btn-cancel cursor-pointer" @click="cancelDeleteAccount">Keep my account</button>
          </div>
          <p v-if="deleteError" class="text-sm text-destructive">{{ deleteError }}</p>
        </form>
      </section>
    </main>
  </div>
</template>
