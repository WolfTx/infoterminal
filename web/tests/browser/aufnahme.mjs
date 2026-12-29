#!/usr/bin/env node
/**
 * Bildschirmfotos einzelner Seiten samt Meldung von Auffälligkeiten.
 *
 *   node tests/browser/aufnahme.mjs /de/wetter /it/wetter --groessen tv,tablet,handy --ziel /tmp/bilder
 *
 *   --groessen   tv (1920×1080), 4k, zoll43, zoll24, zoll20, zoll15, tablet (10 Zoll), hoch, handy, handyklein;
 *                Vorgabe tv,tablet,handy
 *   --ziel       Ordner für die Bilder (Pflicht)
 *   --klick      Beschriftungen, die nacheinander angetippt werden, getrennt durch |
 *   --nach       Uhr nach dem Laden um so viele Sekunden vorstellen (Ruhezustand ab 180)
 *   --uhr        Zeitpunkt, z. B. 2026-07-15T10:00:00+02:00; „echt“ für die wirkliche Uhr
 *   --tv aus     Fernsehen nicht erreichbar
 *   --api        JSON-Datei mit Antworten, die Muster ersetzen: {"/api/webcam": {…}, "/api/wetter": "ausfall"}
 */
import { mkdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { inspect, launch, open } from './harness.mjs';

const { values, positionals } = parseArgs({
  allowPositionals: true,
  options: {
    groessen: { type: 'string', default: 'tv,tablet,handy' },
    ziel: { type: 'string' },
    klick: { type: 'string' },
    nach: { type: 'string' },
    uhr: { type: 'string' },
    tv: { type: 'string', default: 'bild' },
    api: { type: 'string' },
    basis: { type: 'string' },
  },
});
if (!values.ziel || positionals.length === 0) {
  console.error('Aufruf: node tests/browser/aufnahme.mjs <pfad…> --ziel <ordner> [--groessen tv,handy]');
  process.exit(2);
}
mkdirSync(values.ziel, { recursive: true });

const browser = await launch();
const jobs = positionals.flatMap((path) => values.groessen.split(',').map((size) => ({ path, size })));
const results = [];
// Höchstens vier Seiten gleichzeitig: Software-WebGL für die Karten braucht viel Rechenzeit.
await Promise.all(
  Array.from({ length: 4 }, async () => {
    for (let job = jobs.shift(); job; job = jobs.shift()) {
      const { path, size } = job;
      const { context, page, problems, phone } = await open(browser, size, path, {
        tv: values.tv,
        ...(values.uhr ? { time: values.uhr === 'echt' ? null : values.uhr } : {}),
        ...(values.basis ? { base: values.basis } : {}),
        ...(values.api ? { overrides: JSON.parse(readFileSync(values.api, 'utf8')) } : {}),
      });
      for (const label of values.klick?.split('|') ?? []) {
        await page.getByRole(phone ? 'link' : 'button', { name: label }).first().click();
        await page.waitForTimeout(500);
      }
      if (values.nach) {
        await page.clock.runFor(Number(values.nach) * 1000);
        await page.waitForTimeout(1500);
      }
      const file = join(values.ziel, `${path.slice(1).replaceAll('/', '-')}-${size}.png`);
      await page.screenshot({ path: file, fullPage: phone });
      results.push({ file, notes: [...new Set([...problems, ...(await inspect(page, phone))])] });
      await context.close();
    }
  }),
);
await browser.close();
for (const { file, notes } of results.toSorted((a, b) => a.file.localeCompare(b.file))) {
  console.log(file);
  for (const note of notes) console.log(`  - ${note}`);
}
