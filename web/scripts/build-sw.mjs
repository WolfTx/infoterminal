#!/usr/bin/env node
/**
 * Baut die beiden Service Worker. Läuft nach „vite build“, weil sie die Liste der fertigen
 * Dateien mit Prüfsummen enthalten; ändert sich eine Datei, ändert sich damit der Worker, und
 * die Geräte merken es.
 *
 *   dist/sw-terminal.js   hält am Terminal das ganze Programm vor
 *   dist/sw.js            merkt sich am Handy, was der Gast geöffnet hat
 */
import { createHash } from 'node:crypto';
import { readFileSync, readdirSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { build } from 'vite';

const root = resolve(import.meta.dirname, '..');
const dist = join(root, 'dist');

/** Braucht das Terminal nie: Einstieg der Handys, Dateien zum Herunterladen, Lizenztexte. */
const NOT_AT_TERMINAL = /^\/(index\.html|apple-touch-icon\.png|touren\/.*\.gpx|.*\.txt)$/;

const sums = Object.fromEntries(
  readdirSync(dist, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile() && !/^sw(-terminal)?\.js$/.test(entry.name))
    .map((entry) => join(entry.parentPath, entry.name))
    .sort()
    .map((file) => [`/${relative(dist, file)}`, createHash('sha256').update(readFileSync(file)).digest('hex').slice(0, 16)]),
);
const terminal = Object.fromEntries(Object.entries(sums).filter(([path]) => !NOT_AT_TERMINAL.test(path)));

for (const [source, target, files] of [
  ['terminal', 'sw-terminal', terminal],
  ['handy', 'sw', sums],
]) {
  await build({
    root,
    configFile: false,
    publicDir: false,
    logLevel: 'warn',
    define: { DATEIEN: JSON.stringify(files) },
    build: {
      outDir: dist,
      emptyOutDir: false,
      target: 'es2022',
      rolldownOptions: { input: join(root, 'src/sw', `${source}.ts`), output: { format: 'iife', entryFileNames: `${target}.js` } },
    },
  });
}
console.log(`Service Worker gebaut: ${Object.keys(terminal).length} Dateien für das Terminal`);
