/**
 * Service Worker der Handy-Ansicht. Hält vor, was der Gast geöffnet hat: Wer sich im Hotel eine
 * Tour auf das Handy holt, soll sie am Berg ohne Empfang noch lesen und die Karte noch sehen
 * können. Geladen wird nichts auf Vorrat, das kostet Datenvolumen.
 */
export {}; // macht die Datei zum Modul, sonst gälten ihre Namen im ganzen Projekt

declare const self: ServiceWorkerGlobalScope;

/** Pfade aller Dateien dieser Fassung, beim Bau eingesetzt */
declare const DATEIEN: Record<string, string>;

/** Jede Seite der Handy-Ansicht ist dieselbe Datei, der Pfad entscheidet erst im Browser. */
const PAGE = '/index.html';
const PAGES = 'handy-seiten';
const FILES = 'handy-dateien';
const MAP = 'handy-karte';
/** So lange darf das Netz brauchen, bevor der letzte Stand einspringt. */
const PATIENCE = 4000;
/**
 * Darüber fällt das Älteste weg, und das wäre das Programm selbst. Alle Seiten zusammen brauchen rund
 * 170 Dateien, nach einer Aktualisierung liegen kurz zwei Fassungen nebeneinander.
 */
const LIMITS = { [FILES]: 400, [MAP]: 600 };

/** Diese Dateien tragen eine Prüfsumme im Namen oder ändern sich praktisch nie. */
const LASTING = /^\/(assets|bilder|schriften|logo|karten\/schrift|karten\/touren)\//;
/** Diese ändern sich mit den Inhalten und bleiben unter demselben Namen. */
const CHANGING = /^\/(inhalte|touren)\/|^\/karten\/[^/]+\.json$/;
const TILES = /\.pmtiles$/;
/** Gehört nicht zur Handy-Ansicht oder muss immer frisch sein. */
const FOREIGN = /^\/(api|verwaltung|terminal)(\/|$|\.)/;

async function keep(name: typeof FILES | typeof MAP, key: string, response: Response): Promise<void> {
  const cache = await caches.open(name);
  await cache.put(key, response);
  const keys = await cache.keys();
  for (const old of keys.slice(0, Math.max(0, keys.length - LIMITS[name]))) await cache.delete(old);
}

async function storedFirst(event: FetchEvent): Promise<Response> {
  const key = new URL(event.request.url).pathname;
  const known = await caches.match(key, { cacheName: FILES });
  if (known) return known;
  const response = await fetch(event.request);
  if (response.status === 200) event.waitUntil(keep(FILES, key, response.clone()));
  return response;
}

/** Netz zuerst. Kommt nichts oder dauert es zu lange, gilt der letzte Stand. */
async function networkFirst(event: FetchEvent, name: typeof FILES | typeof PAGES, key: string): Promise<Response> {
  const fresh = fetch(event.request);
  if (name === FILES) {
    // Gilt auch für das, was erst nach dem letzten Stand eintrifft. Um die Seite kümmert sich remember().
    const kept = fresh.then((response) => (response.status === 200 ? keep(name, key, response.clone()) : undefined));
    event.waitUntil(kept.catch(() => undefined));
  }
  const known = await caches.match(key, { cacheName: name });
  if (!known) return fresh;
  const late = new Promise<Response>((resolve) => setTimeout(() => resolve(known), PATIENCE));
  return Promise.race([fresh, late]).catch(() => known);
}

/**
 * Kartenkacheln kommen als Teilabrufe einer großen Datei. Teilantworten (206) nimmt der
 * Zwischenspeicher nicht an, deshalb liegen sie als ganze Antwort unter Pfad und Bereich.
 * Gespeichertes dient nur als Ersatz ohne Netz: Teile verschiedener Fassungen passen nicht
 * zusammen, und ob die Datei neu ist, weiß nur der Server.
 */
async function tiles(event: FetchEvent): Promise<Response> {
  const range = event.request.headers.get('range') ?? 'alles';
  const key = `${new URL(event.request.url).pathname}?bereich=${encodeURIComponent(range)}`;
  try {
    const response = await fetch(event.request);
    if (response.status === 206) {
      event.waitUntil(response.clone().blob().then((body) => keep(MAP, key, new Response(body, { headers: response.headers }))));
    }
    return response;
  } catch (error) {
    const known = await caches.match(key, { cacheName: MAP });
    if (!known) throw error;
    return new Response(known.body, { status: 206, headers: known.headers });
  }
}

/** Holt aus der Liste, was noch fehlt. */
async function complete(paths: string[]): Promise<void> {
  const files = await caches.open(FILES);
  await Promise.all(
    paths.map(async (path) => {
      if (await files.match(path)) return;
      const response = await fetch(path, { cache: 'force-cache' });
      if (response.status === 200) await keep(FILES, path, response);
    }),
  );
}

/** Pfad ohne Prüfsumme: So heißt ein Programmteil in jeder Fassung. */
const partOf = (path: string) => path.replace(/-[\w-]{8}(\.\w+)$/, '$1');

/**
 * Räumt die Dateien früherer Fassungen weg, das macht niemand sonst. Von jedem Programmteil kommt
 * vorher der neue: Die Tour von gestern soll auch nach der Aktualisierung am Berg noch da sein.
 */
async function tidy(): Promise<void> {
  const files = await caches.open(FILES);
  for (const request of await files.keys()) {
    const path = new URL(request.url).pathname;
    if (!/^\/(assets|bilder)\//.test(path) || path in DATEIEN) continue;
    await complete(Object.keys(DATEIEN).filter((file) => partOf(file) === partOf(path)));
    await files.delete(request);
  }
}

/**
 * Jede Seite meldet, was sie geholt hat: Beim ersten Besuch gab es diesen Worker noch nicht, und
 * schon der soll am Berg noch da sein. Sie selbst wird erst jetzt gemerkt und nur, wenn alle
 * Programmteile da sind, die sie nennt. Sonst bliebe sie ohne Netz leer, und die vorige wäre verloren.
 */
async function remember(paths: string[]): Promise<void> {
  await complete(paths.filter((path) => LASTING.test(path) || CHANGING.test(path)));
  const page = await fetch(PAGE, { cache: 'no-cache' });
  const program = (await page.clone().text()).match(/\/assets\/[^"]+/g) ?? [];
  const files = await caches.open(FILES);
  const known = await Promise.all(program.map((path) => files.match(path)));
  if (page.status !== 200 || !known.every(Boolean)) return;
  await (await caches.open(PAGES)).put(PAGE, page);
  // Solange noch der Worker der vorigen Fassung läuft, hielte er die neuen Dateien für alt.
  if (program.every((path) => path in DATEIEN)) await tidy();
}

self.addEventListener('install', () => void self.skipWaiting());

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('message', (event) => {
  if (Array.isArray(event.data)) event.waitUntil(remember(event.data.filter((path) => typeof path === 'string')));
});

self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== location.origin || FOREIGN.test(url.pathname)) return;
  if (request.mode === 'navigate') {
    if (!/\.[a-z0-9]+$/i.test(url.pathname)) event.respondWith(networkFirst(event, PAGES, PAGE));
  } else if (TILES.test(url.pathname)) event.respondWith(tiles(event));
  else if (LASTING.test(url.pathname)) event.respondWith(storedFirst(event));
  else if (CHANGING.test(url.pathname)) event.respondWith(networkFirst(event, FILES, url.pathname));
});
