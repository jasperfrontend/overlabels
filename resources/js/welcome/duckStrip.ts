/**
 * The Duck'n Quack strip under the product page's hero image
 * (products/strips/duckn-quack.blade.php): the real pond renderer playing the
 * designer's sample game (ducks/duckSample.ts) on a loop. Nothing touches the
 * server; the names are made up.
 *
 * The pond and three.js are a lazy chunk, fetched once the strip comes near
 * the viewport. Off screen the pond is taken down, so a page scrolled past it
 * draws nothing; back on screen it starts a fresh round. With reduced motion
 * asked for, nothing plays until the visitor presses Play.
 */

import type { DuckPondInstance } from '@/ducks/duckPond';
import type { PondState } from '@/ducks/duckPondState';

/** One step of the sample game this often, as the designer preview does. */
const STEP_MS = 250;

function reducedMotion(): boolean {
  return typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function duckCount(el: HTMLElement): number {
  return el.clientWidth < 640 ? 5 : 8;
}

export function initDuckStrip(): void {
  const el = document.querySelector<HTMLElement>('[data-duck-strip]');
  if (!el) return;
  const playButton = el.querySelector<HTMLButtonElement>('[data-duck-strip-play]');

  let pond: DuckPondInstance | null = null;
  let timer: number | null = null;
  let visible = false;
  let allowed = !reducedMotion();
  let starting = false;

  async function start(): Promise<void> {
    if (pond || starting) return;
    starting = true;
    try {
      const [{ mountDuckPond }, { sampleDuckPond, stepSampleGame }] = await Promise.all([import('@/ducks/duckPond'), import('@/ducks/duckSample')]);
      // Scrolled away (or stopped) while the chunk was loading.
      if (!visible || !allowed || pond) return;
      pond = mountDuckPond(el!);
      let state: PondState = sampleDuckPond(duckCount(el!), Date.now() / 1000);
      pond.setPond(state);
      timer = window.setInterval(() => {
        state = stepSampleGame(state, Date.now() / 1000);
        pond?.setPond(state);
      }, STEP_MS);
    } catch {
      // No WebGL or a failed chunk: the strip stays an empty pond.
    } finally {
      starting = false;
    }
  }

  function stop(): void {
    if (timer !== null) window.clearInterval(timer);
    timer = null;
    pond?.destroy();
    pond = null;
  }

  if (!allowed && playButton) {
    playButton.hidden = false;
    playButton.addEventListener('click', () => {
      allowed = true;
      playButton.hidden = true;
      void start();
    });
  }

  new IntersectionObserver(
    ([entry]) => {
      visible = entry.isIntersecting;
      if (visible && allowed) void start();
      else if (!visible) stop();
    },
    { rootMargin: '200px 0px' },
  ).observe(el);
}
