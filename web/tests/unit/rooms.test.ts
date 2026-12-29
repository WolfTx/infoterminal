import { describe, expect, it } from 'vitest';
import { amenitiesOf, byNumber, roomFacts, roomLabel, roomLine, sharedAmenities } from '../../src/lib/rooms/rooms';
import type { Ausstattung, Zimmer } from '../../src/lib/types';

const room = (nummer: string, rest: Partial<Zimmer> = {}): Zimmer => ({ nummer, name: 'Wild West', art: 'zimmer', kurz: '', ausstattung: [], bilder: [], stand: 'belegt', ...rest });

const AMENITIES: Ausstattung[] = ['dusche', 'wlan', 'balkon'].map((id) => ({ id, symbol: 'check', titel: id }));
const ids = (items: Ausstattung[]) => items.map(({ id }) => id);

describe('Reihenfolge', () => {
  it('ordnet nach Nummer, gleich ob Zimmer oder Appartement', () => {
    const rooms = [room('500', { art: 'ferienhaus' }), room('201', { art: 'appartement' }), room('1001'), room('104'), room('102', { art: 'appartement' })];
    expect(byNumber(rooms).map((r) => r.nummer)).toEqual(['102', '104', '201', '500', '1001']);
  });

  it('nennt die Art in jeder Sprache', () => {
    const apartment = room('102', { art: 'appartement' });
    expect(roomLabel(apartment, 'de')).toBe('Appartement 102');
    expect(roomLabel(apartment, 'it')).toBe('Appartamento 102');
    expect(roomLabel(apartment, 'en')).toBe('Apartment 102');
  });
});

describe('Ausstattung', () => {
  it('folgt der Reihenfolge des Zimmers und übergeht Unbekanntes', () => {
    expect(ids(amenitiesOf(room('104', { ausstattung: ['balkon', 'pool', 'dusche'] }), AMENITIES))).toEqual(['balkon', 'dusche']);
  });

  it('nennt als gemeinsam nur, was jedes Zimmer hat', () => {
    const rooms = [room('104', { ausstattung: ['wlan', 'dusche'] }), room('105', { ausstattung: ['balkon', 'wlan', 'dusche'] })];
    expect(ids(sharedAmenities(rooms, AMENITIES))).toEqual(['dusche', 'wlan']);
    expect(sharedAmenities([], AMENITIES)).toEqual([]);
  });
});

describe('Kennzahlen', () => {
  const values = (rest: Partial<Zimmer>, lang: 'de' | 'it' | 'en' = 'de') => roomFacts(room('104', rest), lang).map(({ value, label }) => `${value} ${label}`);

  it('nennt Personen als Spanne, Zahl oder Einzahl', () => {
    expect(values({ personen: { von: 2, bis: 4 } })).toEqual(['2–4 Personen']);
    expect(values({ personen: { von: 2, bis: 2 } }, 'it')).toEqual(['2 persone']);
    expect(values({ personen: { von: 1, bis: 1 } }, 'en')).toEqual(['1 person']);
  });

  it('nennt das Stockwerk, wie man es in der Sprache sagt', () => {
    expect(values({ stock: 0 })).toEqual(['EG Erdgeschoss']);
    expect(values({ stock: 2 })).toEqual(['2. Stock']);
    expect(values({ stock: 2 }, 'it')).toEqual(['2º piano']);
    expect(['1st', '2nd', '3rd', '4th'].map((value) => `${value} floor`)).toEqual([1, 2, 3, 4].flatMap((stock) => values({ stock }, 'en')));
  });

  it('lässt Unbekanntes weg', () => {
    expect(values({})).toEqual([]);
    expect(roomLine(room('303'), 'de')).toBe('');
  });

  it('fasst Personen und Größe für Listen zusammen', () => {
    expect(roomLine(room('104', { personen: { von: 2, bis: 4 }, quadratmeter: 22.5 }), 'de')).toBe('2–4 Personen · ca. 22,5\u00a0m²');
    expect(roomLine(room('104', { quadratmeter: 22 }), 'en')).toBe('approx. 22\u00a0m²');
  });
});
