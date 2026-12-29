#!/usr/bin/env node
/**
 * Erzeugt die Musterantworten in tests/muster neu: Der echte Server beantwortet jede Anfrage aus
 * seinen Aufzeichnungen. Nötig, wenn sich die Schnittstelle ändert.
 *
 *   node tests/browser/muster.mjs
 *
 * Von Hand gepflegt sind nur hinweis.json und konfiguration.json.
 */
import { readFileSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { DEVICE_KEY, startServer } from './server.mjs';

const folder = resolve(import.meta.dirname, '../muster');
const BY_HAND = ['hinweis.json', 'konfiguration.json'];
const LANGS = ['de', 'it', 'en'];
const stops = Object.keys(JSON.parse(readFileSync(resolve(import.meta.dirname, '../../../server/privat/inhalte-server.json'), 'utf8')).haltestellen);

const server = await startServer({
  port: Number(process.env.INFOTERMINAL_TESTPORT ?? 8163),
  source: true,
  data: { 'wlan.json': { name: 'Berghotel Muster-Gast', passwort: 'muster-passwort', art: 'WPA' } },
});
try {
  const answers = [];
  for (const lang of LANGS) {
    for (const path of ['wetter', 'veranstaltungen', 'verkehr', 'bahnen', 'webcam', 'webcams', 'terminal-inhalte', ...stops.map((stop) => `abfahrten?halt=${stop}`)]) {
      const response = await fetch(`${server.base}/api/${path}${path.includes('?') ? '&' : '?'}sprache=${lang}`, { headers: { 'X-Geraeteschluessel': DEVICE_KEY } });
      if (!response.ok) throw new Error(`${path} (${lang}): ${response.status} ${await response.text()}`);
      answers.push([`${path.replace('?halt=', '-')}.${lang}.json`, await response.json()]);
    }
  }
  for (const name of readdirSync(folder)) if (!BY_HAND.includes(name)) rmSync(join(folder, name));
  for (const [name, answer] of answers) writeFileSync(join(folder, name), `${JSON.stringify(answer, null, 1)}\n`);
  console.log(`${answers.length} Musterantworten in tests/muster geschrieben.`);
} finally {
  await server.remove();
}
