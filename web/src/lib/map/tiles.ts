import { addProtocol, AJAXError } from 'maplibre-gl';
import { FetchSource, FileSource, PMTiles } from 'pmtiles';
import { POINTS } from './model';

const ARCHIVES = ['region', 'gelaende', 'hoehenlinien'] as const;
type Archive = (typeof ARCHIVES)[number];

const opened = new Map<Archive, Promise<PMTiles>>();
let keepWhole = false;

/**
 * Am Terminal kommt jede Datei einmal ganz und bleibt im Speicher: Der Service Worker kann keine
 * Teilantworten vorhalten, und die Karte soll auch ohne Netz laufen. Auf dem Handy werden nur die
 * Stücke geholt, die man ansieht.
 */
async function open(name: Archive): Promise<PMTiles> {
  const url = new URL(`/karten/${name}.pmtiles`, location.href).href;
  if (!keepWhole) {
    const remote = new PMTiles(new FetchSource(url));
    try {
      await remote.getHeader();
      return remote;
    } catch {
      // Nicht jeder Server liefert Teilstücke, der in PHP eingebaute etwa nicht. Dann die ganze Datei.
    }
  }
  const response = await fetch(url, { signal: AbortSignal.timeout(120_000) });
  if (!response.ok) throw new Error(`${url}: HTTP ${response.status}`);
  const file = new File([await response.blob()], name);
  const archive = new PMTiles(new FileSource(file));
  const { tileDataOffset, tileDataLength = 0 } = await archive.getHeader();
  // Liegt die Datei erst halb auf dem Server, hätte die Karte Löcher, ohne dass es jemand merkt.
  if (file.size < tileDataOffset + tileDataLength) throw new Error(`${url}: unvollständig`);
  return archive;
}

/** Jede Datei wird je Seite nur einmal geöffnet; nach einem Fehlschlag versucht es die nächste Karte neu. */
function archive(name: Archive): Promise<PMTiles> {
  let promise = opened.get(name);
  if (!promise) {
    promise = open(name);
    promise.catch(() => opened.delete(name));
    opened.set(name, promise);
  }
  return promise;
}

/**
 * Öffnet die Kartendaten. Nur ohne die Karte selbst geht es nicht; fehlen Schummerung oder
 * Höhenlinien, wird ohne sie gezeichnet.
 */
export async function openTiles(whole: boolean): Promise<void> {
  keepWhole = whole;
  const [map] = await Promise.allSettled(ARCHIVES.map(archive));
  if (map!.status === 'rejected') throw map!.reason;
}

/**
 * Über dieses Protokoll holt immer die Seite und nie der Helfer von MapLibre: Dessen Abrufe sieht
 * der Service Worker des Terminals nicht, ohne Netz fehlten sie.
 */
addProtocol('karte', async ({ url }, { signal }) => {
  if (url === POINTS) {
    const response = await fetch('/karten/punkte.json', { signal });
    if (!response.ok) throw new Error(`${response.url}: HTTP ${response.status}`);
    return { data: await response.json() };
  }
  const [name, z, x, y] = url.slice('karte://'.length).split('/') as [Archive, string, string, string];
  const tile = await (await archive(name)).getZxy(Number(z), Number(x), Number(y), signal);
  // An der 404 erkennt die Karte, dass es hier nur gröbere Kacheln gibt, und vergrößert diese
  // (`sparse` in style.ts): Zoom 15 liegt nur für den Kernbereich vor.
  if (!tile) throw new AJAXError(404, 'Not Found', url, new Blob());
  return { data: tile.data };
});
