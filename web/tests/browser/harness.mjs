/**
 * Gemeinsames Werkzeug der Bildschirmtests: Browser starten, Seite in einer Größe öffnen,
 * Auffälligkeiten melden. Läuft headless mit dem Chromium des Systems.
 *
 * Fernsehen kommt immer aus tests/browser/testbild.mpegts, nie vom Sender und nie über das
 * Relais des Servers: Mehrere Tests gleichzeitig hat ein Sender mit „429 Too Many Requests“ beantwortet.
 */
import { spawnSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from 'playwright-core';
import { RECORDED_TIME } from './server.mjs';

const clip = readFileSync(new URL('./testbild.mpegts', import.meta.url));
const CLIP_SECONDS = 12;

/** Laufende Sendung wie beim Sender: immer drei Stücke, alle zwölf Sekunden rückt eines nach. */
function playlist(started) {
  const first = Math.floor((Date.now() - started) / 1000 / CLIP_SECONDS);
  const pieces = [0, 1, 2].map((i) => `#EXT-X-DISCONTINUITY\n#EXTINF:${CLIP_SECONDS}.0,\ntestbild.ts?stueck=${first + i}\n`);
  return `#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:${CLIP_SECONDS}\n#EXT-X-MEDIA-SEQUENCE:${first}\n#EXT-X-DISCONTINUITY-SEQUENCE:${first}\n${pieces.join('')}`;
}

export const SIZES = {
  tv: { view: 'terminal', width: 1920, height: 1080, inches: 65 },
  '4k': { view: 'terminal', width: 3840, height: 2160, inches: 65 },
  zoll43: { view: 'terminal', width: 1920, height: 1080, inches: 43 },
  zoll24: { view: 'terminal', width: 1920, height: 1080, inches: 24 },
  zoll20: { view: 'terminal', width: 1600, height: 900, inches: 20 },
  zoll15: { view: 'terminal', width: 1920, height: 1080, inches: 15.6 },
  tablet: { view: 'terminal', width: 1280, height: 800, inches: 10.1 },
  hoch: { view: 'terminal', width: 1080, height: 1920, inches: 65 },
  handy: { view: 'handy', width: 390, height: 844, scale: 2 },
  handyklein: { view: 'handy', width: 320, height: 640, scale: 2 },
};

/** options wie bei Playwright, z. B. ignoreDefaultArgs */
export async function launch(options = {}) {
  return chromium.launch({
    executablePath: process.env.CHROMIUM ?? '/usr/bin/chromium',
    headless: true,
    ...options,
    args: ['--no-sandbox', '--mute-audio', '--autoplay-policy=no-user-gesture-required', '--enable-unsafe-swiftshader', '--use-gl=angle', '--use-angle=swiftshader'],
  });
}

/**
 * Leere Seite in einer Größe, die Auffälligkeiten in `problems` sammelt.
 * options: base, time (ISO oder null für die echte Uhr), tv ('bild' | 'aus'), overrides { '/api/webcam': objekt },
 * key (Geräteschlüssel; der echte Server verlangt ihn vom Terminal), kiosk (wie vom Kiosk gestartet),
 * access (Zugangscode in der Adresse des Terminals), before (Funktion, die die leere Seite bekommt)
 */
export async function prepare(browser, size, options = {}) {
  const format = SIZES[size];
  if (!format) throw new Error(`Größe ${size} kenne ich nicht: ${Object.keys(SIZES).join(', ')}`);
  const base = options.base ?? `http://127.0.0.1:${process.env.INFOTERMINAL_PORT ?? 8130}`;
  const phone = format.view === 'handy';
  const context = await browser.newContext({
    viewport: { width: format.width, height: format.height },
    deviceScaleFactor: format.scale ?? 1,
    hasTouch: true,
    isMobile: phone,
    locale: 'de-DE',
    timezoneId: 'Europe/Rome',
    serviceWorkers: options.serviceWorkers ?? 'block',
  });
  const page = await context.newPage();
  const problems = [];
  page.on('pageerror', (error) => problems.push(`Ausnahme: ${error.message.split('\n')[0]}`));
  page.on('console', (message) => {
    // Service Worker sind hier gesperrt; dass sie gehen, prüft offline.mjs.
    if (!options.serviceWorkers && /blocked by Playwright|Vorhalten für den Betrieb ohne Netz/.test(message.text())) return;
    if (['error', 'warning'].includes(message.type())) problems.push(`Konsole: ${message.text().slice(0, 200)}`);
  });
  page.on('response', (response) => {
    if (response.status() >= 400) problems.push(`HTTP ${response.status()}: ${response.url()}`);
  });
  page.on('request', (request) => {
    const url = new URL(request.url());
    if (url.protocol.startsWith('http') && url.origin !== new URL(base).origin && !url.hostname.endsWith('sender.example')) problems.push(`Fremder Server: ${url.origin}`);
  });
  const started = Date.now();
  const television = (url) => url.hostname.endsWith('sender.example') || url.pathname.startsWith('/api/fernsehen/');
  await page.route(television, (route) => {
    if (options.tv === 'aus') return route.abort();
    const headers = { 'access-control-allow-origin': '*' };
    return route.request().url().includes('.m3u8')
      ? route.fulfill({ headers: { ...headers, 'content-type': 'application/vnd.apple.mpegurl' }, body: playlist(started) })
      : route.fulfill({ headers: { ...headers, 'content-type': 'video/mp2t' }, body: clip });
  });
  for (const [api, body] of Object.entries(options.overrides ?? {})) {
    await page.route((url) => url.pathname === api, (route) => (body === 'ausfall' ? route.abort() : route.fulfill({ json: body })));
  }
  await options.before?.(page);
  if (options.key && !phone) await page.addInitScript((key) => localStorage.setItem('geraeteschluessel', key), options.key);
  const time = options.time === undefined ? RECORDED_TIME : options.time;
  if (time) {
    // Die gestellte Uhr ersetzt auch die Zeitstempel der Ereignisse. Wann ein Finger aufsetzt, soll aber der Browser sagen.
    await context.addInitScript(() => { window.zeitstempel = Object.getOwnPropertyDescriptor(Event.prototype, 'timeStamp'); });
    await page.clock.install({ time: new Date(time) });
    await context.addInitScript(() => Object.defineProperty(Event.prototype, 'timeStamp', window.zeitstempel));
  }
  return { context, page, problems, phone, address: (path) => (phone ? base + path : `${base}/terminal?${options.kiosk ? 'kiosk=1&' : ''}${options.access ? `zugang=${options.access}&` : ''}zoll=${format.inches}#${path}`) };
}

/**
 * Liest abfotografierte QR-Codes wie eine Handykamera. codes: [{ datei, seite, text }], die Bilder liegen in folder.
 * Liefert in Worten, was nicht stimmt, also nichts, wenn alle stimmen; null, wenn OpenCV für Python fehlt.
 */
export function readCodes(folder, codes) {
  writeFileSync(join(folder, 'liste.json'), JSON.stringify(codes));
  const read = spawnSync('python3', [join(import.meta.dirname, 'qr_lesen.py'), folder], { encoding: 'utf8' });
  if (read.status === 3) {
    console.log('– QR-Codes nicht gelesen: OpenCV für Python fehlt');
    return null;
  }
  return read.status === 0 ? '' : `${read.stdout.trim().split('\n').slice(0, 5).join('\n    ')}${read.stderr}`;
}

/** Wartet, bis jede Karte fertig gezeichnet ist. Vorher liegen auch die Nummern noch nicht richtig. */
export async function mapsReady(page) {
  const ready = () => [...document.querySelectorAll('.karte .flaeche')].every((map) => map.closest('.karte').dataset.bereit === 'vollstaendig');
  await page.waitForFunction(ready, null, { timeout: 8000, polling: 100 }).catch(() => undefined);
}

/** Öffnet eine Seite und wartet, bis sie steht. path ist die gemeinsame Adresse, z. B. /de/wandern. */
export async function open(browser, size, path, options = {}) {
  const { address, ...opened } = await prepare(browser, size, options);
  const { page } = opened;
  await page.goto(address(path));
  await page.waitForLoadState('networkidle', { timeout: 6000 }).catch(() => undefined);
  await page.evaluate(() => document.fonts.ready).catch(() => undefined); // Die Seite lädt sich vielleicht gerade selbst neu.
  await mapsReady(page);
  await page.waitForTimeout(options.wait ?? 700);
  return opened;
}

/**
 * Finger auf dem Bildschirm, näher am Gerät als page.touchscreen: auch zwei zugleich, auch verrutscht.
 * down und move nennen alle, die aufliegen, up die, die abheben; ohne Angabe heben alle ab.
 *
 * Jede Berührung bringt ihre Zeit mit wie am Gerät. Auf einem beschäftigten Rechner kommt sie
 * verspätet an, und aus einem Doppeltipp würden sonst zwei einzelne.
 */
export async function fingers(page) {
  const devtools = await page.context().newCDPSession(page);
  let lying = 0;
  let time = 0;
  const send = (type, touchPoints) => devtools.send('Input.dispatchTouchEvent', { type, touchPoints, timestamp: time / 1000 });
  const touch = {
    down(...points) {
      if (lying === 0) time = Math.max(time, Date.now());
      lying = points.length;
      return send('touchStart', points);
    },
    move: (...points) => send('touchMove', points),
    up(...points) {
      lying -= points.length || lying;
      return send('touchEnd', points);
    },
    async wait(ms) {
      time += ms;
      await new Promise((done) => setTimeout(done, ms));
    },
    /** Tippt schnell hintereinander auf dieselbe Stelle, wie ein ungeduldiger Gast. Auf die Seite wartet er nicht. */
    async rapid(point, times = 2) {
      const sent = [];
      for (let i = 0; i < times; i += 1) {
        if (i > 0) await touch.wait(130);
        sent.push(touch.down(point));
        await touch.wait(50);
        sent.push(touch.up());
      }
      await Promise.all(sent);
    },
    /** Setzt auf, wandert um (dx, dy), hält still und hebt wieder ab. Hält er nicht still, gleitet weiter, was er angestoßen hat. */
    async slide({ x, y }, dx, dy, still = 200) {
      await touch.down({ x, y });
      for (let i = 1; i <= 5; i += 1) {
        await touch.wait(20);
        await touch.move({ x: x + (dx * i) / 5, y: y + (dy * i) / 5 });
      }
      await touch.wait(still);
      await touch.up();
    },
    /**
     * Drückt lange auf eine Stelle. Bei den Berührungen oben meldet der Browser auch dann einen Klick, am Gerät nicht.
     * Dieselben Zeiten wie dort gelten, wenn er Mausereignisse in Berührungen umsetzt.
     */
    async hold({ x, y }, ms) {
      const convert = (enabled) => devtools.send('Emulation.setEmitTouchEventsForMouse', { enabled, configuration: 'desktop' });
      // Umgesetzte Mausereignisse beantwortet der Browser nicht. Darauf zu warten hinge fest.
      const mouse = (type, buttons) => void devtools.send('Input.dispatchMouseEvent', { type, x, y, button: 'left', buttons, clickCount: 1 }).catch(() => undefined);
      await convert(true);
      mouse('mousePressed', 1);
      await touch.wait(ms);
      mouse('mouseReleased', 0);
      await touch.wait(200);
      await convert(false);
    },
  };
  return touch;
}

/**
 * Sucht nach typischen Fehlern im Aufbau: abgeschnittener Text, zu kleine Schrift, zu kleine
 * Schaltflächen, Überstand. Bereiche zum Blättern sind ausgenommen.
 */
export async function inspect(page, phone) {
  // innerWidth taugt am Handy nicht als Maß: Ist die Seite zu breit, zoomt der Browser hinaus, und es wächst mit.
  return page.evaluate(({ isPhone, width }) => {
    const found = [];
    const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
    const name = (element) => `<${element.tagName.toLowerCase()}${element.classList.length ? '.' + [...element.classList].filter((c) => !c.startsWith('svelte-')).join('.') : ''}> „${(element.innerText ?? '').trim().replace(/\s+/g, ' ').slice(0, 50)}“`;
    const visible = (element) => {
      const box = element.getBoundingClientRect();
      const style = getComputedStyle(element);
      return box.width > 1 && box.height > 1 && style.visibility !== 'hidden' && style.opacity !== '0' && !element.closest('.nur-vorlesen, [aria-hidden="true"], .maplibregl-map');
    };
    const scrolls = (element) => {
      for (let e = element; e; e = e.parentElement) {
        const style = getComputedStyle(e);
        if (/(auto|scroll)/.test(style.overflowY + style.overflowX) && e !== document.documentElement && e !== document.body) return true;
      }
      return false;
    };
    /** Abfahrten, die auf der Startseite keinen Platz haben, brechen in eine verdeckte Spalte neben der Liste um. */
    const leftOut = (element) => {
      const row = element.closest('.abfahrten li');
      return row !== null && row.getBoundingClientRect().left >= row.parentElement.getBoundingClientRect().right;
    };
    if (isPhone && document.documentElement.scrollWidth > width + 1) found.push(`Seite ist breiter als der Bildschirm: ${document.documentElement.scrollWidth} statt ${width}`);
    // Die Spalte lässt sich zur Not schieben, soll es aber nicht müssen.
    const column = document.querySelector('.themenseite .neben');
    if (column && column.scrollHeight > column.clientHeight + 3) found.push(`Rechte Spalte zu lang: ${column.scrollHeight} statt ${column.clientHeight}`);
    // Ein langes Wort darin schiebt sie sonst über den Seitenrand hinaus, etwa die Adresse unter dem QR-Code.
    for (const part of document.querySelectorAll('.themenseite aside > *')) {
      const over = part.getBoundingClientRect().right - part.parentElement.getBoundingClientRect().right;
      if (over > 1) found.push(`Rechte Spalte ${Math.round(over)} px zu breit: ${name(part)}`);
    }
    for (const element of document.querySelectorAll('body *')) {
      if (!visible(element) || leftOut(element)) continue;
      const style = getComputedStyle(element);
      const box = element.getBoundingClientRect();
      const hasText = [...element.childNodes].some((node) => node.nodeType === 3 && node.textContent.trim());
      if (hasText) {
        const size = parseFloat(style.fontSize);
        if (size < (isPhone ? 12.5 : rem * 0.93)) found.push(`Schrift ${(size / rem).toFixed(2)}rem: ${name(element)}`);
        const clipped = style.overflow !== 'visible' && (element.scrollWidth > element.clientWidth + 2 || element.scrollHeight > element.clientHeight + 3);
        if (clipped && !/(auto|scroll)/.test(style.overflowY + style.overflowX)) found.push(`Text gekürzt: ${name(element)}`);
        if (!isPhone && !scrolls(element) && (box.right > innerWidth + 1 || box.bottom > innerHeight + 1 || box.left < -1 || box.top < -1)) found.push(`Außerhalb des Bildschirms: ${name(element)}`);
        for (let parent = element.parentElement; parent && parent !== document.body; parent = parent.parentElement) {
          const outer = getComputedStyle(parent);
          if (/(auto|scroll)/.test(outer.overflowY + outer.overflowX)) break;
          if (outer.overflow === 'hidden' || outer.overflow === 'clip') {
            const frame = parent.getBoundingClientRect();
            if (box.bottom > frame.bottom + 3 || box.right > frame.right + 3 || box.top < frame.top - 3 || box.left < frame.left - 3) {
              found.push(`Vom Rahmen abgeschnitten: ${name(element)}`);
              break;
            }
          }
        }
      }
      // Ein Link mitten in einem Satz ist nur so hoch wie die Zeile.
      const inText = element.closest('p, .fliesstext, address, li p') || (element.matches('a') && [...element.parentElement.childNodes].some((node) => node.nodeType === 3 && node.textContent.trim()));
      if (element.matches('button, a[href]') && !inText) {
        // Auf der Karte am Handy liegen die Nummern dicht; die Liste darunter hat dieselben Ziele in groß.
        const least = !isPhone ? rem * 2.4 : element.closest('.karte') ? 24 : 44;
        if (box.height < least || box.width < least) found.push(`Schaltfläche ${(box.width / rem).toFixed(1)} × ${(box.height / rem).toFixed(1)}rem: ${name(element)}`);
        const outside = [...element.querySelectorAll('*')].some((part) => {
          const inner = part.getBoundingClientRect();
          return visible(part) && part.innerText?.trim() && (inner.right > box.right + 2 || inner.left < box.left - 2 || inner.bottom > box.bottom + 2 || inner.top < box.top - 2);
        });
        if (outside || (hasText && element.scrollWidth > element.clientWidth + 2)) found.push(`Beschriftung ragt über die Schaltfläche: ${name(element)}`);
      }
    }
    return [...new Set(found)];
  }, { isPhone: phone, width: page.viewportSize().width });
}
