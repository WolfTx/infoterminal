import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { parse } from 'yaml';
import { dateien, tour } from '../../scripts/content-schema.mjs';
import { venues } from '../../scripts/venues.mjs';

const inhalte = join(import.meta.dirname, '../../../inhalte');
const read = (file: string): unknown => parse(readFileSync(join(inhalte, file), 'utf8'));
const known = venues({
  haus: dateien['haus.yaml'].parse(read('haus.yaml')),
  touren: readdirSync(join(inhalte, 'touren')).filter((file) => file.endsWith('.yaml')).map((file) => tour.parse(read(`touren/${file}`))),
  fahrplaene: dateien['fahrplaene.yaml'].parse(read('fahrplaene.yaml')),
  sehenswertes: dateien['sehenswertes.yaml'].parse(read('sehenswertes.yaml')),
});
const names = known.map(({ name }) => name.de);

describe('Bekannte Orte für die Veranstaltungen', () => {
  it('sind Haus, Einkehr, Bergbahnen und Ausflugsziele mit einem Haus oder einer Anlage', () => {
    for (const name of ['Berghotel Muster', 'Hotel Waldheim', 'Zufallhütte', 'Seilbahn St. Martin im Kofel', 'Biathlonzentrum Martell', 'Pfarrkirche St. Walburga', 'Schloss Juval']) {
      expect(names).toContain(name);
    }
  });

  it('haben einen Namen je Sprache und Koordinaten', () => {
    expect(known.find(({ name }) => name.de === 'Biathlonzentrum Martell')).toEqual({
      name: { de: 'Biathlonzentrum Martell', it: 'Centro biathlon Martello', en: 'Martell biathlon centre' }, lat: 46.51619, lon: 10.72704,
    });
    expect(known.find(({ name }) => name.de === 'Hotel Waldheim')?.name).toEqual({ de: 'Hotel Waldheim', it: 'Hotel Waldheim', en: 'Hotel Waldheim' });
    for (const place of known) expect(Object.values(place).every((value) => value !== undefined), place.name.de).toBe(true);
  });

  it('sind keine Themen, Dörfer und Landschaften', () => {
    for (const name of ['Latsch: Menhir und Kirchen', 'Marmordorf Laas', 'Erdbeeren aus dem Martelltal', 'Plimaschlucht', 'Zufrittsee']) expect(names).not.toContain(name);
  });
});
