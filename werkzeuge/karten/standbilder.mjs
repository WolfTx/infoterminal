#!/usr/bin/env node
/**
 * Rendert je Tour ein Standbild der Karte: web/public/karten/touren/<id>.webp, 1600 × 900.
 * Es springt ein, wo ein Gerät keine Karte zeichnen kann (kein WebGL), und taugt als Vorschau.
 *
 *   node werkzeuge/karten/standbilder.mjs              was fehlt oder älter ist als Linie und Karte
 *   node werkzeuge/karten/standbilder.mjs --alle       alle Touren
 *   node werkzeuge/karten/standbilder.mjs soyalm …     nur diese
 *
 * Fotografiert dieselbe Karte, die auch die App zeigt (web/karte-pruefung.html). Vorher müssen
 * die Kartendaten (bauen.sh) und die Inhalte (web/scripts/build-content.mjs) gebaut sein.
 * Braucht Chromium; ein anderer Pfad als /usr/bin/chromium kommt über CHROMIUM, ein anderer
 * Port für den kurz laufenden Entwicklungsserver über INFOTERMINAL_PORT, ein anderer Zielordner
 * über STANDBILDER_ZIEL.
 */
import { mkdir, readdir, readFile, rename, rm, stat, utimes, writeFile } from 'node:fs/promises';
import { join, resolve } from 'node:path';
import { base, load, readTours, startBrowser, startServer, stop, web } from './browser.mjs';

const target = resolve(process.env.STANDBILDER_ZIEL ?? join(web, 'public/karten/touren'));

const SIZE = { width: 1600, height: 900 };
const PARALLEL = 4;
const PATIENCE = 60_000;

const tours = (await readTours()).map((tour) => tour.id);
const all = process.argv.includes('--alle');
const wanted = process.argv.slice(2).filter((id) => id !== '--alle');
const unknown = wanted.filter((id) => !tours.includes(id));
if (unknown.length > 0) stop(`Unbekannte Tour: ${unknown.join(', ')}\nEs gibt: ${tours.join(', ')}`);

/** Letzte Änderung der Dateien; was fehlt, zählt nicht */
async function newest(files) {
  const times = await Promise.all(files.map((file) => stat(file).then(({ mtimeMs }) => mtimeMs, () => 0)));
  return Math.max(0, ...times);
}

/** Touren, deren Bild fehlt oder älter ist als ihre Linie, die Kartendaten oder der Kartenstil */
async function outdated() {
  const sources = ['src/lib/map', 'public/karten'].map((folder) => join(web, folder));
  const files = (await Promise.all(sources.map(async (folder) => (await readdir(folder, { withFileTypes: true })).filter((entry) => entry.isFile()).map((entry) => join(folder, entry.name))))).flat();
  const map = await newest([...files, join(web, 'karte-pruefung.html')]);
  const old = await Promise.all(tours.map(async (id) => (await newest([join(target, `${id}.webp`)])) < Math.max(map, await newest([join(web, `public/touren/${id}.json`)]))));
  return tours.filter((_, i) => old[i]);
}

const queue = wanted.length > 0 ? wanted : all ? [...tours] : await outdated();

const sharp = await load('sharp');

/** Fotografiert eine Tour. Fehlt der Karte etwas, ist das ein Fehler und kein halbes Bild. */
async function photograph(browser, id) {
  const page = await browser.newPage({ viewport: SIZE });
  const problems = [];
  page.on('console', (message) => {
    if (message.type() === 'warning' || message.type() === 'error') problems.push(`${message.text()} ${message.location().url}`);
  });
  page.on('pageerror', (error) => problems.push(String(error)));
  try {
    await page.goto(`${base}/karte-pruefung.html?ansicht=standbild&tour=${encodeURIComponent(id)}`, { timeout: PATIENCE });
    await page.waitForSelector('[data-bereit=vollstaendig]', { timeout: PATIENCE });
    await page.evaluate(() => document.fonts.ready);
    const picture = await page.screenshot({ animations: 'disabled' });
    if (problems.length > 0) throw new Error('Karte unvollständig');
    return await sharp(picture).webp({ quality: 80, effort: 6, smartSubsample: true }).toBuffer();
  } catch (error) {
    throw new Error([error.message.split('\n')[0], ...problems].join('\n    '));
  } finally {
    await page.close();
  }
}

/** Schreibt nur, was sich geändert hat: Die Geräte laden sonst alle Bilder neu. */
async function save(id, picture) {
  const file = join(target, `${id}.webp`);
  const old = await readFile(file).catch(() => null);
  if (old?.equals(picture)) {
    await utimes(file, new Date(), new Date());
    return 'unverändert';
  }
  await writeFile(`${file}.neu`, picture);
  await rename(`${file}.neu`, file);
  return `${Math.round(picture.length / 1024)} kB`;
}

const failures = [];
async function make(browser, id) {
  try {
    console.log(`  ${id}: ${await save(id, await photograph(browser, id))}`);
  } catch (error) {
    failures.push(id);
    console.error(`  ${id}: fehlgeschlagen\n    ${error.message}`);
  }
}

await mkdir(target, { recursive: true });
if (wanted.length === 0) {
  for (const name of await readdir(target)) {
    if (!name.endsWith('.webp') || tours.includes(name.slice(0, -5))) continue;
    await rm(join(target, name));
    console.log(`  ${name} entfernt, die Tour gibt es nicht mehr`);
  }
}
if (queue.length === 0) {
  console.log('Standbilder der Touren: alle aktuell');
  process.exit(0);
}

let server;
let browser;
try {
  server = await startServer();
  browser = await startBrowser();

  console.log(`Standbilder für ${queue.length} Touren nach ${target}`);
  // Die erste allein: Vite übersetzt dabei die Bausteine und lädt die Seite womöglich noch einmal.
  await make(browser, queue.shift());
  await Promise.all(
    Array.from({ length: PARALLEL }, async () => {
      for (let id = queue.shift(); id; id = queue.shift()) await make(browser, id);
    }),
  );
} finally {
  await browser?.close();
  await server?.close();
}
if (failures.length > 0) stop(`${failures.length} Standbilder fehlen: ${failures.join(', ')}`);
