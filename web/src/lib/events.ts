import { isoDay, time } from './format';
import type { Termin, Veranstaltung } from './types';

export interface Occurrence {
  event: Veranstaltung;
  date: Termin;
}

/**
 * Ein Termin gilt als vorbei, wenn sein Ende verstrichen ist; ohne Ende zwei Stunden nach Beginn.
 * Was bis nach Mitternacht dauert, bleibt den ganzen Tag im Programm, ebenso der letzte Tag einer
 * mehrtägigen Veranstaltung ohne Ende: Ihr Beginn liegt Tage zurück und sagt darüber nichts.
 */
export function isOver(date: Termin, now: Date): boolean {
  const today = isoDay(now);
  const lastDay = date.bisDatum ?? date.datum;
  if (lastDay !== today) return lastDay < today;
  if (date.bis) return !endsAfterMidnight(date) && date.bis <= time(now, 'de');
  if (date.von && !date.bisDatum) return date.von <= time(new Date(now.getTime() - 2 * 3_600_000), 'de') && isoDay(new Date(now.getTime() - 2 * 3_600_000)) === today;
  return false;
}

/** Alle künftigen Termine einzeln, nach Tag und Uhrzeit, bei gleicher Zeit der nähere zuerst; Ganztägiges am Anfang */
export function occurrences(events: Veranstaltung[], now: Date): Occurrence[] {
  return events
    .flatMap((event) => event.termine.filter((date) => !isOver(date, now)).map((date) => ({ event, date })))
    .sort((a, b) => a.date.datum.localeCompare(b.date.datum) || (a.date.von ?? '').localeCompare(b.date.von ?? '') || (a.event.entfernung ?? 0) - (b.event.entfernung ?? 0) || a.event.titel.localeCompare(b.event.titel));
}

/** 20:00 bis 02:00: Das Ende liegt am nächsten Tag, ohne dass bisDatum gesetzt ist. */
export function endsAfterMidnight({ von, bis, bisDatum }: Termin): boolean {
  return !bisDatum && von !== null && bis !== null && bis <= von;
}

/** Läuft der Termin am angegebenen Tag (auch mitten in einer mehrtägigen Veranstaltung)? */
export function runsOn({ date }: Occurrence, day: string): boolean {
  return date.datum <= day && (date.bisDatum ?? date.datum) >= day;
}
