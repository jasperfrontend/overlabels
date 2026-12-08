<script setup lang="ts">
// The panel's Owned tab (XP6): the viewer's owned ducks as small cards, each
// in its border colour. A card opens in place, the real one, to turn.
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { panel } from './panelStore';
import { duckNumber, type PanelDuck } from './panelView';

defineProps<{ ducks: PanelDuck[] }>();
</script>

<template>
  <div class="list">
    <template v-if="ducks.length">
      <p class="muted">Tap a card to turn it. The swimming one is the duck !duck brings out.</p>
      <div class="cards">
        <button v-for="duck in ducks" :key="duck.number" type="button" class="mini" @click="panel.view = { kind: 'card', number: duck.number }">
          <span class="mini-card" :style="{ borderColor: duck.sheen?.color ?? 'var(--fg)' }">
            <DuckCanvas class="duck" :design="duck.design" :scale="3" :label="`Duck ${duckNumber(duck.number)}`" />
            <span class="mini-number">{{ duckNumber(duck.number) }}</span>
          </span>
          <span class="muted small">{{ duck.swimming ? 'Swimming' : (duck.sheen?.name ?? '') }}</span>
        </button>
      </div>
    </template>
    <p v-else class="muted">No ducks owned yet. Own one from Saved to give it a number and a card.</p>
  </div>
</template>
