/**
 * Frontend Vue wrapper around the shared expression engine. The pure
 * evaluator + function library lives in `resources/js/lib/expression-engine/`
 * and is also imported by the Node sidecar at `services/expression-engine/`
 * - one source of truth, parity by construction.
 *
 * This file is responsible for the Vue-shaped concerns only:
 *  - reactive re-evaluation on data changes (watchEffect)
 *  - shared RAF ticker for time-dependent expressions (`now()`, `now_ms()`)
 *  - per-key registration / unregistration
 *  - writing the result back into `data.value` under `c:<key>`
 *
 * Everything that isn't Vue-flavoured (parsing, evaluation, function impls,
 * context building, AST inspection) is re-exported from the shared lib so
 * existing imports like `import { evaluate } from '@/composables/useExpressionEngine'`
 * continue to work.
 */

import jsep from 'jsep';
import { type Ref, toRaw, watchEffect, type WatchStopHandle } from 'vue';

// Pure engine surface from the shared lib. Re-exported so consumers don't
// need to know whether they're talking to the wrapper or the lib.
import { ARG_FUNCTIONS, buildContext, containsNowCall, evaluate, resultToString, SUPPORTED_FUNCTIONS } from '@/lib/expression-engine/engine.mjs';

export { ARG_FUNCTIONS, buildContext, containsNowCall, evaluate, resultToString, SUPPORTED_FUNCTIONS };

// ---------------------------------------------------------------------------
// Read tracking
// ---------------------------------------------------------------------------
//
// Every product writes the one overlay `data` object (chat slots, tower
// blocks, checkin pins, Lists, timers, and the expressions themselves), and
// buildContext() walks every key of it. A data-dependent expression used to be
// re-run on every write for that reason, whether or not anything it reads had
// moved: with a now_ms() expression ticking 60 times a second that was 2.0 ms
// of a 2.4 ms write in Follower Bowling, and 38 fps once a 50-message chat
// window sat beside it (measured 2026-12-21).
//
// So an evaluation records what it read, by handing evaluate() a proxy over
// the context buildContext() built - the engine's own context, so the result
// cannot drift from the server's. A later write re-runs the expression only
// when one of those reads would come out differently.
//
// The rules follow buildContext's shape: `c:x` is `c.x`, `c:ns:y` is
// `c.ns.y`, one level of nesting, a scalar `c:ns` beats nested `c:ns:*` keys.
//  - A property read records its data key and raw value.
//  - A first-level name that is absent or null records its whole `c:name:`
//    prefix too, since a nested key arriving later turns it into a namespace
//    (buildContext lets nested keys replace a null as well as a missing one).
//  - Anything that enumerates a namespace (ownKeys) or reads it by a symbol
//    (string conversion) records the whole prefix.
//  - Enumerating the root context records everything.

interface ReadSet {
  everything: boolean;
  exact: Map<string, unknown>;
  prefixes: Map<string, Array<[string, unknown]>>;
}

function entriesUnder(raw: Record<string, unknown>, prefix: string): Array<[string, unknown]> {
  const entries: Array<[string, unknown]> = [];
  for (const key in raw) {
    if (key.startsWith(prefix)) entries.push([key, raw[key]]);
  }
  return entries;
}

function readsChanged(reads: ReadSet, raw: Record<string, unknown>): boolean {
  if (reads.everything) return true;

  for (const [key, value] of reads.exact) {
    if (raw[key] !== value) return true;
  }

  for (const [prefix, before] of reads.prefixes) {
    const now = entriesUnder(raw, prefix);
    if (now.length !== before.length) return true;
    for (let i = 0; i < now.length; i++) {
      if (now[i][0] !== before[i][0] || now[i][1] !== before[i][1]) return true;
    }
  }

  return false;
}

function createReadRecorder(raw: Record<string, unknown>) {
  const reads: ReadSet = { everything: false, exact: new Map(), prefixes: new Map() };

  const exact = (key: string) => {
    if (!reads.exact.has(key)) reads.exact.set(key, raw[key]);
  };
  const prefix = (p: string) => {
    if (!reads.prefixes.has(p)) reads.prefixes.set(p, entriesUnder(raw, p));
  };

  // Record one property read on a namespace object, and return what the
  // evaluator should see for it.
  function read(target: Record<string, unknown>, prop: string, ns: string, depth: 1 | 2): unknown {
    const key = `${ns}${prop}`;
    exact(key);

    const value = target[prop];
    if (depth === 1) {
      if (value === undefined || value === null) prefix(`${key}:`);
      else if (typeof value === 'object') return namespace(value as Record<string, unknown>, `${key}:`, 2);
    }
    return value;
  }

  function namespace(target: Record<string, unknown>, ns: string, depth: 1 | 2): Record<string, unknown> {
    return new Proxy(target, {
      get(t, prop) {
        if (typeof prop !== 'string') {
          prefix(ns);
          return Reflect.get(t, prop);
        }
        return read(t, prop, ns, depth);
      },
      has(t, prop) {
        if (typeof prop === 'string') read(t, prop, ns, depth);
        else prefix(ns);
        return Reflect.has(t, prop);
      },
      getOwnPropertyDescriptor(t, prop) {
        if (typeof prop === 'string') read(t, prop, ns, depth);
        else prefix(ns);
        return Reflect.getOwnPropertyDescriptor(t, prop);
      },
      ownKeys(t) {
        prefix(ns);
        return Reflect.ownKeys(t);
      },
    });
  }

  function context(ctx: Record<string, unknown>): Record<string, unknown> {
    return new Proxy(ctx, {
      get(t, prop) {
        const value = Reflect.get(t, prop);
        if ((prop === 'c' || prop === 't') && value !== null && typeof value === 'object') {
          return namespace(value as Record<string, unknown>, `${prop}:`, 1);
        }
        return value;
      },
      ownKeys(t) {
        reads.everything = true;
        return Reflect.ownKeys(t);
      },
    });
  }

  return { reads, context };
}

// ---------------------------------------------------------------------------
// Composable
// ---------------------------------------------------------------------------

interface ExpressionEntry {
  key: string;
  dataKey: string;
  expression: string;
  ast: jsep.Expression | null;
  stop: WatchStopHandle | null;
  timeDependent: boolean;
}

export function useExpressionEngine(data: Ref<Record<string, any> | null | undefined>) {
  const registry = new Map<string, ExpressionEntry>();

  let rafHandle: number | null = null;
  let timeDependentCount = 0;

  // Time-dependent expressions are evaluated in a single RAF-driven batch
  // rather than via per-expression watchEffects. The old design read and
  // wrote data.value inside each watchEffect, so each write triggered every
  // other time-dependent watchEffect to re-run; `now_ms()` had advanced by a
  // few microseconds in between, so resultToString produced a different
  // string, which wrote data.value again, which... Vue trips its recursive-
  // update guard and the overlay locks up at ~5fps. Batching collapses N
  // writes into one per frame and breaks the cycle entirely.
  function tickFrame(): void {
    if (data.value) {
      const ctx = buildContext(data.value);
      let patch: Record<string, string> | null = null;

      for (const entry of registry.values()) {
        if (!entry.timeDependent || !entry.ast) continue;
        try {
          const result = evaluate(entry.ast, ctx);
          const strResult = resultToString(result);
          if (data.value[entry.dataKey] !== strResult) {
            if (patch === null) patch = {};
            patch[entry.dataKey] = strResult;
          }
        } catch (e) {
          console.warn(`[ExpressionEngine] Evaluation error for "${entry.key}":`, e);
        }
      }

      if (patch !== null) {
        data.value = { ...data.value, ...patch };
      }
    }

    rafHandle = requestAnimationFrame(tickFrame);
  }

  function ensureTickerRunning(): void {
    if (rafHandle !== null) return;
    rafHandle = requestAnimationFrame(tickFrame);
  }

  function stopTickerIfIdle(): void {
    if (timeDependentCount > 0 || rafHandle === null) return;
    cancelAnimationFrame(rafHandle);
    rafHandle = null;
  }

  function registerExpression(key: string, expression: string): void {
    unregisterExpression(key);

    const dataKey = `c:${key}`;

    let ast: jsep.Expression | null = null;
    try {
      ast = jsep(expression);
    } catch (e) {
      console.warn(`[ExpressionEngine] Parse error for "${key}":`, e);
    }

    const timeDependent = containsNowCall(ast);

    let stop: WatchStopHandle | null = null;

    if (timeDependent) {
      // Driven by tickFrame; no watchEffect. Data-dep refreshes pick up on
      // the next animation frame (<= 16ms), which is the same latency the
      // user would see from a CSS transition anyway.
      timeDependentCount++;
      ensureTickerRunning();

      // Seed the initial value so the first frame doesn't render with an
      // undefined slot. Result is written directly without reactivity.
      if (ast && data.value) {
        try {
          const result = evaluate(ast, buildContext(data.value));
          const strResult = resultToString(result);
          if (data.value[dataKey] !== strResult) {
            data.value = { ...data.value, [dataKey]: strResult };
          }
        } catch (e) {
          console.warn(`[ExpressionEngine] Initial eval error for "${key}":`, e);
        }
      }
    } else {
      // Data-dependent only: re-run when a key this expression read last
      // time has changed, and skip every other write. The watcher tracks the
      // `data` ref alone (the object is replaced on every write, never edited
      // in place); what decides is the recorded read set. See readsChanged().
      // Writes are bounded by the `!==` check so identical results do not
      // propagate.
      let reads: ReadSet | null = null;

      stop = watchEffect(() => {
        const current = data.value;
        if (!current || !ast) return;

        const raw = toRaw(current);
        if (reads !== null && !readsChanged(reads, raw)) return;

        const recorder = createReadRecorder(raw);
        try {
          const result = evaluate(ast, recorder.context(buildContext(raw)));
          const strResult = resultToString(result);

          if (raw[dataKey] !== strResult) {
            data.value = { ...raw, [dataKey]: strResult };
          }
        } catch (e) {
          console.warn(`[ExpressionEngine] Evaluation error for "${key}":`, e);
        } finally {
          // Kept on a throw too: whatever made it throw was read before it did.
          reads = recorder.reads;
          // Its own output counts as an input, at the value it now holds: a
          // write that overwrites the result re-runs the expression and puts
          // it back, as re-running on every write used to.
          reads.exact.set(dataKey, toRaw(data.value)?.[dataKey]);
        }
      });
    }

    registry.set(key, { key, dataKey, expression, ast, stop, timeDependent });
  }

  function unregisterExpression(key: string): void {
    const entry = registry.get(key);
    if (!entry) return;
    if (entry.stop) entry.stop();
    if (entry.timeDependent) {
      timeDependentCount--;
      stopTickerIfIdle();
    }
    registry.delete(key);
  }

  function destroy(): void {
    for (const entry of registry.values()) {
      if (entry.stop) entry.stop();
    }
    registry.clear();
    timeDependentCount = 0;
    if (rafHandle !== null) {
      cancelAnimationFrame(rafHandle);
      rafHandle = null;
    }
  }

  return {
    registerExpression,
    unregisterExpression,
    destroy,
  };
}
