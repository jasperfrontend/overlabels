<script setup lang="ts">
// The viewer's minted ducks under the panel's screens. Each row opens the
// duck's card, in a new tab as Twitch requires.
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { duckNumber, type PanelDuck } from './panelView';

defineProps<{ ducks: PanelDuck[] }>();
</script>

<template>
  <section v-if="ducks.length" class="ducks">
    <h2>Your ducks</h2>
    <ul>
      <li v-for="duck in ducks" :key="duck.number">
        <a :href="duck.card_url" target="_blank" rel="noopener">
          <DuckCanvas class="duck" :design="duck.design" :scale="2" :label="`Duck ${duckNumber(duck.number)}`" />
          <span>{{ duckNumber(duck.number) + (duck.swimming ? ' - swimming' : '') }}</span>
        </a>
      </li>
    </ul>
  </section>
</template>
