<script setup lang="ts">
// The panel's Saved tab (XP5): every saved duck, newest first, with Edit
// (back onto the Design bench), Own it or See its card, and Delete. Deleting
// asks once more in place, as on /ducks.
import { ref } from 'vue';
import DuckCanvas from '@/components/ducks/DuckCanvas.vue';
import { deleteSaved, editSaved, panel } from './panelStore';
import { duckNumber, type PanelState, savedTitle, savedWhen } from './panelView';

const props = defineProps<{ state: PanelState }>();

const confirming = ref<string | null>(null);

function status(id: string, number: number | null, active: boolean): string {
  if (number !== null) return active ? 'Owned - swimming' : 'Owned';
  if (props.state.pending?.design_id === id) return `Ready to own as ${duckNumber(props.state.pending.number)}`;
  return savedWhen(props.state.saved.find((s) => s.id === id)?.saved_at ?? null);
}

async function remove(id: string): Promise<void> {
  await deleteSaved(id);
  confirming.value = null;
}
</script>

<template>
  <div class="list">
    <p class="muted">{{ state.saved.length }} of {{ state.max_saved }} saved. Own one to give it a number and a card.</p>
    <div v-for="saved in state.saved" :key="saved.id" class="saved">
      <div class="saved-head">
        <DuckCanvas class="duck" :design="saved.design" :scale="2" :label="savedTitle(saved)" />
        <div class="saved-name">
          <span class="strong">{{ savedTitle(saved) }}</span>
          <span class="muted small">{{ status(saved.id, saved.number, saved.active) }}</span>
        </div>
      </div>
      <div v-if="confirming === saved.id" class="actions">
        <button type="button" class="danger outline" :disabled="panel.busy" @click="remove(saved.id)">Delete it</button>
        <button type="button" class="outline" @click="confirming = null">Keep</button>
      </div>
      <div v-else class="actions">
        <button type="button" class="outline" @click="editSaved(saved)">Edit</button>
        <button v-if="saved.number === null" type="button" class="primary" @click="panel.view = { kind: 'own', id: saved.id }">Own it</button>
        <button v-else type="button" class="picked outline" @click="panel.view = { kind: 'card', number: saved.number }">See its card</button>
        <button type="button" class="icon" aria-label="Delete" :disabled="panel.busy" @click="confirming = saved.id">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14" />
          </svg>
        </button>
      </div>
    </div>
  </div>
</template>
