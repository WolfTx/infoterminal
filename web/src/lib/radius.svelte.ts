import type { Topic } from './route';
import type { Lang } from './types';

/** Alles, was eine Entfernung vom Haus hat. null heißt: Sie ist nicht bekannt, oder es findet im Haus statt. */
interface Placed {
  entfernung: number | null;
}

/**
 * Umkreis um das Haus in Kilometern Luftlinie. Ohne Wahl gilt der weiteste: Der Gast sieht zuerst alles und
 * schränkt ein, wenn es ihm zu viel ist.
 */
class Radius {
  readonly steps: readonly number[];
  readonly widest: number;
  value: number;

  constructor(steps: readonly number[]) {
    this.steps = steps;
    this.widest = Math.max(...steps);
    this.value = $state(this.widest);
  }

  get narrowed(): boolean {
    return this.value !== this.widest;
  }

  reset(): void {
    this.value = this.widest;
  }

  /**
   * Nur was darin liegt. Was keine Entfernung hat, bleibt immer dabei, auch Unbrauchbares: Fiele es hier still
   * weg, stünde auf der Seite „nichts eingetragen“ statt einer Störung.
   */
  within<T extends Placed>(items: T[]): T[] {
    return items.filter(({ entfernung }) => !(Number(entfernung) > this.value));
  }

  /** Wie viele es bei jeder Stufe wären */
  counts(items: Placed[]): number[] {
    return this.steps.map((km) => items.filter(({ entfernung }) => entfernung === null || entfernung <= km).length);
  }
}

/** Der weiteste Wert ist derselbe wie RADIUS in server/privat/src/Source/RegionEvents.php. */
export const eventRadius = new Radius([10, 20, 30, 40]);
export const cameraRadius = new Radius([25, 50, 75, 100]);

const BY_TOPIC: Partial<Record<Topic, Radius>> = { veranstaltungen: eventRadius, wetter: cameraRadius };

/** Grundstellung für den nächsten Gast */
export function resetRadius(): void {
  eventRadius.reset();
  cameraRadius.reset();
}

export function radiusIsNarrowed(): boolean {
  return eventRadius.narrowed || cameraRadius.narrowed;
}

/** Zusatz im QR-Code, damit das Handy dieselbe Auswahl zeigt wie das Terminal; leer, solange nichts eingeschränkt ist */
export function radiusQuery(topic: Topic | null): string {
  const radius = topic && BY_TOPIC[topic];
  return radius?.narrowed ? `&umkreis=${radius.value}` : '';
}

/** Übernimmt den Umkreis aus der Adresse, wenn es ihn auf dieser Seite gibt. */
export function adoptRadius(topic: Topic | null, wanted: string | null): void {
  const radius = topic && BY_TOPIC[topic];
  if (radius?.steps.includes(Number(wanted))) radius.value = Number(wanted);
}

/** Texte zur Auswahl, am Terminal und auf dem Handy gleich */
export const RADIUS_WORDS: Record<Lang, { knapp: string; lang: string; stufe: (km: number) => string }> = {
  de: { knapp: 'Umkreis in km', lang: 'Umkreis ab Hotel, Luftlinie', stufe: (km) => `Umkreis ${km} Kilometer` },
  it: { knapp: 'Raggio in km', lang: 'Raggio dall’hotel in linea d’aria', stufe: (km) => `Raggio di ${km} chilometri` },
  en: { knapp: 'Within km', lang: 'Distance from the hotel as the crow flies', stufe: (km) => `Within ${km} kilometres` },
};
