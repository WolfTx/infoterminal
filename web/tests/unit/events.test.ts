import { describe, expect, it } from 'vitest';
import { isOver, occurrences } from '../../src/lib/events';
import type { Termin, Veranstaltung } from '../../src/lib/types';

const now = new Date('2026-12-23T12:15:00+01:00');
const date = (datum: string, von: string | null = null, bis: string | null = null, bisDatum: string | null = null): Termin => ({ datum, von, bis, bisDatum });
const event = (id: string, ...termine: Termin[]): Veranstaltung => ({
  id, herkunft: 'region', titel: id, kurz: null, absaetze: [], termine, termineBis: null, reihe: null, ort: null, gemeinde: null, treffpunkt: null, lat: null, lon: null, entfernung: null, anmeldung: null, preis: null, web: null, veranstalter: null, textSprache: 'de',
});

describe('Veranstaltungen', () => {
  it('blendet Vergangenes aus', () => {
    expect(isOver(date('2026-12-22'), now)).toBe(true);
    expect(isOver(date('2026-12-23', '09:00', '11:30'), now)).toBe(true);
    expect(isOver(date('2026-12-23', '09:00', '17:00'), now)).toBe(false);
    expect(isOver(date('2026-12-23', '09:30'), now)).toBe(true);
    expect(isOver(date('2026-12-23', '11:00'), now)).toBe(false);
    expect(isOver(date('2026-12-23'), now)).toBe(false);
  });

  it('behält ein Fest bis nach Mitternacht den ganzen Tag', () => {
    const party = date('2026-12-31', '20:00', '02:00');
    expect(isOver(party, new Date('2026-12-31T10:00:00+01:00'))).toBe(false);
    expect(isOver(party, new Date('2026-12-31T23:30:00+01:00'))).toBe(false);
    expect(isOver(party, new Date('2027-01-01T08:00:00+01:00'))).toBe(true);
  });

  it('zeigt Mehrtägiges bis zum letzten Tag', () => {
    const market = date('2026-12-05', null, null, '2027-01-06');
    expect(isOver(market, now)).toBe(false);
    expect(isOver(market, new Date('2027-01-06T18:00:00+01:00'))).toBe(false);
    expect(isOver(market, new Date('2027-01-07T08:00:00+01:00'))).toBe(true);
    // Der Beginn des ersten Tags sagt nichts über den letzten.
    expect(isOver(date('2026-12-20', '09:00', null, '2026-12-23'), now)).toBe(false);
  });

  it('ordnet nach Tag und Uhrzeit, Ganztägiges zuerst', () => {
    const list = occurrences([event('b', date('2026-12-24', '17:00')), event('a', date('2026-12-24', '10:00')), event('c', date('2026-12-24')), event('d', date('2026-12-23', '20:00'))], now);
    expect(list.map((o) => o.event.id)).toEqual(['d', 'c', 'a', 'b']);
  });
});
