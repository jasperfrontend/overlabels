<script setup lang="ts">
// "Preview your duck" (XP7): the real card, as it will be printed, at the
// full width of the panel, and a drawer under it with back and the own
// button, so the card and "Own it" are on screen together, no scrolling.
// Nothing else on this screen, by design.
import { computed } from 'vue';
import DuckCard from './DuckCard.vue';
import { type OwnChoice, ownNow, panel } from './panelStore';
import { duckNumber, type PanelProduct, type PanelSaved, type PanelState, parseDuckNumber } from './panelView';

const props = defineProps<{ state: PanelState; saved: PanelSaved; product: PanelProduct | null }>();

const choice = computed(() => panel.own as OwnChoice);

const card = computed(() => {
  const sheen = props.state.closet.find((s) => s.key === choice.value.sheen) ?? props.state.closet[0];
  return {
    number: parseDuckNumber(choice.value.typed) ?? props.state.picks?.number ?? 0,
    design: props.saved.design,
    designedBy: props.state.viewer?.name ?? '',
    mintedAt: new Date().toISOString(),
    sheen: sheen ? { name: sheen.name, pattern: sheen.pattern, color: choice.value.color } : null,
  };
});

/** Remount the card whenever what it shows changes. */
const cardKey = computed(() => JSON.stringify([card.value.number, choice.value.sheen, choice.value.color, props.saved.id]));
const canOwn = computed(() => props.product && panel.bitsEnabled && props.state.left_today > 0);
</script>

<template>
  <div class="preview">
    <DuckCard :key="cardKey" :card="card" :label="`Your duck, ${duckNumber(card.number)}`" />
    <div class="drawer">
      <button type="button" class="outline" aria-label="Back to the choices" @click="panel.view = { kind: 'own', id: saved.id }">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path d="M15 6l-6 6 6 6" />
        </svg>
      </button>
      <button v-if="canOwn && product" type="button" class="primary" :disabled="panel.busy || panel.usingBits" @click="ownNow(product.sku)">
        Own it for {{ product.bits }} Bits
      </button>
    </div>
  </div>
</template>
