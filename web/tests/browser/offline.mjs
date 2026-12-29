#!/usr/bin/env node
/**
 * Prüft am fertigen Bau, was ohne Netz noch geht und wie sich das Terminal aktualisiert.
 *
 *   node tests/browser/offline.mjs      (vorher werkzeuge/bauen.sh)
 */
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { join } from 'node:path';
import { openPlain } from './plain.mjs';
import { DEVICE_KEY, RECORDED_TIME, startServer } from './server.mjs';

const PORT = Number(process.env.INFOTERMINAL_TESTPORT ?? 8151);
const step = (text) => console.log(`✓ ${text}`);
const shows = (text) => document.body.innerText.includes(text);
const controlled = () => navigator.serviceWorker.controller !== null;
const go = (path) => void (location.hash = path);
/** Die Karte selbst und nicht nur die gezeichnete Strecke. Fehlt ihr eine Kachel oder Schrift, meldet sie das. */
const mapStands = () => document.querySelector('[data-bereit="vollstaendig"]') !== null && !window.meldungen.some((text) => /karte/i.test(text));
/** Das Foto selbst, nicht die unscharfe Vorschau, die ohne Netz einspringt */
const photoStands = (path) => [...document.images].some((image) => image.currentSrc.includes(path) && image.naturalWidth > 0);
/** Karten brauchen WebGL, im Fenster ohne Bildschirm rechnet das der Prozessor. */
const extra = ['--enable-unsafe-swiftshader', '--use-gl=angle', '--use-angle=swiftshader'];
/** An einer Tour hängt alles, was unterwegs zählt: Text, Strecke, Karte und Foto. */
const sampleTour = (dist) => {
  const { touren, bilder } = JSON.parse(readFileSync(join(dist, 'oeffentlich/inhalte/de.json'), 'utf8'));
  return { path: `/de/wandern/${touren[0].id}`, photo: bilder[touren[0].bild].basis };
};
/** Ändert den Namen des Hauses in den Inhalten und meldet das wie ein neuer Bau. */
const publish = (publicDir, name) => {
  const file = join(publicDir, 'inhalte/de.json');
  const before = readFileSync(file);
  const content = JSON.parse(before);
  content.haus.kontakt.name = name;
  const after = JSON.stringify(content);
  writeFileSync(file, after);
  const sum = (data) => createHash('sha256').update(data).digest('hex').slice(0, 16);
  const worker = join(publicDir, 'sw-terminal.js');
  const old = readFileSync(worker, 'utf8');
  assert.ok(old.includes(sum(before)));
  writeFileSync(worker, old.replaceAll(sum(before), sum(after)));
};
const mark = (page) => page.evaluate(() => void (window.alt = true)); // überlebt kein Neuladen
/**
 * Wartet auf das Neuladen und liest dann, mit welchen Inhalten die Seite läuft. Vorher ruft der
 * Test nichts ab: Ein beschäftigter Worker wird nicht abgelöst.
 */
const reloadsWith = async (page, name) => {
  await page.until(`Seite lädt neu (${name})`, () => window.alt === undefined && document.readyState === 'complete');
  assert.equal(await page.evaluate(async () => (await (await fetch('/inhalte/de.json')).json()).haus.kontakt.name), name);
};

async function terminal() {
  const server = await startServer({
    port: PORT,
    copy: true,
    settings: '[terminal]\nruhezustand = bilder\n[fernsehen]\naktiv = nein\n',
  });
  const page = await openPlain({ extra, time: RECORDED_TIME });
  const tour = sampleTour(server.dist);
  try {
    const publicDir = join(server.dist, 'oeffentlich');
    const files = readFileSync(join(publicDir, 'sw-terminal.js'), 'utf8').match(/"\/[^"]+":/g);
    const count = () => page.evaluate(async () => (await (await caches.open('terminal')).keys()).length);

    await page.goto(`${server.base}/terminal?zoll=65#schluessel=${DEVICE_KEY}`);
    await page.until('Worker übernimmt die Seite', controlled, [], 30_000);
    assert.equal(await count(), files.length);
    const kept = await page.evaluate(async () => (await (await caches.open('terminal')).keys()).map(({ url }) => new URL(url).pathname));
    for (const path of [`${tour.photo}-480.webp`, '/karten/region.pmtiles', '/karten/gelaende.pmtiles']) assert.ok(kept.includes(path), `${path} fehlt im Vorrat`);
    step(`Terminal hält ${files.length} Dateien vor, darunter Fotos und Karten`);

    // --- Ohne Netz ---
    await page.until('Abfahrten sind da', () => document.querySelector('.abfahrten li') !== null);
    const everyLanguage = () => ['wetter', 'abfahrten', 'veranstaltungen'].every((name) => Object.keys(localStorage).some((key) => key.includes(name) && key.endsWith('=en')));
    await page.until('Live-Daten in allen Sprachen', everyLanguage);
    const sky = await page.evaluate(async () => (await (await fetch('/api/wetter?sprache=en')).json()).daten.stunden[0].beschreibung);
    await page.clearCache();
    await server.stop();
    await page.goto('about:blank');
    await page.goto(`${server.base}/terminal`);
    await page.until('letzter Stand mit Uhrzeit', () => /Stand .*Verbindung/.test(document.body.innerText));
    step('Terminal startet ohne Server und zeigt den letzten Stand der Live-Daten mit Uhrzeit');
    await page.tap('button', 'English');
    const inEnglish = (word) => document.querySelector('.wetter').innerText.includes(word) && /As of .*connection\slost/.test(document.querySelector('.abfahrten').innerText);
    await page.until('letzter Stand auf Englisch', inEnglish, [sky]);
    step('Eine Sprache, die noch niemand gewählt hat, zeigt ohne Server ebenso den letzten Stand mit Uhrzeit');
    await page.evaluate(go, '/de/haus');
    await page.until('Hausseite', () => location.hash === '#/de/haus' && document.querySelector('main h2') !== null);
    await page.sleep(500);
    await page.tap('button', 'English');
    await page.until('Hausseite auf Englisch', shows, ['Our hotel & rooms']);
    step('Themenseiten und Sprachen gehen ohne Server');
    await page.evaluate(go, tour.path);
    await page.until('Karte der Tour', mapStands);
    await page.until('Foto der Tour', photoStands, [tour.photo]);
    step('Eine Tour steht samt Karte und Foto ohne Server da');

    // --- Aktualisierung ---
    await page.goto('about:blank');
    await server.start();
    publish(publicDir, 'Fassung zwei');
    await page.goto(`${server.base}/terminal`);
    await page.until('Startseite', () => document.querySelector('.kacheln') !== null);
    await mark(page);
    await reloadsWith(page, 'Fassung zwei');
    step('Neue Fassung gilt gleich nach dem Start, solange niemand etwas berührt hat');
    assert.equal(await count(), files.length);
    step('Alte Dateien sind weggeräumt');

    await mark(page);
    await page.tap('button', 'Unser Haus');
    await page.until('Suche gleich nach dem Start', () => window.gesucht === 1);
    publish(publicDir, 'Fassung drei');
    await page.evaluate(() => window.spaeter());
    await page.until('neue Fassung liegt bereit', async () => (await navigator.serviceWorker.getRegistration('/terminal')).waiting !== null);
    await page.sleep(1500);
    assert.deepEqual(await page.evaluate(() => [window.alt, location.hash]), [true, '#/de/haus']);
    step('Wer gerade liest, wird nicht unterbrochen');

    await page.evaluate(() => {
      const real = performance.now.bind(performance);
      performance.now = () => real() + 200_000; // über drei Minuten ohne Berührung
    });
    await reloadsWith(page, 'Fassung drei');
    await page.until('Ruhezustand', () => document.querySelector('.ruhe .wecken') !== null, [], 3000);
    step('Im Ruhezustand übernimmt das Terminal die neue Fassung und bleibt im Ruhezustand');
  } finally {
    await page.close();
    await server.remove();
  }
}

async function phone() {
  const server = await startServer({ port: PORT + 1 });
  const page = await openPlain({ width: 500, height: 900, extra, time: RECORDED_TIME });
  const tour = sampleTour(server.dist);
  try {
    await page.goto(`${server.base}/de/haus`);
    await page.until('Worker übernimmt die Seite', controlled);
    await page.until('Seite ist gemerkt', async () => (await caches.match('/index.html')) !== undefined);
    const readTour = async () => {
      await page.goto(`${server.base}${tour.path}`);
      await page.until('Karte der Tour', mapStands);
      await page.evaluate(() => document.querySelector('.foto').scrollIntoView());
      await page.until('Foto der Tour', photoStands, [tour.photo]);
    };
    await readTour();
    await page.sleep(500);
    await page.clearCache();
    await server.stop();
    await page.goto('about:blank');
    await page.goto(`${server.base}/de/haus`);
    await page.until('Hausseite', () => document.querySelector('h1') !== null && document.fonts.check('16px Inter'));
    step('Handy zeigt die beim ersten Besuch geöffnete Seite auch ohne Netz');
    await readTour();
    step('Handy zeigt eine im Hotel geöffnete Tour samt Karte und Foto auch ohne Netz');
  } finally {
    await page.close();
    await server.remove();
  }
}

/**
 * Steht vor dem Server und hält zurück, was in `late` steht: Anfang des Pfads → Millisekunden. Mit `codes`
 * ist er verschlossen wie der Webspace in der Vorführung (server/oeffentlich/.htaccess).
 */
async function slowServer(port, target, codes) {
  const late = {};
  const proxy = createServer(async ({ url, headers }, response) => {
    const path = Object.keys(late).find((start) => url.startsWith(start));
    if (path) await new Promise((done) => setTimeout(done, late[path]));
    if (codes) {
      const code = new URL(url, target).searchParams.get('zugang');
      const known = /(?:^|; )zugang=([^;]+)/.exec(headers.cookie ?? '')?.[1];
      if (codes.has(code)) response.setHeader('Set-Cookie', `zugang=${code}; Path=/; Max-Age=31536000; HttpOnly; SameSite=Lax`);
      else if (!codes.has(known) && !/^\/(api\/|zugang\.html)/.test(url)) return response.writeHead(403).end();
    }
    const answer = await fetch(target + url).catch(() => undefined);
    if (!answer) return response.destroy();
    response.writeHead(answer.status, Object.fromEntries(answer.headers));
    response.end(Buffer.from(await answer.arrayBuffer()));
  });
  await new Promise((done) => proxy.listen(port, '127.0.0.1', done));
  return { base: `http://127.0.0.1:${port}`, late, close: () => (proxy.closeAllConnections(), proxy.close()) };
}

/** Den Code wechseln, wie es server/LIESMICH.md beschreibt: neuer dazu, Gerät neu gestartet, alter weg */
async function newAccessCode() {
  const server = await startServer({ port: PORT + 2, copy: true, settings: '[fernsehen]\naktiv = nein\n' });
  const codes = new Set(['alt2-alt2']);
  const front = await slowServer(PORT + 3, server.base, codes);
  // Beim Start fragt Chromium Vorrat und Server zugleich. Über das Internet gewinnt der Vorrat, auf einem Rechner sonst nicht.
  front.late['/terminal'] = 500;
  const page = await openPlain({ time: RECORDED_TIME });
  const start = async (code) => {
    await page.goto('about:blank');
    await page.goto(`${front.base}/terminal?zugang=${code}`);
    await page.until('Startseite', () => document.querySelector('.kacheln') !== null);
  };
  try {
    await start('alt2-alt2');
    await page.until('Worker übernimmt die Seite', controlled, [], 30_000);
    codes.add('neu3-neu3');
    await start('neu3-neu3');
    codes.delete('alt2-alt2');
    publish(join(server.dist, 'oeffentlich'), 'Fassung zwei');
    await start('neu3-neu3');
    await mark(page);
    await reloadsWith(page, 'Fassung zwei');
    step('Auch nach einem Wechsel des Zugangscodes bekommt das Terminal neue Fassungen');
  } finally {
    await page.close();
    front.close();
    await server.remove();
  }
}

/** Gibt jedem Programmteil einen neuen Namen, wie ein neuer Bau. Liefert die alten Pfade. */
function renameProgram(publicDir) {
  const folder = join(publicDir, 'assets');
  const names = readdirSync(folder);
  const next = (name) => name.replace(/.(?=\.\w+$)/, (last) => (last === '0' ? '1' : '0'));
  for (const file of ['index.html', 'sw.js', ...names.filter((name) => /\.(js|css)$/.test(name)).map((name) => join('assets', name))]) {
    const path = join(publicDir, file);
    writeFileSync(path, names.reduce((text, name) => text.replaceAll(name, next(name)), readFileSync(path, 'utf8')));
  }
  for (const name of names) renameSync(join(folder, name), join(folder, next(name)));
  return names.map((name) => `/assets/${name}`);
}

async function phoneUpdate() {
  const server = await startServer({ port: PORT, copy: true });
  const front = await slowServer(PORT + 1, server.base);
  const page = await openPlain({ width: 500, height: 900, time: RECORDED_TIME });
  const visit = async (path) => {
    await page.goto('about:blank');
    await page.goto(front.base + path);
  };
  const program = () => page.evaluate(() => new URL(document.scripts[0].src).pathname);
  const housePage = () => page.until('Hausseite', () => document.querySelector('h1')?.innerText.startsWith('Unser Haus'));
  try {
    front.late['/inhalte/'] = 5000; // länger, als der Worker zum Einrichten braucht
    await visit('/de/haus');
    await page.until('Seite ist gemerkt', async () => (await caches.match('/index.html')) !== undefined);
    const first = await program();
    await server.stop();
    await visit('/de/haus');
    await housePage();
    step('Handy merkt sich auch einen ersten Besuch auf langsamem Netz ganz');

    await server.start();
    const former = renameProgram(join(server.dist, 'oeffentlich'));
    front.late['/de'] = front.late['/index.html'] = 5000; // Der letzte Stand springt nach vier Sekunden ein.
    await visit('/de/haus');
    await housePage();
    await page.sleep(10_000); // Bis dahin sind auch der neue Worker und die verspätete Seite da.
    await server.stop();
    await visit('/de/haus');
    await housePage();
    assert.equal(await program(), first);
    step('Handy behält die gemerkte Fassung ganz, wenn die neue zu spät kommt');

    await server.start();
    for (const path in front.late) delete front.late[path];
    await visit('/de');
    const cleared = async (paths) => {
      const files = await caches.open('handy-dateien');
      return (await Promise.all(paths.map((path) => files.match(path)))).every((file) => !file);
    };
    await page.until('Dateien der alten Fassung sind weg', cleared, [former]);
    assert.notEqual(await program(), first);
    await server.stop();
    await visit('/de/haus');
    await housePage();
    step('Handy übernimmt die neue Fassung samt den Seiten, die der Gast vorher geöffnet hatte');
  } finally {
    await page.close();
    front.close();
    await server.remove();
  }
}

const results = await Promise.allSettled([terminal(), phone()]);
results.push(...(await Promise.allSettled([phoneUpdate(), newAccessCode()]))); // danach: phoneUpdate braucht dieselben Ports
for (const result of results) if (result.status === 'rejected') console.error('✗', result.reason);
process.exit(results.some((result) => result.status === 'rejected') ? 1 : 0);
