<script setup lang="ts">
// One owned duck's card, opened in place (XP6): the real card to turn, which
// one of how many, the next card, and making this duck the one that swims.
import { computed } from 'vue';
import DuckCard from './DuckCard.vue';
import { panel, send } from './panelStore';
import { duckNumber, type PanelDuck } from './panelView';

const props = defineProps<{ duck: PanelDuck; ducks: PanelDuck[] }>();

const index = computed(() => props.ducks.findIndex((d) => d.number === props.duck.number));
const backTo = computed(() => (panel.tab === 'saved' ? 'Saved' : 'Owned'));

function next(): void {
  const following = props.ducks[(index.value + 1) % props.ducks.length];
  panel.view = { kind: 'card', number: following.number };
}
</script>

<template>
  <div class="card-screen">
    <div class="bar">
      <button type="button" class="back" @click="panel.view = { kind: 'tabs' }">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path d="M15 6l-6 6 6 6" />
        </svg>
        {{ backTo }}
      </button>
      <span class="muted small count">{{ index + 1 }} of {{ ducks.length }}</span>
    </div>
    <DuckCard :key="duck.number" :card="duck" :label="`Duck ${duckNumber(duck.number)}, designed by ${duck.designedBy}`" />
    <div class="actions">
      <button v-if="duck.swimming" type="button" class="picked swimming outline" disabled>Swimming</button>
      <button v-else type="button" class="primary" :disabled="panel.busy" @click="send('POST', '/active', { id: duck.id })">Make it swim</button>
      <button v-if="ducks.length > 1" type="button" class="outline" @click="next">Next card</button>
    </div>
  </div>
</template>
