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
import OwnedDucks from './OwnedDucks.vue';
import { buy, panel, shareIdentity } from './panelStore';
import { duckNumber, minutesLeft, screenFor } from './panelView';

const screen = computed(() => screenFor(panel.state));
const state = computed(() => (panel.state && panel.state !== 'error' ? panel.state : null));
const showHello = computed(() => screen.value.kind === 'identity' && !panel.lookingAround);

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

    <div v-else-if="panel.tab === 'saved'" class="screen">
      <template v-if="screen.kind === 'mint'">
        <h1>Your duck is ready</h1>
        <DuckCanvas class="duck" :design="screen.design" :scale="5" :label="`Your duck, ${duckNumber(screen.number)}`" />
        <p class="number">{{ duckNumber(screen.number) }}</p>
        <p v-if="state.pending" class="muted">Your number is held for {{ minutesLeft(state.pending.expires_at) }} more minutes.</p>
        <button v-if="panel.bitsEnabled" class="primary" :disabled="panel.buying" @click="buy(screen.product.sku)">
          Own it for {{ screen.product.bits }} Bits
        </button>
        <p v-else>Bits are not available here, so owning a duck is not either. Try another channel, or the Twitch website.</p>
      </template>
      <ul class="plain">
        <li v-for="duck in state.saved" :key="duck.id">
          <DuckCanvas class="duck" :design="duck.design" :scale="2" label="A saved duck" />
          <span>{{ duck.number ? duckNumber(duck.number) : 'Saved' }}</span>
        </li>
      </ul>
    </div>

    <div v-else class="screen">
      <OwnedDucks :ducks="state.ducks" />
    </div>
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
