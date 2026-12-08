<script setup lang="ts">
// The viewer's minted ducks under the panel's screens. No row leaves the
// panel: Twitch refuses links out (rule 4.5), and the card opens inside the
// panel from XP6 on.
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { duckNumber, type PanelDuck } from './panelView';

defineProps<{ ducks: PanelDuck[] }>();
</script>

<template>
  <section v-if="ducks.length" class="ducks">
    <h2>Your ducks</h2>
    <ul>
      <li v-for="duck in ducks" :key="duck.number">
        <DuckCanvas class="duck" :design="duck.design" :scale="2" :label="`Duck ${duckNumber(duck.number)}`" />
        <span>{{ duckNumber(duck.number) + (duck.swimming ? ' - swimming' : '') }}</span>
      </li>
    </ul>
  </section>
</template>
