import { describe, expect, it } from 'vitest';
import { agenda, findOccurrence, hasMore, isBusy, isLater, isOngoing, lastDay, nextUp, occurrenceId, ongoingIn, splitBegun, wasBusy, type Day } from '../../src/lib/events/agenda';
import { topmost } from '../../src/lib/events/topmost';
import { dayTitle, facts, foreignText, fullWhen, isShouting, nothingOn, nothingToday, otherDates, sheetTime, titleLang, when } from '../../src/lib/events/words';
import { dayToDate, isoDay } from '../../src/lib/format';
import type { Occurrence } from '../../src/lib/events';
import type { Lang, Termin, Veranstaltung } from '../../src/lib/types';

const now = new Date('2026-12-23T12:15:00+01:00');
const today = '2026-12-23';
const date = (datum: string, von: string | null = null, bis: string | null = null, bisDatum: string | null = null): Termin => ({ datum, von, bis, bisDatum });
const event = (id: string, termine: Termin[], more: Partial<Veranstaltung> = {}): Veranstaltung => ({
  id, herkunft: 'region', titel: id, kurz: null, absaetze: [], termine, termineBis: null, reihe: null, ort: null, gemeinde: null, treffpunkt: null, lat: null, lon: null, entfernung: null, anmeldung: null, preis: null, web: null, veranstalter: null, textSprache: 'de', ...more,
});
/** Einzelne Tage hintereinander, wie die Quelle viele Märkte und Ausstellungen liefert */
const daily = (from: string, count: number, von: string | null = null, bis: string | null = null) =>
  Array.from({ length: count }, (_, i) => date(isoDay(new Date(dayToDate(from).getTime() + i * 86_400_000)), von, bis));
const only = (e: Veranstaltung, i = 0) => ({ event: e, date: e.termine[i]! });
const ids = (list: { event: Veranstaltung }[]) => list.map((o) => o.event.id);
const dates = (list: Day[]) => list.map((d) => d.day);
/** Im Text stehen Daten mit geschützten Leerzeichen. */
const plain = (text: string) => text.replaceAll('\u00a0', ' ');

const concert = event('konzert', [date(today, '20:00')]);
const market = event('markt', [date('2026-12-05', '10:00', '19:00', '2027-01-06')]);
const gallery = event('ausstellung', [date('2026-12-01', null, null, '2027-01-31')]);
/** Läuft schon seit Tagen und länger, als die zwölf gelieferten Termine reichen */
const rink = event('eislaufen', daily(today, 12, '14:00', '22:00'), { reihe: { von: '2026-12-19', bis: '2027-01-10' } });
const twice = event('krippen', [...daily(today, 9), date('2027-01-06', '14:00')], { reihe: { von: today, bis: '2026-12-31' } });
const festival = event('dorffest', [date('2026-12-25', '18:00', '23:00', '2026-12-27')]);

describe('Tagesprogramm', () => {
  it('nennt in kurzen Listen zuerst, wohin man noch rechtzeitig kommt, und davon das Nahe', () => {
    const begun = event('begonnen', [date(today, '10:00', '13:00')], { entfernung: 2 });
    const far = event('fern', [date(today, '14:00')], { entfernung: 38 });
    const near = event('nah', [date(today, '20:00')], { entfernung: 9 });
    const house = event('haus', [date(today, '21:00')]);
    const [day] = agenda([begun, far, near, house], now).days;
    expect(ids(nextUp(day!, now))).toEqual(['nah', 'haus', 'fern', 'begonnen']);
    const { ahead, begun: over } = splitBegun(day!, now);
    expect([ids(ahead), ids(over)]).toEqual([['fern', 'nah', 'haus'], ['begonnen']]);
  });

  it('trennt, was über Wochen läuft, vom Programm des Tages', () => {
    const { days } = agenda([market, rink, concert], now);
    expect(ids(days[0]!.program)).toEqual(['konzert']);
    expect(ids(days[0]!.ongoing)).toEqual(['markt', 'eislaufen']);
  });

  it('zeigt neun Tage hintereinander, auch solche ohne Eintrag', () => {
    const { calendar } = agenda([concert, festival], now);
    expect(dates(calendar)).toEqual(daily(today, 9).map((d) => d.datum));
    expect(dates(calendar.filter(isBusy))).toEqual([today, '2026-12-25', '2026-12-26', '2026-12-27']);
    expect(dates(agenda([], new Date('2026-12-31T23:59:00+01:00')).calendar)).toEqual(daily('2026-12-31', 9).map((d) => d.datum));
  });

  it('zählt auch als Eintrag, was über Wochen läuft', () => {
    const { calendar, later } = agenda([market], now);
    expect(calendar.every(isBusy)).toBe(true);
    expect(calendar.some((d) => d.program.length > 0)).toBe(false);
    expect(later).toEqual([]);
  });

  it('lässt leere Tage weg, solange die Termine der Region fehlen', () => {
    expect(dates(agenda([festival], now, false).calendar)).toEqual(['2026-12-25', '2026-12-26', '2026-12-27']);
    expect(agenda([], now, false).calendar).toEqual([]);
  });

  it('nennt den nächsten Tag mit Eintrag auch, wenn er weit weg liegt', () => {
    const far = [event('konzert', [date('2027-03-06', '20:00'), date('2027-03-07', '20:00')]), event('markt', [date('2027-03-06', '08:00')])];
    const { calendar, days, later } = agenda(far, now);
    expect(calendar.some(isBusy)).toBe(false);
    expect(ids(later)).toEqual(['markt', 'konzert']);
    expect(dates(days)).toEqual(['2027-03-06']);
    expect(ids(days[0]!.program)).toEqual(['markt', 'konzert']);
    expect(agenda([market, ...far], now).days.find((d) => d.program.length > 0)?.day).toBe('2027-03-06');
  });

  it('ordnet nach Uhrzeit; was schon läuft, steht vorne', () => {
    const { days } = agenda([event('abend', [date('2026-12-26', '19:00')]), event('morgen', [date('2026-12-26', '08:00')]), festival], now);
    expect(ids(days.find((d) => d.day === '2026-12-26')!.program)).toEqual(['dorffest', 'morgen', 'abend']);
  });

  it('zeigt neun Tage einzeln und den Rest unter „Später“, jede Veranstaltung einmal', () => {
    const weekly = event('markt-freitag', [date('2027-02-05', '08:00'), date('2027-02-12', '08:00')]);
    const { calendar, later } = agenda([...daily(today, 11).map((d) => event(`tag-${d.datum}`, [d])), weekly], now);
    expect(calendar.map((d) => ids(d.program))).toEqual(daily(today, 9).map((d) => [`tag-${d.datum}`]));
    expect(ids(later)).toEqual(['tag-2027-01-01', 'tag-2027-01-02', 'markt-freitag']);
  });

  it('nennt länger Laufendes aus mehreren Tagen nur einmal, mit dem Termin des ersten Tages', () => {
    const { calendar } = agenda([rink, festival], now);
    const list = ongoingIn(calendar.filter((d) => d.day >= '2026-12-25'));
    expect(ids(list)).toEqual(['eislaufen']);
    expect(list[0]!.date.datum).toBe('2026-12-25');
  });

  it('behält am Abend selbst, was bis nach Mitternacht dauert', () => {
    const party = event('silvester', [date('2026-12-31', '20:00', '02:00')]);
    const at = (time: string) => dates(agenda([party], new Date(time)).days);
    expect(at('2026-12-31T09:00:00+01:00')).toEqual(['2026-12-31']);
    expect(at('2026-12-31T23:30:00+01:00')).toEqual(['2026-12-31']);
    expect(at('2027-01-01T00:30:00+01:00')).toEqual([]);
  });

  it('stellt in kurzen Listen nach hinten, was schon begonnen hat oder über Wochen läuft', () => {
    const list = [market, event('morgens', [date(today, '10:00', '15:00')]), concert, event('ganztags', [date(today)])];
    const [day] = agenda(list, now).days;
    expect(ids(day!.program)).toEqual(['ganztags', 'morgens', 'konzert']);
    expect(ids(nextUp(day!, now))).toEqual(['ganztags', 'konzert', 'morgens', 'markt']);
    expect(ids(nextUp(agenda(list, new Date('2026-12-22T12:00:00+01:00')).days.find((d) => d.day === today)!, new Date('2026-12-22T12:00:00+01:00')))).toEqual(['ganztags', 'morgens', 'konzert', 'markt']);
  });

  it('weiß am Abend noch, dass heute etwas war', () => {
    const late = new Date('2026-12-23T23:30:00+01:00');
    expect(agenda([concert], late).calendar.some(isBusy)).toBe(false);
    expect(wasBusy([concert], late)).toBe(true);
    expect(wasBusy([festival], late)).toBe(false);
    expect(wasBusy([festival], new Date('2026-12-26T09:00:00+01:00'))).toBe(true);
  });
});

describe('Länger Laufendes', () => {
  it('beginnt bei mehr als einer Woche am Stück', () => {
    expect(isOngoing(only(market))).toBe(true);
    expect(isOngoing(only(rink, 5))).toBe(true);
    expect(isOngoing(only(festival))).toBe(false);
    expect(isOngoing(only(event('woche', daily(today, 7), { reihe: { von: today, bis: '2026-12-29' } })))).toBe(false);
    expect(isOngoing(only(event('wöchentlich', [date('2026-12-25'), date('2027-01-01'), date('2027-01-08')])))).toBe(false);
  });

  it('bleibt es bis zum letzten Tag, denn vergangene Tage zählen mit', () => {
    expect(isOngoing(only(event('krippen', [date(today)], { reihe: { von: '2026-12-08', bis: today } })))).toBe(true);
  });

  it('gilt nicht für das tägliche Angebot des Hauses', () => {
    expect(isOngoing(only({ ...rink, herkunft: 'haus' }))).toBe(false);
    expect(isOngoing(only(event('ausstellung', [date(today, null, null, '2027-01-31')], { herkunft: 'haus' })))).toBe(true);
  });

  it('endet mit der Reihe, nicht mit dem letzten gelieferten Termin', () => {
    expect(lastDay(only(market))).toBe('2027-01-06');
    expect(lastDay(only(rink))).toBe('2027-01-10');
    expect(lastDay(only(concert))).toBe(today);
  });

  it('gilt nicht für einen Termin nach der Reihe', () => {
    expect(isOngoing(only(twice))).toBe(true);
    expect(isOngoing(only(twice, 9))).toBe(false);
    expect(lastDay(only(twice, 9))).toBe('2027-01-06');
  });
});

describe('Adresse eines Termins', () => {
  const tour = event('0bb2b28d', [date(today, '10:00', '15:00'), date('2026-12-25', '10:00', '15:00'), date('2026-12-25', '16:00')]);

  it('führt genau zu dem gewählten Termin zurück', () => {
    expect(occurrenceId(only(tour, 1))).toBe('0bb2b28d_2026-12-25_1000');
    expect(findOccurrence([tour], '0bb2b28d_2026-12-25_1000', now)).toEqual({ item: only(tour, 1), day: '2026-12-25' });
    expect(findOccurrence([tour], '0bb2b28d_2026-12-25_1600', now)).toEqual({ item: only(tour, 2), day: '2026-12-25' });
  });

  it('behält bei Mehrtägigem den gewählten Tag', () => {
    expect(findOccurrence([market], occurrenceId(only(market), '2026-12-30'), now)?.day).toBe('2026-12-30');
  });

  it('nimmt sonst den nächsten Termin', () => {
    expect(findOccurrence([tour], '0bb2b28d', now)?.item.date).toBe(tour.termine[0]);
    expect(findOccurrence([tour], '0bb2b28d_2026-12-20_1000', now)?.item.date).toBe(tour.termine[0]);
    expect(findOccurrence([market], 'markt', now)?.day).toBe(today);
    expect(findOccurrence([concert], 'konzert', new Date('2026-12-24T08:00:00+01:00'))?.day).toBe(today);
  });

  it('findet Unbekanntes nicht', () => {
    expect(findOccurrence([tour], 'gibtsnicht', now)).toBeNull();
    expect(findOccurrence([tour], '2026-12-25', now)).toBeNull();
  });

  it('führt nach den neun Tagen zu „Später“', () => {
    expect(['spaeter', '2027-01-01', '2027-06-30'].map((id) => isLater(id, now))).toEqual([true, true, true]);
    expect([null, '2026-12-31', '2026-12-20', '0bb2b28d', '0bb2b28d_2027-01-15_1000'].map((id) => isLater(id, now))).toEqual([false, false, false, false, false]);
  });
});

describe('„Einzelheiten“ in der Leiste', () => {
  it('meint die oberste Zeile, die ganz zu sehen ist', () => {
    expect(topmost([200, 280, 360], 200)).toBe(0);
    expect(topmost([-40, 60, 199.4, 280], 200)).toBe(2);
    expect(topmost([-120, -40, 198, 280], 200)).toBe(3);
  });

  it('meint am Ende der Liste die letzte', () => {
    expect(topmost([-300, -200, -100], 200)).toBe(2);
  });
});

describe('Zeit in Worten', () => {
  const words = (item: Occurrence, day: string | null, lang: Lang, at = now) => {
    const { before, main, after } = when(item, day, lang, at);
    return plain([before, main, after].filter(Boolean).join(' '));
  };

  it('nennt im Programm die Uhrzeit, danach das Ende', () => {
    expect(words(only(concert), today, 'de')).toBe('20:00');
    expect(words(only(festival), '2026-12-25', 'de')).toBe('18:00 bis So 27.12.');
    expect(words(only(festival), '2026-12-26', 'it')).toBe('tutto il giorno fino a dom 27/12');
    expect(words(only(festival), '2026-12-27', 'en')).toBe('all day until 23:00');
  });

  it('sagt dazu, wenn etwas schon begonnen hat', () => {
    const hike = event('wanderung', [date(today, '10:00', '15:00')]);
    expect(words(only(hike), today, 'de')).toBe('seit 10:00 bis 15:00');
    expect(words(only(hike), today, 'it')).toBe('dalle 10:00 fino alle 15:00');
    expect(words(only(hike), today, 'en', new Date('2026-12-23T09:59:00+01:00'))).toBe('10:00 until 15:00');
    expect(words(only(festival), '2026-12-25', 'de', new Date('2026-12-24T20:00:00+01:00'))).toBe('18:00 bis So 27.12.');
  });

  it('nennt bei länger Laufendem den letzten Tag', () => {
    expect(words(only(market), today, 'de')).toBe('bis Mi 6.1.');
    expect(words(only(rink), today, 'en')).toBe('until Sun 10 Jan');
  });

  it('nennt unter „Später“ das Datum', () => {
    expect(words(only(concert), null, 'de')).toBe('Mi 23.12. 20:00 Uhr');
    expect(words(only(festival), null, 'en')).toBe('Fri 25 Dec until Sun 27 Dec');
  });

  it('sagt auf der Einzelseite den ganzen Zeitpunkt, bei länger Laufendem für den gewählten Tag', () => {
    expect(plain(fullWhen(only(concert), today, today, 'de'))).toBe('Heute, 23. Dezember, 20:00 Uhr');
    expect(plain(fullWhen(only(rink, 2), '2026-12-25', today, 'it'))).toBe('Venerdì 25 dicembre, dalle 14:00 alle 22:00');
    expect(plain(fullWhen(only(market), today, today, 'de'))).toBe('Heute, 23. Dezember, 10:00 bis 19:00 Uhr');
    expect(plain(fullWhen(only(gallery), '2026-12-26', today, 'en'))).toBe('Saturday 26 December');
    expect(fullWhen(only(festival), '2026-12-26', today, 'en')).toBe('Friday 25\u00a0December, 18:00 until Sunday 27\u00a0December, 23:00');
    expect(dayTitle('2026-12-24', today, 'it')).toBe('Domani, 24 dicembre');
  });
});

describe('Zeit auf dem Kalenderblatt', () => {
  it('nennt bei länger Laufendem die Stunden des Tages, nicht das Ende der Reihe', () => {
    expect(sheetTime(only(market), '2026-12-30', 'de')).toEqual({ before: '', main: '10:00', after: 'bis 19:00', clock: true });
    expect(sheetTime(only(gallery), '2026-12-30', 'de')).toBeUndefined();
  });

  it('zeigt sonst dasselbe wie die Liste', () => {
    expect(sheetTime(only(festival), '2026-12-26', 'it')).toEqual(when(only(festival), '2026-12-26', 'it', now));
  });
});

describe('Angaben', () => {
  it('nennt bei Angaben aus der Quelle deren Sprache', () => {
    const tour = event('tour', [date(today, '10:00')], { treffpunkt: 'Biathlonzentrum', preis: 'Eintritt frei' });
    expect(facts(only(tour), 'en')).toEqual([{ label: 'Meeting point', value: 'Biathlonzentrum', lang: 'de' }, { label: 'Price', value: 'Eintritt frei', lang: 'de' }]);
  });

  it('nennt weitere Termine, mit Uhrzeit nur, wenn sie abweicht', () => {
    const tour = event('tour', [date(today, '08:00', '10:00'), date(today, '14:00'), date('2026-12-27', '14:00'), date('2026-12-30', '16:00')]);
    expect(plain(otherDates(only(tour, 1), 'de', now))).toBe('So 27.12. · Mi 30.12., 16:00');
    expect(otherDates(only(concert), 'de', now)).toBe('');
  });

  it('sagt bei länger Laufendem, bis wann, und zählt nicht jeden Tag auf', () => {
    expect(facts(only(market), 'de')).toEqual([{ label: 'Läuft', value: 'bis Mittwoch, 6.\u00a0Jänner' }]);
    expect(otherDates(only(rink), 'en', now)).toBe('');
    expect(facts(only(twice), 'it')).toEqual([{ label: 'In corso', value: 'fino a giovedì 31\u00a0dicembre' }]);
    expect(plain(otherDates(only(twice), 'it', now))).toBe('mer 06/01, 14:00');
  });

  describe('bei mehr Terminen, als der Server einzeln liefert', () => {
    const more = (termineBis: string, lang: Lang, base = event('tour', [date('2027-02-10', '10:00'), date('2027-02-12', '10:00')])) =>
      plain(otherDates(only({ ...base, termineBis }), lang, now));

    it('nennt nach den Terminen den letzten Tag', () => {
      expect(more('2027-04-01', 'de')).toBe('Fr 12.2. und weitere bis 1. April');
      expect(more('2027-04-01', 'it')).toBe('ven 12/02 e altre date fino al 1° aprile');
      expect(more('2027-04-01', 'en')).toBe('Fri 12 Feb and more until 1 April');
      const tour = event('tour', [date(today, '10:00')], { termineBis: '2027-04-01' });
      expect(otherDates(only(tour), 'de', now)).toBe('bis\u00a01.\u00a0April');
    });

    it('setzt den italienischen Artikel nach dem Klang der Zahl', () => {
      expect(['2027-04-08', '2027-04-11', '2027-04-18', '2027-04-28'].map((day) => more(day, 'it').replace('ven 12/02 e altre date ', ''))).toEqual([
        'fino all’8 aprile', 'fino all’11 aprile', 'fino al 18 aprile', 'fino al 28 aprile',
      ]);
    });

    it('lässt offen, wann eine Reihe ohne Ende aufhört', () => {
      expect((['de', 'it', 'en'] as const).map((lang) => more('offen', lang))).toEqual(['Fr 12.2. und weitere', 'ven 12/02 e altre ancora', 'Fri 12 Feb and more']);
    });

    it('zählt bei länger Laufendem nur, was nach der Reihe kommt', () => {
      expect(more('2027-01-10', 'de', rink)).toBe('');
      expect(more('2027-02-20', 'de', rink)).toBe('bis 20. Februar');
    });

    it('sagt schon in der Vorschau, dass es mehrere sind', () => {
      const last = event('tour', [date('2027-02-10', '10:00')]);
      expect(hasMore(only(last))).toBe(false);
      expect(hasMore(only({ ...last, termineBis: '2027-04-01' }))).toBe(true);
      expect(hasMore(only({ ...last, termineBis: 'offen' }))).toBe(true);
      expect(hasMore(only({ ...rink, termineBis: '2027-01-10' }))).toBe(false);
    });

    it('kommt mit einem Stand zurecht, den das Gerät vor der Aktualisierung gespeichert hat', () => {
      const { termineBis: _, ...stored } = event('tour', [date('2027-02-10', '10:00'), date('2027-02-12', '10:00')]);
      const item = only(stored as Veranstaltung);
      expect(plain(otherDates(item, 'de', now))).toBe('Fr 12.2.');
      expect(hasMore(item)).toBe(true);
    });
  });

  it('sagt, wofür nichts eingetragen ist, ohne zu behaupten, dass nichts los ist', () => {
    const free = ['2026-12-24', '2026-12-26', '2026-12-28'];
    expect(plain(nothingOn(free, 'de'))).toBe('Für Do 24.12., Sa 26.12. und Mo 28.12. ist nichts eingetragen.');
    expect(plain(nothingOn(free, 'it'))).toBe('Per gio 24/12, sab 26/12 e lun 28/12 non c’è nulla in calendario.');
    expect(plain(nothingOn(free, 'en'))).toBe('Nothing is listed for Thu 24 Dec, Sat 26 Dec and Mon 28 Dec.');
    expect(plain(nothingOn(['2027-01-01'], 'it'))).toBe('Per ven 01/01 non c’è nulla in calendario.');
    expect(nothingToday(false, 'de')).toBe('Für heute ist nichts eingetragen.');
    expect(nothingToday(true, 'de')).toBe('Für heute ist nichts mehr eingetragen.');
  });

  it('sagt, wenn der Text nicht in der gewählten Sprache vorliegt', () => {
    expect(foreignText(concert, 'de')).toBeNull();
    expect(foreignText(concert, 'it')).toBe('testo in tedesco');
    expect(titleLang(concert)).toBe('de');
    expect(titleLang({ ...concert, absaetze: ['Text'] })).toBeUndefined();
  });

  it('erkennt Titel in Großbuchstaben, nicht aber Abkürzungen', () => {
    expect(isShouting('AUSSTELLUNG: BERGE IN BILDERN')).toBe(true);
    expect(isShouting('FIL-Weltcup')).toBe(false);
    expect(isShouting('IBU')).toBe(false);
  });
});
