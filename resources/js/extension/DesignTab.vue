<script setup lang="ts">
// The panel's Design tab (XP4): the duck on the bench, pinned under the tabs
// with Save, and three ways to change it - Colours, Shape, and Start from one
// of the 27. The same editing rules as the Duck Designer on /ducks
// (duckDesignEditing). Anyone can design; Save is what asks who you are.
import { onBeforeUnmount, ref } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import {
  BILL_LABELS,
  billOf,
  COLOUR_GROUPS,
  type ColourRegion,
  colourOf,
  CREST_LABELS,
  normalHex,
  PATCH_LABELS,
  TAIL_LABELS,
  withBill,
} from '@/ducks/duckDesignEditing';
import { DESIGN_PATCHES, type DuckDesign, SPECIES, speciesDesign } from '@/ducks/duckSprites';
import { panel, saveDraft } from './panelStore';

type Section = 'colours' | 'shape' | 'start';

const section = ref<Section>('colours');
const openRegion = ref<ColourRegion>('H');

/** One tap colours: greens, browns, greys, and a few loud ones. */
const QUICK = [
  '#1b6b3a',
  '#0f3d24',
  '#2f855a',
  '#7cc68f',
  '#e8e2d0',
  '#a38b6d',
  '#5b4636',
  '#111111',
  '#f2f2f2',
  '#9aa5b1',
  '#3b4a5a',
  '#1e3a8a',
  '#0ea5e9',
  '#be185d',
  '#c2410c',
  '#6d28d9',
];

const species = SPECIES.map((s, i) => ({ key: s.key, name: s.name, design: speciesDesign(i) }));

function edit(change: Partial<DuckDesign>): void {
  panel.draft = { ...panel.draft, ...change };
}

function setColour(region: ColourRegion, value: string): void {
  const hex = normalHex(value);
  if (hex) edit({ [region]: hex });
}

/** A half-typed colour stays in the box; leaving it puts the duck's own colour back. */
function settleHex(event: Event, region: ColourRegion): void {
  (event.target as HTMLInputElement).value = colourOf(panel.draft, region);
}

function setSwitch(key: 'patch' | 'crest' | 'tail', value: string): void {
  edit({ [key]: value === '' ? undefined : value });
}

const saved = ref(false);
let savedTimer: ReturnType<typeof setTimeout> | null = null;

async function save(): Promise<void> {
  saved.value = false;
  if (!(await saveDraft())) return;
  saved.value = true;
  if (savedTimer) clearTimeout(savedTimer);
  savedTimer = setTimeout(() => (saved.value = false), 2000);
}

onBeforeUnmount(() => {
  if (savedTimer) clearTimeout(savedTimer);
});
</script>

<template>
  <div class="bench">
    <div class="stage">
      <DuckCanvas class="duck" :design="panel.draft" :scale="5" label="Your duck" />
      <button type="button" class="primary save" :disabled="panel.busy" @click="save">{{ saved ? 'Saved' : 'Save' }}</button>
    </div>
    <div class="switch" role="tablist">
      <button type="button" role="tab" :aria-selected="section === 'colours'" @click="section = 'colours'">Colours</button>
      <button type="button" role="tab" :aria-selected="section === 'shape'" @click="section = 'shape'">Shape</button>
      <button type="button" role="tab" :aria-selected="section === 'start'" @click="section = 'start'">Start from</button>
    </div>
  </div>

  <div v-if="section === 'colours'" class="pane">
    <template v-for="group in COLOUR_GROUPS" :key="group.title">
      <h2 class="label">{{ group.title }}</h2>
      <template v-for="region in group.regions" :key="region.key">
        <div v-if="openRegion === region.key" class="colour-editor">
          <div class="colour-row">
            <span class="strong">{{ region.label }}</span>
            <span class="colour-value"
              >{{ colourOf(panel.draft, region.key) }}<span class="chip" :style="{ background: colourOf(panel.draft, region.key) }"
            /></span>
          </div>
          <div class="quick">
            <button
              v-for="colour in QUICK"
              :key="colour"
              type="button"
              :aria-label="colour"
              :style="{ background: colour }"
              @click="setColour(region.key, colour)"
            />
          </div>
          <div class="hex">
            <label
              >Hex
              <input
                :value="colourOf(panel.draft, region.key)"
                spellcheck="false"
                autocomplete="off"
                @input="setColour(region.key, ($event.target as HTMLInputElement).value)"
                @change="settleHex($event, region.key)"
            /></label>
            <label class="more"
              >More
              <input
                type="color"
                :value="colourOf(panel.draft, region.key)"
                :aria-label="`${region.label}, any colour`"
                @input="setColour(region.key, ($event.target as HTMLInputElement).value)"
            /></label>
          </div>
        </div>
        <button v-else type="button" class="colour-row row" @click="openRegion = region.key">
          <span>{{ region.label }}</span>
          <span class="colour-value"
            >{{ colourOf(panel.draft, region.key) }}<span class="chip" :style="{ background: colourOf(panel.draft, region.key) }"
          /></span>
        </button>
      </template>
    </template>
  </div>

  <div v-else-if="section === 'shape'" class="pane shape">
    <label class="label"
      >Head patch
      <span class="patch">
        <select :value="panel.draft.patch ?? ''" @change="setSwitch('patch', ($event.target as HTMLSelectElement).value)">
          <option value="">None</option>
          <option v-for="patch in DESIGN_PATCHES" :key="patch" :value="patch">{{ PATCH_LABELS[patch] }}</option>
        </select>
        <span v-if="panel.draft.patch" class="patch-colour" :style="{ background: colourOf(panel.draft, 'P') }">
          <input
            type="color"
            :value="colourOf(panel.draft, 'P')"
            :aria-label="`Patch colour, ${colourOf(panel.draft, 'P')}`"
            @input="setColour('P', ($event.target as HTMLInputElement).value)"
          />
        </span>
      </span>
    </label>

    <div class="choices">
      <span class="label">Crest</span>
      <div class="options">
        <button
          v-for="[value, name] in CREST_LABELS"
          :key="value"
          type="button"
          :aria-pressed="(panel.draft.crest ?? '') === value"
          @click="setSwitch('crest', value)"
        >
          {{ name }}
        </button>
      </div>
    </div>
    <div class="choices">
      <span class="label">Bill</span>
      <div class="options">
        <button
          v-for="[value, name] in BILL_LABELS"
          :key="value"
          type="button"
          :aria-pressed="billOf(panel.draft) === value"
          @click="panel.draft = withBill(panel.draft, value)"
        >
          {{ name }}
        </button>
      </div>
    </div>
    <div class="choices">
      <span class="label">Tail</span>
      <div class="options">
        <button
          v-for="[value, name] in TAIL_LABELS"
          :key="value"
          type="button"
          :aria-pressed="(panel.draft.tail ?? '') === value"
          @click="setSwitch('tail', value)"
        >
          {{ name }}
        </button>
      </div>
    </div>

    <div class="checks">
      <label class="row"
        >Big head <input type="checkbox" :checked="!!panel.draft.big" @change="edit({ big: ($event.target as HTMLInputElement).checked })"
      /></label>
      <label class="row"
        >Wing sail <input type="checkbox" :checked="!!panel.draft.sail" @change="edit({ sail: ($event.target as HTMLInputElement).checked })"
      /></label>
    </div>
  </div>

  <div v-else class="pane">
    <p class="muted start-line">Pick one of the 27, then make it yours.</p>
    <div class="species">
      <button v-for="sp in species" :key="sp.key" type="button" :aria-pressed="panel.draft.preset === sp.key" @click="panel.draft = { ...sp.design }">
        <DuckCanvas class="duck" :design="sp.design" :scale="2" :label="sp.name" />
        <span>{{ sp.name }}</span>
      </button>
    </div>
  </div>
</template>
