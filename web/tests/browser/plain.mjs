/**
 * Browser ohne Playwright, gesteuert nur über die Seite selbst. Playwright schließt sich auch an
 * jeden Service Worker an und hält ihn damit wach; ein wartender Worker übernimmt dann manchmal
 * nie. Am Gerät ist niemand angeschlossen, also darf es der Test auch nicht sein.
 */
import { spawn } from 'node:child_process';
import { rmSync } from 'node:fs';
import { testFolder } from './server.mjs';

/** Stellt in der Seite nur Date um; Zeitgeber und performance.now() bleiben echt. */
function shiftDate(offset) {
  const Real = Date;
  globalThis.Date = class extends Real {
    constructor(...parts) {
      if (parts.length > 0) super(...parts);
      else super(Real.now() + offset);
    }
    static now() {
      return Real.now() + offset;
    }
  };
}

/**
 * Drei Hilfen in jeder Seite: window.spaeter() holt sofort nach, was sie nur alle zehn Minuten oder
 * seltener tut, window.meldungen sammelt ihre Warnungen und Fehler, und window.gesucht zählt, wie oft
 * sie nach einer neuen Fassung gesucht hat. Es zählt das Ende der Suche: Eine zweite, die vorher
 * beginnt, hängt Chromium an die erste an, und sie findet nichts Neueres.
 */
function instrument() {
  const { setInterval: set } = globalThis;
  const slow = [];
  globalThis.setInterval = (run, ms, ...rest) => {
    if (ms >= 600_000) slow.push(run);
    return set(run, ms, ...rest);
  };
  globalThis.spaeter = () => slow.forEach((run) => run());

  globalThis.meldungen = [];
  for (const kind of ['warn', 'error']) {
    const say = console[kind];
    console[kind] = (...parts) => {
      globalThis.meldungen.push(parts.join(' '));
      say(...parts);
    };
  }

  globalThis.gesucht = 0;
  const registration = globalThis.ServiceWorkerRegistration?.prototype;
  if (!registration) return; // leere Seite vor dem ersten Laden
  const { update } = registration;
  registration.update = function () {
    const search = update.call(this);
    const ended = () => void (globalThis.gesucht += 1);
    search.then(ended, ended);
    return search;
  };
}

/** time: Zeitpunkt, bei dem die Uhr der Seite beginnt. Sie läuft weiter, auch über ein Neuladen hinweg. */
export async function openPlain({ width = 1920, height = 1080, extra = [], time } = {}) {
  const profile = testFolder('profil-');
  const child = spawn(process.env.CHROMIUM ?? '/usr/bin/chromium', ['--headless=new', '--no-sandbox', '--mute-audio', '--no-first-run', '--remote-debugging-port=0', `--user-data-dir=${profile}`, `--window-size=${width},${height}`, ...extra, 'about:blank'], {
    stdio: ['ignore', 'ignore', 'pipe'],
    detached: true,
  });
  const port = await new Promise((resolve, reject) => {
    let text = '';
    child.stderr.on('data', (data) => {
      const found = /ws:\/\/127\.0\.0\.1:(\d+)\//.exec((text += data));
      if (found) resolve(found[1]);
    });
    child.once('exit', () => reject(new Error('Browser startet nicht')));
  });
  const [target] = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).filter((t) => t.type === 'page');
  const socket = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve) => socket.addEventListener('open', resolve, { once: true }));

  let last = 0;
  const waiting = new Map();
  socket.addEventListener('message', ({ data }) => {
    const { id, result, error } = JSON.parse(data);
    if (!waiting.has(id)) return;
    const { resolve, reject } = waiting.get(id);
    waiting.delete(id);
    if (error) reject(new Error(error.message));
    else resolve(result);
  });
  const send = (method, params = {}) =>
    new Promise((resolve, reject) => {
      waiting.set((last += 1), { resolve, reject });
      socket.send(JSON.stringify({ id: last, method, params }));
    });
  const sleep = (ms) => new Promise((done) => setTimeout(done, ms));
  await send('Page.enable');
  await send('Page.addScriptToEvaluateOnNewDocument', { source: `(${instrument})()` });
  if (time) await send('Page.addScriptToEvaluateOnNewDocument', { source: `(${shiftDate})(${Date.parse(time) - Date.now()})` });

  const page = {
    sleep,
    goto: (url) => send('Page.navigate', { url }),
    /** Führt eine Funktion in der Seite aus. Lädt die Seite gerade neu, kommt undefined zurück. */
    async evaluate(run, ...args) {
      const answer = await send('Runtime.evaluate', { expression: `(${run})(...${JSON.stringify(args)})`, awaitPromise: true, returnByValue: true }).catch(() => undefined);
      return answer?.exceptionDetails ? undefined : answer?.result.value;
    },
    async until(what, check, args = [], timeout = 15_000) {
      for (const end = Date.now() + timeout; Date.now() < end; await sleep(100)) if (await page.evaluate(check, ...args)) return;
      throw new Error(`Nicht eingetreten nach ${timeout / 1000} s: ${what}`);
    },
    /** Tippt mit einem Finger auf die Mitte des Elements, das diesen Text trägt. */
    async tap(selector, text) {
      const box = await page.evaluate(
        (s, wanted) => {
          const element = [...document.querySelectorAll(s)].findLast((e) => (e.innerText + (e.ariaLabel ?? '')).includes(wanted));
          const { x, y, width: w, height: h } = element.getBoundingClientRect();
          return { x: x + w / 2, y: y + h / 2 };
        },
        selector,
        text,
      );
      if (!box) throw new Error(`Finde ${selector} mit „${text}“ nicht`);
      await send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [box] });
      await send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
      // Hat er etwas ausgelöst, wirkt eine halbe Sekunde lang kein weiterer (terminal/taps.ts).
      await page.evaluate(() => new Promise((done) => setTimeout(() => setTimeout(done, 600))));
    },
    /** Leert den Zwischenspeicher des Browsers. Ein Gerät räumt ihn, wann es will; Verlass ist nur auf das, was der Service Worker vorhält. */
    clearCache: () => send('Network.clearBrowserCache'),
    async close() {
      socket.close();
      const ended = new Promise((done) => child.once('exit', done));
      process.kill(-child.pid, 'SIGTERM');
      await ended;
      rmSync(profile, { recursive: true, force: true, maxRetries: 5, retryDelay: 200 });
    },
  };
  return page;
}
