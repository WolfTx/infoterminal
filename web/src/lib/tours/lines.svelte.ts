import { untrack } from 'svelte';
import { fetchJson } from '../fetch-json';
import type { MapLine } from '../map/model';
import type { TourLinie } from '../types';
import type { ListedTour } from './tours';

async function fetchLine(id: string): Promise<TourLinie | null> {
  try {
    return await fetchJson<TourLinie>(`/touren/${id}.json`, { cache: 'no-cache' });
  } catch (error) {
    console.warn(`Strecke ${id} nicht geladen`, error);
    return null;
  }
}

/** Strecken der Touren. Jede wird einmal geholt; was fehlschlug, versucht die nächste Seite noch einmal. */
class TourLines {
  #lines = $state.raw<Record<string, TourLinie | null>>({});

  /** undefined: lädt noch, null: nicht zu bekommen */
  get(id: string): TourLinie | null | undefined {
    return this.#lines[id];
  }

  /**
   * Alle zusammen, damit die Karte mit vielen Touren einmal erscheint und nicht mit jeder springt.
   * untrack: Aus einem $effect gerufen, liefe der sonst mit jeder geladenen Strecke von vorn.
   */
  async load(ids: string[]): Promise<void> {
    const missing = untrack(() => ids.filter((id) => !this.#lines[id]));
    if (missing.length === 0) return;
    const loaded = await Promise.all(missing.map(async (id) => [id, await fetchLine(id)] as const));
    this.#lines = { ...this.#lines, ...Object.fromEntries(loaded) };
  }
}

export const tourLines = new TourLines();

/** Strecken für die Übersichtskarte, nummeriert wie die Auswahl. Was gerade nicht passt, tritt zurück. */
export function overviewLines(list: ListedTour[]): MapLine[] {
  return list.flatMap(({ tour: { id, titel }, number, fits }) => {
    const line = tourLines.get(id);
    return line ? [{ id, points: line.punkte, label: titel, number, quiet: !fits }] : [];
  });
}
