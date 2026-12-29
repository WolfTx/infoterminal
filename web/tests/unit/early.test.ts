import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, it } from 'vitest';
import { parse } from 'yaml';
import { placeholders } from '../../scripts/house.mjs';
import { telHref } from '../../src/lib/phone';

const read = (path: string) => readFileSync(join(import.meta.dirname, '../../..', path), 'utf8');

it('Der feste Inhalt in index.html nennt dieselben Angaben wie die Inhalte des Hauses', () => {
  const { kontakt } = parse(read('inhalte/haus.yaml')) as { kontakt: { name: string; telefon: string; web: string } };
  const page = Object.entries(placeholders).reduce((text, [name, value]) => text.replaceAll(name, value), read('web/index.html'));
  expect(page).toContain(`<strong>${kontakt.name}</strong>`);
  expect(page).toContain(`<a href="${telHref(kontakt.telefon)}">${kontakt.telefon}</a>`);
  expect(page).toContain(`<a href="${kontakt.web}">`);
});
