/**
 * Notifications in the app: the row shape the server sends
 * (NotificationController::present) and how each tone looks.
 *
 * Shape is the primary channel and colour only reinforces it, the same rule as
 * the provider icons in the events feed: every tone has its own outline
 * (circular arrows, a circle, a triangle, an octagon, a megaphone, a plain
 * bell), so they read in black and white and with any colour vision. Red is
 * kept for removal and ban notices, so red always means serious; a failure is
 * orange (a real orange, not amber).
 */
import { Bell, CircleCheck, Megaphone, OctagonX, RefreshCw, TriangleAlert } from '@lucide/vue';
import type { Component } from 'vue';

export type NotificationTone = 'updated' | 'success' | 'problem' | 'removal' | 'news' | 'neutral';

export interface AppNotification {
  id: string;
  kind: string;
  title: string;
  body: string | null;
  link: string | null;
  tone: NotificationTone;
  read: boolean;
  /** A removal or ban notice: never deletable, read only once acknowledged. */
  kept: boolean;
  created_at: string | null;
}

export interface ToneLook {
  icon: Component;
  /** Full literal class strings, so Tailwind's scanner keeps them. */
  colorClass: string;
  /** The tone's word, for aria-label. */
  word: string;
}

export const TONES: Record<NotificationTone, ToneLook> = {
  updated: { icon: RefreshCw, colorClass: 'text-blue-500', word: 'Updated' },
  success: { icon: CircleCheck, colorClass: 'text-green-500', word: 'Success' },
  problem: { icon: TriangleAlert, colorClass: 'text-orange-500', word: 'Problem' },
  removal: { icon: OctagonX, colorClass: 'text-red-500', word: 'Removal notice' },
  news: { icon: Megaphone, colorClass: 'text-violet-500', word: 'News' },
  neutral: { icon: Bell, colorClass: 'text-foreground', word: 'Notification' },
};

export function toneLook(tone: string | null | undefined): ToneLook {
  return TONES[(tone ?? 'neutral') as NotificationTone] ?? TONES.neutral;
}

/** What the unread badge says: the number, capped so it fits on a bell. */
export function unreadBadge(count: number): string | null {
  if (!Number.isFinite(count) || count <= 0) return null;
  return count > 99 ? '99+' : String(Math.floor(count));
}

/** "3 minutes ago" style, in the reader's own language. */
export function relativeTime(iso: string | null, now: number = Date.now()): string {
  if (!iso) return '';
  const then = Date.parse(iso);
  if (Number.isNaN(then)) return '';
  const seconds = Math.round((then - now) / 1000);
  const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['year', 31536000],
    ['month', 2592000],
    ['week', 604800],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
  ];
  const format = new Intl.RelativeTimeFormat(undefined, { numeric: 'auto' });
  for (const [unit, size] of units) {
    if (Math.abs(seconds) >= size) return format.format(Math.round(seconds / size), unit);
  }
  return format.format(0, 'minute');
}
