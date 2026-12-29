import { isoDay, number, time } from '../format';
import type { Bergwetter, Lang, Wetter, WetterJetzt } from '../types';

const HOUR = 3_600_000;

/**
 * Was vom letzten Stand jetzt noch gilt. Fällt der Server länger aus, altern die Daten: Ein
 * Messwert von heute früh ist dann nicht „jetzt“, und eine abgelaufene Lawinenstufe wäre eine
 * gefährliche Auskunft.
 */
export function stillValid(weather: Wetter, now: Date): Wetter {
  const today = isoDay(now);
  const within = (iso: string, hours: number) => now.getTime() - new Date(iso).getTime() < hours * HOUR;
  const { jetzt, tage, stunden, land, berge, lawinen } = weather;
  return {
    jetzt: jetzt && within(jetzt.gemessen, 3) ? jetzt : null,
    tage: tage.filter((day) => day.datum >= today),
    // Ein Wert beschreibt die drei Stunden bis zu seinem Zeitpunkt, der erste übrige also die laufenden.
    stunden: stunden.filter((hour) => new Date(hour.zeit) >= now),
    // Der Text trägt kein Datum. Er beschreibt den Tag der Antwort, und mit dem beginnen auch die Listen.
    land: (berge[0] ?? tage[0])?.datum === today ? land : null,
    berge: berge.filter((day) => day.datum >= today),
    // Der neue Lawinenbericht erscheint, wenn der alte abläuft. Zwei Stunden Spielraum wie am Server.
    lawinen: lawinen && within(lawinen.gueltigBis, 2) ? lawinen : null,
  };
}

/**
 * Himmel und Temperatur jetzt: gemessen, sonst aus der Vorhersage für die laufenden drei Stunden.
 * Nur der Messwert ohne Himmel ist auch eine Auskunft; ganz ohne Werte gibt es kein „jetzt“.
 */
export function current({ jetzt, stunden, tage }: Wetter) {
  const sky = stunden[0] ?? tage[0];
  const measured = jetzt?.temperatur ?? null;
  if (!sky && measured === null) return undefined;
  return { code: sky?.code, description: sky?.beschreibung ?? '', temperature: measured ?? stunden[0]?.temperatur ?? null, station: measured === null ? null : jetzt };
}

/** „Hintermartell, 1.720 m“. Die Station liegt weit über Haus und Dorf; ohne die Höhe passte der Messwert nicht zur Vorhersage daneben. */
export function measuredAt({ station, hoehe }: WetterJetzt, lang: Lang): string {
  return `${station}, ${number(hoehe, lang)}\u00a0m`;
}

/** Beschreibung mitten im Satz: „−1°, heiter“. Nebel bleibt groß, er ist ein Hauptwort. */
export function inSentence(description: string): string {
  return /^(Nebel|Hochnebel)$/.test(description) ? description : description.charAt(0).toLowerCase() + description.slice(1);
}

/** Mond statt Sonne im Wettersymbol. Ohne Sonnenzeiten gilt 7 bis 19 Uhr als Tag. */
export function isNight(moment: Date | string, mountains: Bergwetter[]): boolean {
  const clock = time(moment, 'de');
  return clock < (mountains[0]?.sonnenaufgang ?? '07:00') || clock >= (mountains[0]?.sonnenuntergang ?? '19:00');
}
