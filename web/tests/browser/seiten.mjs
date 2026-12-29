#!/usr/bin/env node
/**
 * Rundgang über alle Seiten des fertigen Baus: sammelt an der Handyansicht alle Adressen ein,
 * öffnet jede am Terminal und auf dem Handy in allen Sprachen und Größen und liest die QR-Codes.
 *
 *   node tests/browser/seiten.mjs                       alles (vorher werkzeuge/bauen.sh)
 *   node tests/browser/seiten.mjs --schnell             nur Deutsch, TV und Handy
 *   node tests/browser/seiten.mjs --nur wandern,wetter  nur diese Themen
 *   node tests/browser/seiten.mjs --sprachen it,en --groessen tablet,hoch
 *   node tests/browser/seiten.mjs --bilder <ordner>     dazu Bildschirmfotos
 */
import { mkdirSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { inspect, launch, mapsReady, prepare, readCodes, SIZES } from './harness.mjs';
import { DEVICE_KEY, RECORDED_TIME, startServer, testFolder } from './server.mjs';

const { values } = parseArgs({
  options: { schnell: { type: 'boolean', default: false }, nur: { type: 'string' }, sprachen: { type: 'string' }, groessen: { type: 'string' }, bilder: { type: 'string' }, gleichzeitig: { type: 'string', default: '8' } },
});
const langs = values.sprachen?.split(',') ?? (values.schnell ? ['de'] : ['de', 'it', 'en']);
const sizes = values.groessen?.split(',') ?? (values.schnell ? ['tv', 'handy'] : Object.keys(SIZES));
const topics = values.nur?.split(',');
/** Von Veranstaltungen gibt es viele gleich gebaute Seiten; so viele davon genügen. */
const EVENTS = 12;
/** So breit ist ein QR-Code auf 65 Zoll mindestens, ohne seinen hellen Rand (cm). Kleiner müsste man nah herangehen. */
const CODE_WIDTH = 10;
const CM_PER_PIXEL = (SIZES.tv.inches * 2.54) / Math.hypot(SIZES.tv.width, SIZES.tv.height);

const server = await startServer({
  port: Number(process.env.INFOTERMINAL_TESTPORT ?? 8161),
  // Der Rundgang berührt nichts. Ohne diese Fristen spränge das Terminal mittendrin zum Start.
  settings: '[fernsehen]\naktiv = ja\n[allgemein]\noeffentliche_adresse = "https://berghotel-muster.example"\n[terminal]\nzeitlimit_sekunden = 3600\nruhezustand_minuten = 600\nbetrieb_von = ""\nbetrieb_bis = ""\n',
});
const browser = await launch();
const options = { base: server.base, key: DEVICE_KEY, time: RECORDED_TIME };
/** Meldung → Stellen, an denen sie vorkommt */
const findings = new Map();
const report = (note, place) => findings.set(note, [...(findings.get(note) ?? []), place]);
const codes = [];
const codeFolder = testFolder('qr-');

/** Wartet auf zwei neue Bilder. requestAnimationFrame hilft dabei nicht: Das hängt hier an der gestellten Uhr. */
async function redrawn(page) {
  for (let i = 0; i < 2; i += 1) await page.evaluate(() => new Promise((done) => new ResizeObserver((_, observer) => done(observer.disconnect())).observe(document.body)));
}

/** Öffnet eine leere Seite ohne Übergänge und zählt ihre offenen Anfragen mit. */
async function tab(size) {
  const opened = await prepare(browser, size, options);
  const pending = new Set();
  opened.page.on('request', (request) => pending.add(request));
  opened.page.on('response', (response) => pending.delete(response.request()));
  opened.page.on('requestfailed', (request) => pending.delete(request));
  await opened.page.emulateMedia({ reducedMotion: 'reduce' });
  // Hier zählt, was dasteht, nicht wie schnell. Rechnet nebenher etwas Großes, bräche sonst eine einzige Seite alles ab.
  opened.page.setDefaultTimeout(120_000);
  /** Seite steht: Inhalt da, seit 150 ms keine Antwort mehr ausständig (Videostücke zählen nicht), Bilder geladen */
  const settled = async () => {
    await opened.page.waitForFunction(() => document.querySelector('main')?.innerText.trim(), null, { timeout: 8000, polling: 30 }).catch(() => undefined);
    const end = Date.now() + 6000;
    for (let quiet = 0; quiet < 150 && Date.now() < end; quiet += 25) {
      await new Promise((done) => setTimeout(done, 25));
      if ([...pending].some((request) => !request.url().includes('sender.example'))) quiet = 0;
    }
    await mapsReady(opened.page);
    const loaded = () => [...document.images].every((image) => image.complete || image.loading === 'lazy');
    await opened.page.waitForFunction(loaded, null, { timeout: 8000, polling: 30 }).catch(() => undefined);
    // Maße, die sich nach anderen richten, stimmen erst mit dem nächsten Bild. Bei hoher Last dauert das etliche Sekunden.
    const late = new Promise((done) => setTimeout(done, 60_000, 'Eine Minute lang kein neues Bild. Ist der Rechner überlastet?').unref());
    const problem = await Promise.race([redrawn(opened.page), late]);
    if (problem) opened.problems.push(problem);
  };
  return { ...opened, settled };
}

/** Lässt mehrere Arbeiter eine Liste abarbeiten, die dabei noch wachsen darf. */
async function share(list, work) {
  let busy = 0;
  await Promise.all(
    Array.from({ length: Number(values.gleichzeitig) }, async () => {
      while (list.length > 0 || busy > 0) {
        const item = list.shift();
        if (item === undefined) {
          await new Promise((done) => setTimeout(done, 20));
          continue;
        }
        busy += 1;
        await work(item).finally(() => (busy -= 1));
      }
    }),
  );
}

/** Was auf keiner Seite stehen darf */
const oddities = (page, phone) =>
  page.evaluate((isPhone) => {
    const text = document.body.innerText;
    const found = (text.match(/\b(undefined|NaN|Infinity|Invalid Date)\b|\[object [A-Z]\w*\]|\{\{?\w+\}?\}/g) ?? []).map((word) => `Im Text steht „${word}“`);
    if (document.querySelector('.fehlt')) found.push('Seite meldet, dass sie sich nicht laden lässt');
    if ((document.querySelector('main')?.innerText.trim().length ?? 0) < 40) found.push('Seite ist fast leer');
    for (const image of document.images) if (image.complete && image.naturalWidth === 0) found.push(`Bild fehlt: ${new URL(image.currentSrc || image.src).pathname}`);
    // Am Handy ruft jede Nummer an, am Terminal führt nichts nach draußen.
    for (const link of document.querySelectorAll('a[href^="tel:"], a[href^="sms:"]')) {
      if (!isPhone || !/^(tel|sms):\+?\d+$/.test(link.getAttribute('href'))) found.push(`Verweis auf „${link.getAttribute('href')}“`);
    }
    for (const texts = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); isPhone && texts.nextNode(); ) {
      const { data, parentElement } = texts.currentNode;
      if (/\+39\s?\d/.test(data) && !parentElement.closest('a')) found.push(`Nummer lässt sich nicht antippen: ${data.trim().slice(0, 60)}`);
    }
    // Vorleseprogramme springen von Überschrift zu Überschrift.
    const levels = [...document.querySelectorAll('h1, h2, h3, h4')].map(({ tagName }) => Number(tagName[1]));
    if (isPhone && (levels.lastIndexOf(1) !== 0 || levels.some((level, i) => level > (levels[i - 1] ?? 0) + 1))) found.push(`Überschriften nicht der Reihe nach: ${levels.join(' ')}`);
    return found;
  }, phone);

/** Folgt allen Verweisen der deutschen Handyansicht. Zu den Karten beim Wetter führt dort keiner. */
async function crawl() {
  const seen = new Set(['/de', '/de/wetter/berge', '/de/wetter/webcam', '/de/wetter/meran']);
  const queue = [...seen];
  const files = new Set();
  const idle = [];
  await share(queue, async (path) => {
    const opened = idle.pop() ?? (await tab('handy'));
    const { page } = opened;
    await page.goto(server.base + path);
    await opened.settled();
    const links = await page.evaluate(() => [...document.querySelectorAll('a[href]')].map((a) => a.href));
    for (const link of links) {
      const url = new URL(link);
      if (url.origin !== server.base) continue;
      if (/\.\w+$/.test(url.pathname) || url.pathname.startsWith('/api/')) files.add(url.pathname + url.search);
      else if (/^\/de(\/|$)/.test(url.pathname) && !seen.has(url.pathname)) {
        seen.add(url.pathname);
        queue.push(url.pathname);
      }
    }
    idle.push(opened);
  });
  for (const { context } of idle) await context.close();
  for (const file of files) {
    const response = await fetch(server.base + file);
    if (!response.ok) report(`HTTP ${response.status}`, file);
  }
  const events = [...seen].filter((path) => path.startsWith('/de/veranstaltungen/'));
  for (const path of events.slice(EVENTS)) seen.delete(path);
  if (events.length > EVENTS) console.log(`${events.length} einzelne Veranstaltungen gefunden, ${EVENTS} davon werden geprüft`);
  const all = [...seen].filter((path) => !topics || topics.includes(path.split('/')[2] ?? 'start'));
  console.log(`${all.length} Seiten, ${files.size} Dateien zum Herunterladen`);
  return all;
}

async function visit(size, lang, paths) {
  const { context, page, problems, phone, address, settled } = await tab(size);
  // Am Terminal lädt die Seite nur einmal, danach wechselt nur noch das Stück hinter dem Rautezeichen.
  if (!phone) await page.goto(address(`/${lang}`));
  for (const path of paths) {
    const here = path.replace('/de', `/${lang}`);
    const place = `${here} (${size})`;
    if (phone) await page.goto(address(here));
    else await page.evaluate((hash) => (location.hash = hash), here);
    await settled();
    // Wechselt dieser Rechner das Netz, bricht Chromium offene Anfragen ab. An der Seite liegt das nicht.
    if (problems.some((note) => note.includes('ERR_NETWORK_CHANGED'))) {
      await page.reload();
      problems.length = 0;
      await settled();
    }
    for (const note of [...problems.splice(0), ...(await oddities(page, phone)), ...(await inspect(page, phone))]) report(note, place);
    // Geladen heißt noch nicht entpackt: Bis dahin steht die unscharfe Vorschau da.
    if (values.bilder) await page.evaluate(() => Promise.allSettled([...document.images].filter((image) => image.complete).map((image) => image.decode())));
    if (values.bilder) await page.screenshot({ path: join(values.bilder, `${here.slice(1).replaceAll('/', '-')}-${size}.png`), fullPage: phone });
    if (size === 'tv') {
      for (const code of await page.locator('svg[aria-label]').filter({ visible: true }).all()) {
        const label = (await code.getAttribute('aria-label')) ?? '';
        if ((await code.getAttribute('shape-rendering')) !== 'crispEdges') continue;
        const width = (await code.locator('path').evaluate((path) => path.getBoundingClientRect().width)) * CM_PER_PIXEL;
        if (width < CODE_WIDTH) report(`QR-Code nur ${width.toFixed(1)} cm breit`, place);
        const file = `${codes.length}.png`;
        codes.push({ datei: file, seite: place, text: label.startsWith('QR-Code: 192.168.') ? `http://${label.slice('QR-Code: '.length)}?q` : null });
        await code.screenshot({ path: join(codeFolder, file) });
      }
    }
  }
  await context.close();
}

try {
  if (values.bilder) mkdirSync(values.bilder, { recursive: true });
  const paths = await crawl();
  // Lange Wege teilen, damit alle Arbeiter bis zum Schluss zu tun haben
  const PART = 24;
  const jobs = sizes.flatMap((size) => langs.flatMap((lang) => Array.from({ length: Math.ceil(paths.length / PART) }, (_, i) => ({ size, lang, part: paths.slice(i * PART, (i + 1) * PART) }))));
  await share(jobs, ({ size, lang, part }) => visit(size, lang, part));
  if (codes.length > 0) {
    const wrong = readCodes(codeFolder, codes);
    if (wrong === '') console.log(`✓ ${codes.length} QR-Codes gelesen`);
    else if (wrong) report(`QR-Code falsch oder unlesbar\n    ${wrong}`, 'tv');
  } else if (sizes.includes('tv')) report('Kein einziger QR-Code gefunden', 'tv');

  for (const [note, places] of [...findings].toSorted((a, b) => b[1].length - a[1].length)) {
    console.log(`✗ ${note}\n    ${places.length}×: ${places.slice(0, 4).join(', ')}${places.length > 4 ? ' …' : ''}`);
  }
  console.log(findings.size === 0 ? `✓ ${paths.length} Seiten × ${langs.length} Sprachen × ${sizes.length} Größen ohne Befund` : `${findings.size} verschiedene Befunde`);
  process.exitCode = findings.size === 0 ? 0 : 1;
} finally {
  rmSync(codeFolder, { recursive: true, force: true });
  await browser.close();
  await server.remove();
}
