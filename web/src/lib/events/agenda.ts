import { isOver, occurrences, runsOn, type Occurrence } from '../events';
import { addDays, daysBetween, isoDay, time } from '../format';
import type { Veranstaltung } from '../types';

/** So viele Tage zeigt das Programm einzeln; mit „Später“ füllen sie den Boden des Terminals genau. */
const DAYS = 9;

/** Adresse der Vorschau: /veranstaltungen/spaeter */
export const LATER = 'spaeter';

export interface Day {
  /** YYYY-MM-DD */
  day: string;
  /** Tagesprogramm nach Uhrzeit, Ganztägiges zuerst */
  program: Occurrence[];
  /** Märkte und Ausstellungen, die an diesem Tag auch laufen */
  ongoing: Occurrence[];
}

export interface Agenda {
  /** die nächsten neun Tage, auch solche ohne Eintrag */
  calendar: Day[];
  /** was in diesen neun Tagen nicht vorkommt, jede Veranstaltung einmal mit ihrem ersten Termin */
  later: Occurrence[];
  /** nur Tage mit Eintrag, auch über die neun hinaus: Startseite und Ruhezustand nennen den nächsten, wie weit er auch weg ist. */
  days: Day[];
}

/**
 * Trennt das Tagesprogramm von dem, was über Wochen läuft. Sonst stünde eine Ausstellung einen
 * Monat lang jeden Tag über dem Konzert, das es nur heute gibt.
 *
 * `complete` ist falsch, solange die Termine der Region fehlen. Dass an einem Tag nichts eingetragen
 * ist, lässt sich dann nicht sagen; solche Tage kommen im Kalender nicht vor.
 */
export function agenda(events: Veranstaltung[], now: Date, complete = true): Agenda {
  const all = occurrences(events, now);
  const on = (day: string): Day => {
    const running = all.filter((o) => runsOn(o, day));
    return {
      day,
      program: running.filter((o) => !isOngoing(o)).sort((a, b) => startOn(a, day).localeCompare(startOn(b, day))),
      ongoing: running.filter(isOngoing),
    };
  };
  const calendar = Array.from({ length: DAYS }, (_, i) => on(addDays(isoDay(now), i)));
  const busy = calendar.filter(isBusy);
  const shown = new Set(busy.flatMap((d) => [...d.program, ...d.ongoing]).map((o) => o.event.id));
  const later = once(all.filter((o) => !shown.has(o.event.id)));
  const ahead = [...new Set(later.map(({ date }) => date.datum))];
  return { calendar: complete ? calendar : busy, later, days: [...busy, ...ahead.map(on)] };
}

/** Ist an diesem Tag etwas eingetragen? */
export function isBusy({ program, ongoing }: Day): boolean {
  return program.length + ongoing.length > 0;
}

/** War heute etwas eingetragen, auch wenn es schon vorbei ist? Der Server liefert die Termine des Tages bis Mitternacht. */
export function wasBusy(events: Veranstaltung[], now: Date): boolean {
  return events.some((event) => event.termine.some((date) => runsOn({ event, date }, isoDay(now))));
}

/** Führt die Adresse zu „Später“? Das gilt auch für einen Tag, den das Programm noch nicht einzeln zeigt. */
export function isLater(id: string | null, now: Date): boolean {
  return id === LATER || (id !== null && isDay(id) && daysBetween(isoDay(now), id) >= DAYS);
}

/** Ist der letzte Teil der Adresse ein Tag, z. B. 2026-12-25? */
export function isDay(id: string): boolean {
  return /^\d{4}-\d\d-\d\d$/.test(id);
}

/** Länger Laufendes aus mehreren Tagen, jede Veranstaltung einmal */
export function ongoingIn(days: Day[]): Occurrence[] {
  return once(days.flatMap((d) => d.ongoing));
}

/** Beginn an diesem Tag; leer, wenn der Termin schon früher begonnen hat oder den ganzen Tag dauert */
export function startOn({ date }: Occurrence, day: string): string {
  return date.datum === day ? (date.von ?? '') : '';
}

/** Hat der Termin an diesem Tag schon begonnen? Ohne Uhrzeit lässt sich das nicht sagen. */
export function hasBegun(item: Occurrence, day: string, now: Date): boolean {
  const start = startOn(item, day);
  return start !== '' && day === isoDay(now) && start <= time(now, 'de');
}

/** Trennt das Programm eines Tages in das, wohin man noch rechtzeitig kommt, und das, was schon begonnen hat. */
export function splitBegun({ day, program }: Day, now: Date): { ahead: Occurrence[]; begun: Occurrence[] } {
  const begun = program.filter((item) => hasBegun(item, day, now));
  return { ahead: program.filter((item) => !begun.includes(item)), begun };
}

/** So nah (Kilometer Luftlinie) heißt es „im Tal und in der Umgebung“; in kurzen Listen geht es vor. */
const NEARBY = 15;

/**
 * Für kurze Listen: zuerst, wohin man noch rechtzeitig kommt, dann, was schon begonnen hat oder über Wochen
 * läuft, jeweils die nähere Umgebung vor dem, was weiter weg ist.
 */
export function nextUp(day: Day, now: Date): Occurrence[] {
  const { ahead, begun } = splitBegun(day, now);
  const isNear = ({ event }: Occurrence) => (event.entfernung ?? 0) <= NEARBY;
  return [ahead, begun, day.ongoing].flatMap((part) => [...part.filter(isNear), ...part.filter((item) => !isNear(item))]);
}

/**
 * Länger als eine Woche am Stück: durchgehend eingetragen oder als Reihe einzelner Tage, die
 * Quelle kennt beides. Was das Haus täglich anbietet, bleibt im Programm; dorthin geht man zu
 * einer bestimmten Uhrzeit.
 */
export function isOngoing(item: Occurrence): boolean {
  if (item.event.herkunft === 'haus' && !item.date.bisDatum) return false;
  const { von, bis } = span(item);
  return daysBetween(von, bis) >= 7;
}

/** Letzter Tag am Stück */
export function lastDay(item: Occurrence): string {
  return span(item).bis;
}

/** Gibt es nach diesem Termin bzw. dieser Reihe noch weitere? */
export function hasMore(item: Occurrence): boolean {
  const { termine, termineBis } = item.event;
  return [...termine.map((date) => date.datum), termineBis ?? ''].some((day) => day > lastDay(item));
}

/** Die Tage am Stück, zu denen der Termin gehört. Die Reihe gilt nur um den nächsten Termin, spätere stehen für sich. */
function span({ event: { reihe }, date }: Occurrence): { von: string; bis: string } {
  const last = date.bisDatum ?? date.datum;
  return reihe && reihe.von <= date.datum && reihe.bis >= last ? reihe : { von: date.datum, bis: last };
}

function once(list: Occurrence[]): Occurrence[] {
  const seen = new Set<string>();
  return list.filter(({ event }) => !seen.has(event.id) && seen.add(event.id));
}

/**
 * Letzter Teil der Adresse: Kennung, Tag und Beginn, z. B. 0bb2b28d_2026-12-25_1000. So öffnet
 * das Handy nach dem Scannen genau den Termin, den der Gast am Terminal vor sich hat.
 */
export function occurrenceId({ event, date }: Occurrence, day = date.datum): string {
  return [event.id, day, digits(date.von)].filter(Boolean).join('_');
}

/** Die Kennung allein genügt auch. Dann, und wenn der Tag vorbei ist, gilt der nächste Termin. */
export function findOccurrence(events: Veranstaltung[], id: string, now: Date): { item: Occurrence; day: string } | null {
  const [key, day, start] = id.split('_');
  const event = events.find((e) => e.id === key);
  if (!event) return null;
  if (day) {
    const thatDay = event.termine.filter((date) => runsOn({ event, date }, day));
    const date = thatDay.find((d) => digits(d.von) === start) ?? thatDay[0];
    if (date) return { item: { event, date }, day };
  }
  const date = event.termine.find((d) => !isOver(d, now)) ?? event.termine[0];
  if (!date) return null;
  const today = isoDay(now);
  return { item: { event, date }, day: runsOn({ event, date }, today) ? today : date.datum };
}

function digits(time: string | null): string | undefined {
  return time?.replace(':', '');
}
