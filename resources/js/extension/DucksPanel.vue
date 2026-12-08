<script setup lang="ts">
// The Overlabels extension panel, "Duck'n Quack by Overlabels" (Part D, E3;
// Vue since XP0; the whole duck life inside the panel since XP4). Three tabs:
// Design, Saved, Owned. A viewer who has not shared who they are first sees
// what the panel is and can share or just look around. Every text from the
// backend is rendered as text, never as HTML, and nothing links out of the
// panel (Twitch rule 4.5).
import { computed } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { SPECIES, speciesDesign } from '@/ducks/duckSprites';
import DesignTab from './DesignTab.vue';
import CardView from './CardView.vue';
import OwnedTab from './OwnedTab.vue';
import OwnScreen from './OwnScreen.vue';
import { panel, shareIdentity } from './panelStore';
import { screenFor } from './panelView';
import PreviewScreen from './PreviewScreen.vue';
import SavedTab from './SavedTab.vue';

const screen = computed(() => screenFor(panel.state));
const state = computed(() => (panel.state && panel.state !== 'error' ? panel.state : null));
const showHello = computed(() => screen.value.kind === 'identity' && !panel.lookingAround);

const mintProduct = computed(() => state.value?.products.find((p) => p.kind === 'mint') ?? null);
/** The saved duck the Own screen or its preview is about; gone once it is owned. */
const owning = computed(() => {
  const view = panel.view;
  return view.kind === 'own' || view.kind === 'preview' ? (state.value?.saved.find((s) => s.id === view.id && s.number === null) ?? null) : null;
});
const card = computed(() =>
  panel.view.kind === 'card' ? (state.value?.ducks.find((d) => d.number === (panel.view as { number: number }).number) ?? null) : null,
);

const heroDucks = ['mandarin', 'mallard', 'wood'].map((key) => speciesDesign(SPECIES.findIndex((s) => s.key === key)));
</script>

<template>
  <div v-if="screen.kind === 'loading'" class="screen">
    <p class="muted">Looking for your ducks...</p>
  </div>

  <div v-else-if="screen.kind === 'error'" class="screen">
    <p>Duck'n Quack did not answer. Try again in a moment.</p>
  </div>

  <div v-else-if="showHello" class="screen hello">
    <h1>Duck'n Quack</h1>
    <div class="pond">
      <DuckCanvas class="duck" :design="heroDucks[0]" :scale="2" label="A Mandarin Duck" />
      <DuckCanvas class="duck" :design="heroDucks[1]" :scale="3" label="A Mallard Duck" />
      <DuckCanvas class="duck" :design="heroDucks[2]" :scale="2" label="A Wood Duck" />
    </div>
    <p>Design your own pixel duck, right here. Own it, and it is the duck that swims when you type <strong>!duck</strong> in chat.</p>
    <p class="muted">To keep your ducks, Duck'n Quack needs to know who you are on Twitch. It asks for nothing else.</p>
    <button type="button" class="primary wide" @click="shareIdentity">Let Duck'n Quack know it's me</button>
    <button type="button" class="quiet" @click="panel.lookingAround = true">Just look around first</button>
  </div>

  <OwnScreen v-else-if="panel.view.kind === 'own' && owning && state && panel.own" :state="state" :saved="owning" :product="mintProduct" />

  <PreviewScreen v-else-if="panel.view.kind === 'preview' && owning && state && panel.own" :state="state" :saved="owning" :product="mintProduct" />

  <CardView v-else-if="card && state" :duck="card" :ducks="state.ducks" />

  <template v-else>
    <nav class="tabs">
      <button type="button" :aria-current="panel.tab === 'design'" @click="panel.tab = 'design'">Design</button>
      <button type="button" :aria-current="panel.tab === 'saved'" @click="panel.tab = 'saved'">Saved {{ state?.saved.length ?? 0 }}</button>
      <button type="button" :aria-current="panel.tab === 'owned'" @click="panel.tab = 'owned'">Owned {{ state?.ducks.length ?? 0 }}</button>
    </nav>

    <DesignTab v-if="panel.tab === 'design'" />

    <div v-else-if="!state?.identity" class="screen">
      <p class="muted">To keep your ducks, Duck'n Quack needs to know who you are on Twitch. It asks for nothing else.</p>
      <button type="button" class="primary wide" @click="shareIdentity">Let Duck'n Quack know it's me</button>
    </div>

    <SavedTab v-else-if="panel.tab === 'saved'" :state="state" />

    <OwnedTab v-else :ducks="state.ducks" />
  </template>

  <p v-if="panel.notice" class="notice" role="status">
    <span>{{ panel.notice }}</span>
    <button type="button" aria-label="Close" @click="panel.notice = null">
      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path d="M6 6l12 12M18 6L6 18" />
      </svg>
    </button>
  </p>
</template>
