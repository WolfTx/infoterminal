import { describe, expect, it } from 'vitest';
import { linkParts } from '../../src/lib/host';
import { byArea, emergencyFirst, until } from '../../src/lib/traffic/reports';
import { trafficViews } from '../../src/lib/traffic/views';
import type { Notrufnummer, Verkehrsmeldung } from '../../src/lib/types';
import sample from '../muster/verkehr.de.json';

const today = '2026-12-23';

function report(id: string, change: Partial<Verkehrsmeldung> = {}): Verkehrsmeldung {
  return { id, gebiet: 'martell', art: 'baustelle', schwere: 2, strasse: 'LS 2 Martelltal', text: 'Einbahnregelung.', von: null, bis: null, gemeldet: null, lat: null, lon: null, ...change };
}

describe('Webadressen in den Meldungen', () => {
  it('trennt sie vom übrigen Text, ohne ihm etwas zu nehmen', () => {
    const text = 'Meldungen unter: https://www.suedtirolmobil.info/de/meine-fahrt/aktuelle-meldungen\nMehr auf www.seiseralm.it. Danke.';
    const parts = linkParts(text);
    expect(parts.map((part) => part.text).join('')).toBe(text);
    expect(parts.flatMap((part) => part.url ?? [])).toEqual(['https://www.suedtirolmobil.info/de/meine-fahrt/aktuelle-meldungen', 'https://www.seiseralm.it']);
  });

  it('macht aus gewöhnlichem Text keine Adresse', () => {
    for (const text of ['Einbahnregelung.', '', 'km 14,550 - km 14,890 www. javascript:alert(1)']) expect(linkParts(text).some((part) => part.url)).toBe(false);
  });
});

describe('Verkehrsmeldungen', () => {
  it('ordnet nach Gebiet und stellt das Schwerste voran', () => {
    const areas = byArea([report('a', { schwere: 1 }), report('b', { gebiet: 'paesse' }), report('c', { schwere: 3 }), report('d', { schwere: 3 })], today);
    expect(areas.martell.map((r) => r.id)).toEqual(['c', 'd', 'a']);
    expect(areas.paesse.map((r) => r.id)).toEqual(['b']);
    expect(areas.vinschgau).toEqual([]);
  });

  it('stellt die Autobahn vor alles andere und Radwege ans Ende, auch gesperrte', () => {
    const reports = [report('radweg', { art: 'radweg', schwere: 3 }), report('hinweis', { schwere: 1 }), report('sperre', { schwere: 3 }), report('stau', { strasse: 'A22 Brennerautobahn' })];
    expect(byArea(reports, today).martell.map((r) => r.id)).toEqual(['stau', 'sperre', 'hinweis', 'radweg']);
  });

  it('lässt weg, was noch nicht oder nicht mehr gilt', () => {
    const reports = [report('gestern', { bis: '2026-12-22' }), report('heute', { von: today, bis: today }), report('morgen', { von: '2026-12-24' }), report('offen')];
    expect(byArea(reports, today).martell.map((r) => r.id)).toEqual(['heute', 'offen']);
  });

  it('verliert von den echten Meldungen des Landes keine, die heute gilt', () => {
    const reports = sample.daten as Verkehrsmeldung[];
    expect(Object.values(byArea(reports, today)).flat()).toHaveLength(reports.length);
  });

  it('sagt in Worten, wie lange eine Meldung gilt', () => {
    expect(until(today, today, 'de')).toBe('nur noch heute');
    expect(until('2027-02-13', today, 'de')).toBe('bis 13. Februar');
    expect(until('2028-01-31', today, 'de')).toBe('bis 31. Jänner 2028');
    expect(until('2027-02-13', today, 'en')).toBe('until 13 February');
    expect(until('2027-02-13', today, 'it')).toBe('fino al 13 febbraio');
    expect(until('2027-01-08', today, 'it')).toBe('fino all’8 gennaio');
    expect(until('2027-01-11', today, 'it')).toBe('fino all’11 gennaio');
    expect(until('2027-01-18', today, 'it')).toBe('fino al 18 gennaio');
  });
});

it('stellt den Notruf vor alle anderen Nummern', () => {
  const numbers = [{ nummer: '803 116' }, { nummer: '+39 0000 000000' }, { nummer: '112' }] as Notrufnummer[];
  expect(emergencyFirst(numbers).map((n) => n.nummer)).toEqual(['112', '803 116', '+39 0000 000000']);
});

it('zählt die Meldungen im übrigen Land und nennt den Notruf auf der Karte', () => {
  const emergency = { titel: 'Notruf', nummer: '112' } as Notrufnummer;
  const line = (count: number | undefined) => trafficViews(emergency, count, 'de').weitere.line;
  expect([undefined, 0, 1, 44].map(line)).toEqual([undefined, 'keine Meldung', 'eine Meldung', '44 Meldungen']);
  expect(trafficViews(emergency, 0, 'de').panne.line).toBe('Notruf 112');
});
