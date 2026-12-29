import { number } from '../format';
import type { Ausstattung, Lang, Zimmer, ZimmerArt } from '../types';

const KIND_NAME: Record<Lang, Record<ZimmerArt, string>> = {
  de: { zimmer: 'Zimmer', appartement: 'Appartement', ferienhaus: 'Ferienhaus' },
  it: { zimmer: 'Camera', appartement: 'Appartamento', ferienhaus: 'Casa vacanze' },
  en: { zimmer: 'Room', appartement: 'Apartment', ferienhaus: 'Holiday home' },
};

/** Arten in der Reihenfolge der Liste am Handy */
export const KINDS: readonly ZimmerArt[] = ['zimmer', 'appartement', 'ferienhaus'];

/** Nach Nummer: Danach sucht, wer den Schlüssel in der Hand hat. */
export function byNumber(rooms: Zimmer[]): Zimmer[] {
  return rooms.toSorted((a, b) => a.nummer.localeCompare(b.nummer, 'de', { numeric: true }));
}

/** „Appartement 102“ */
export function roomLabel(room: Zimmer, lang: Lang): string {
  return `${KIND_NAME[lang][room.art]} ${room.nummer}`;
}

/** Ausstattung in der Reihenfolge, in der das Zimmer sie nennt */
export function amenitiesOf(room: Zimmer, all: Ausstattung[]): Ausstattung[] {
  return room.ausstattung.flatMap((id) => all.find((item) => item.id === id) ?? []);
}

/** Was jedes dieser Zimmer hat */
export function sharedAmenities(rooms: Zimmer[], all: Ausstattung[]): Ausstattung[] {
  return rooms.length === 0 ? [] : all.filter(({ id }) => rooms.every((room) => room.ausstattung.includes(id)));
}

/** Kennzahl eines Zimmers: groß der Wert, klein darunter, was er bedeutet */
export interface Fact {
  value: string;
  label: string;
}

const FACTS = {
  de: { person: 'Person', personen: 'Personen', groesse: 'Größe (ca.)', etwa: 'ca.', stock: 'Stock', erdgeschoss: ['EG', 'Erdgeschoss'] },
  it: { person: 'persona', personen: 'persone', groesse: 'superficie (ca.)', etwa: 'ca.', stock: 'piano', erdgeschoss: ['PT', 'piano terra'] },
  en: { person: 'person', personen: 'people', groesse: 'approx. size', etwa: 'approx.', stock: 'floor', erdgeschoss: ['G', 'ground floor'] },
} as const;

export function roomFacts({ personen, quadratmeter, stock }: Zimmer, lang: Lang): Fact[] {
  const t = FACTS[lang];
  const facts: Fact[] = [];
  if (personen) facts.push(people(personen, lang));
  if (quadratmeter) facts.push({ value: size(quadratmeter, lang), label: t.groesse });
  if (stock === 0) facts.push({ value: t.erdgeschoss[0], label: t.erdgeschoss[1] });
  else if (stock !== undefined) facts.push({ value: ordinal(stock, lang), label: t.stock });
  return facts;
}

/** Dasselbe als Zeile für Listen: „2–4 Personen · ca. 22 m²“ */
export function roomLine({ personen, quadratmeter }: Zimmer, lang: Lang): string {
  const parts: string[] = [];
  if (personen) {
    const { value, label } = people(personen, lang);
    parts.push(`${value} ${label}`);
  }
  if (quadratmeter) parts.push(`${FACTS[lang].etwa} ${size(quadratmeter, lang)}`);
  return parts.join(' · ');
}

function people({ von, bis }: NonNullable<Zimmer['personen']>, lang: Lang): Fact {
  return { value: von === bis ? `${bis}` : `${von}–${bis}`, label: bis === 1 ? FACTS[lang].person : FACTS[lang].personen };
}

function size(quadratmeter: number, lang: Lang): string {
  return `${number(quadratmeter, lang, 1)}\u00a0m²`;
}

function ordinal(value: number, lang: Lang): string {
  if (lang === 'de') return `${value}.`;
  if (lang === 'it') return `${value}º`;
  return `${value}${{ 1: 'st', 2: 'nd', 3: 'rd' }[value] ?? 'th'}`;
}
