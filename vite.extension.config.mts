import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vite';

// The Overlabels Twitch Extension panel (Part D, E3), built on its own:
// `npm run build:extension` writes extension/dist, which is zipped and
// uploaded to the Twitch developer console. Separate from vite.config.mts
// because Twitch hosts these files itself (relative paths, no Laravel
// manifest, no Vue, no Tailwind) and reviews every file in the zip.
//
// VITE_EXTENSION_API points the panel at a backend other than production,
// for local testing with Twitch's Developer Rig or a tunnel.
export default defineConfig({
  root: fileURLToPath(new URL('./extension', import.meta.url)),
  base: './',
  resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
  publicDir: false,
  server: { fs: { allow: ['..'] } },
  build: {
    outDir: 'dist',
    emptyOutDir: true,
    // Twitch's review asks for readable JavaScript.
    minify: false,
    rollupOptions: { input: fileURLToPath(new URL('./extension/panel.html', import.meta.url)) },
  },
});
