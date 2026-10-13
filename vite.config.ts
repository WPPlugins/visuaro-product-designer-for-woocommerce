import { defineConfig } from 'vite';
import { resolve } from 'node:path';

/**
 * Two entry points: the customer editor and the admin studio.
 * Output is hashed and described by manifest.json, which PHP reads to enqueue.
 */
export default defineConfig({
  build: {
    outDir: 'assets/dist',
    emptyOutDir: true,
    manifest: 'manifest.json',
    target: 'es2020',
    sourcemap: false,
    cssCodeSplit: true,
    rollupOptions: {
      input: {
        editor: resolve(__dirname, 'assets/editor/src/main.ts'),
        admin: resolve(__dirname, 'assets/admin/src/main.ts'),
      },
      output: {
        entryFileNames: 'js/[name]-[hash].js',
        chunkFileNames: 'js/[name]-[hash].js',
        assetFileNames: 'assets/[name]-[hash][extname]',
      },
    },
  },
});
