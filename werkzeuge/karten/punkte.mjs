#!/usr/bin/env node
/**
 * Zieht aus den Kartenkacheln die Punkte, die auf eine Wanderkarte gehören: Gipfel, Sättel,
 * Hütten, Einkehr, Haltestellen, Bahnhöfe, Seen und Gletscher.
 *
 *   node punkte.mjs EIN.pmtiles AUS.json WEST,SUED,OST,NORD
 *
 * Der Rahmen ist der Kernbereich: Gewöhnliche Gaststätten erscheinen nur dort.
 *
 * In den Kacheln selbst stehen Hütten und Haltestellen erst in den tiefsten Zoomstufen, viele
 * Almen nur als „restaurant“, und alle Gipfel sind gleich wichtig. Hier bekommt jeder Punkt
 * seine Art, den Namen in beiden Landessprachen und die Zoomstufe, ab der er erscheint.
 */
import { open, writeFile } from 'node:fs/promises';
import { createRequire } from 'node:module';
import { pathToFileURL } from 'node:url';

const require = createRequire(new URL('../../web/package.json', import.meta.url));
const load = (name) => import(pathToFileURL(require.resolve(name)).href);
const [{ PMTiles }, { VectorTile }, { PbfReader }] = await Promise.all(['pmtiles', '@mapbox/vector-tile', 'pbf'].map(load));

const [source, target, frame] = process.argv.slice(2);
const core = (frame ?? '').split(',').map(Number);
if (!source || !target || core.length !== 4 || core.some(Number.isNaN)) {
  console.error('Aufruf: node punkte.mjs EIN.pmtiles AUS.json WEST,SUED,OST,NORD');
  process.exit(2);
}

/** Alle Punkte der tiefsten Zoomstufe innerhalb des Ausschnitts */
async function readPoints() {
  const file = await open(source, 'r');
  const archive = new PMTiles({
    getKey: () => source,
    async getBytes(offset, length) {
      const data = new Uint8Array(length);
      await file.read(data, 0, length, offset);
      return { data: data.buffer };
    },
  });
  const header = await archive.getHeader();
  const z = header.maxZoom;
  const column = (lon) => Math.floor(((lon + 180) / 360) * 2 ** z);
  const row = (lat) => Math.floor(((1 - Math.asinh(Math.tan((lat * Math.PI) / 180)) / Math.PI) / 2) * 2 ** z);
  const points = [];
  for (let x = column(header.minLon); x <= column(header.maxLon); x++) {
    for (let y = row(header.maxLat); y <= row(header.minLat); y++) {
      const tile = await archive.getZxy(z, x, y);
      const layer = tile && new VectorTile(new PbfReader(new Uint8Array(tile.data))).layers.pois;
      for (let i = 0; i < (layer?.length ?? 0); i++) {
        const feature = layer.feature(i);
        const { geometry, properties } = feature.toGeoJSON(x, y, z);
        const [lon, lat] = geometry.coordinates;
        // Kacheln ragen über den Ausschnitt hinaus, und am Rand steht mancher Punkt in zwei Kacheln.
        if (lon >= header.minLon && lon <= header.maxLon && lat >= header.minLat && lat <= header.maxLat) points.push({ lon, lat, ...properties });
      }
    }
  }
  await file.close();
  return points;
}

/** Schreibweisen des Hauses und der Schilder, wo OpenStreetMap abweicht */
const SPELLING = { Königspitze: 'Königsspitze', 'Monte Cevedale': 'Cevedale', Transaqua: 'Transacqua' };

const ITALIAN = /^(alpe|baita|bocca|bocchetta|cascata|cima|corno|cresta|croce|croda|dosso|forcella|ghiacciaio|giogo|la|lag(o|hi)|laghetto|malga|monte|passo|piz|punta|rif(ugio|\.)|rocca|sasso|vedretta|vetta)\b/i;

/** Namen in beiden Sprachen. Fehlen die Sprachfelder, steckt oft beides in „Lyfipass - Passo Livi“. */
function names(point) {
  let de = point['name:de'];
  let it = point['name:it'];
  const parts = (point.name ?? '').split(' - ');
  if (parts.length === 2 && !(de && it)) {
    const italianFirst = ITALIAN.test(parts[0]);
    if (italianFirst !== ITALIAN.test(parts[1])) {
      it ??= parts[italianFirst ? 0 : 1];
      de ??= parts[italianFirst ? 1 : 0];
    }
  }
  de ??= point.name;
  return { de, it: it ?? point.name ?? de };
}

function meters(a, b) {
  return Math.hypot((a.lon - b.lon) * 76500, (a.lat - b.lat) * 111200);
}

const MOUNTAIN_INN = /alm\b|almhütt|hütte|kaser\b|malga|rifugio|\brif\.|\bbaita|berggast|bergrestaurant|alpengast|schutzhaus|jausenstation/i;
const NO_LAKE = /bach\b|becken|beregn|etsch|fisch|lösch|quelle|speicher|teich|trinkwasser|vasca|weiher/i;

function inCore({ lon, lat }) {
  const [west, south, east, north] = core;
  return lon >= west && lon <= east && lat >= south && lat <= north;
}

/** Ordnet einen Punkt ein; null, wenn er nicht auf die Karte gehört. */
function classify(point) {
  const { de } = point;
  switch (point.kind) {
    case 'peak':
      return { art: 'gipfel' };
    case 'saddle':
      return { art: 'sattel' };
    case 'alpine_hut':
      return { art: 'huette' };
    case 'wilderness_hut':
      return { art: 'biwak' };
    case 'restaurant':
    case 'cafe':
    case 'biergarten':
    case 'pub':
      if (MOUNTAIN_INN.test(de) || point.elevation >= 1500) return { art: 'huette' };
      return inCore(point) ? { art: 'einkehr' } : null;
    case 'bus_stop':
      return { art: 'bus' };
    case 'station':
    case 'halt':
      return { art: 'bahnhof' };
    case 'water':
    case 'reservoir':
      return NO_LAKE.test(de) ? null : { art: 'see', ab: point.min_zoom };
    case 'glacier':
      return { art: 'gletscher', ab: point.min_zoom };
    default:
      return null;
  }
}

const points = [];
for (const raw of await readPoints()) {
  const point = { ...raw, ...names(raw) };
  if (!point.de) continue;
  const place = classify(point);
  if (!place) continue;
  // Am Schild steht „Gand“, nicht „Martell, Gand“: Wo man ist, sieht man auf der Karte.
  if (place.art === 'bus') for (const lang of ['de', 'it']) point[lang] = point[lang].replace(/^[^,]+, /, '');
  points.push({ ...place, de: SPELLING[point.de] ?? point.de, it: SPELLING[point.it] ?? point.it, hoehe: Math.round(point.elevation) || undefined, lon: point.lon, lat: point.lat });
}

// Haltestellen gibt es je Fahrtrichtung, Hütten oft zusätzlich als Gaststätte. Eine genügt.
const NEARBY = { bus: 250, bahnhof: 800, huette: 400, einkehr: 100, see: 600, gletscher: 2500, gipfel: 100, sattel: 100, biwak: 100 };
points.sort((a, b) => Number(b.hoehe !== undefined) - Number(a.hoehe !== undefined));
const unique = points.filter((p, i) => !points.slice(0, i).some((q) => q.art === p.art && q.de === p.de && meters(p, q) < NEARBY[p.art]));

/**
 * Wie weit ist es zum nächsten höheren Gipfel? Danach richtet sich, welche Namen schon in der
 * Übersicht stehen: der Ortler ja, die Zacken auf seinem Grat nein.
 */
const peaks = unique.filter((p) => p.art === 'gipfel');
for (const peak of peaks) {
  const higher = peaks.filter((p) => (p.hoehe ?? 0) > (peak.hoehe ?? 0));
  const isolation = peak.hoehe ? Math.min(30000, ...higher.map((p) => meters(peak, p))) : 0;
  peak.ab = isolation > 6000 ? 10 : isolation > 4000 ? 11 : isolation > 2400 ? 12 : isolation > 800 ? 13 : 14;
  // Bei Platzmangel gewinnt der eigenständigere Gipfel (kleine Zahl zuerst).
  peak.rang = -Math.round(isolation / 100);
}

unique.sort((a, b) => a.art.localeCompare(b.art) || a.de.localeCompare(b.de) || a.lon - b.lon);
const features = unique.map(({ lon, lat, ...properties }) => ({
  type: 'Feature',
  geometry: { type: 'Point', coordinates: [Number(lon.toFixed(5)), Number(lat.toFixed(5))] },
  properties,
}));
await writeFile(target, JSON.stringify({ type: 'FeatureCollection', features }));

const counts = {};
for (const p of unique) counts[p.art] = (counts[p.art] ?? 0) + 1;
console.log(`  ${features.length} Punkte: ${Object.entries(counts).map(([art, n]) => `${art} ${n}`).join(', ')}`);
