import { svelte } from '@sveltejs/vite-plugin-svelte';
import { defineConfig } from 'vitest/config';
import { define } from './scripts/house.mjs';

// Das Plugin übersetzt die Runes in .svelte.ts-Dateien; geprüft wird nur Logik, keine Oberfläche.
export default defineConfig({
  define,
  plugins: [svelte()],
  resolve: { conditions: ['browser'] },
  test: { include: ['tests/unit/**/*.test.ts'], environment: './tests/unit/browser.ts' },
});
