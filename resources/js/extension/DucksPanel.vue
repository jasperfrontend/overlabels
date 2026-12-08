<script setup lang="ts">
// The Overlabels extension panel, "Duck'n Quack by Overlabels" (Part D, E3;
// Vue since XP0). Three screens: "share your identity", "your duck is ready,
// mint it for 100 Bits", and "nothing waiting: design yours". Which one shows
// is screenFor()'s call. Every text from the backend is rendered as text,
// never as HTML.
import { computed } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import OwnedDucks from './OwnedDucks.vue';
import { buy, panel, shareIdentity } from './panelStore';
import { duckNumber, minutesLeft, screenFor } from './panelView';

const screen = computed(() => screenFor(panel.state));
const pending = computed(() => (panel.state && panel.state !== 'error' ? panel.state.pending : null));
</script>

<template>
  <div class="screen">
    <p v-if="panel.notice" class="notice">{{ panel.notice }}</p>

    <p v-if="screen.kind === 'loading'" class="muted">Looking for your duck...</p>

    <p v-else-if="screen.kind === 'error'">Overlabels did not answer. Try again in a moment.</p>

    <template v-else-if="screen.kind === 'identity'">
      <h1>Duck'n Quack</h1>
      <p>Designed a duck on overlabels.com? Let Overlabels see who you are on Twitch, and it shows up here, ready to mint.</p>
      <button class="primary" @click="shareIdentity">Show my duck</button>
    </template>

    <template v-else-if="screen.kind === 'mint'">
      <h1>Your duck is ready</h1>
      <DuckCanvas class="duck" :design="screen.design" :scale="5" :label="`Your duck, ${duckNumber(screen.number)}`" />
      <p class="number">{{ duckNumber(screen.number) }}</p>
      <p class="muted">
        Minting gives it this number for good, prints its card with your Twitch name, and makes it the duck that swims when you type !duck.
      </p>
      <p v-if="pending" class="muted">Your number is held for {{ minutesLeft(pending.expires_at) }} more minutes.</p>
      <button v-if="panel.bitsEnabled" class="primary" :disabled="panel.buying" @click="buy(screen.product.sku)">
        Mint it for {{ screen.product.bits }} Bits
      </button>
      <p v-else>Bits are not available here, so minting is not either. Try another channel, or the Twitch website.</p>
      <OwnedDucks :ducks="screen.ducks" />
    </template>

    <template v-else>
      <h1>Duck'n Quack</h1>
      <p>Nothing waiting to be minted. Design your own duck, then press "Mint it" there.</p>
      <a class="primary" :href="screen.designerUrl" target="_blank" rel="noopener">Design yours at overlabels.com</a>
      <OwnedDucks :ducks="screen.ducks" />
    </template>
  </div>
</template>
