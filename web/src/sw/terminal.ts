/**
 * Service Worker der Terminal-Ansicht. Hält das ganze Programm auf dem Gerät vor: Oberfläche,
 * Inhalte, Bilder und Karten. Fällt das Netz aus, fehlt nur, was live ist; davon zeigt die
 * Oberfläche den letzten Stand mit Uhrzeit.
 *
 * Alle Dateien einer Fassung gehören zusammen. Eine neue wird erst vollständig geladen und
 * geprüft und dann im Ganzen übernommen, sobald niemand vor dem Bildschirm steht (update.svelte.ts).
 */
export {}; // macht die Datei zum Modul, sonst gälten ihre Namen im ganzen Projekt

declare const self: ServiceWorkerGlobalScope;

/** Pfad → Prüfsumme (SHA-256, gekürzt), beim Bau eingesetzt */
declare const DATEIEN: Record<string, string>;

const FILES = DATEIEN;
const STORE = 'terminal';
const WEBCAM = 'terminal-webcam';
const PARALLEL = 4;
/** Reicht für den Tagesverlauf, das aktuelle Bild und die fremden Webcams. */
const WEBCAM_PICTURES = 120;
/** So lange darf ein Bild der Webcam brauchen. Danach hielte es nur noch eine der sechs Verbindungen besetzt, die der Browser zum Server hat. */
const PATIENCE = 60_000;
/**
 * Pause vor der Übernahme. Verlangt wird diese oft genau dann, wenn der Ruhezustand beginnt und seine
 * Bilder beim alten Worker holt. Einen beschäftigten löst Chromium aber erst nach fünf Minuten ab.
 */
const QUIET = 2000;

const keyOf = (path: string, sum: string) => `${path}?summe=${sum}`;

async function checksum(data: ArrayBuffer): Promise<string> {
  const digest = new Uint8Array(await crypto.subtle.digest('SHA-256', data));
  return Array.from(digest, (byte) => byte.toString(16).padStart(2, '0')).join('').slice(0, 16);
}

/**
 * Holt, was fehlt. Bricht das Netz mittendrin ab, bleibt das schon Geladene liegen, und der
 * nächste Versuch macht dort weiter. Die Prüfsumme fängt ab, dass auf dem Server gerade erst
 * die Hälfte einer neuen Fassung liegt.
 */
async function fill(): Promise<void> {
  const cache = await caches.open(STORE);
  const waiting = Object.entries(FILES);
  const worker = async () => {
    for (let entry = waiting.shift(); entry; entry = waiting.shift()) {
      const [path, sum] = entry;
      const key = keyOf(path, sum);
      if (await cache.match(key)) continue;
      const response = await fetch(path, { cache: 'reload' });
      if (!response.ok) throw new Error(`${path}: HTTP ${response.status}`);
      if ((await checksum(await response.clone().arrayBuffer())) !== sum) throw new Error(`${path}: Prüfsumme passt nicht`);
      await cache.put(key, response);
    }
  };
  await Promise.all(Array.from({ length: PARALLEL }, worker));
}

async function tidy(): Promise<void> {
  const cache = await caches.open(STORE);
  const valid = new Set(Object.entries(FILES).map(([path, sum]) => new URL(keyOf(path, sum), location.origin).href));
  for (const request of await cache.keys()) if (!valid.has(request.url)) await cache.delete(request);
}

async function stored(path: string, sum: string, request: Request): Promise<Response> {
  const cache = await caches.open(STORE);
  return (await cache.match(keyOf(path, sum))) ?? fetch(request);
}

/** Bilder der Webcams heißen nach ihrem Zeitpunkt und ändern sich nie. */
async function webcam(request: Request): Promise<Response> {
  const cache = await caches.open(WEBCAM);
  const known = await cache.match(request.url);
  if (known) return known;
  const response = await fetch(request, { signal: AbortSignal.timeout(PATIENCE) });
  if (response.ok) {
    await cache.put(request.url, response.clone());
    const keys = await cache.keys();
    for (const old of keys.slice(0, Math.max(0, keys.length - WEBCAM_PICTURES))) await cache.delete(old);
  }
  return response;
}

self.addEventListener('install', (event) => event.waitUntil(fill()));

self.addEventListener('activate', (event) => event.waitUntil(tidy().then(() => self.clients.claim())));

self.addEventListener('message', (event) => {
  if (event.data === 'uebernehmen') event.waitUntil(new Promise((resolve) => setTimeout(resolve, QUIET)).then(() => self.skipWaiting()));
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== location.origin) return;
  if (/^\/api\/webcams?\/bild\//.test(url.pathname)) return event.respondWith(webcam(request));
  const path = request.mode === 'navigate' ? '/terminal.html' : decodeURI(url.pathname);
  const sum = FILES[path];
  if (sum) event.respondWith(stored(path, sum, request));
});
