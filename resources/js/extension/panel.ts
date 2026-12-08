/**
 * The Overlabels extension panel, "Duck'n Quack by Overlabels" (Part D, E3).
 * Built on its own (npm run build:extension) into extension/dist, which is the
 * zip Twitch reviews: every script ships inside it, and Twitch's own helper is
 * the only thing loaded from elsewhere.
 *
 * This entry mounts the panel (DucksPanel.vue) and hands Twitch's helper to
 * panelStore, which owns the state and every request.
 */
import { createApp } from 'vue';
import DucksPanel from './DucksPanel.vue';
import { start } from './panelStore';

createApp(DucksPanel).mount('#panel');
if (window.Twitch) start(window.Twitch.ext);
