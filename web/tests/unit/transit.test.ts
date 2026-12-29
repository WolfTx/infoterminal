import { describe, expect, it } from 'vitest';
import { board, countdown, deviation } from '../../src/lib/transit/board';
import { host } from '../../src/lib/host';
import { hoursFrom, liftState } from '../../src/lib/transit/lift';
import { transitViews } from '../../src/lib/transit/views';
import type { Abfahrt, Bahn, BahnStatus, Fahrplaene, Lang } from '../../src/lib/types';
import { onDay } from '../../src/lib/validity';

const at = (time: string, day = '2026-12-23') => `${day}T${time}:00+01:00`;
const now = new Date(at('12:15'));

function bus(planned: string, change: Partial<Abfahrt> = {}): Abfahrt {
  return { linie: '262', art: 'bus', ziel: 'Goldrain', geplant: planned, erwartet: planned, verspaetung: 0, echtzeit: true, faelltAus: false, steig: null, ...change };
}

describe('Abfahrtstafel', () => {
  it('lässt weg, was abgefahren ist, und ordnet nach der wirklichen Abfahrt', () => {
    const late = bus(at('12:10'), { erwartet: at('12:40'), verspaetung: 30 });
    const { days, next } = board([bus(at('12:05')), late, bus(at('12:31'))], now);
    expect(days).toEqual([{ day: '2026-12-23', departures: [bus(at('12:31')), late] }]);
    expect(next).toEqual(bus(at('12:31')));
  });

  it('hält eine Abfahrt noch eine Minute lang fest', () => {
    expect(board([bus(at('12:15'))], new Date('2026-12-23T12:15:50+01:00')).next).toBeDefined();
    expect(board([bus(at('12:15'))], new Date('2026-12-23T12:16:00+01:00')).next).toBeUndefined();
  });

  it('zeigt Ausfälle, nimmt sie aber nicht als nächste Abfahrt', () => {
    const cancelled = bus(at('12:24'), { faelltAus: true });
    const { days, next, over } = board([cancelled, bus(at('12:31'))], now);
    expect(days[0]!.departures).toHaveLength(2);
    expect(next!.geplant).toBe(at('12:31'));
    expect(over).toBe(false);
    expect(board([cancelled], now)).toMatchObject({ next: undefined, over: true });
  });

  it('nennt am Abend den ersten Bus von morgen und sagt, dass heute keiner mehr fährt', () => {
    const evening = new Date(at('21:00'));
    const first = bus(at('06:24', '2026-12-24'));
    expect(board([bus(at('20:31')), first], evening)).toEqual({ days: [{ day: '2026-12-24', departures: [first] }], next: first, over: true });
    expect(board([], evening)).toEqual({ days: [], next: undefined, over: true });
  });

  it('sagt auch dann, dass heute keiner mehr fährt, wenn nur noch ein Ausfall aussteht', () => {
    const first = bus(at('06:24', '2026-12-24'));
    expect(board([bus(at('20:31'), { faelltAus: true }), first], new Date(at('20:20')))).toMatchObject({ next: first, over: true });
  });

  it('zählt den Bus kurz nach Mitternacht noch zu heute', () => {
    expect(board([bus(at('00:10', '2026-12-24'))], new Date(at('23:40'))).over).toBe(false);
  });

  it('gibt Minuten bis zu einer Stunde an, darüber die Uhrzeit', () => {
    expect(countdown(bus(at('12:15')), now)).toBe(0);
    expect(countdown(bus(at('12:24')), now)).toBe(9);
    expect(countdown(bus(at('13:14')), now)).toBe(59);
    expect(countdown(bus(at('13:15')), now)).toBeNull();
    expect(countdown(bus(at('12:14')), now)).toBe(0);
  });

  it('zählt wie die Uhr ohne Sekunden und bei „pünktlich“ nach Fahrplan', () => {
    const late = (expected: string, verspaetung: number) => bus(at('12:20'), { erwartet: `2026-12-23T${expected}+01:00`, verspaetung });
    expect(countdown(bus(at('12:20')), new Date('2026-12-23T12:15:55+01:00'))).toBe(5);
    expect(countdown(late('12:20:48', 0), now)).toBe(5);
    expect(countdown(late('12:21:30', 1), now)).toBe(5);
    expect(countdown(late('12:22:50', 2), now)).toBe(7);
  });

  it('meldet Abweichungen erst ab zwei Minuten', () => {
    expect([-3, -1, 0, 1, 2, 12].map((verspaetung) => deviation(bus(at('12:24'), { verspaetung })))).toEqual([-3, 0, 0, 0, 2, 12]);
  });
});

describe('Seilbahnen', () => {
  const lift = {
    id: 'st-martin',
    zeiten: [
      { von: '2026-04-01', bis: '2026-10-31', fenster: [{ von: '8:00', bis: '19:00' }], text: 'Sommer 2026' },
      { von: '2026-11-01', bis: '2027-03-31', fenster: [{ von: '7:00', bis: '12:30' }, { von: '14:00', bis: '18:00' }], text: 'Winter' },
      { von: '2027-04-01', bis: '2027-10-31', fenster: [{ von: '6:30', bis: '12:30' }, { von: '14:00', bis: '18:30' }], text: 'Sommer 2027' },
    ],
  } as Bahn;
  const plain = (text = '') => text.replaceAll('\u00a0', ' ');
  const state = (time: string, states: BahnStatus[] | null = null, lang: Lang = 'de', own = lift) => {
    const found = liftState(own, states, lang, new Date(time));
    return found && { ...found, line: plain(found.line), pause: plain(found.pause), short: plain(found.short) };
  };
  const line = (...args: Parameters<typeof state>) => state(...args)?.line;
  const reported = (offen: boolean | null): BahnStatus[] => [{ id: 'st-martin', offen }];

  it.each([
    ['06:59', 'Heute ab 7:00 Uhr', '', 'Heute ab 7:00 Uhr'],
    ['07:00', 'Fährt heute laut Fahrplan bis 18:00 Uhr', 'Pause von 12:30 bis 14:00 Uhr', 'Heute bis 18:00 Uhr, mittags Pause'],
    ['12:30', 'Fährt heute laut Fahrplan bis 18:00 Uhr', 'Pause von 12:30 bis 14:00 Uhr', 'Heute bis 18:00 Uhr, mittags Pause'],
    ['12:31', 'Pause bis 14:00 Uhr', '', 'Pause bis 14:00 Uhr'],
    ['13:59', 'Pause bis 14:00 Uhr', '', 'Pause bis 14:00 Uhr'],
    ['14:00', 'Fährt heute laut Fahrplan bis 18:00 Uhr', '', 'Heute bis 18:00 Uhr'],
    ['18:00', 'Fährt heute laut Fahrplan bis 18:00 Uhr', '', 'Heute bis 18:00 Uhr'],
    ['18:01', 'Heute keine Fahrt mehr, morgen ab 7:00 Uhr', '', 'Morgen ab 7:00 Uhr'],
    ['23:59', 'Heute keine Fahrt mehr, morgen ab 7:00 Uhr', '', 'Morgen ab 7:00 Uhr'],
  ])('sagt um %s, was nach dem Fahrplan gilt', (time, line, pause, short) => {
    expect(state(at(time))).toEqual({ closed: false, line, pause, short });
  });

  it('nimmt am Abend vor einem neuen Zeitraum dessen erste Fahrt', () => {
    expect(line('2027-03-31T18:10:00+02:00')).toBe('Heute keine Fahrt mehr, morgen ab 6:30 Uhr');
    expect(line('2027-04-01T18:10:00+02:00')).toBe('Fährt heute laut Fahrplan bis 18:30 Uhr');
    expect(line('2026-10-31T19:10:00+01:00')).toBe('Heute keine Fahrt mehr, morgen ab 7:00 Uhr');
  });

  it('verspricht nichts für Tage, die kein Zeitraum nennt', () => {
    expect(state('2027-10-31T18:40:00+01:00')).toMatchObject({ line: 'Heute keine Fahrt mehr', short: 'Heute keine Fahrt mehr' });
    expect(state('2027-11-01T10:00:00+01:00')).toBeNull();
    expect(state('2027-11-01T10:00:00+01:00', reported(true))).toBeNull();
  });

  it('rechnet auch rund um die Zeitumstellung in Südtiroler Zeit', () => {
    expect(line('2027-03-28T04:59:00Z')).toBe('Heute ab 7:00 Uhr');
    expect(line('2027-03-28T05:00:00Z')).toBe('Fährt heute laut Fahrplan bis 18:00 Uhr');
    // Der 28. März 2027 hat nur 23 Stunden: 24 Stunden später wäre schon übermorgen.
    const change = { id: 'x', zeiten: [{ von: '2027-03-01', bis: '2027-03-28', fenster: [{ von: '7:00', bis: '18:00' }] }, { von: '2027-03-29', bis: '2027-04-30', fenster: [{ von: '9:00', bis: '18:00' }] }] } as Bahn;
    expect(line('2027-03-27T23:30:00+01:00', null, 'de', change)).toBe('Heute keine Fahrt mehr, morgen ab 7:00 Uhr');
  });

  it('stellt die Meldung „geschlossen“ über den Fahrplan, „offen“ nicht', () => {
    for (const time of ['06:00', '11:45', '13:00', '20:00']) expect(state(at(time), reported(false))).toMatchObject({ closed: true, line: 'Geschlossen', pause: '', short: 'Geschlossen' });
    expect(line('2027-11-01T10:00:00+01:00', reported(false))).toBe('Geschlossen');
    for (const states of [reported(true), reported(null), [{ id: 'tarscher-alm', offen: false }], [], null]) expect(line(at('13:00'), states)).toBe('Pause bis 14:00 Uhr');
  });

  it('nennt einen Zeitraum ohne Fahrten geschlossen, auch wenn die Quelle noch „offen“ meldet', () => {
    const chairlift = { id: 'st-martin', zeiten: [{ von: '2026-05-09', bis: '2026-10-18', fenster: [{ von: '9:00', bis: '16:45' }] }, { von: '2026-10-19', bis: '2027-05-05', fenster: [] as { von: string; bis: string }[] }] } as Bahn;
    expect(state(at('11:45'), reported(true), 'de', chairlift)).toMatchObject({ closed: true, line: 'Geschlossen' });
    expect(line('2026-10-18T17:00:00+02:00', null, 'de', chairlift)).toBe('Heute keine Fahrt mehr');
  });

  it('spricht drei Sprachen', () => {
    const lines = (time: string, lang: Lang) => Object.values(state(at(time), null, lang)!).slice(1);
    expect(lines('11:45', 'it')).toEqual(['Secondo l’orario oggi è in funzione fino alle 18:00', 'Oggi fino alle 18:00, pausa a mezzogiorno', 'Pausa dalle 12:30 alle 14:00']);
    expect(lines('11:45', 'en')).toEqual(['Scheduled to run until 18:00 today', 'Until 18:00 today, midday break', 'Break from 12:30 to 14:00']);
    expect(line(at('20:00'), null, 'it')).toBe('Per oggi non ci sono più corse, domani dalle 7:00');
    expect(line(at('20:00'), null, 'en')).toBe('No more rides today, starting again tomorrow at 7:00');
  });

  it('lässt abgelaufene Betriebszeiten weg', () => {
    expect(hoursFrom(lift, '2026-12-23').map((z) => z.text)).toEqual(['Winter', 'Sommer 2027']);
    expect(hoursFrom(lift, '2027-03-31').map((z) => z.text)).toEqual(['Winter', 'Sommer 2027']);
    expect(hoursFrom(lift, '2027-04-01').map((z) => z.text)).toEqual(['Sommer 2027']);
  });
});

it('stellt die Haltestellen vor die Seilbahnen und nennt, was für diese gerade gilt', () => {
  const plans = {
    haltestellen: [{ id: 'gand', art: 'bus', titel: 'Martell, Gand' }, { id: 'latsch', art: 'bahn', titel: 'Latsch, Bahnhof' }],
    letzteBusse: [{ ort: 'Goldrain', werktags: '20:08', sonntags: '18:08' }],
    hinweise: [{ titel: 'Fahrkarten', text: 'Fahrkarten gibt es beim Busfahrer.' }],
    bahnen: [
      { id: 'st-martin', titel: 'Seilbahn St. Martin im Kofel', zeiten: [{ von: '2026-11-01', bis: '2027-03-31', fenster: [{ von: '7:00', bis: '18:00' }] }] },
      { id: 'tarscher-alm', titel: 'Sessellift Tarscher Alm', zeiten: [] as Bahn['zeiten'] },
    ],
  } as Fahrplaene;
  const views = transitViews(plans, [{ id: 'st-martin', offen: true }], 'de', now);
  expect(views.map((v) => [v.id, v.icon, v.line])).toEqual([
    ['gand', 'bus-front', undefined],
    ['latsch', 'train-front', undefined],
    ['hinweise', 'info', 'Letzter Bus zurück'],
    ['st-martin', 'cable-car', 'Heute bis 18:00\u00a0Uhr'],
    ['tarscher-alm', 'cable-car', undefined],
  ]);
  expect(transitViews({ ...plans, letzteBusse: [] }, null, 'de', now)[2]).toMatchObject({ id: 'hinweise', line: undefined });
  expect(transitViews({ ...plans, hinweise: [] }, null, 'de', now).map((v) => v.id)).toEqual(['gand', 'latsch', 'st-martin', 'tarscher-alm']);
});

it('wechselt Hinweise und letzte Busse am Stichtag', () => {
  const plans = {
    letzteBusse: [{ ort: 'Goldrain', werktags: '20:08', sonntags: '18:08' }, { ort: 'Meran', werktags: '18:53', sonntags: '16:53', gueltig: { bis: '2027-03-20' } }],
    hinweise: [{ titel: 'Nach Hintermartell', text: 'am Wochenende', gueltig: { bis: '2027-05-14' } }, { titel: 'Nach Hintermartell', text: 'jeden Tag', gueltig: { von: '2027-05-15' } }],
  };
  const shown = (day: string) => [onDay(plans, day).letzteBusse.map((b) => b.ort), onDay(plans, day).hinweise.map((h) => `${h.titel} ${h.text}`)];
  expect(shown('2027-03-20')).toEqual([['Goldrain', 'Meran'], ['Nach Hintermartell am Wochenende']]);
  expect(shown('2027-05-15')).toEqual([['Goldrain'], ['Nach Hintermartell jeden Tag']]);
});

it('kürzt Adressen auf das, was man abtippen kann', () => {
  expect(host('https://www.suedtirolmobil.info/fileadmin/pdf/2027/262.pdf')).toBe('suedtirolmobil.info');
  expect(host('https://verkehr.provinz.bz.it')).toBe('verkehr.provinz.bz.it');
});
