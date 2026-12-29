import { dayMonth, dayToDate, monthName, number } from '../format';
import type { SymbolName } from '../icons/registry';
import { houseMarker, type MapMarker } from '../map/model';
import { monthName as monthOfYear, obstacle, offSeason, type RatedTour } from '../tours/tours';
import type { HausKontakt, Lang, Ort, OrtArt, Tour, Zeitangabe } from '../types';

/** Symbol für Orte ohne Foto */
export const ICON: Record<OrtArt, SymbolName> = {
  natur: 'trees',
  kirche: 'church',
  burg: 'castle',
  museum: 'landmark',
  hof: 'leaf',
  sport: 'trophy',
  ort: 'house',
  aussicht: 'binoculars',
};

type VisitField = 'anreise' | 'oeffnung' | 'eintritt' | 'hinweise' | 'telefon';

const WORDS: Record<Lang, Record<VisitField, string>> = {
  de: { anreise: 'Vom Hotel aus', oeffnung: 'Öffnungszeiten', eintritt: 'Eintritt', hinweise: 'Gut zu wissen', telefon: 'Telefon' },
  it: { anreise: 'Dall’hotel', oeffnung: 'Orari di apertura', eintritt: 'Ingresso', hinweise: 'Buono a sapersi', telefon: 'Telefono' },
  en: { anreise: 'From the hotel', oeffnung: 'Opening times', eintritt: 'Admission', hinweise: 'Good to know', telefon: 'Phone' },
};

/** Was man für den Besuch wissen muss, mit Überschrift; Unbekanntes fehlt. Über der Telefonnummer steht, wer abhebt. */
export function visitInfo({ anreise, oeffnung, eintritt, hinweise, kontakt }: Ort, fields: readonly VisitField[], lang: Lang): Zeitangabe[] {
  const texts = { anreise, oeffnung, eintritt, hinweise: hinweise.join(' '), telefon: kontakt?.telefon };
  const titles = { ...WORDS[lang], ...(kontakt?.name && { telefon: kontakt.name }) };
  return fields.flatMap((field) => (texts[field] ? [{ was: titles[field], wann: texts[field] }] : []));
}

const AWAY: Record<Lang, (km: string) => string> = {
  de: (km) => `${km}\u00a0km vom Hotel`,
  it: (km) => `a ${km}\u00a0km dall’hotel`,
  en: (km) => `${km}\u00a0km from the hotel`,
};

/** „2,2 km vom Hotel“ */
export function distance({ entfernungKm }: Ort, lang: Lang): string | undefined {
  return entfernungKm === undefined ? undefined : AWAY[lang](number(entfernungKm, lang, 1));
}

export interface ListedPlace {
  place: Ort;
  /** dieselbe Zahl auf der Karte und in der Auswahl */
  number: number;
  /** ist offen und passt zur Jahreszeit */
  fits: boolean;
  /** nächster Tag, an dem der Ort wieder öffnet (JJJJ-MM-TT); null, solange er offen ist */
  reopens: string | null;
  /** Tour, auf der man den Ort erkundet, und ob die Jahreszeit dagegen spricht. Der Lawinenbericht des Tages steht erst bei der Tour. */
  way: RatedTour | null;
}

/**
 * Zuerst, was an diesem Tag offen ist und zur Jahreszeit passt; in beiden Gruppen bleibt die Reihenfolge
 * der Inhalte, das Nächste zuerst. Erkundet man einen Ort auf einer Tour, passt er, wenn sie passt.
 */
export function listPlaces(places: Ort[], tours: Tour[], today: string): ListedPlace[] {
  const month = Number(today.slice(5, 7));
  return places
    .map((place) => {
      const reopens = reopening(place, today);
      const tour = tours.find(({ id }) => id === place.tour);
      const way = tour ? { tour, obstacle: obstacle(tour, null, month) } : null;
      return { place, reopens, way, fits: reopens === null && !(way && offSeason(way)) };
    })
    .sort((a, b) => Number(b.fits) - Number(a.fits))
    .map((entry, i) => ({ ...entry, number: i + 1 }));
}

function reopening({ offen }: Ort, today: string): string | null {
  const day = today.slice(5);
  if (!offen || offen.some(({ von, bis }) => (von <= bis ? von <= day && day <= bis : von <= day || day <= bis))) return null;
  const starts = offen.map(({ von }) => von).sort();
  const next = starts.find((start) => start > day);
  const year = Number(today.slice(0, 4));
  return next ? `${year}-${next}` : `${year + 1}-${starts[0]}`;
}

/** „Wieder ab April“, wenn der Ort am Monatsersten öffnet, sonst „Wieder ab 2. Jänner“ */
export function again(reopens: string, lang: Lang): string {
  const wholeMonth = reopens.endsWith('-01');
  const date = (wholeMonth ? monthName : dayMonth)(dayToDate(reopens), lang);
  if (lang === 'it') return `Di nuovo ${wholeMonth ? 'da ' : /^(8|11) /.test(date) ? 'dall’' : 'dal '}${date}`;
  if (lang === 'en') return `Back ${wholeMonth ? 'in' : 'on'} ${date}`;
  return `Wieder ab ${date}`;
}

const SUITS: Record<Lang, (month: string) => string> = {
  de: (month) => `Geeignet ab ${month}`,
  it: (month) => `Consigliato da ${month}`,
  en: (month) => `Best from ${month}`,
};

/** Wann ein Ort passt, der heute nicht passt. „Wieder ab“ heißt es nur, wo geschlossen ist, sonst „Geeignet ab Juni“. */
export function later({ fits, reopens, way }: ListedPlace, lang: Lang): string | undefined {
  if (reopens) return again(reopens, lang);
  return fits || !way ? undefined : SUITS[lang](monthOfYear(way.tour.saison.von, lang));
}

/** Alle Orte mit derselben Nummer wie in der Auswahl, dazu das Haus. Was gerade nicht passt, tritt zurück. */
export function overviewMarkers(list: ListedPlace[], house: HausKontakt): MapMarker[] {
  return [...list.map(({ place: { id, lat, lon, titel }, number, fits }): MapMarker => ({ id, lat, lon, kind: 'ort', label: titel, number, selected: fits })), houseMarker(house)];
}

/** Ein Ort und das Haus */
export function wayMarkers({ id, lat, lon, titel }: Ort, house: HausKontakt): MapMarker[] {
  return [houseMarker(house), { id, lat, lon, kind: 'ort', label: titel }];
}
