<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { computed, ref, watch } from 'vue';

/**
 * Every admin action that removes, hides or disables someone's content asks
 * this first: which rule, and the facts. The server writes both into a removal
 * notice to the owner, in the same transaction as the removal, so a removal
 * without a notice cannot happen. The owner reads exactly what is typed here.
 */
const props = defineProps<{
  open: boolean;
  /** "Delete this overlay", "Hide this overlay"... */
  title: string;
  confirmLabel: string;
  processing?: boolean;
  /** What the owner gets; a ban says so in its own words. */
  description?: string;
}>();

const emit = defineEmits<{
  'update:open': [open: boolean];
  submit: [reason: { rule: string; facts: string }];
}>();

const rule = ref('');
const facts = ref('');

watch(
  () => props.open,
  (open) => {
    if (open) {
      rule.value = '';
      facts.value = '';
    }
  },
);

const ready = computed(() => rule.value.trim() !== '' && facts.value.trim() !== '');

function submit() {
  if (!ready.value) return;
  emit('submit', { rule: rule.value.trim(), facts: facts.value.trim() });
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="max-w-lg sm:max-w-lg">
      <DialogTitle>{{ title }}</DialogTitle>
      <DialogDescription>{{
        description ?? 'The owner gets a removal notice with exactly this. It blocks their app until they acknowledge it.'
      }}</DialogDescription>

      <form class="space-y-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1">
          <label for="removal-rule" class="text-sm font-semibold">Which rule</label>
          <input
            id="removal-rule"
            v-model="rule"
            type="text"
            maxlength="300"
            placeholder="Terms, section 4.2 - ..."
            class="input-border h-10 w-full"
          />
        </div>
        <div class="flex flex-col gap-1">
          <label for="removal-facts" class="text-sm font-semibold">The facts</label>
          <textarea
            id="removal-facts"
            v-model="facts"
            rows="5"
            maxlength="5000"
            class="input-border w-full p-2"
            placeholder="What was found, and where."
          />
        </div>

        <DialogFooter>
          <button type="button" class="btn btn-sm btn-ghost cursor-pointer" @click="emit('update:open', false)">Cancel</button>
          <button type="submit" class="btn btn-sm btn-danger cursor-pointer" :disabled="!ready || processing">{{ confirmLabel }}</button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
