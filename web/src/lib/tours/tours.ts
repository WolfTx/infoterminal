import { monthName as nameOf } from '../format';
import type { Topic } from '../route';
import { inSeason } from '../season';
import type { Lang, Tour, TourArt } from '../types';
import { isWinter, levelBetween, type Danger } from '../weather/avalanche';

export const TOPIC: Record<TourArt, Topic> = { wandern: 'wandern', rad: 'radfahren' };

export interface RatedTour {
  tour: Tour;
  /** was gerade dagegen spricht */
  obstacle: Obstacle | null;
}

export interface ListedTour extends RatedTour {
  /** dieselbe Zahl auf der Karte und in der Auswahl */
  number: number;
  /** passt heute */
  fits: boolean;
}

/** Gehört in eine andere Jahreszeit. Was nur wegen der Lawinen ausfällt, passt morgen vielleicht wieder. */
export const offSeason = ({ obstacle }: Pick<RatedTour, 'obstacle'>): boolean => obstacle !== null && obstacle !== 'stufe' && obstacle !== 'bericht' && obstacle !== 'offen';

/** Touren einer Art: zuerst, was heute passt, dann, was nur wegen der Lawinen ausfällt, sonst in der Reihenfolge des Hauses */
export function listTours(tours: Tour[], art: TourArt, month: number, danger: Danger): ListedTour[] {
  // Was noch offen ist, bleibt an seinem Platz: Meist gilt gleich ein Bericht, und die Reihe spränge.
  const rank = (entry: RatedTour) => (entry.obstacle === null || entry.obstacle === 'offen' ? 0 : offSeason(entry) ? 2 : 1);
  return tours
    .filter((tour) => tour.art === art)
    .map((tour) => ({ tour, obstacle: obstacle(tour, danger, month) }))
    .sort((a, b) => rank(a) - rank(b))
    .map((entry, i) => ({ ...entry, fits: entry.obstacle === null, number: i + 1 }));
}

/** Passt keine Tour: der Monat, in dem die nächste Saison beginnt */
export function nextStart(list: ListedTour[], month: number): number {
  return ((month + Math.min(...list.map(({ tour }) => (tour.saison.von - month + 12) % 12)) - 1) % 12) + 1;
}

export function monthName(month: number, lang: Lang): string {
  return nameOf(new Date(Date.UTC(2026, month - 1, 15)), lang);
}

/** Der Gedankenstrich soll nicht am Zeilenanfang stehen. */
const TO: Record<Lang, string> = { de: ' bis ', it: '\u00a0– ', en: ' to ' };

/** „Juni bis Oktober“, kurz genug für eine Karte. Den genauen Wortlaut hat saison.text. */
export function seasonSpan({ von, bis }: Tour['saison'], lang: Lang): string {
  return von === bis ? monthName(von, lang) : monthName(von, lang) + TO[lang] + monthName(bis, lang);
}

/**
 * „stufe“ und „bericht“: In der Jahreszeit passt sie, aber heute ist die Lawinengefahr zu groß, oder es
 * fehlt der Bericht, und niemand weiß, wie groß sie ist. „offen“: Er wird noch geholt. Dann zählt sie nicht als
 * passend, und es steht auch nichts gegen sie da.
 */
export type Obstacle = 'stufe' | 'bericht' | 'offen' | 'lawinen' | 'schnee' | 'winter' | 'zeit';

/**
 * Außerhalb der Saison spricht die Jahreszeit gegen eine Tour; hoch oben liegt auch im Mai und
 * Oktober Schnee. Radtouren führen über Straßen und Forstwege, dort hält er auf, nicht die Lawine.
 * In der Saison zählt bei Wintertouren die Lawinengefahr: ab Stufe 3, erheblich, wenn die Tour in
 * diese Höhenlage kommt, in steilem Gelände schon, wenn diese Stufe irgendwo gilt, und ab Stufe 4
 * überall, weil Lawinen dann bis ins Tal reichen können. Ohne gültigen Bericht empfiehlt das Terminal
 * nichts, was durch steiles Gelände führt. Lieber einmal zu oft „heute nicht“.
 */
export function obstacle({ art, typ, saison, tiefsterPunkt, hoechsterPunkt, steileHaenge }: Tour, danger: Danger, month: number): Obstacle | null {
  if (inSeason(saison, month)) {
    if (typ !== 'winter') return null;
    // Von Mai bis Oktober gibt es keinen Bericht, auf den man warten könnte.
    if (!danger) return steileHaenge ? (isWinter(month) ? 'offen' : 'bericht') : null;
    if (danger === 'unbekannt') return steileHaenge ? 'bericht' : null;
    const level = steileHaenge ? danger.hoechste : (levelBetween(danger, tiefsterPunkt, hoechsterPunkt)?.stufe ?? 0);
    return danger.hoechste >= 4 || level >= 3 ? 'stufe' : null;
  }
  if (typ === 'winter') return 'winter';
  if (!isWinter(month) && hoechsterPunkt < 2000) return 'zeit';
  return art === 'rad' || hoechsterPunkt < 1200 ? 'schnee' : 'lawinen';
}
