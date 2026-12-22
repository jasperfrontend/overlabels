import { ref, type Ref } from 'vue';

/**
 * Timer and random controls tick in the overlay itself. The server sends a
 * timer's state and a random control's range once, at load or in a
 * broadcast; from then on the overlay counts and rolls on its own clock and
 * writes the value into the overlay's data like any other control.
 */
export function useTickingControls(data: Ref<Record<string, any> | undefined>) {
  // Timer control state — keyed by control key (not c:key)
  const timerStates = ref<Record<string, any>>({});
  const timerIntervals: Record<string, number> = {};

  // Random control state — keyed by control key (not c:key)
  const randomConfigs = ref<Record<string, { min: number; max: number }>>({});
  const randomIntervals: Record<string, number> = {};

  function randomInt(min: number, max: number): number {
    if (min > max) [min, max] = [max, min];
    return Math.floor(Math.random() * (max - min + 1)) + min;
  }

  function startRandomTick(key: string, config: { min: number; max: number; interval?: number }) {
    stopRandomTick(key);
    randomConfigs.value[key] = config;

    // Write an initial random value immediately
    if (data.value) {
      data.value = { ...data.value, [`c:${key}`]: String(randomInt(config.min, config.max)) };
    }

    const interval = Math.max(100, config.interval ?? 1000);
    randomIntervals[key] = window.setInterval(() => {
      if (!data.value) return;
      const cfg = randomConfigs.value[key];
      if (!cfg) return;
      data.value = { ...data.value, [`c:${key}`]: String(randomInt(cfg.min, cfg.max)) };
    }, interval);
  }

  function stopRandomTick(key: string) {
    if (randomIntervals[key]) {
      clearInterval(randomIntervals[key]);
      delete randomIntervals[key];
    }
    delete randomConfigs.value[key];
  }

  function computeTimerSeconds(state: any): number {
    const mode = state.mode ?? 'countup';
    const base = Number(state.base_seconds ?? 0);
    const offset = Number(state.offset_seconds ?? 0);
    const running = Boolean(state.running ?? false);
    const startedAt = state.started_at ? new Date(state.started_at).getTime() : null;

    if (mode === 'countto') {
      const target = state.target_datetime ? new Date(state.target_datetime).getTime() : null;
      if (!target) return 0;
      return Math.max(0, Math.floor((target - Date.now()) / 1000));
    }

    let elapsed = offset;
    if (running && startedAt) {
      elapsed = offset + Math.floor((Date.now() - startedAt) / 1000);
    }

    return mode === 'countdown' ? Math.max(0, base - elapsed) : elapsed;
  }

  function startTimerTick(key: string, state: any) {
    stopTimerTick(key);
    timerStates.value[key] = state;

    const runningVal = state.running || state.mode === 'countto' ? '1' : '0';

    // Write the current value immediately
    if (data.value) {
      data.value = { ...data.value, [`c:${key}`]: String(computeTimerSeconds(state)), [`c:${key}:running`]: runningVal };
    }

    if (!state.running && state.mode !== 'countto') return;

    // Ticks four times a second so a second boundary lands on time, but writes
    // only when the value moved: every write replaces data.value and re-runs
    // everything that reads it, and three ticks in four change nothing. A
    // countdown to a moment stops once it reaches 0 - it used to keep writing
    // that 0 four times a second for as long as the overlay stayed open, which
    // for a List whose expiry was months ago was forever.
    timerIntervals[key] = window.setInterval(() => {
      if (!data.value) return;
      const seconds = computeTimerSeconds(timerStates.value[key]);
      const value = String(seconds);
      if (data.value[`c:${key}`] !== value || data.value[`c:${key}:running`] !== runningVal) {
        data.value = { ...data.value, [`c:${key}`]: value, [`c:${key}:running`]: runningVal };
      }
      if (timerStates.value[key]?.mode === 'countto' && seconds <= 0) {
        clearInterval(timerIntervals[key]);
        delete timerIntervals[key];
      }
    }, 250);
  }

  function stopTimerTick(key: string) {
    if (timerIntervals[key]) {
      clearInterval(timerIntervals[key]);
      delete timerIntervals[key];
    }
    if (data.value) {
      data.value = { ...data.value, [`c:${key}:running`]: '0' };
    }
  }

  /** On unmount: stops every timer and every random control. */
  function destroy(): void {
    for (const key of Object.keys(timerIntervals)) {
      stopTimerTick(key);
    }
    for (const key of Object.keys(randomIntervals)) {
      stopRandomTick(key);
    }
  }

  return {
    startTimerTick,
    stopTimerTick,
    startRandomTick,
    stopRandomTick,
    /** Whether this key has ever had a timer state, at load or from a broadcast. */
    hasTimer: (key: string) => key in timerStates.value,
    /** Whether this key is rolling as a random control right now. */
    isRandom: (key: string) => Boolean(randomIntervals[key]),
    destroy,
  };
}
