import { isOver, runsOn, type Occurrence } from '../events';
import { addDays, capital, dayMonth, dayToDate, longDate, monthName, shortDate, weekday } from '../format';
import type { Lang, Termin, Veranstaltung } from '../types';
import { hasBegun, isOngoing, lastDay } from './agenda';

/** Sätze, die am Terminal und auf dem Handy gleich lauten */
export const SHARED = {
  de: {
    begonnen: 'Hat schon begonnen', laufend: 'Läuft in diesen Tagen', spaeter: 'Später', mehr: 'Mehr dazu', veranstalter: 'Veranstalter',
    leer: 'In den nächsten Tagen ist nichts eingetragen.', leerNah: (km: number) => `Im Umkreis von ${km}\u00a0km ist in den nächsten Tagen nichts eingetragen.`, weg: 'Die Veranstaltungen lassen sich gerade nicht abrufen.',
    nurHaus: 'Die Termine der Region lassen sich gerade nicht abrufen, hier stehen nur unsere eigenen.', rezeption: 'Bitte fragen Sie an der Rezeption, was im Tal los ist.',
  },
  it: {
    begonnen: 'Già iniziati', laufend: 'In corso in questi giorni', spaeter: 'Più avanti', mehr: 'Per saperne di più', veranstalter: 'Organizzatore',
    leer: 'Per i prossimi giorni non c’è nulla in calendario.', leerNah: (km: number) => `Per i prossimi giorni non c’è nulla in calendario entro ${km}\u00a0km.`, weg: 'Al momento il calendario degli eventi non è disponibile.',
    nurHaus: 'Al momento il calendario della zona non è disponibile: qui trova solo i nostri appuntamenti.', rezeption: 'Chieda alla reception quali eventi ci sono in valle.',
  },
  en: {
    begonnen: 'Already under way', laufend: 'Ongoing events', spaeter: 'Later on', mehr: 'Find out more', veranstalter: 'Organiser',
    leer: 'Nothing is listed for the next few days.', leerNah: (km: number) => `Nothing is listed within ${km}\u00a0km for the next few days.`, weg: 'The events calendar is not available right now.',
    nurHaus: 'The region’s events are not available right now, so only our own are listed here.', rezeption: 'Please ask at reception what is on in the valley.',
  },
};

/** Tage, Zeiten und Orte in Worten. „fino a“ steht im Italienischen vor dem Wochentag; ohne ihn siehe untilDay. */
const T = {
  de: {
    heute: 'Heute', morgen: 'Morgen', tag: 'ganztägig', seit: 'seit', bis: 'bis', bisUhr: 'bis', weitere: 'und\u00a0weitere', endlos: 'und\u00a0weitere',
    von: (time: string) => `${time}\u00a0Uhr`,
    ende: (time: string) => `bis ${time}\u00a0Uhr`,
    spanne: (from: string, to: string) => `${from}\u00a0bis\u00a0${to}\u00a0Uhr`,
  },
  it: {
    heute: 'Oggi', morgen: 'Domani', tag: 'tutto il giorno', seit: 'dalle', bis: 'fino a', bisUhr: 'fino alle', weitere: 'e\u00a0altre\u00a0date', endlos: 'e\u00a0altre\u00a0ancora',
    von: (time: string) => `ore ${time}`,
    ende: (time: string) => `fino alle ${time}`,
    spanne: (from: string, to: string) => `dalle\u00a0${from} alle\u00a0${to}`,
  },
  en: {
    heute: 'Today', morgen: 'Tomorrow', tag: 'all day', seit: 'since', bis: 'until', bisUhr: 'until', weitere: 'and\u00a0more', endlos: 'and\u00a0more',
    von: (time: string) => time,
    ende: (time: string) => `until ${time}`,
    spanne: (from: string, to: string) => `${from}\u00a0to\u00a0${to}`,
  },
};

/** Sa 26.12., sab 26/12, Sat 26 Dec; mit geschützten Leerzeichen, damit ein Datum nie über zwei Zeilen läuft */
export function shortDay(day: string, lang: Lang): string {
  return shortDate(dayToDate(day), lang).replaceAll(' ', '\u00a0');
}

/** Freitag, 25. Dezember */
function longDay(day: string, lang: Lang): string {
  return longDate(dayToDate(day), lang);
}

/** bis 1. April, fino al 1° aprile, until 1 April; bleibt in einer Zeile, sonst steht das Datum allein in der letzten. */
function untilDay(day: string, lang: Lang): string {
  const date = dayMonth(dayToDate(day), lang);
  const until = lang !== 'it' ? `${T[lang].bis} ${date}` : /^(8|11)\b/.test(date) ? `fino all’${date}` : `fino al ${date}`;
  return until.replaceAll(' ', '\u00a0');
}

/** Heute, Morgen, sonst nichts */
function nearDay(day: string, today: string, lang: Lang): string | null {
  if (day === today) return T[lang].heute;
  return day === addDays(today, 1) ? T[lang].morgen : null;
}

/** Tag in Teilen, für Kalenderblatt und Tageskarten: Heute bzw. Freitag, 25, Dezember, 25.12. */
export function dayParts(day: string, today: string, lang: Lang) {
  const date = dayToDate(day);
  const [, ...short] = shortDate(date, lang).split(' ');
  return {
    name: nearDay(day, today, lang) ?? capital(weekday(date, lang)),
    number: Number(day.slice(8)),
    month: capital(monthName(date, lang)),
    short: short.join(' '),
  };
}

/** Heute, 23. Dezember · Freitag, 25. Dezember */
export function dayTitle(day: string, today: string, lang: Lang): string {
  const near = nearDay(day, today, lang);
  return near ? `${near}, ${dayMonth(dayToDate(day), lang)}` : capital(longDay(day, lang));
}

/** 10:00 bis 15:00 Uhr; null, wenn keine Uhrzeit eingetragen ist */
export function hours({ von, bis }: Termin, lang: Lang): string | null {
  const t = T[lang];
  if (von && bis) return t.spanne(von, bis);
  if (von) return t.von(von);
  return bis ? t.ende(bis) : null;
}

/** Zeitangabe einer Zeile: `main` groß, davor und danach klein. `clock`: main ist eine Uhrzeit. */
export interface When {
  before: string;
  main: string;
  after: string;
  clock: boolean;
}

/**
 * Was in der Liste vor dem Titel steht: im Tagesprogramm die Uhrzeit, mit „seit“, wenn es schon
 * begonnen hat; bei länger Laufendem das Ende, sonst (day = null oder ein späterer Tag) das Datum.
 */
export function when(item: Occurrence, day: string | null, lang: Lang, now: Date): When {
  const t = T[lang];
  const { date } = item;
  const last = lastDay(item);

  if (day === null || !runsOn(item, day)) {
    const after = last > date.datum ? `${t.bis} ${shortDay(last, lang)}` : (hours({ ...date, bis: null }, lang) ?? '');
    return { before: '', main: shortDay(date.datum, lang), after, clock: false };
  }
  if (isOngoing(item)) return { before: t.bis, main: shortDay(last, lang), after: '', clock: false };
  return { ...timeOn(date, day, lang), before: hasBegun(item, day, now) ? t.seit : '' };
}

function timeOn(date: Termin, day: string, lang: Lang): When {
  const t = T[lang];
  const start = date.datum === day ? date.von : null;
  const after = date.bisDatum && date.bisDatum > day ? `${t.bis} ${shortDay(date.bisDatum, lang)}` : date.bis ? `${t.bisUhr} ${date.bis}` : '';
  return { before: '', main: start ?? t.tag, after, clock: start !== null };
}

/** Zeit auf dem Kalenderblatt eines geöffneten Termins; bei länger Laufendem die Stunden dieses Tages, soweit bekannt */
export function sheetTime(item: Occurrence, day: string, lang: Lang): When | undefined {
  const { date } = item;
  if (!isOngoing(item)) return timeOn(date, day, lang);
  return date.von ? timeOn({ ...date, datum: day, bisDatum: null }, day, lang) : undefined;
}

/** Der ganze Zeitpunkt in einem Satz, für die Einzelseite: Freitag, 25. Dezember, 10:00 bis 15:00 Uhr */
export function fullWhen(item: Occurrence, day: string, today: string, lang: Lang): string {
  const t = T[lang];
  const { date } = item;
  const ongoing = isOngoing(item);
  if (date.bisDatum && !ongoing) {
    const from = [dayTitle(date.datum, today, lang), date.von && t.von(date.von)].filter(Boolean).join(', ');
    return [`${from} ${t.bis} ${longDay(date.bisDatum, lang)}`, date.bis && t.von(date.bis)].filter(Boolean).join(', ');
  }
  return [dayTitle(day, today, lang), hours(date, lang) ?? (ongoing ? null : t.tag)].filter(Boolean).join(', ');
}

/** Dass nichts eingetragen ist, heißt nicht, dass nichts los ist. Die Sätze behaupten es deshalb auch nicht. */
const NOTHING = {
  de: { heute: 'Für heute ist nichts eingetragen.', vorbei: 'Für heute ist nichts mehr eingetragen.', tage: (days: string) => `Für ${days} ist nichts eingetragen.` },
  it: { heute: 'Per oggi non c’è nulla in calendario.', vorbei: 'Per oggi non c’è altro in calendario.', tage: (days: string) => `Per ${days} non c’è nulla in calendario.` },
  en: { heute: 'Nothing is listed for today.', vorbei: 'Nothing more is listed for today.', tage: (days: string) => `Nothing is listed for ${days}.` },
};

/** `over`: Heute war etwas eingetragen, es ist aber vorbei. */
export function nothingToday(over: boolean, lang: Lang): string {
  return over ? NOTHING[lang].vorbei : NOTHING[lang].heute;
}

/** Für Do 24.12., Sa 26.12. und Mo 28.12. ist nichts eingetragen. */
export function nothingOn(days: string[], lang: Lang): string {
  // en-GB, weil das Amerikanische vor „and“ ein Komma setzt
  const list = new Intl.ListFormat(lang === 'en' ? 'en-GB' : lang);
  return NOTHING[lang].tage(list.format(days.map((day) => shortDay(day, lang))));
}

/** Kulturhaus, Latsch */
export function place({ ort, gemeinde }: Veranstaltung): string {
  return [ort, gemeinde].filter(Boolean).join(', ');
}

const TEXT_IN: Record<Lang, Record<Lang, string>> = {
  de: { de: 'Text auf Deutsch', it: 'Text auf Italienisch', en: 'Text auf Englisch' },
  it: { de: 'testo in tedesco', it: 'testo in italiano', en: 'testo in inglese' },
  en: { de: 'text in German', it: 'text in Italian', en: 'text in English' },
};

/** „Text auf Deutsch“, wenn die Quelle keinen in der gewählten Sprache hat */
export function foreignText({ textSprache }: Veranstaltung, lang: Lang): string | null {
  return textSprache === lang ? null : TEXT_IN[lang][textSprache];
}

/** textSprache meint den Text. Der Titel kann trotzdem übersetzt sein; sicher ist seine Sprache nur ohne Text. */
export function titleLang({ absaetze, textSprache }: Veranstaltung): Lang | undefined {
  return absaetze.length > 0 ? undefined : textSprache;
}

export const FACT = {
  de: { laeuft: 'Läuft', treffpunkt: 'Treffpunkt', anmeldung: 'Anmeldung', preis: 'Preis' },
  it: { laeuft: 'In corso', treffpunkt: 'Punto di ritrovo', anmeldung: 'Iscrizione', preis: 'Prezzo' },
  en: { laeuft: 'Runs', treffpunkt: 'Meeting point', anmeldung: 'Booking', preis: 'Price' },
};

interface Fact {
  label: string;
  value: string;
  /** gesetzt, wenn die Angabe aus der Quelle kommt; dann steht sie in deren Sprache */
  lang?: Lang;
}

/** Dauer, Treffpunkt, Anmeldung und Preis, soweit bekannt */
export function facts(item: Occurrence, lang: Lang): Fact[] {
  const { event } = item;
  const t = FACT[lang];
  return [
    { label: t.laeuft, value: isOngoing(item) && `${T[lang].bis} ${longDay(lastDay(item), lang)}` },
    { label: t.treffpunkt, value: event.treffpunkt, lang: event.textSprache },
    { label: t.anmeldung, value: event.anmeldung, lang: event.textSprache },
    { label: t.preis, value: event.preis, lang: event.textSprache },
  ].filter((fact): fact is Fact => Boolean(fact.value));
}

/** So 27.12. · Mi 30.12., 14:00 und weitere bis 1. April; die Uhrzeit nur, wenn sie abweicht. Leer, wenn es bei diesem Termin bleibt. */
export function otherDates(item: Occurrence, lang: Lang, now: Date): string {
  const t = T[lang];
  const { date } = item;
  const { termine, termineBis } = item.event;
  // Bei länger Laufendem zählt nur, was nach der Reihe kommt, nicht jeder einzelne Tag.
  const after = isOngoing(item) ? lastDay(item) : '';
  const listed = termine
    .filter((other) => other !== date && other.datum > after && !isOver(other, now))
    .map((other) => [shortDay(other.datum, lang), other.von !== date.von && other.von].filter(Boolean).join(',\u00a0'))
    .join('\u00a0· ');
  if (!termineBis || termineBis <= after) return listed;
  const more = termineBis === 'offen' ? t.endlos : [listed && t.weitere, untilDay(termineBis, lang)].join(' ');
  return `${listed} ${more}`.trim();
}

/** Manche Titel kommen ganz in Großbuchstaben. Was davon groß gehört, lässt sich nicht erraten; sie stehen deshalb nur kleiner. */
export function isShouting(title: string): boolean {
  return title === title.toUpperCase() && /\p{Lu}{4}/u.test(title);
}
