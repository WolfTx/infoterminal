import { addDays, isoDay, time } from '../format';
import type { Bahn, BahnStatus, Lang } from '../types';

/** Was für die Bahn gerade gilt */
export interface LiftState {
  closed: boolean;
  /** groß auf ihrer Seite */
  line: string;
  /** die Pause, wenn sie heute noch bevorsteht */
  pause?: string;
  /** dieselbe Aussage für die Auswahl */
  short: string;
}

const WORDS = {
  de: {
    closed: 'Geschlossen',
    runs: (end: string) => `Fährt heute laut Fahrplan bis ${end}\u00a0Uhr`,
    pause: (from: string, to: string) => `Pause von ${from} bis ${to}\u00a0Uhr`,
    until: (end: string) => `Heute bis ${end}\u00a0Uhr`,
    pausing: ', mittags Pause',
    paused: (to: string) => `Pause bis ${to}\u00a0Uhr`,
    starts: (from: string) => `Heute ab ${from}\u00a0Uhr`,
    over: 'Heute keine Fahrt mehr',
    again: (from: string) => `Heute keine Fahrt mehr, morgen ab ${from}\u00a0Uhr`,
    tomorrow: (from: string) => `Morgen ab ${from}\u00a0Uhr`,
  },
  it: {
    closed: 'Chiusa',
    runs: (end: string) => `Secondo l’orario oggi è in funzione fino alle\u00a0${end}`,
    pause: (from: string, to: string) => `Pausa dalle\u00a0${from} alle\u00a0${to}`,
    until: (end: string) => `Oggi fino alle\u00a0${end}`,
    pausing: ', pausa a mezzogiorno',
    paused: (to: string) => `Pausa fino alle\u00a0${to}`,
    starts: (from: string) => `Oggi dalle\u00a0${from}`,
    over: 'Per oggi non ci sono più corse',
    again: (from: string) => `Per oggi non ci sono più corse, domani dalle\u00a0${from}`,
    tomorrow: (from: string) => `Domani dalle\u00a0${from}`,
  },
  en: {
    closed: 'Closed',
    runs: (end: string) => `Scheduled to run until ${end} today`,
    pause: (from: string, to: string) => `Break from ${from} to ${to}`,
    until: (end: string) => `Until ${end} today`,
    pausing: ', midday break',
    paused: (to: string) => `Break until ${to}`,
    starts: (from: string) => `From ${from} today`,
    over: 'No more rides today',
    again: (from: string) => `No more rides today, starting again tomorrow at ${from}`,
    tomorrow: (from: string) => `From ${from} tomorrow`,
  },
};

const minutes = (clock: string) => Number(clock.split(':')[0]) * 60 + Number(clock.split(':')[1]);

/** Fahrzeiten eines Tages: leer, wenn die Bahn geschlossen ist, undefined, wenn kein Zeitraum den Tag nennt */
const ridesOn = (lift: Bahn, day: string) => lift.zeiten.find((z) => z.von <= day && day <= z.bis)?.fenster;

/**
 * Ob die Bahn fährt, sagt der Fahrplan aus den Inhalten. Die Quelle kennt nur die Saison: Ihr „offen“
 * stünde auch in der Mittagspause und nachts da, nur ihr „geschlossen“ geht vor. null, wenn beide schweigen.
 */
export function liftState(lift: Bahn, states: BahnStatus[] | null, lang: Lang, now: Date): LiftState | null {
  const t = WORDS[lang];
  const state = (line: string, short = line): LiftState => ({ closed: false, line, short });
  const today = isoDay(now);
  const rides = ridesOn(lift, today);
  const reportedClosed = states?.some((s) => s.id === lift.id && s.offen === false);
  if (reportedClosed || rides?.length === 0) return { ...state(t.closed), closed: true };
  if (!rides) return null;

  const minute = minutes(time(now, 'de'));
  // Die letzte Fahrt zählt mit, bis ihre Minute um ist.
  const ahead = rides.filter((r) => minutes(r.bis) >= minute);
  const [next, later] = ahead;
  if (!next) {
    const first = ridesOn(lift, addDays(today, 1))?.[0]?.von;
    return first ? state(t.again(first), t.tomorrow(first)) : state(t.over);
  }
  if (minutes(next.von) > minute) return state(ahead.length === rides.length ? t.starts(next.von) : t.paused(next.von));
  const end = ahead.at(-1)!.bis;
  if (!later) return state(t.runs(end), t.until(end));
  return { ...state(t.runs(end), t.until(end) + t.pausing), pause: t.pause(next.bis, later.von) };
}

/** Betriebszeiten, die noch gelten oder noch kommen */
export function hoursFrom(lift: Bahn, today: string): Bahn['zeiten'] {
  return lift.zeiten.filter((z) => z.bis >= today);
}
