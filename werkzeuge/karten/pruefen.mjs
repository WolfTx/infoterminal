#!/usr/bin/env node
/**
 * Prüft die Karte im Browser: der Weg über die echten Seiten, Bedienung mit dem Finger, Handy,
 * Höhenprofil, Geräte ohne WebGL, fehlende Kartendaten, freigegebener Speicher.
 *
 *   node werkzeuge/karten/pruefen.mjs                alles, rund eine halbe Minute
 *   node werkzeuge/karten/pruefen.mjs handy profil   nur diese Teile
 *
 * Voraussetzungen, CHROMIUM und INFOTERMINAL_PORT wie bei standbilder.mjs. Exitcode 0 = alles bestanden.
 */
import { base, readTours, startBrowser, startServer, stop } from './browser.mjs';

const TERMINAL = { viewport: { width: 1920, height: 1080 }, hasTouch: true };
const PHONE = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true };
const PATIENCE = 60_000;
const READY = '[data-bereit]';

const hikes = (await readTours()).filter(({ art }) => art === 'wandern').map(({ id }) => id);
const overview = '/karte-pruefung.html?ansicht=uebersicht&tour=wandern';
const single = `/karte-pruefung.html?ansicht=tour&tour=${hikes[0]}`;

/** Jeder Teil bekommt eigene Seiten über `open` und meldet mit `check(bestanden, was, Einzelheiten)`. */
const parts = {
  /** Übersicht, Nummer antippen, andere Touren, andere Sprache, zurück: Alle teilen sich eine Karte. */
  async seiten({ open, check }) {
    const page = await open('/terminal.html#/de/wandern', TERMINAL);
    const go = async (path) => {
      await page.evaluate((hash) => (location.hash = hash), path);
      await page.waitForTimeout(300);
      await page.waitForSelector(READY, { timeout: PATIENCE });
      await numbers(page);
    };
    const before = await numbers(page);
    check(before.length === hikes.length, `Übersicht mit ${hikes.length} Nummern`, before.length);
    await complete(page, check, 'Übersicht');

    // Nur die Nummern der Karte sind Schaltflächen; dieselben stehen auch auf den Fotos am Boden.
    await page.locator('button.nummer').first().tap();
    await page.waitForFunction(() => /^#\/de\/wandern\/./.test(location.hash) && !document.querySelector('button.nummer'), null, { timeout: PATIENCE });
    await numbers(page);
    await complete(page, check, 'Tour nach dem Antippen einer Nummer');

    for (const path of [`/de/wandern/${hikes.at(-1)}`, '/de/sehenswertes', '/it/wandern']) {
      await go(path);
      await complete(page, check, path);
    }
    await go('/de/wandern');
    check(unmoved(before, await numbers(page, (now) => unmoved(before, now))), 'zurück steht dieselbe Übersicht');
    check((await page.locator('canvas.maplibregl-canvas').count()) === 1, 'danach gibt es genau eine Karte');
  },

  /** Am Terminal bewegt ein Finger die Karte. */
  async finger({ open, check }) {
    const page = await open(overview, TERMINAL);
    const chosen = () => page.locator('output').textContent();
    const [closer, , all] = await page.locator('.knopf').all();
    const start = await numbers(page);
    const reset = async () => {
      await all.tap();
      return numbers(page, (now) => unmoved(start, now));
    };
    const { x, y } = await middle(page.locator(READY));

    await swipe(page, [x, y, x - 200, y - 100]);
    const [right, down] = shift(start, await numbers(page));
    check(Math.abs(right + 200) < 30 && Math.abs(down + 100) < 30, 'ein Finger verschiebt', [right, down]);
    check(unmoved(start, await reset()), '„Alles zeigen“ führt zurück');

    const first = await middle(page.locator('button.nummer').first());
    await swipe(page, [first.x, first.y, first.x + 150, first.y + 60]);
    check(shift(start, await numbers(page))[0] > 100 && (await chosen()) === '', 'Wischen ab einer Nummer verschiebt, ohne zu wählen');
    await reset();

    await closer.tap();
    await closer.tap();
    const fourfold = (now) => Math.abs(size(now) / size(start) - 4) < 0.2;
    const close = await numbers(page, fourfold);
    check(fourfold(close), 'zweimal + vergrößert vierfach', size(close) / size(start));
    await reset();

    await swipe(page, [x - 50, y, x - 200, y - 80], [x + 50, y, x + 200, y + 80]);
    const spread = size(await numbers(page)) / size(start);
    check(spread > 1.8, 'zwei Finger vergrößern', spread);
    await reset();

    await page.getByRole('button', { name: /^3:/ }).tap();
    check((await chosen()) === hikes[2], 'Antippen wählt die Tour der Nummer', await chosen());
  },

  /** Am Handy gehört ein Finger der Seite, sonst käme man an der Karte nicht vorbei. */
  async handy({ open, check }) {
    const page = await open(`${overview}&geraet=handy`, PHONE);
    await complete(page, check, 'Handy');
    const start = await numbers(page);
    const { x, y } = await middle(page.locator(READY));

    await swipe(page, [x, y + 60, x, y - 140]);
    check((await page.evaluate(() => scrollY)) > 100 && shift(start, await numbers(page)).every((value) => Math.abs(value) < 2), 'ein Finger blättert die Seite, die Karte steht');
    await page.evaluate(() => scrollTo(0, 0));

    await swipe(page, [x - 80, y, x + 80, y]);
    check(await page.locator('.hinweis.sichtbar').isVisible(), 'quer gewischt erscheint der Hinweis auf zwei Finger');

    await swipe(page, [x - 40, y - 30, x - 90, y + 30], [x + 40, y - 30, x - 10, y + 30]);
    check(shift(start, await numbers(page))[1] > 30, 'zwei Finger verschieben die Karte');
    check((await page.locator('a.quelle').getAttribute('href')).includes('openstreetmap.org/copyright'), 'die Quellenangabe führt zu OpenStreetMap');
  },

  async profil({ open, check }) {
    const page = await open(single, TERMINAL);
    const spot = page.locator(`${READY} .stelle`);
    const { x, y } = await middle(page.locator('.griff'));
    await page.mouse.move(x, y);
    const reading = await page.locator('.anzeige').textContent();
    const here = await middle(spot);
    check(/\d m\s+nach [\d,]+ km/.test(reading), 'Berühren zeigt Höhe und Strecke', reading);
    await page.mouse.move(x + 200, y);
    await page.waitForTimeout(100);
    const there = await middle(spot);
    check(Math.hypot(there.x - here.x, there.y - here.y) > 5, 'die Stelle wandert auf der Karte mit');
    await page.mouse.move(2, 2);
    await page.waitForTimeout(100);
    check((await spot.count()) === 0 && (await page.locator('.anzeige').count()) === 0, 'danach sind Stelle und Ablesung weg');
    await complete(page, check, 'nach dem Berühren');
  },

  async ohneWebgl({ open, check }) {
    const list = await open(overview, { ...TERMINAL, webgl: false }, '.skizze button');
    check((await list.locator('.skizze button').count()) === hikes.length, 'Übersicht: Zeichnung mit allen Nummern');
    await list.locator('.skizze button').nth(1).tap();
    check((await list.locator('output').textContent()) === hikes[1], 'eine Nummer in der Zeichnung wählt ihre Tour');
    const tour = await open(single, { ...TERMINAL, webgl: false }, '.standbild:not([hidden])');
    check(await tour.locator('.quelle').isVisible(), 'Tour: Standbild mit Quellenangabe');
  },

  async ohneDaten({ open, check }) {
    const page = await open(single, { ...TERMINAL, missing: '**/karten/region.pmtiles' }, '.standbild:not([hidden])');
    check((await page.locator(READY).count()) === 0, 'fehlt die Kartendatei, steht das Standbild da');
  },

  /** Browser geben nur etwa 16 WebGL-Flächen zugleich her; das Terminal läuft monatelang. */
  async speicher({ open, check }) {
    const page = await open(single, TERMINAL);
    const toggle = page.getByRole('button', { name: 'Karte an/aus' });
    for (let i = 0; i < 40; i++) {
      await toggle.click();
      await page.waitForTimeout([0, 20, 120, 300][i % 4]);
    }
    await page.waitForSelector(READY, { timeout: PATIENCE });
    check((await page.locator('canvas.maplibregl-canvas').count()) === 1, '40-mal aus und an: genau eine Karte');
    await complete(page, check, 'danach');
  },
};

/** Schaltflächen, Quellenangabe und alle Nummern müssen im Rahmen liegen, und nichts darf sie verdecken. */
async function complete(page, check, where) {
  const missing = await page.locator(READY).evaluate((map) => {
    const frame = map.getBoundingClientRect();
    const reachable = (element) => {
      const { left, top, right, bottom } = element.getBoundingClientRect();
      const inside = left >= frame.left - 1 && top >= frame.top - 1 && right <= frame.right + 1 && bottom <= frame.bottom + 1;
      return inside && element.contains(document.elementFromPoint((left + right) / 2, (top + bottom) / 2));
    };
    const source = map.querySelector('.quelle');
    return [
      ...Array(3 - [...map.querySelectorAll('.knopf')].filter(reachable).length).fill('Schaltfläche'),
      ...(source && reachable(source) ? [] : ['Quellenangabe']),
      ...[...map.querySelectorAll('.nummer')].filter((number) => !reachable(number)).map((number) => `Nummer ${number.textContent}`),
    ];
  });
  check(missing.length === 0, `${where}: Schaltflächen, Quelle und Nummern sind zu sehen und zu treffen`, missing);
}

/**
 * Stelle jeder Nummer im Rahmen, sobald die Karte stillsteht. Auf einem beschäftigten Rechner steht sie auch zwischen
 * zwei Bildern still. Wer weiß, wohin sie fährt, sagt es deshalb dazu; kommt sie nicht an, endet das Warten trotzdem.
 */
async function numbers(page, arrived = () => true) {
  const end = Date.now() + PATIENCE / 4;
  let last = '';
  for (let same = 0; same < 3 || (!arrived(JSON.parse(last)) && Date.now() < end); ) {
    await page.waitForTimeout(100);
    const now = await page.locator(READY).evaluate((map) => {
      const frame = map.getBoundingClientRect();
      const spots = [...map.querySelectorAll('.nummer')].map((number) => {
        const { x, y, width, height } = number.getBoundingClientRect();
        return [Number(number.textContent), x + width / 2 - frame.x, y + height / 2 - frame.y];
      });
      return JSON.stringify(spots.sort((a, b) => a[0] - b[0]));
    });
    same = now === last ? same + 1 : 0;
    last = now;
  }
  return JSON.parse(last);
}

/** Um so viel ist die erste Nummer nach rechts und nach unten gerückt. */
const shift = ([[, x0, y0]], [[, x1, y1]]) => [x1 - x0, y1 - y0];
const unmoved = (before, now) => shift(before, now).every((value) => Math.abs(value) < 2);
/** Abstand zwischen erster und letzter Nummer */
const size = (spots) => Math.hypot(spots.at(-1)[1] - spots[0][1], spots.at(-1)[2] - spots[0][2]);

async function middle(locator) {
  const { x, y, width, height } = await locator.boundingBox();
  return { x: x + width / 2, y: y + height / 2 };
}

/** Wischt mit einem oder mehreren Fingern, je Finger [von x, von y, nach x, nach y]. */
async function swipe(page, ...fingers) {
  const devtools = await page.context().newCDPSession(page);
  const steps = 12;
  for (let step = 0; step <= steps; step++) {
    const touchPoints = fingers.map(([x0, y0, x1, y1], id) => ({ id, x: x0 + ((x1 - x0) * step) / steps, y: y0 + ((y1 - y0) * step) / steps }));
    await devtools.send('Input.dispatchTouchEvent', { type: step === 0 ? 'touchStart' : 'touchMove', touchPoints });
    await page.waitForTimeout(16);
  }
  // Kurz still halten, sonst gleitet die Karte nach.
  await page.waitForTimeout(100);
  await devtools.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
}

const wanted = process.argv.slice(2);
const unknown = wanted.filter((name) => !(name in parts));
if (unknown.length > 0) stop(`Unbekannter Teil: ${unknown.join(', ')}\nEs gibt: ${Object.keys(parts).join(', ')}`);

let failures = 0;
async function run(browsers, name) {
  const lines = [];
  const contexts = [];
  const check = (ok, text, detail) => {
    if (!ok) failures++;
    lines.push(ok ? `  ✓ ${text}` : `  ✗ ${text}${detail === undefined ? '' : ` (${detail})`}`);
  };
  const messages = [];
  async function open(path, { webgl = true, missing, ...options }, ready = READY) {
    const context = await browsers[webgl ? 'webgl' : 'without'].newContext({ ...options, serviceWorkers: 'block' });
    contexts.push(context);
    if (missing) await context.route(missing, (route) => route.fulfill({ status: 404 }));
    const page = await context.newPage();
    page.on('pageerror', (error) => messages.push(error.message));
    page.on('console', (message) => {
      // Dass die Karte nicht geht, ist bei diesen beiden Prüfungen gewollt; was fehlt, meldet sie selbst.
      if ((!webgl || missing) && message.text().startsWith('Karte nicht verfügbar')) return;
      if (['warning', 'error'].includes(message.type()) && !message.text().startsWith('Failed to load resource')) messages.push(message.text());
    });
    await page.goto(base + path, { timeout: PATIENCE });
    await page.waitForSelector(ready, { timeout: PATIENCE });
    return page;
  }
  try {
    await parts[name]({ open, check });
    check(messages.length === 0, 'keine Fehlermeldungen', [...new Set(messages)].join(' | '));
  } catch (error) {
    check(false, 'abgebrochen', [error.message.split('\n')[0], ...new Set(messages)].join(' | '));
  } finally {
    await Promise.all(contexts.map((context) => context.close()));
  }
  console.log([name, ...lines].join('\n'));
}

let server;
let browsers;
try {
  server = await startServer();
  browsers = { webgl: await startBrowser(), without: await startBrowser({ webgl: false }) };
  // Vite übersetzt beim ersten Aufruf die Bausteine und verlangt danach womöglich ein Neuladen.
  const page = await browsers.webgl.newPage();
  for (const path of [single, single, '/terminal.html#/de/wandern']) {
    await page.goto(base + path, { timeout: PATIENCE });
    await page.waitForSelector(READY, { timeout: PATIENCE / 4 }).catch(() => undefined);
  }
  await page.close();
  await Promise.all((wanted.length > 0 ? wanted : Object.keys(parts)).map((name) => run(browsers, name)));
} finally {
  await Promise.all(Object.values(browsers ?? {}).map((browser) => browser.close()));
  await server?.close();
}
if (failures > 0) stop(`${failures} Prüfungen durchgefallen`);
console.log('Alles bestanden.');
