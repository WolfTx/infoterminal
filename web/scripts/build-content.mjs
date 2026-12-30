#!/usr/bin/env node
/**
 * Prüft die redaktionellen Inhalte und baut daraus die Dateien für Terminal, Handy und Server.
 *
 *   node scripts/build-content.mjs                    alles prüfen und bauen
 *   node scripts/build-content.mjs --pruefen          nur prüfen
 *   node scripts/build-content.mjs --pruefen haus.yaml touren/zufrittsee.yaml
 *   node scripts/build-content.mjs --offen            zeigt, was das Hotel noch bestätigen muss
 *   node scripts/build-content.mjs --teilweise        nur für die Entwicklung: baut mit dem, was
 *                                                     da ist, und setzt für den Rest Platzhalter
 *
 * Ergebnis (alles erzeugt, nie von Hand ändern):
 *   public/inhalte/<sprache>.json      Inhalte je Sprache
 *   public/touren/<id>.json, <id>.<sprache>.gpx   Linie mit Höhen, Dateien zum Herunterladen
 *   public/bilder/<id>-<summe>-<breite>.webp      nur Bilder, die irgendwo zu sehen sind
 *   ../server/privat/nur-terminal/<sprache>.json   nur mit Geräteschlüssel abrufbar
 */
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { basename, dirname, join, relative, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { Marked } from 'marked';
import { parse } from 'yaml';
import { z } from 'zod';
import { dateien, tour as tourSchema } from './content-schema.mjs';
import { climb, distance, duration, parseGpx, simplify, withDistance, withName } from './gpx.mjs';
import { holdTogether } from './hold-together.mjs';
import { imageWidths } from './image-widths.mjs';
import { venues } from './venues.mjs';

const web = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const src = resolve(process.env.INFOTERMINAL_INHALTE ?? join(web, '../inhalte'));
const out = join(web, 'public');
const privateOut = resolve(web, '../server/privat/nur-terminal');
const LANGS = ['de', 'it', 'en'];
const MAX_PARKING = 140;
const MAX_NOTICE = 120;
/** Bilder, die das Terminal selbst anfordert: Hausseite ohne eigenes Bild (HousePage.svelte) */
const IMAGES_IN_CODE = ['haus-stube'];

const args = process.argv.slice(2);
const listOpen = args.includes('--offen');
const checkOnly = args.includes('--pruefen') || listOpen;
const partial = args.includes('--teilweise');
const only = args.filter((a) => !a.startsWith('--'));

const errors = [];
const warnings = [];
const error = (file, message) => errors.push(`${file}: ${message}`);
const warn = (file, message) => warnings.push(`${file}: ${message}`);

// --- Einlesen und prüfen -----------------------------------------------------------------

/** Liest eine YAML-Datei und prüft sie gegen das Schema. Gibt null zurück, wenn sie fehlt oder fehlerhaft ist. */
function load(name, schema) {
  const file = join(src, name);
  if (!existsSync(file)) {
    error(name, 'fehlt');
    return null;
  }
  let raw;
  try {
    raw = parse(readFileSync(file, 'utf8'));
  } catch (e) {
    error(name, `kein gültiges YAML: ${e.message.split('\n')[0]}`);
    return null;
  }
  const result = schema.safeParse(raw);
  if (!result.success) {
    for (const issue of result.error.issues) {
      error(name, `${issue.path.join('.') || '(Datei)'}: ${issue.message}`);
    }
    return null;
  }
  checkWording(name, result.data);
  return result.data;
}

/** Wörter, die der Hausstil nicht will, und Aussagen, die für das Haus falsch wären. */
const FORBIDDEN = {
  de: [/atemberaubend/i, /unvergesslich/i, /einzigartig/i, /exklusiv/i, /traumhaft/i, /malerisch/i, /idyllisch/i, /südtiroler charme/i, /herzliche gastfreundschaft/i, /genießen sie/i, /erleben sie/i],
  it: [/mozzafiato/i, /indimenticabil/i, /esclusiv/i, /da sogno/i, /pittoresc/i, /idilliac/i, /(^|\s)si goda/i, /(^|\s)viva l['’]/i],
  en: [/breathtaking/i, /unforgettable/i, /exclusive/i, /dreamlike/i, /picturesque/i, /idyllic/i, /(^|[.!?]\s+)enjoy /i, /(^|[.!?]\s+)experience /i],
};
const NOT_AT_HOTEL = [/\bpool\b/i, /\bsauna\b/i, /\bdampfbad\b/i, /\bbagno turco\b/i, /\bpiscina\b/i, /\bsteam bath\b/i, /\bspa\b/i];
const INFORMAL = /(^|[\s„(])(du|dich|dir|dein|deine|deinen|deinem|deiner|euch|euer|eure)(?=[\s.,!?)“])/i;

/** { de, it, en }: ein Text in den drei Sprachen */
const isText = (node) => LANGS.every((lang) => typeof node?.[lang] === 'string');

function checkWording(file, node, path = []) {
  if (node === null || typeof node !== 'object') return;
  if (isText(node)) {
    const where = path.join('.');
    for (const lang of LANGS) {
      for (const re of FORBIDDEN[lang]) {
        if (re.test(node[lang])) error(file, `${where}.${lang}: verbotene Formulierung ${re}`);
      }
      for (const re of NOT_AT_HOTEL) {
        if (re.test(node[lang])) warn(file, `${where}.${lang}: erwähnt ${re} (das Haus hat nichts davon)`);
      }
    }
    if (INFORMAL.test(node.de)) warn(file, `${where}.de: klingt nach Du-Form`);
    if (path.at(-1) === 'kurz' && node.de.length > 110) warn(file, `${where}.de: ${node.de.length} Zeichen, „kurz“ soll eine Zeile sein`);
    return;
  }
  for (const [key, value] of Object.entries(node)) checkWording(file, value, [...path, key]);
}

function loadTour(name) {
  const data = load(name, tourSchema);
  if (!data) return null;
  const expected = basename(name, '.yaml');
  if (data.id !== expected) error(name, `id "${data.id}" passt nicht zum Dateinamen`);
  const gpxFile = join(src, 'touren', `${expected}.gpx`);
  if (!existsSync(gpxFile)) {
    error(name, `touren/${expected}.gpx fehlt`);
    return null;
  }
  const points = withDistance(parseGpx(readFileSync(gpxFile, 'utf8')));
  if (points.length < 10) {
    error(name, `${expected}.gpx hat nur ${points.length} Punkte`);
    return null;
  }
  if (points.some((p) => !Number.isFinite(p[2]))) {
    error(name, `${expected}.gpx hat Punkte ohne Höhe (<ele>)`);
    return null;
  }
  for (const lang of LANGS) {
    const length = data.start.parkplatz?.[lang]?.length ?? 0;
    if (length > MAX_PARKING) warn(name, `start.parkplatz.${lang}: ${length} Zeichen, neben der Karte haben ${MAX_PARKING} Platz`);
    const notice = data.achtung?.[lang].length ?? 0;
    if (notice > MAX_NOTICE) warn(name, `achtung.${lang}: ${notice} Zeichen, in die Zeile unter dem Namen passen ${MAX_NOTICE}`);
  }
  // Angaben im Text müssen zur Linie passen, sonst stimmt am Ende eines von beiden nicht.
  const km = points.at(-1)[3] / 1000;
  const { up, down } = climb(points);
  const heights = points.map((p) => p[2]);
  const compare = (what, stated, measured, tolerance, floor) => {
    if (Math.abs(stated - measured) > Math.max(floor, measured * tolerance)) {
      warn(name, `${what}: angegeben ${stated}, aus der Linie ${Math.round(measured * 10) / 10}`);
    }
  };
  compare('laengeKm', data.laengeKm, km, 0.08, 0.3);
  compare('aufstieg', data.aufstieg, up, 0.15, 40);
  compare('abstieg', data.abstieg, down, 0.15, 40);
  compare('hoechsterPunkt', data.hoechsterPunkt, Math.max(...heights), 0.01, 25);
  compare('tiefsterPunkt', data.tiefsterPunkt, Math.min(...heights), 0.01, 25);
  // Wie schwer ein Weg zu gehen ist, weiß die Rechnung nicht. Auffallen soll nur, was gar nicht passt.
  const minutes = duration(data.typ, km, { up, down });
  if (data.dauerMinuten < 0.6 * minutes || data.dauerMinuten > 1.7 * minutes) warn(name, `dauerMinuten: angegeben ${data.dauerMinuten}, aus der Linie rund ${Math.round(minutes / 10) * 10}`);
  if (data.rundweg) {
    const [a, b] = [points[0], points.at(-1)];
    if (Math.hypot((a[0] - b[0]) * 76, (a[1] - b[1]) * 111) > 0.3) warn(name, 'rundweg: true, aber Anfang und Ende liegen über 300 m auseinander');
  }
  return { data, points, gpxFile };
}

const wanted = (name) => only.length === 0 || only.includes(name);
const content = {};
for (const [name, schema] of Object.entries(dateien)) {
  if (wanted(name)) content[name.replace('.yaml', '')] = load(name, schema);
}
const tourDir = join(src, 'touren');
const tourNames = existsSync(tourDir) ? readdirSync(tourDir).filter((f) => f.endsWith('.yaml')).map((f) => `touren/${f}`).sort() : [];
const tours = tourNames.filter(wanted).map(loadTour).filter(Boolean);
for (const name of only) {
  if (!(name in dateien) && !tourNames.includes(name)) error(name, 'kenne ich nicht (Namen relativ zu inhalte/ angeben)');
}

// --- Querverweise ------------------------------------------------------------------------

/** Alle Bildkennungen, die irgendwo verwendet werden */
function collectImages() {
  const used = [];
  const add = (file, value) => value && used.push([file, value]);
  for (const a of content.haus?.abschnitte ?? []) add('haus.yaml', a.bild);
  for (const b of content.zimmer?.bilder ?? []) add('zimmer.yaml', b);
  for (const z of content.zimmer?.zimmer ?? []) z.bilder.forEach((b) => add('zimmer.yaml', b));
  for (const t of tours) add(`touren/${t.data.id}.yaml`, t.data.bild);
  for (const o of content.sehenswertes?.orte ?? []) add('sehenswertes.yaml', o.bild);
  for (const b of content.fahrplaene?.bahnen ?? []) add('fahrplaene.yaml', b.bild);
  add('guestpass.yaml', content.guestpass?.bild);
  for (const p of Object.values(content.partner ?? {})) {
    p.bilder.forEach((b) => add('partner.yaml', b));
    add('partner.yaml', p.logo);
  }
  return used;
}

/** Bilder auf Vorrat, oft mit offenen Rechten; sie gehen nicht mit hinaus. */
let spareImages = [];
if (content.bilder) {
  const used = new Set(IMAGES_IN_CODE);
  for (const [file, image] of collectImages()) {
    used.add(image);
    if (!content.bilder[image]) error(file, `Bild "${image}" steht nicht in bilder.yaml`);
  }
  for (const image of IMAGES_IN_CODE) if (!content.bilder[image]) error('bilder.yaml', `Bild "${image}" fehlt`);
  for (const [name, image] of Object.entries(content.bilder)) {
    if (!existsSync(join(src, 'bilder', image.datei))) error('bilder.yaml', `${name}: Datei bilder/${image.datei} fehlt`);
    if (image.ruhezustand) used.add(name);
  }
  spareImages = Object.keys(content.bilder).filter((name) => !used.has(name));
}
if (content.zimmer) {
  for (const room of content.zimmer.zimmer) {
    for (const item of room.ausstattung) {
      if (!content.zimmer.ausstattung[item]) error('zimmer.yaml', `${room.nummer}: Ausstattung "${item}" ist nicht erklärt`);
    }
  }
}
for (const place of content.sehenswertes?.orte ?? []) {
  if (place.tour && !tourNames.includes(`touren/${place.tour}.yaml`)) error('sehenswertes.yaml', `${place.id}: Tour "${place.tour}" gibt es nicht`);
}
if (content.fahrplaene) {
  const stops = new Set(content.fahrplaene.haltestellen.map((h) => h.id));
  for (const t of tours) {
    const halt = t.data.start.haltestelle?.halt;
    if (halt && !stops.has(halt)) error(`touren/${t.data.id}.yaml`, `Haltestelle "${halt}" steht nicht in fahrplaene.yaml`);
  }
}

// --- Offene Punkte -----------------------------------------------------------------------

/** Alle Einträge mit stand: offen, dazu die Notiz aus „intern“ */
function openEntries(node, path = []) {
  if (node === null || typeof node !== 'object' || isText(node)) return [];
  const below = Object.entries(node).flatMap(([key, value]) => openEntries(value, [...path, key]));
  if (node.stand !== 'offen') return below;
  const name = node.titel?.de ?? node.name ?? path.at(-1) ?? '';
  return [{ name, note: node.intern?.trim().replace(/\s+/g, ' ') }, ...below];
}

if (listOpen) {
  const files = [
    ...Object.entries(content).map(([name, data]) => [`${name}.yaml`, data]),
    ...tours.map((t) => [`touren/${t.data.id}.yaml`, t.data]),
  ];
  const unclear = Object.entries(content.bilder ?? {})
    .filter(([name, image]) => image.rechte === 'offen' && !spareImages.includes(name))
    .map(([name, image]) => ({ name: `${name} (Bildrechte)`, note: image.intern?.trim().replace(/\s+/g, ' ') }));
  let count = 0;
  for (const [file, data] of files) {
    const entries = file === 'bilder.yaml' ? unclear : openEntries(data);
    if (entries.length === 0) continue;
    console.log(`\n${file}`);
    for (const { name, note } of entries) console.log(`  ${name}${note ? `\n    ${note}` : ''}`);
    count += entries.length;
  }
  console.log(`\n${count} offene Einträge.`);
}

// --- Bericht -----------------------------------------------------------------------------

for (const w of warnings) console.warn(`Hinweis  ${w}`);
for (const e of errors) console.error(`FEHLER   ${e}`);
if (errors.length > 0 && !partial) {
  console.error(`\n${errors.length} Fehler, ${warnings.length} Hinweise. Nichts gebaut.`);
  process.exit(1);
}
if (checkOnly) {
  console.log(`In Ordnung: ${Object.keys(content).length} Dateien, ${tours.length} Touren, ${warnings.length} Hinweise.`);
  process.exit(0);
}

if (partial) {
  const t = { de: '(folgt)', it: '(segue)', en: '(to follow)' };
  const partner = { titel: t, kurz: t, text: t, zeiten: [], angebote: [], links: [], bilder: [], stand: 'offen' };
  const placeholders = {
    bilder: {},
    zimmer: { einleitung: t, bilder: [], ausstattung: {}, zimmer: [] },
    sehenswertes: { orte: [] },
    guestpass: { titel: t, kurz: t, einleitung: t, gueltigkeit: [], saisonen: [], fragen: [], links: [], stand: 'offen' },
    fahrplaene: { haltestellen: [], letzteBusse: [], hinweise: [], bahnen: [], links: [] },
    verkehr: { nummern: [], panne: t, links: [] },
    partner: { kosmetik: partner, reiterhof: partner },
    fernsehen: { titel: t, kurz: t, text: t, links: [], stand: 'offen' },
    wetter: { webcam: { titel: t, text: t, stand: 'offen' }, kameras: [], lawinen: { text: t, link: { titel: t, url: 'https://lawinen.report' } }, links: [] },
    recht: { impressum: { titel: t, text: t, stand: 'offen' }, datenschutz: { titel: t, text: t, stand: 'offen' }, quellen: [] },
    'nur-terminal': { eintraege: [] },
  };
  for (const [name, value] of Object.entries(placeholders)) content[name] ??= value;
  for (const [name, image] of Object.entries(content.bilder)) {
    if (!existsSync(join(src, 'bilder', image.datei))) delete content.bilder[name];
  }
  if (!content.haus) throw new Error('Ohne haus.yaml lässt sich auch nicht teilweise bauen.');
}

// --- Bauen -------------------------------------------------------------------------------

/**
 * Markdown → HTML. Rohes HTML und Links sind abgeschaltet: Am Terminal darf nichts nach
 * draußen führen, und auf dem Handy stehen Links in eigenen Feldern.
 */
const markdown = new Marked({ gfm: true, breaks: false });
const escapeHtml = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
markdown.use({
  renderer: {
    html: ({ text }) => escapeHtml(text),
    link({ tokens }) {
      return this.parser.parseInline(tokens);
    },
    image: () => '',
  },
});
const html = (s) => holdTogether(markdown.parse(s).trim());

const MARKDOWN_FIELDS = new Set(['text', 'einleitung', 'panne']);

/** Diese „text“-Felder sind einzelne Sätze und bleiben Klartext. */
const PLAIN_TEXT_AT = [
  /^touren\..*\.(saison|einkehr\.\d+)\.text$/,
  /^guestpass\.(gueltigkeit|saisonen)\./,
  /^fahrplaene\.(hinweise|bahnen\.\d+\.zeiten)\./,
  /^verkehr\.nummern\./,
  /^wetter\./,
];

/** Wählt überall die Sprache aus und wandelt Markdown-Felder um (feld → feldHtml). */
function localize(node, lang, path) {
  if (Array.isArray(node)) {
    return node.map((n, i) => {
      if (!isText(n)) return localize(n, lang, `${path}.${i}`);
      const words = holdTogether(n[lang]);
      return n.gueltig ? { text: words, gueltig: n.gueltig } : words;
    });
  }
  if (typeof node === 'string') return holdTogether(node);
  if (node === null || typeof node !== 'object') return node;
  const result = {};
  for (const [key, value] of Object.entries(node)) {
    // Belege sind für uns; nur die Liste der Datenquellen (recht.quellen) ist für Gäste.
    if (key === 'intern' || (key === 'quellen' && path !== 'recht')) continue;
    const here = `${path}.${key}`;
    if (isText(value)) {
      const isMarkdown = MARKDOWN_FIELDS.has(key) && !PLAIN_TEXT_AT.some((re) => re.test(here));
      result[isMarkdown ? `${key}Html` : key] = isMarkdown ? html(value[lang]) : holdTogether(value[lang]);
    } else {
      result[key] = localize(value, lang, here);
    }
  }
  return result;
}

/** Anschrift für den Ort im Kalender, auf Deutsch wie am Schild; die Webseite macht die Kennung der Termine eindeutig. */
function houseForServer({ name, strasse, plz, ort, web }) {
  const german = (value) => value.de ?? value;
  return { name, anschrift: `${german(strasse)}, ${plz} ${german(ort)}`, domain: new URL(german(web)).hostname.replace(/^www\./, '') };
}

/** Schreibt nur, was sich geändert hat: Am Alter der Dateien erkennt werkzeuge/karten/standbilder.mjs, was neu zu zeichnen ist. */
function write(file, data) {
  if (existsSync(file) && readFileSync(file).equals(Buffer.from(data))) return;
  mkdirSync(dirname(file), { recursive: true });
  writeFileSync(file, data);
}

async function buildImages() {
  const { default: sharp } = await import('sharp');
  const dir = join(out, 'bilder');
  mkdirSync(dir, { recursive: true });
  const keep = new Set();
  const entries = await Promise.all(
    Object.entries(content.bilder).filter(([name]) => !spareImages.includes(name)).map(async ([name, image]) => {
      const input = readFileSync(join(src, 'bilder', image.datei));
      const sum = createHash('sha256').update(input).digest('hex').slice(0, 8);
      const picture = sharp(input).rotate();
      const { width, height, orientation } = await sharp(input).metadata();
      const [w, h] = (orientation ?? 1) >= 5 ? [height, width] : [width, height];
      const widths = imageWidths(w, image.ruhezustand);
      for (const target of widths) {
        const file = `${name}-${sum}-${target}.webp`;
        keep.add(file);
        if (!existsSync(join(dir, file))) {
          await picture.clone().resize({ width: target }).webp({ quality: target > 1600 ? 76 : 80 }).toFile(join(dir, file));
        }
      }
      const preview = await picture.clone().resize({ width: 24 }).webp({ quality: 40 }).toBuffer();
      return [name, { image, width: w, height: h, widths, base: `/bilder/${name}-${sum}`, preview: `data:image/webp;base64,${preview.toString('base64')}` }];
    }),
  );
  for (const file of readdirSync(dir)) if (!keep.has(file)) rmSync(join(dir, file));
  return Object.fromEntries(entries);
}

const images = await buildImages();
const by = (key) => (a, b) => a[key] - b[key];

for (const t of tours) {
  const line = simplify(t.points, 4).map(([lon, lat, ele, dist]) => [Math.round(lon * 1e5) / 1e5, Math.round(lat * 1e5) / 1e5, Math.round(ele), Math.round(dist)]);
  write(join(out, 'touren', `${t.data.id}.json`), JSON.stringify({ id: t.data.id, punkte: line }));
  const track = readFileSync(t.gpxFile, 'utf8');
  for (const lang of LANGS) write(join(out, 'touren', `${t.data.id}.${lang}.gpx`), withName(track, t.data.titel[lang]));
}
const tourFiles = new Set(tours.flatMap((t) => [`${t.data.id}.json`, ...LANGS.map((lang) => `${t.data.id}.${lang}.gpx`)]));
if (existsSync(join(out, 'touren'))) {
  for (const file of readdirSync(join(out, 'touren'))) if (!tourFiles.has(file)) rmSync(join(out, 'touren', file));
}

for (const lang of LANGS) {
  const get = (name) => localize(content[name], lang, name);
  const rooms = get('zimmer');
  const sights = get('sehenswertes');
  const result = {
    sprache: lang,
    haus: get('haus'),
    zimmer: { ...rooms, ausstattung: Object.entries(rooms.ausstattung).map(([id, a]) => ({ id, ...a })) },
    touren: tours
      .toSorted((a, b) => a.data.reihe - b.data.reihe)
      .map(({ data, points }) => {
        const { reihe, ...rest } = localize(data, lang, `touren.${data.id}`);
        const lons = points.map((p) => p[0]);
        const lats = points.map((p) => p[1]);
        return { ...rest, rahmen: [Math.min(...lons), Math.min(...lats), Math.max(...lons), Math.max(...lats)] };
      }),
    sehenswertes: sights.orte.toSorted(by('reihe')).map(({ reihe, ...rest }) => rest),
    guestpass: get('guestpass'),
    fahrplaene: { ...get('fahrplaene'), haltestellen: get('fahrplaene').haltestellen.map(({ efa, ...rest }) => rest), bahnen: get('fahrplaene').bahnen.map(({ odh, ...rest }) => rest) },
    verkehr: get('verkehr'),
    partner: get('partner'),
    fernsehen: get('fernsehen'),
    wetter: {
      ...get('wetter'),
      kameras: get('wetter').kameras.map(({ lat, lon, ...rest }) => ({ ...rest, entfernung: Math.round(distance([content.haus.kontakt.lon, content.haus.kontakt.lat], [lon, lat]) / 1000) })),
    },
    recht: get('recht'),
    bilder: Object.fromEntries(
      Object.entries(images).map(([name, i]) => [
        name,
        {
          id: name,
          alt: i.image.alt[lang],
          urheber: i.image.urheber,
          lizenz: i.image.lizenz,
          quelle: i.image.quelle,
          breite: i.width,
          hoehe: i.height,
          fokus: i.image.fokus,
          basis: i.base,
          breiten: i.widths,
          vorschau: i.preview,
          ruhezustand: i.image.ruhezustand,
          saison: i.image.saison,
        },
      ]),
    ),
  };
  write(join(out, 'inhalte', `${lang}.json`), JSON.stringify(result));
  write(join(privateOut, `${lang}.json`), JSON.stringify(localize(content['nur-terminal'].eintraege, lang, 'nur-terminal'), null, 1));
}

// Was der Server von den Inhalten braucht: Name, Anschrift und Lage des Hauses, Haltestellen, Kennungen der Bergbahnen, bekannte Orte und fremde Webcams.
write(
  join(privateOut, '../inhalte-server.json'),
  JSON.stringify(
    {
      haus: { ...houseForServer(content.haus.kontakt), lat: content.haus.kontakt.lat, lon: content.haus.kontakt.lon },
      haltestellen: Object.fromEntries(content.fahrplaene.haltestellen.map((h) => [h.id, { name: h.name, efa: h.efa, art: h.art }])),
      bahnen: Object.fromEntries(content.fahrplaene.bahnen.filter((b) => b.odh).map((b) => [b.id, b.odh])),
      orte: venues({ ...content, touren: tours.map((t) => t.data) }),
      webcams: content.wetter.kameras.map((k) => k.id),
    },
    null,
    1,
  ),
);

console.log(`Gebaut: ${tours.length} Touren, ${Object.keys(images).length} Bilder, 3 Sprachen → ${relative(process.cwd(), out) || '.'}`);
if (spareImages.length) console.log(`Nicht verwendet, bleiben hier: ${spareImages.join(', ')}`);
