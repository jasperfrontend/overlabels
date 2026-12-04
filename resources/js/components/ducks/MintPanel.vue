<script setup lang="ts">
// The mint step for one saved duck (Part D, E1): pick a number with a live
// "available" check, then "Mint it", which holds the number for an hour until
// the duck is minted with Bits in the Duck'n Quack panel on Twitch. The picks
// are counted on the server (PendingMints): checking costs nothing, choosing a
// number costs nothing, passing on a chosen number for another costs one, and
// passing on the last one draws a number at random.
import { router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

export interface MintPicks {
  number: number | null;
  random: boolean;
  picks_left: number;
}

const props = defineProps<{
  designId: string;
  viewerName: string;
  picks: MintPicks;
  leftToday: number;
}>();

const emit = defineEmits<{ close: [] }>();

const MAX = 1_000_000_000_000;
const CHECK_SETTLE_MS = 300;

const typed = ref('');
const checking = ref(false);
/** The live check's answer for `typed`, null while unknown. */
const available = ref<boolean | null>(null);
const busy = ref(false);
const page = usePage();
const errors = computed(() => (page.props.errors as Record<string, string> | undefined) ?? {});

const typedNumber = computed<number | null>(() => {
  const digits = typed.value.replace(/[\s,.]/g, '');
  if (!/^\d{1,13}$/.test(digits)) return null;
  const n = Number(digits);
  return n >= 1 && n <= MAX ? n : null;
});

let timer: ReturnType<typeof setTimeout> | null = null;
let asked = 0;

watch(typedNumber, (n) => {
  available.value = null;
  if (timer) clearTimeout(timer);
  if (n === null) return;
  checking.value = true;
  timer = setTimeout(() => {
    const ticket = ++asked;
    fetch(`/ducks/numbers/${n}`, { headers: { Accept: 'application/json' } })
      .then((response) => (response.ok ? response.json() : { available: null }))
      .then((answer: { available: boolean | null }) => {
        if (ticket === asked) available.value = answer.available;
      })
      .catch(() => {
        if (ticket === asked) available.value = null;
      })
      .finally(() => {
        if (ticket === asked) checking.value = false;
      });
  }, CHECK_SETTLE_MS);
});

onBeforeUnmount(() => {
  if (timer) clearTimeout(timer);
});

const format = (n: number) => '#' + n.toLocaleString();

/** Choosing the typed number now passes on the one already chosen. */
const wouldPass = computed(() => props.picks.number !== null && typedNumber.value !== null && typedNumber.value !== props.picks.number);
const lastPick = computed(() => wouldPass.value && props.picks.picks_left === 1);

function pick(): void {
  if (typedNumber.value === null) return;
  busy.value = true;
  router.post(
    '/ducks/mint/pick',
    { number: typedNumber.value },
    {
      preserveScroll: true,
      onSuccess: () => (typed.value = ''),
      onFinish: () => (busy.value = false),
    },
  );
}

function mint(): void {
  busy.value = true;
  router.post('/ducks/mint', { id: props.designId }, { preserveScroll: true, onSuccess: () => emit('close'), onFinish: () => (busy.value = false) });
}
</script>

<template>
  <section class="flex flex-col gap-4 border border-sky-500 p-4" aria-labelledby="mint-heading">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <h3 id="mint-heading" class="text-lg font-bold">Mint this duck</h3>
      <button type="button" class="btn btn-sm btn-cancel cursor-pointer" @click="emit('close')">Not now</button>
    </div>

    <p class="text-sm">
      A minted duck has its own number and its own card, and it is the duck that swims when you type <code class="font-mono">!duck</code>. You mint it
      for 100 Bits in the Duck'n Quack panel on Twitch, in any channel that has it.
    </p>
    <ul class="list-disc pl-5 text-sm">
      <li>
        Your Twitch name, <strong>{{ viewerName }}</strong
        >, is printed on this duck for good.
      </li>
      <li>Changing it later means a new duck, with a new number and a new mint.</li>
    </ul>

    <div class="flex flex-col gap-2">
      <p class="text-sm font-semibold">
        <template v-if="picks.number !== null && picks.random">Your picks are used up, so your number was drawn: {{ format(picks.number) }}</template>
        <template v-else-if="picks.number !== null">Your number: {{ format(picks.number) }}</template>
        <template v-else>Pick a number from 1 to a trillion</template>
      </p>

      <template v-if="!picks.random">
        <div class="flex flex-wrap items-center gap-2">
          <label for="mint-number" class="sr-only">Number</label>
          <input
            id="mint-number"
            v-model="typed"
            inputmode="numeric"
            autocomplete="off"
            maxlength="17"
            placeholder="455"
            class="input-border w-48 flex-none"
          />
          <button
            type="button"
            class="btn btn-sm btn-secondary cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
            :disabled="busy || available !== true || typedNumber === picks.number"
            @click="pick"
          >
            {{ picks.number === null ? 'Pick this number' : 'Pick this one instead' }}
          </button>
          <span class="text-sm" aria-live="polite">
            <template v-if="typed !== '' && typedNumber === null">Use a whole number from 1 to 1,000,000,000,000.</template>
            <template v-else-if="checking">Checking...</template>
            <template v-else-if="available === true">Available</template>
            <template v-else-if="available === false">Not available</template>
          </span>
        </div>
        <p class="text-xs text-muted-foreground">
          Checking a number is free, and so is picking one. Picking another one after that costs a pick: {{ picks.picks_left }}
          {{ picks.picks_left === 1 ? 'pick' : 'picks' }} left. When they run out, a number is drawn for you.
        </p>
        <p v-if="lastPick" class="text-sm text-orange-500">This is your last pick: picking another number now draws one at random instead.</p>
      </template>
      <p v-if="errors.number" class="text-sm text-destructive">{{ errors.number }}</p>
    </div>

    <div class="flex flex-col gap-1">
      <div>
        <button
          type="button"
          class="btn btn-primary cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="busy || leftToday === 0"
          @click="mint"
        >
          Mint it
        </button>
      </div>
      <p class="text-xs text-muted-foreground">
        <template v-if="picks.number === null">No number picked yet: one is drawn for you. </template>
        Your number is held for an hour. Open the Duck'n Quack panel in any channel on Twitch to mint it for 100 Bits.
      </p>
      <p v-if="leftToday === 0" class="text-sm text-orange-500">That is as many ducks as you can get ready to mint in one day. Try again tomorrow.</p>
      <p v-if="errors.design" class="text-sm text-destructive">{{ errors.design }}</p>
    </div>
  </section>
</template>
