#!/usr/bin/env node
/**
 * Dauerlauf: Das Terminal läuft monatelang ohne Neustart. Der Test misst nach jeder Runde auf der
 * Startseite, ob Speicher, Elemente, Lauscher oder Zeitgeber mitwachsen. Zwei Seiten laufen zugleich:
 * Die eine wechselt durch alle Themen und Sprachen, auf der anderen vergeht mit gestellter Uhr Tag um
 * Tag mit Ruhezustand, Nacht und Wecken.
 *
 *   node tests/browser/dauerlauf.mjs                         am fertigen Bau (werkzeuge/bauen.sh)
 *   INFOTERMINAL_PORT=8130 node tests/browser/dauerlauf.mjs  am laufenden Entwicklungsserver
 *   … --runden 40                                            Vorgabe 12, rund eine Minute
 */
import { readFileSync } from 'node:fs';
import { launch, prepare } from './harness.mjs';
import { DEVICE_KEY, startServer } from './server.mjs';

const rounds = Number(process.argv[process.argv.indexOf('--runden') + 1]) || 12;
/** Bis hier füllen sich Zwischenspeicher, z. B. Karten und Bausteine; danach darf nichts mehr wachsen. */
const WARM_UP = 4;
const LANGS = ['de', 'it', 'en'];

/** Zählt laufende Zeitgeber und offene WebGL-Flächen; Browser geben nur etwa 16 davon zugleich her. */
function count() {
  const intervals = new Set();
  const timeouts = new Set();
  const { setInterval: every, clearInterval: endEvery, setTimeout: once, clearTimeout: endOnce } = window;
  window.setInterval = (...args) => {
    const id = every(...args);
    intervals.add(id);
    return id;
  };
  window.clearInterval = (id) => {
    intervals.delete(id);
    endEvery(id);
  };
  window.setTimeout = (run, ...rest) => {
    const id = once((...args) => {
      timeouts.delete(id);
      run(...args);
    }, ...rest);
    timeouts.add(id);
    return id;
  };
  window.clearTimeout = (id) => {
    timeouts.delete(id);
    endOnce(id);
  };
  const surfaces = new Set();
  const getContext = HTMLCanvasElement.prototype.getContext;
  HTMLCanvasElement.prototype.getContext = function (kind, ...rest) {
    const context = getContext.call(this, kind, ...rest);
    if (context && kind.startsWith('webgl')) surfaces.add(new WeakRef(context));
    return context;
  };
  window.__zaehler = () => ({
    zeitgeber: intervals.size,
    wartende: timeouts.size,
    webgl: [...surfaces].filter((ref) => ref.deref() && !ref.deref().isContextLost()).length,
    elemente: document.querySelectorAll('*').length,
  });
}

const server = process.env.INFOTERMINAL_PORT ? null : await startServer({ port: Number(process.env.INFOTERMINAL_TESTPORT ?? 8172), settings: '[fernsehen]\naktiv = ja\n[terminal]\nbetrieb_von = ""\nbetrieb_bis = ""\n' });
const browser = await launch();

/** Startseite des Terminals, an der sich messen lässt */
async function openStart(options) {
  const opened = await prepare(browser, 'tv', { ...options, key: DEVICE_KEY, base: server?.base });
  const { page, context, address } = opened;
  await page.addInitScript(count);
  await page.goto(address('/de'));
  await page.locator('.kachel').first().waitFor();
  const devtools = await context.newCDPSession(page);
  await devtools.send('Performance.enable');
  async function measure() {
    for (let i = 0; i < 3; i += 1) await devtools.send('HeapProfiler.collectGarbage');
    const { metrics } = await devtools.send('Performance.getMetrics');
    const value = (name) => metrics.find((m) => m.name === name).value;
    return { ...(await page.evaluate(() => window.__zaehler())), speicherMb: value('JSHeapUsedSize') / 1_048_576, knoten: value('Nodes'), lauscher: value('JSEventListeners') };
  }
  return { ...opened, devtools, measure };
}

const visit = (page, path) => page.evaluate((hash) => (location.hash = hash), path);

/** Durch alle Themen und Sprachen, mit echter Uhr */
async function topics() {
  const { page, context, problems, measure } = await openStart({ time: null });
  const content = await page.evaluate(async () => (await fetch('/inhalte/de.json')).json());
  const some = (topic, list) => [topic, ...list.slice(0, 3).map((id) => `${topic}/${id}`)];
  const paths = [
    '', 'wetter', 'wetter/berge', 'wetter/lawinen', 'wetter/webcam', ...content.wetter.kameras.map((k) => `wetter/${k.id}`), 'veranstaltungen',
    ...some('wandern', content.touren.filter((t) => t.art === 'wandern').map((t) => t.id)),
    ...some('radfahren', content.touren.filter((t) => t.art === 'rad').map((t) => t.id)),
    ...some('sehenswertes', content.sehenswertes.map((o) => o.id)),
    ...some('fahrplaene', content.fahrplaene.haltestellen.map((h) => h.id)),
    'guestpass', 'verkehr', 'verkehr/panne', ...some('haus', content.haus.abschnitte.map((a) => a.id)), ...some('zimmer', content.zimmer.zimmer.map((z) => z.nummer)),
    'kosmetik', 'reiterhof', 'fernsehen', 'impressum', 'datenschutz', 'quellen',
  ];
  const results = [];
  for (let round = 0; round < rounds; round += 1) {
    const lang = LANGS[round % LANGS.length];
    for (const path of paths) {
      await visit(page, `/${lang}${path ? `/${path}` : ''}`);
      // Meist lange genug, dass Karte und Bilder stehen, und manchmal absichtlich zu kurz.
      await page.waitForTimeout(round % 2 ? 40 : 160);
    }
    await visit(page, '/de');
    await page.touchscreen.tap(960, 60);
    await page.waitForTimeout(700);
    results.push(await measure());
  }
  await context.close();
  return { title: `${rounds} Runden zu ${paths.length} Seiten`, results, problems };
}

const inAllLanguages = (name) => LANGS.map((lang) => `${name} ${lang}`);
/** Wird auch abgerufen, wenn niemand hinsieht: Wer den Bildschirm weckt, soll Aktuelles vorfinden, in jeder Sprache. */
const LIVE = ['webcam', ...['abfahrten', 'bahnen', 'hinweis', 'veranstaltungen', 'verkehr', 'wetter'].flatMap(inAllLanguages)];
/** Das geht auch nachts weiter. Ohne Lebenszeichen startet das Gerät den Browser neu. */
const ALWAYS = ['konfiguration', 'lebenszeichen', ...inAllLanguages('terminal-inhalte')];

/** Tag um Tag: Jemand weckt den Bildschirm, liest und geht, der Ruhezustand kommt, dann die Nacht. */
async function days() {
  const config = { ...JSON.parse(readFileSync(new URL('../muster/konfiguration.json', import.meta.url), 'utf8')), ruhezustand: 'bilder', startbild: 'webcam', betriebszeiten: { von: '06:30', bis: '22:30' } };
  config.fernsehen.aktiv = false;
  const { page, context, problems, devtools, measure } = await openStart({ overrides: { '/api/konfiguration': config } });
  // Gestellt ist nur die Uhr der Seite. Überblendungen laufen daneben her und sollen vor dem nächsten Bild fertig sein.
  await devtools.send('Animation.enable');
  await devtools.send('Animation.setPlaybackRate', { playbackRate: 40 });
  await page.waitForLoadState('networkidle');

  const pending = new Set();
  page.on('request', (request) => pending.add(request));
  for (const end of ['requestfinished', 'requestfailed']) page.on(end, (request) => pending.delete(request));
  /** Wartet auf alle Antworten. Spränge die Uhr vorher, hielte die Seite sie für überfällig. */
  const answered = async () => {
    do await page.waitForTimeout(20);
    while (pending.size > 0);
  };
  /** Lässt Zeit vergehen, so viele Bilder des Ruhezustands lang. */
  const pass = async (pictures) => {
    for (let i = 0; i < pictures; i += 1) {
      await page.clock.runFor(14_000);
      await answered();
    }
  };
  /** Stellt die Uhr der Seite vor, bis es das nächste Mal so spät ist. */
  const until = async (hour) => {
    const left = await page.evaluate((h) => (new Date().setHours(h, 0, 0, 0) - Date.now() + 86_400_000) % 86_400_000, hour);
    await page.clock.fastForward(left);
  };
  /** Berührungen tragen die echte Zeit, nicht die gestellte. Ohne Pause wären zwei nacheinander ein Doppeltipp. */
  const tap = async (selector) => {
    await page.waitForTimeout(600);
    await page.locator(selector).tap();
  };
  /** Was die Seite in der nächsten Viertelstunde abruft, muss genau das Erwartete sein. */
  const expectAsked = async (when, wanted) => {
    const asked = new Set();
    const note = (request) => {
      const { pathname, searchParams } = new URL(request.url());
      if (pathname.startsWith('/api/')) asked.add([pathname.slice(5), searchParams.get('sprache')].filter(Boolean).join(' '));
    };
    page.on('request', note);
    await page.clock.fastForward('16:00');
    const missing = () => wanted.filter((name) => !asked.has(name));
    // Die anderen Sprachen kommen nacheinander, auf einem beschäftigten Rechner dauert das.
    for (const end = Date.now() + 5000; missing().length > 0 && Date.now() < end; ) await page.waitForTimeout(20);
    await answered();
    page.off('request', note);
    const extra = [...asked].filter((name) => !wanted.includes(name));
    if (missing().length > 0) problems.push(`${when} nicht abgerufen: ${missing().join(', ')}`);
    if (extra.length > 0) problems.push(`${when} abgerufen: ${extra.join(', ')}`);
  };

  const reading = ['/it/wandern/winterspaziergang-schmelz', '/de/wetter', '/en/haus', '/de/sehenswertes'];
  const results = [];
  for (let day = 0; day < rounds; day += 1) {
    await visit(page, reading[day % reading.length]);
    await answered();
    await pass(14); // Rücksprung nach anderthalb, Ruhezustand nach drei Minuten
    await page.locator('.ruhe').waitFor();
    await pass(10);
    await expectAsked('Im Ruhezustand', [...ALWAYS, ...LIVE]);
    await until(23);
    await page.locator('.nacht').waitFor();
    await pass(1);
    await expectAsked('Nachts', ALWAYS);
    await tap('.nacht');
    await page.locator('.kachel').first().waitFor();
    await pass(14);
    await page.locator('.nacht').waitFor();
    await until(7);
    await tap('.ruhe .wecken');
    await page.locator('.ruhe').waitFor({ state: 'detached' });
    await pass(1);
    results.push(await measure());
  }
  await context.close();
  return { title: `${rounds} Tage mit Ruhezustand, Nacht und Wecken`, results, problems };
}

/**
 * Wachstum vom Mittel der ersten Runden nach dem Aufwärmen bis zum Mittel der letzten. Bei den Knoten
 * ist Platz für eine verlassene Seite: Die letzte hält der Browser manchmal noch fest, bis zu 500.
 */
const LIMITS = { zeitgeber: 0, wartende: 1, webgl: 1, elemente: 15, knoten: 800, lauscher: 60, speicherMb: 3 };

function judge({ title, results, problems }) {
  console.log(title);
  console.table(results.map((r) => ({ ...r, speicherMb: Math.round(r.speicherMb * 10) / 10 })));
  const settled = results.slice(WARM_UP);
  const third = Math.max(1, Math.floor(settled.length / 3));
  const mean = (list, key) => list.reduce((sum, r) => sum + r[key], 0) / list.length;
  const growing = Object.entries(LIMITS).flatMap(([key, limit]) => {
    const growth = mean(settled.slice(-third), key) - mean(settled.slice(0, third), key);
    return growth > limit ? [`${key} wächst um ${Math.round(growth * 10) / 10}, erlaubt ${limit}`] : [];
  });
  const failures = [...growing, ...new Set(problems)];
  for (const text of failures) console.error(`✗ ${text}`);
  if (failures.length === 0) console.log('✓ Nichts wächst mit.');
  return failures.length === 0;
}

const runs = await Promise.all([topics(), days()]).finally(async () => {
  await browser.close();
  await server?.remove();
});
process.exitCode = runs.map(judge).every(Boolean) ? 0 : 1;
