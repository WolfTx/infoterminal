import { isoDay } from '../format';
import type { Abfahrt } from '../types';

const MINUTE = 60_000;

/** Abweichung vom Fahrplan in Minuten; eine einzelne Minute gilt als pünktlich */
export function deviation(departure: Abfahrt): number {
  return Math.abs(departure.verspaetung) < 2 ? 0 : departure.verspaetung;
}

/** Wann es losgeht. Was als pünktlich gilt, zählt nach Fahrplan: So passen Zeit, Wort und Minuten zusammen. */
function leaves(departure: Abfahrt): Date {
  return new Date(deviation(departure) === 0 ? departure.geplant : departure.erwartet);
}

export interface Board {
  /** Abfahrten, die noch zu erreichen sind, nach Tagen und in der Reihenfolge der wirklichen Abfahrt */
  days: { day: string; departures: Abfahrt[] }[];
  /** die nächste, die nicht ausfällt */
  next: Abfahrt | undefined;
  /** Heute fährt nichts mehr. Ein Nachtbus kurz nach Mitternacht zählt noch zu heute. */
  over: boolean;
}

export function board(departures: Abfahrt[], now: Date): Board {
  const ahead = departures
    .filter((d) => leaves(d).getTime() > now.getTime() - MINUTE)
    .sort((a, b) => leaves(a).getTime() - leaves(b).getTime());
  const days: Board['days'] = [];
  for (const departure of ahead) {
    const day = isoDay(leaves(departure));
    if (days.at(-1)?.day !== day) days.push({ day, departures: [] });
    days.at(-1)!.departures.push(departure);
  }
  const next = ahead.find((d) => !d.faelltAus);
  return { days, next, over: !next || (isoDay(leaves(next)) !== isoDay(now) && countdown(next, now) === null) };
}

/** Minuten bis zur Abfahrt, gezählt wie auf der Uhr ohne Sekunden; null ab einer Stunde, dann sagt die Uhrzeit mehr */
export function countdown(departure: Abfahrt, now: Date): number | null {
  const minutes = Math.max(0, Math.floor(leaves(departure).getTime() / MINUTE) - Math.floor(now.getTime() / MINUTE));
  return minutes < 60 ? minutes : null;
}
