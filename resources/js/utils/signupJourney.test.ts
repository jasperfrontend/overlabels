import { describe, expect, it } from 'vitest';
import { BATCH_MAX, JourneyRecorder, scrollDepth } from './signupJourney';

function clock(start = 1000) {
  let t = start;
  return {
    now: () => t,
    advance: (ms: number) => {
      t += ms;
    },
  };
}

describe('scrollDepth', () => {
  it('reads a page that fits on screen as fully seen', () => {
    expect(scrollDepth(0, 900, 800)).toBe(100);
  });

  it('measures the bottom of the viewport, clamped to 0-100', () => {
    expect(scrollDepth(0, 500, 2000)).toBe(25);
    expect(scrollDepth(1500, 500, 2000)).toBe(100);
    expect(scrollDepth(5000, 500, 2000)).toBe(100);
  });
});

describe('JourneyRecorder', () => {
  it('sends each event with its age, not a clock time', () => {
    const c = clock();
    const recorder = new JourneyRecorder(c.now, true);

    recorder.push({ kind: 'view', route: 'dashboard.index' });
    c.advance(4000);
    recorder.push({ kind: 'click', route: 'dashboard.index', target: 'Products', href: '/products' });
    c.advance(1000);

    const batch = recorder.drain();

    expect(batch?.events).toEqual([
      { kind: 'view', route: 'dashboard.index', ago_ms: 5000 },
      { kind: 'click', route: 'dashboard.index', target: 'Products', href: '/products', ago_ms: 1000 },
    ]);
  });

  it('sends whole milliseconds, because the server refuses fractions', () => {
    const c = clock(1000.25);
    const recorder = new JourneyRecorder(c.now, true);

    recorder.push({ kind: 'view', route: null });
    c.advance(1234.6);

    const batch = recorder.drain();

    expect(batch?.events[0].ago_ms).toBe(1235);
    expect(batch?.activeMs).toBe(1235);
  });

  it('counts only the time the tab was in front', () => {
    const c = clock();
    const recorder = new JourneyRecorder(c.now, true);

    c.advance(3000);
    recorder.hidden('dashboard.index');
    c.advance(60_000);
    recorder.visible('dashboard.index');
    c.advance(2000);

    expect(recorder.drain()?.activeMs).toBe(5000);
  });

  it('reports visible time once, then starts over', () => {
    const c = clock();
    const recorder = new JourneyRecorder(c.now, true);

    c.advance(1000);
    expect(recorder.drain()?.activeMs).toBe(1000);

    c.advance(500);
    expect(recorder.drain()?.activeMs).toBe(500);
  });

  it('has nothing to send from a hidden tab that did nothing', () => {
    const c = clock();
    const recorder = new JourneyRecorder(c.now, false);

    c.advance(10_000);

    expect(recorder.drain()).toBeNull();
  });

  it('records a page scroll once, at its deepest, when the page ends', () => {
    const recorder = new JourneyRecorder(clock().now, false);

    recorder.scrolled(30);
    recorder.scrolled(70);
    recorder.scrolled(50);
    recorder.endPage('dashboard.index');
    recorder.endPage('products.index');

    expect(recorder.drain()?.events).toEqual([{ kind: 'scroll', route: 'dashboard.index', value: 70, ago_ms: 0 }]);
  });

  it('never sends more than the server takes in one beacon', () => {
    const recorder = new JourneyRecorder(clock().now, false);

    for (let i = 0; i < BATCH_MAX + 5; i++) recorder.push({ kind: 'view', route: null });

    expect(recorder.drain()?.events).toHaveLength(BATCH_MAX);
    expect(recorder.drain()?.events).toHaveLength(5);
  });
});
