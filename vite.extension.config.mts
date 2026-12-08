import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

// The Overlabels Twitch Extension panel (Part D, E3), built on its own:
// `npm run build:extension` writes extension/dist, which is zipped and
// uploaded to the Twitch developer console. Separate from vite.config.mts
// because Twitch hosts these files itself (relative paths, no Laravel
// manifest, no Tailwind) and reviews every file in the zip. Vue since XP0
// (docs/private/duck-extension-panel-milestones.md): the panel grows a duck
// designer, and it shares the site's duck components rather than copying them.
//
// VITE_EXTENSION_API points the panel at a backend other than production,
// for local testing with Twitch's Developer Rig or a tunnel.
export default defineConfig({
  root: fileURLToPath(new URL('./extension', import.meta.url)),
  plugins: [vue()],
  base: './',
  resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
  // extension/public holds only the fonts' licences (OFL asks that they travel with the fonts).
  publicDir: 'public',
  server: { fs: { allow: ['..'] } },
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    // Twitch's review asks for readable JavaScript.
    minify: false,
    rollupOptions: { input: fileURLToPath(new URL('./extension/panel.html', import.meta.url)) },
  },
});
