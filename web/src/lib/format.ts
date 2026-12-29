import type { Lang } from './types';

export const TIME_ZONE = 'Europe/Rome';

/** de-IT statt de-DE: In Südtirol heißt der erste Monat Jänner. */
const LOCALES: Record<Lang, string> = { de: 'de-IT', it: 'it-IT', en: 'en-GB' };

/** Einen Formatierer anzulegen dauert weit länger, als ihn zu benutzen; auf dem Mini-PC merkt man das. */
const cache = new Map<string, Intl.DateTimeFormat>();
const numbers = new Map<string, Intl.NumberFormat>();
const isoFormat = new Intl.DateTimeFormat('sv-SE', { timeZone: TIME_ZONE });

function formatter(lang: Lang, options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat {
  const key = lang + JSON.stringify(options);
  let result = cache.get(key);
  if (!result) {
    result = new Intl.DateTimeFormat(LOCALES[lang], { timeZone: TIME_ZONE, ...options });
    cache.set(key, result);
  }
  return result;
}

/** 14:05 */
export function time(date: Date | string, lang: Lang): string {
  return formatter(lang, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date(date));
}

/** Mittwoch, 23. Dezember; Zahl und Monat bleiben in einer Zeile */
export function longDate(date: Date | string, lang: Lang): string {
  const words = formatter(lang, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(date));
  return firstInItalian(words, lang).replace(/(\d\S*) /, '$1\u00a0');
}

/** 23. Dezember */
export function dayMonth(date: Date | string, lang: Lang): string {
  return firstInItalian(formatter(lang, { day: 'numeric', month: 'long' }).format(new Date(date)), lang);
}

/** Im Italienischen heißt nur der Monatserste „1° gennaio“, das kennt Intl nicht. */
function firstInItalian(date: string, lang: Lang): string {
  return lang === 'it' ? date.replace(/(^|\s)1 /, '$11° ') : date;
}

/** Dezember */
export function monthName(date: Date | string, lang: Lang): string {
  return formatter(lang, { month: 'long' }).format(new Date(date));
}

/** Mi (ohne Punkt) */
export function shortWeekday(date: Date | string, lang: Lang): string {
  return formatter(lang, { weekday: 'short' }).format(new Date(date)).replace('.', '');
}

export function weekday(date: Date | string, lang: Lang): string {
  return formatter(lang, { weekday: 'long' }).format(new Date(date));
}

/** Mi 23.12., mer 23/12, Wed 23 Dec */
export function shortDate(date: Date | string, lang: Lang): string {
  return formatter(lang, { weekday: 'short', day: 'numeric', month: lang === 'en' ? 'short' : 'numeric' }).format(new Date(date)).replace(/\.?,/, '');
}

/** Im Italienischen sind Wochentage klein, am Anfang einer Zeile nicht. */
export function capital(text: string): string {
  return text.charAt(0).toUpperCase() + text.slice(1);
}

/** Kalendertag in Südtirol als YYYY-MM-DD */
export function isoDay(date: Date | string): string {
  return isoFormat.format(new Date(date));
}

/** Mittag des Kalendertags: sicher vor Zeitumstellung und Zeitzonenversatz */
export function dayToDate(day: string): Date {
  return new Date(`${day}T11:00:00Z`);
}

/** Der Kalendertag so viele Tage später, mit negativer Zahl früher */
export function addDays(day: string, count: number): string {
  return new Date(dayToDate(day).getTime() + count * 86_400_000).toISOString().slice(0, 10);
}

export function daysBetween(from: string, to: string): number {
  return Math.round((dayToDate(to).getTime() - dayToDate(from).getTime()) / 86_400_000);
}

export function number(value: number, lang: Lang, digits = 0): string {
  const key = lang + digits;
  let result = numbers.get(key);
  if (!result) {
    result = new Intl.NumberFormat(LOCALES[lang], { minimumFractionDigits: 0, maximumFractionDigits: digits, useGrouping: 'always' });
    numbers.set(key, result);
  }
  return result.format(value);
}

/** „77 %“, im Italienischen und Englischen ohne Abstand: „77%“ */
export function percent(value: number, lang: Lang): string {
  const key = `${lang}%`;
  let result = numbers.get(key);
  if (!result) {
    result = new Intl.NumberFormat(LOCALES[lang], { style: 'percent' });
    numbers.set(key, result);
  }
  return result.format(value / 100);
}

/** Temperatur mit echtem Minuszeichen, nie „−0“ */
export function degrees(value: number): string {
  const rounded = Math.round(value);
  return `${rounded < 0 ? '−' : ''}${Math.abs(rounded)}°`;
}

/** 2 h 30 min, 45 min, 3 h */
export function duration(minutes: number): string {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  if (hours === 0) return `${rest} min`;
  return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}
