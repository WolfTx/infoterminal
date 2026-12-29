import { agenda } from '../../lib/events/agenda';
import { shortDay } from '../../lib/events/words';
import { addDays, degrees, isoDay, shortDate, time } from '../../lib/format';
import { monthOf } from '../../lib/season';
import { listTours, monthName, nextStart, offSeason } from '../../lib/tours/tours';
import { byArea } from '../../lib/traffic/reports';
import type { BahnStatus, Lang, Live, Tour, TourArt, Veranstaltung, Verkehrsmeldung, Wetter } from '../../lib/types';
import type { Danger } from '../../lib/weather/avalanche';

/** Zeilen der Kacheln, die sich nach dem Tag richten. Gibt es nichts zu sagen, kommt undefined, und auf der Kachel bleibt, was dort immer steht. */
const T = {
  de: {
    lawinen: (n: number) => `Lawinengefahr: Stufe\u00a0${n}`,
    ohneBericht: 'Derzeit kein Lawinenbericht',
    wetterMorgen: (min: string, max: string) => `Morgen ${min} bis ${max}`,
    heute: (n: number) => (n === 1 ? 'Heute ein Termin' : `Heute ${n} Termine`),
    morgen: (n: number) => (n === 1 ? 'Morgen ein Termin' : `Morgen ${n} Termine`),
    naechster: (tag: string) => `Nächster Termin: ${tag}`,
    touren: (n: number) => (n === 1 ? 'Eine Tour im Tal und im Vinschgau' : `${n} Touren im Tal und im Vinschgau`),
    passend: (n: number) => (n === 1 ? 'Eine Tour passt zur Jahreszeit' : `${n} Touren passen zur Jahreszeit`),
    keineHeute: 'Heute keine Tour: Lawinengefahr',
    wieder: (monat: string) => `Wieder ab ${monat}`,
    bahnZu: 'Seilbahn St. Martin geschlossen',
    gesperrt: (strasse: string) => `Gesperrt: ${strasse}`,
    behinderung: {
      martell: (n: number) => (n === 1 ? 'Eine Behinderung im Martelltal' : `${n} Behinderungen im Martelltal`),
      vinschgau: (n: number) => (n === 1 ? 'Eine Behinderung im Vinschgau' : `${n} Behinderungen im Vinschgau`),
    },
    frei: 'Martelltal ohne Behinderung',
    alt: { gesperrt: 'Straße gesperrt', behinderung: (n: number) => (n === 1 ? 'Eine Behinderung' : `${n} Behinderungen`), um: (uhr: string) => `Stand ${uhr}`, vom: (tag: string) => `Stand ${tag}` },
  },
  it: {
    lawinen: (n: number) => `Pericolo valanghe: grado\u00a0${n}`,
    ohneBericht: 'Bollettino valanghe non disponibile',
    wetterMorgen: (min: string, max: string) => `Domani da ${min} a ${max}`,
    heute: (n: number) => (n === 1 ? 'Oggi un evento' : `Oggi ${n} eventi`),
    morgen: (n: number) => (n === 1 ? 'Domani un evento' : `Domani ${n} eventi`),
    naechster: (tag: string) => `Prossimo evento: ${tag}`,
    touren: (n: number) => (n === 1 ? 'Un itinerario in valle e dintorni' : `${n} itinerari in valle e dintorni`),
    passend: (n: number) => (n === 1 ? 'Un itinerario adatto alla stagione' : `${n} itinerari adatti alla stagione`),
    keineHeute: 'Oggi nessuno: pericolo valanghe',
    wieder: (monat: string) => `Da ${monat} si riparte`,
    bahnZu: 'Funivia San Martino chiusa',
    gesperrt: (strasse: string) => `Chiusa: ${strasse}`,
    behinderung: {
      martell: (n: number) => `Disagi in Val Martello: ${n}`,
      vinschgau: (n: number) => `Disagi in Val Venosta: ${n}`,
    },
    frei: 'Val Martello senza disagi',
    alt: { gesperrt: 'Strada chiusa', behinderung: (n: number) => `Disagi: ${n}`, um: (uhr: string) => `dati delle ${uhr}`, vom: (tag: string) => `dati del ${tag}` },
  },
  en: {
    lawinen: (n: number) => `Avalanche danger: level\u00a0${n}`,
    ohneBericht: 'No avalanche report right now',
    wetterMorgen: (min: string, max: string) => `Tomorrow ${min} to ${max}`,
    heute: (n: number) => (n === 1 ? 'One event today' : `${n} events today`),
    morgen: (n: number) => (n === 1 ? 'One event tomorrow' : `${n} events tomorrow`),
    naechster: (tag: string) => `Next event: ${tag}`,
    touren: (n: number) => (n === 1 ? 'One route in and around the valley' : `${n} routes in and around the valley`),
    passend: (n: number) => (n === 1 ? 'One route for this season' : `${n} routes for this season`),
    keineHeute: 'None today: avalanche danger',
    wieder: (monat: string) => `Starts again in ${monat}`,
    bahnZu: 'St. Martin cable car closed',
    gesperrt: (strasse: string) => `Closed: ${strasse}`,
    behinderung: {
      martell: (n: number) => (n === 1 ? 'One disruption in Martell' : `${n} disruptions in Martell`),
      vinschgau: (n: number) => (n === 1 ? 'One disruption in Vinschgau' : `${n} disruptions in Vinschgau`),
    },
    frei: 'No disruptions in Martell',
    alt: { gesperrt: 'Road closed', behinderung: (n: number) => (n === 1 ? 'One disruption' : `${n} disruptions`), um: (uhr: string) => `as\u00a0of ${uhr}`, vom: (tag: string) => `as\u00a0of ${tag}` },
  },
};

/** Die Lawinengefahr geht vor, auch wenn der Bericht fehlt: Vom Wetter von morgen läse man sonst ab, es sei alles in Ordnung. */
export function weatherLine(weather: Wetter | null, danger: Danger, now: Date, lang: Lang): string | undefined {
  if (!weather) return undefined;
  if (danger) return danger === 'unbekannt' ? T[lang].ohneBericht : T[lang].lawinen(danger.hoechste);
  const tomorrow = addDays(isoDay(now), 1);
  const day = weather.tage.find(({ datum }) => datum === tomorrow);
  return day && T[lang].wetterMorgen(degrees(day.min), degrees(day.max));
}

export function eventLine(events: Veranstaltung[], now: Date, lang: Lang): string | undefined {
  const today = isoDay(now);
  const next = agenda(events, now).days.find(({ program }) => program.length > 0);
  if (!next) return undefined;
  if (next.day === today) return T[lang].heute(next.program.length);
  return next.day === addDays(today, 1) ? T[lang].morgen(next.program.length) : T[lang].naechster(shortDay(next.day, lang));
}

/** Verspricht nicht mehr, als die Seite dahinter hält: Dort steht zuerst, was zur Jahreszeit passt. */
export function tourLine(tours: Tour[], art: TourArt, danger: Danger, now: Date, lang: Lang): string | undefined {
  const month = monthOf(now);
  const list = listTours(tours, art, month, danger);
  if (list.length === 0) return undefined;
  const fitting = list.filter(({ fits }) => fits).length;
  if (fitting === 0) {
    if (list.some(({ obstacle }) => obstacle === 'stufe')) return T[lang].keineHeute;
    if (list.some(({ obstacle }) => obstacle === 'offen')) return undefined;
    return list.every(offSeason) ? T[lang].wieder(monthName(nextStart(list, month), lang)) : T[lang].ohneBericht;
  }
  return fitting === list.length ? T[lang].touren(fitting) : T[lang].passend(fitting);
}

/**
 * Die Seilbahn fährt das ganze Jahr, dass sie steht, ist eine Nachricht. Der Sessellift steht jeden Winter.
 * Ein alter Stand ist keine: Bis der Server wieder antwortet, fährt sie vielleicht längst.
 */
export function liftLine(states: BahnStatus[], stale: boolean, lang: Lang): string | undefined {
  return !stale && states.find(({ id }) => id === 'st-martin')?.offen === false ? T[lang].bahnZu : undefined;
}

/**
 * Das Wichtigste aus derselben Reihenfolge wie auf der Seite dahinter: zuerst das Martelltal, darin
 * Sperren vor Behinderungen. Radwege stehen nur dort. Ist der Stand alt, steht dabei, von wann er
 * ist; wo es klemmt, hat daneben keinen Platz mehr. Zur Entwarnung taugt er nicht.
 */
export function trafficLine({ daten, stand }: Live<Verkehrsmeldung[]>, stale: boolean, now: Date, lang: Lang): { text: string; closed: boolean } | undefined {
  if (!daten) return undefined;
  const t = T[lang];
  const since = stale && stand && (isoDay(stand) === isoDay(now) ? t.alt.um(time(stand, lang)) : t.alt.vom(shortDate(stand, lang)));
  const line = (usual: string, short: string, closed: boolean) => ({ text: since ? `${short}, ${since}` : usual, closed });
  const areas = byArea(daten, isoDay(now));
  for (const area of ['martell', 'vinschgau'] as const) {
    const roads = areas[area].filter(({ art }) => art !== 'radweg');
    const closed = roads.find(({ schwere }) => schwere === 3);
    if (closed) return line(t.gesperrt(closed.strasse), t.alt.gesperrt, true);
    const slowed = roads.filter(({ schwere }) => schwere === 2).length;
    if (slowed > 0) return line(t.behinderung[area](slowed), t.alt.behinderung(slowed), false);
  }
  return stale ? undefined : { text: t.frei, closed: false };
}
