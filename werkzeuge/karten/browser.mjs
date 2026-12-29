/** Gemeinsam für standbilder.mjs und pruefen.mjs: Entwicklungsserver und Chromium für die Dauer eines Laufs */
import { existsSync } from 'node:fs';
import { readFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { join, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';

export const web = resolve(import.meta.dirname, '../../web');
const port = Number(process.env.INFOTERMINAL_PORT ?? 8124);
export const base = `http://localhost:${port}`;
const chromiumPath = process.env.CHROMIUM ?? '/usr/bin/chromium';

export function stop(message) {
  console.error(message);
  process.exit(1);
}

/** Touren aus den gebauten Inhalten. Fehlt etwas, das vorher da sein muss, endet das Programm mit einem Hinweis. */
export async function readTours() {
  const content = await readFile(join(web, 'public/inhalte/de.json'), 'utf8').catch(() => stop('Inhalte fehlen: erst node web/scripts/build-content.mjs'));
  if (!existsSync(join(web, 'public/karten/region.pmtiles'))) stop('Kartendaten fehlen: erst werkzeuge/karten/bauen.sh');
  if (!existsSync(chromiumPath)) stop(`Chromium fehlt: ${chromiumPath} (anderer Pfad über CHROMIUM)`);
  return JSON.parse(content).touren;
}

/** Paket aus web/node_modules */
export async function load(name) {
  const module = await import(pathToFileURL(createRequire(join(web, 'package.json')).resolve(name)).href);
  return module.default ?? module;
}

export async function startServer() {
  // vite.config.ts liest den Port aus der Umgebung und legt je Port einen Zwischenspeicher an.
  process.env.INFOTERMINAL_PORT = String(port);
  const { createServer } = await import(pathToFileURL(join(web, 'node_modules/vite/dist/node/index.js')).href);
  // Ohne Überwachung der Dateien: Wer nebenher etwas ändert, lädt sonst die Seite mitten im Lauf neu.
  const server = await createServer({ configFile: join(web, 'vite.config.ts'), logLevel: 'error', server: { hmr: false, watch: null } });
  await server.listen();
  return server;
}

/** Gerechnet statt mit der Grafikkarte gezeichnet: Das Ergebnis ist auf jedem Rechner dasselbe. */
const SOFTWARE_GL = ['--use-angle=swiftshader', '--enable-unsafe-swiftshader', '--ignore-gpu-blocklist'];
const NO_GL = ['--disable-gpu', '--disable-3d-apis'];

export async function startBrowser({ webgl = true } = {}) {
  const { chromium } = await load('playwright-core');
  return chromium.launch({ executablePath: chromiumPath, args: webgl ? SOFTWARE_GL : NO_GL });
}
