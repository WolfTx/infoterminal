import { describe, expect, it } from 'vitest';
import type { Lawinen, Live, Tour, Veranstaltung, Verkehrsmeldung, Wetter } from '../../src/lib/types';
import type { Danger } from '../../src/lib/weather/avalanche';
import { eventLine, liftLine, tourLine, trafficLine, weatherLine } from '../../src/terminal/start/lines';
import traffic from '../muster/verkehr.de.json';
import weather from '../muster/wetter.de.json';

const now = new Date('2026-12-23T12:15:00+01:00');
const langs = ['de', 'it', 'en'] as const;
/** Im Text stehen Daten mit geschützten Leerzeichen. */
const plain = (text?: string) => text?.replaceAll('\u00a0', ' ');

describe('Kachel Radfahren', () => {
  const tour = (von: number, bis: number) => ({ art: 'rad', typ: 'genuss', hoechsterPunkt: 800, saison: { von, bis, text: '' } }) as Tour;
  const tours = [tour(3, 11), tour(5, 10)];
  const line = (iso: string, list = tours, lang: (typeof langs)[number] = 'de') => tourLine(list, 'rad', null, new Date(iso), lang);

  it('verspricht außerhalb der Saison keine Touren, sondern nennt den Beginn der nächsten', () => {
    expect(line('2026-12-23T12:00:00+01:00')).toBe('Wieder ab März');
    expect(line('2027-02-28T23:59:00+01:00')).toBe('Wieder ab März');
    expect(langs.map((lang) => line('2026-12-23T12:00:00+01:00', tours, lang))).toEqual(['Wieder ab März', 'Da marzo si riparte', 'Starts again in March']);
  });

  it('zählt in der Übergangszeit wie die Seite dahinter nur, was passt', () => {
    expect(line('2027-03-01T00:01:00+01:00')).toBe('Eine Tour passt zur Jahreszeit');
    expect(line('2026-11-15T12:00:00+01:00')).toBe('Eine Tour passt zur Jahreszeit');
  });

  it('nennt in der Saison Zahl und Gegend', () => {
    const july = '2027-07-15T12:00:00+02:00';
    expect(langs.map((lang) => line(july, tours, lang))).toEqual(['2 Touren im Tal und im Vinschgau', '2 itinerari in valle e dintorni', '2 routes in and around the valley']);
    expect(langs.map((lang) => line(july, tours.slice(1), lang))).toEqual(['Eine Tour im Tal und im Vinschgau', 'Un itinerario in valle e dintorni', 'One route in and around the valley']);
    expect(line(july, [])).toBeUndefined();
  });
});

describe('Kachel Wandern', () => {
  const winter = (steileHaenge: boolean) =>
    ({ art: 'wandern', typ: 'winter', tiefsterPunkt: 1300, hoechsterPunkt: 1900, saison: { von: 12, bis: 3, text: '' }, steileHaenge }) as Tour;
  const summer = { art: 'wandern', typ: 'bergtour', tiefsterPunkt: 2000, hoechsterPunkt: 2600, saison: { von: 6, bis: 10, text: '' } } as Tour;
  const level = (stufe: 1 | 2 | 3 | 4) => ({ hoechste: stufe, stufen: [{ stufe, von: null, bis: null }] }) as unknown as Danger;
  const line = (list: Tour[], danger: Danger, lang: (typeof langs)[number] = 'de') => tourLine(list, 'wandern', danger, now, lang);

  it('nennt die Lawinen und nicht den nächsten Monat, wenn nur sie dagegen sprechen', () => {
    expect(langs.map((lang) => line([winter(true), summer], level(3), lang))).toEqual(['Heute keine Tour: Lawinengefahr', 'Oggi nessuno: pericolo valanghe', 'None today: avalanche danger']);
    expect(line([winter(true), summer], 'unbekannt')).toBe('Derzeit kein Lawinenbericht');
    // Solange er noch geholt wird, fehlt er nicht.
    expect(line([winter(true), summer], null)).toBeUndefined();
  });

  it('zählt sonst, was heute passt', () => {
    expect([level(2), 'unbekannt' as const].map((danger) => line([winter(true), winter(false), summer], danger))).toEqual(['2 Touren passen zur Jahreszeit', 'Eine Tour passt zur Jahreszeit']);
    expect(line([summer], level(4))).toBe('Wieder ab Juni');
  });
});

describe('Kachel Fahrpläne', () => {
  const line = (martin: boolean | null, stale = false) => liftLine([{ id: 'st-martin', offen: martin }, { id: 'tarscher-alm', offen: false }], stale, 'de');

  it('meldet nur, dass die Seilbahn geschlossen ist, nie dass sie gerade fährt', () => {
    expect([line(true), line(null), line(false)]).toEqual([undefined, undefined, 'Seilbahn St. Martin geschlossen']);
    expect(liftLine([], false, 'de')).toBeUndefined();
  });

  it('sagt mit einem alten Stand nicht, sie sei geschlossen', () => {
    expect(line(false, true)).toBeUndefined();
  });
});

describe('Kachel Verkehr', () => {
  const report = (gebiet: Verkehrsmeldung['gebiet'], schwere: Verkehrsmeldung['schwere'], more: Partial<Verkehrsmeldung> = {}) =>
    ({ id: `${gebiet}-${schwere}`, gebiet, schwere, art: 'baustelle', strasse: `Straße ${gebiet}`, text: '', von: null, bis: null, ...more }) as Verkehrsmeldung;
  const live = (daten: Verkehrsmeldung[], stand = '2026-12-23T11:45:00+01:00') => ({ stand, daten }) as Live<Verkehrsmeldung[]>;
  const line = (list: Verkehrsmeldung[]) => trafficLine(live(list), false, now, 'de');

  it('nennt zuerst das Martelltal und zählt so viele Behinderungen wie die Seite dahinter', () => {
    expect(line(traffic.daten as Verkehrsmeldung[])).toEqual({ text: '2 Behinderungen im Martelltal', closed: false });
    expect(line([report('vinschgau', 2), report('vinschgau', 2), report('martell', 2)])?.text).toBe('Eine Behinderung im Martelltal');
    expect(line([report('vinschgau', 3), report('martell', 2)])?.text).toBe('Eine Behinderung im Martelltal');
  });

  it('nennt den Vinschgau, wenn es im Tal nichts gibt, das aufhält', () => {
    expect(line([report('martell', 1), report('vinschgau', 2), report('vinschgau', 2)])?.text).toBe('2 Behinderungen im Vinschgau');
    expect(line([report('vinschgau', 2), report('vinschgau', 3)])).toEqual({ text: 'Gesperrt: Straße vinschgau', closed: true });
  });

  it('stellt Sperren vor Behinderungen und lässt Radwege weg', () => {
    expect(line([report('martell', 2), report('martell', 3)])).toEqual({ text: 'Gesperrt: Straße martell', closed: true });
    expect(line([report('martell', 3, { art: 'radweg' }), report('martell', 2)])).toEqual({ text: 'Eine Behinderung im Martelltal', closed: false });
  });

  it('sagt bei einem bloßen Hinweis nicht, es gebe keine Meldung', () => {
    expect(line([report('martell', 1), report('paesse', 3)])).toEqual({ text: 'Martelltal ohne Behinderung', closed: false });
  });

  it('gibt mit einem alten Stand keine Entwarnung', () => {
    const yesterday = [report('martell', 2, { bis: '2026-12-22' })];
    expect(line(yesterday)?.text).toBe('Martelltal ohne Behinderung');
    expect(trafficLine(live(yesterday), true, now, 'de')).toBeUndefined();
  });

  it('sagt bei einem alten Stand dazu, von wann er ist, und verschweigt keine Sperre', () => {
    const old = (list: Verkehrsmeldung[], stand?: string) => langs.map((lang) => trafficLine(live(list, stand), true, now, lang));
    const texts = (...args: Parameters<typeof old>) => old(...args).map((line) => line?.text);
    expect(texts([report('martell', 2), report('martell', 2)])).toEqual(['2 Behinderungen, Stand 11:45', 'Disagi: 2, dati delle 11:45', '2 disruptions, as\u00a0of 11:45']);
    expect(texts([report('vinschgau', 2)])).toEqual(['Eine Behinderung, Stand 11:45', 'Disagi: 1, dati delle 11:45', 'One disruption, as\u00a0of 11:45']);
    const closed = [report('vinschgau', 2), report('vinschgau', 3)];
    expect(texts(closed)).toEqual(['Straße gesperrt, Stand 11:45', 'Strada chiusa, dati delle 11:45', 'Road closed, as\u00a0of 11:45']);
    expect(texts(closed, '2026-12-22T18:00:00+01:00')).toEqual(['Straße gesperrt, Stand Di 22.12.', 'Strada chiusa, dati del mar 22/12', 'Road closed, as\u00a0of Tue 22 Dec']);
    expect(old(closed).every((line) => line?.closed)).toBe(true);
  });

  it('zählt in jeder Sprache', () => {
    const lines = (list: Verkehrsmeldung[]) => langs.map((lang) => trafficLine(live(list), false, now, lang)?.text);
    expect(lines([report('martell', 2), report('martell', 2)])).toEqual(['2 Behinderungen im Martelltal', 'Disagi in Val Martello: 2', '2 disruptions in Martell']);
    expect(lines([report('vinschgau', 2)])).toEqual(['Eine Behinderung im Vinschgau', 'Disagi in Val Venosta: 1', 'One disruption in Vinschgau']);
    expect(lines([])).toEqual(['Martelltal ohne Behinderung', 'Val Martello senza disagi', 'No disruptions in Martell']);
  });
});

describe('Kachel Wetter', () => {
  const data = weather.daten as Wetter;

  it('stellt die Lawinengefahr vor die Temperaturen von morgen', () => {
    expect(plain(weatherLine(data, { hoechste: 3 } as Lawinen, now, 'de'))).toBe('Lawinengefahr: Stufe 3');
    expect(weatherLine(data, null, now, 'de')).toMatch(/^Morgen −?\d+° bis −?\d+°$/);
    expect(weatherLine(data, null, new Date('2027-01-20T12:00:00+01:00'), 'de')).toBeUndefined();
    expect(weatherLine(null, null, now, 'de')).toBeUndefined();
  });

  it('sagt, dass der Lawinenbericht fehlt, aber nicht, solange es noch gar keine Wetterdaten gibt', () => {
    const lines = langs.map((lang) => weatherLine(data, 'unbekannt', now, lang));
    expect(lines).toEqual(['Derzeit kein Lawinenbericht', 'Bollettino valanghe non disponibile', 'No avalanche report right now']);
    // Mehr passt auf dem Terminal nicht in eine Zeile.
    expect(lines.every((line) => line!.length <= 36)).toBe(true);
    expect(weatherLine(null, 'unbekannt', now, 'de')).toBeUndefined();
  });
});

describe('Kachel Veranstaltungen', () => {
  const on = (...days: string[]) => days.map((datum, i) => ({ id: `${i}`, herkunft: 'region', titel: '', reihe: null, termine: [{ datum, von: '20:00', bis: null, bisDatum: null }] }) as unknown as Veranstaltung);
  const line = (...days: string[]) => plain(eventLine(on(...days), now, 'de'));

  it('zählt die Termine von heute, sonst von morgen, sonst nennt sie den nächsten Tag', () => {
    expect(line('2026-12-23', '2026-12-23', '2026-12-24')).toBe('Heute 2 Termine');
    expect(line('2026-12-24', '2026-12-26')).toBe('Morgen ein Termin');
    expect(line('2026-12-26')).toBe('Nächster Termin: Sa 26.12.');
    expect(line()).toBeUndefined();
  });
});
