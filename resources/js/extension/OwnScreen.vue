<script setup lang="ts">
// The Own screen (XP7): one saved duck, its number (with a live "is it free"
// check and the picks left), its sheen and border, "Preview your duck", and
// "Own it for 100 Bits". The same rules as the mint step on /ducks: the
// backend counts the picks and holds the number (PendingMints).
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { checkNumber, type OwnChoice, ownNow, panel } from './panelStore';
import { duckNumber, minutesLeft, type PanelProduct, type PanelSaved, type PanelState, parseDuckNumber } from './panelView';

const props = defineProps<{ state: PanelState; saved: PanelSaved; product: PanelProduct | null }>();

/** What the viewer has chosen: kept in the store, so it survives a look at the preview. */
const choice = computed(() => panel.own as OwnChoice);

/** The border colours on offer: the card's own cyan first, then a few that read on the dark card. */
const BORDERS = ['#46e0f0', '#0ea5e9', '#efeff1', '#be185d', '#6d28d9', '#16a34a', '#18181b'];
const borders = computed(() => (BORDERS.includes(choice.value.color) ? BORDERS : [choice.value.color, ...BORDERS.slice(0, -1)]));

const picks = computed(() => props.state.picks ?? { number: null, random: false, picks_left: 3 });
const held = computed(() => (props.state.pending?.design_id === props.saved.id ? props.state.pending : null));
const typed = computed(() => parseDuckNumber(choice.value.typed));

const CHECK_SETTLE_MS = 300;
const available = ref<boolean | null>(null);
const checking = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;
let asked = 0;

watch(
  typed,
  (n) => {
    available.value = null;
    if (timer) clearTimeout(timer);
    if (n === null) return;
    // The number already picked or held is this viewer's: nothing to ask.
    if (n === picks.value.number || n === held.value?.number) {
      available.value = true;
      return;
    }
    checking.value = true;
    timer = setTimeout(async () => {
      const ticket = ++asked;
      const answer = await checkNumber(n);
      if (ticket !== asked) return;
      available.value = answer;
      checking.value = false;
    }, CHECK_SETTLE_MS);
  },
  { immediate: true },
);
onBeforeUnmount(() => {
  if (timer) clearTimeout(timer);
});

const status = computed(() => {
  if (choice.value.typed.trim() === '') return null;
  if (typed.value === null) return 'Not a number';
  if (checking.value || available.value === null) return 'Checking';
  return available.value ? 'Free' : 'Taken';
});

const picksLine = computed(() => {
  if (picks.value.random) return 'Your picks are used up, so your number was drawn for you.';
  const left = picks.value.picks_left === 1 ? '1 pick left' : `${picks.value.picks_left} picks left`;
  return picks.value.number === null
    ? `Any number up to a trillion, or leave it empty for a random one. ${left}, then one is drawn at random.`
    : `Any number up to a trillion. ${left}, then one is drawn at random.`;
});

/** The number on the card: the one typed if it is free, else nothing to show yet. */
const shownNumber = computed(() => (typed.value !== null && available.value !== false ? typed.value : null));
const blocked = computed(() => status.value === 'Not a number' || status.value === 'Taken');
</script>

<template>
  <div class="own">
    <div class="bar start">
      <button type="button" class="back" @click="panel.view = { kind: 'tabs' }">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path d="M15 6l-6 6 6 6" />
        </svg>
        Saved
      </button>
      <span class="strong">Own this duck</span>
    </div>

    <div class="own-body">
      <div class="own-intro">
        <span class="mini-card own-card" :style="{ borderColor: choice.color }">
          <DuckCanvas class="duck" :design="saved.design" :scale="3" label="Your duck" />
          <span class="mini-number">{{ shownNumber !== null ? duckNumber(shownNumber) : '#?' }}</span>
        </span>
        <p class="muted">
          Owning it gives it this number for good, prints its card with your Twitch name, and makes it the duck that swims when you type !duck.
        </p>
      </div>

      <div class="field">
        <label for="own-number" class="label">Number</label>
        <div class="number-row">
          <input
            id="own-number"
            v-model="choice.typed"
            inputmode="numeric"
            autocomplete="off"
            :readonly="picks.random"
            :class="{ taken: status === 'Taken' || status === 'Not a number' }"
          />
          <span v-if="status" class="number-status" :class="{ free: status === 'Free' }">{{ status }}</span>
        </div>
        <span class="muted small">{{ picksLine }}</span>
        <span v-if="held" class="muted small">Your number is held for {{ minutesLeft(held.expires_at) }} more minutes.</span>
      </div>

      <div class="field">
        <span class="label">Sheen</span>
        <div class="sheens">
          <button
            v-for="sheen in state.closet"
            :key="sheen.key"
            type="button"
            :aria-pressed="choice.sheen === sheen.key"
            @click="choice.sheen = sheen.key"
          >
            {{ sheen.name }}
          </button>
        </div>
      </div>

      <div class="field">
        <span class="label">Border</span>
        <div class="borders">
          <button
            v-for="colour in borders"
            :key="colour"
            type="button"
            :aria-label="colour"
            :aria-pressed="choice.color === colour"
            :style="{ background: colour }"
            @click="choice.color = colour"
          />
        </div>
      </div>

      <button type="button" class="picked tall outline" :disabled="shownNumber === null" @click="panel.view = { kind: 'preview', id: saved.id }">
        Preview your duck
      </button>
      <template v-if="product">
        <p v-if="!panel.bitsEnabled" class="muted center">
          Bits are not available here, so owning a duck is not either. Try another channel, or the Twitch website.
        </p>
        <p v-else-if="state.left_today === 0" class="muted center">That is as many ducks as you can own in one day. Try again tomorrow.</p>
        <button v-else type="button" class="primary tall" :disabled="panel.busy || panel.usingBits || blocked" @click="ownNow(product.sku)">
          Own it for {{ product.bits }} Bits
        </button>
      </template>
      <p class="muted small center">Number, sheen and border are fixed once it is yours.</p>
    </div>
  </div>
</template>
