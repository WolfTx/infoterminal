import type { Hinweis } from './types';

/** Zeitraum, in dem ein Eintrag gezeigt wird, Tage als YYYY-MM-DD, beide eingeschlossen */
interface Dated {
  gueltig?: { von?: string; bis?: string };
}

function isValid(entry: unknown, day: string): boolean {
  const { von = '', bis = '9999' } = (entry as Dated | null)?.gueltig ?? {};
  return von <= day && day <= bis;
}

/**
 * Nimmt aus allen Listen, was an diesem Tag nicht (mehr) gilt. So verschwindet eine Sperre oder
 * ein alter Fahrplan am Stichtag von selbst, auch wenn das Terminal seit Wochen läuft.
 * Hinweise mit Zeitraum liefert der Bau als { text, gueltig }; daraus wird hier wieder ein Text.
 */
export function onDay<T>(node: T, day: string): T {
  if (Array.isArray(node)) {
    return node.filter((entry) => isValid(entry, day)).map((entry) => onDay(isDatedText(entry) ? entry.text : entry, day)) as T;
  }
  if (node === null || typeof node !== 'object') return node;
  return Object.fromEntries(Object.entries(node).map(([key, value]) => [key, onDay(value, day)])) as T;
}

function isDatedText(entry: unknown): entry is { text: string } {
  return entry !== null && typeof entry === 'object' && Object.keys(entry).sort().join() === 'gueltig,text';
}

/** Der Hinweis des Hauses, solange er gilt. Der Server nimmt ihn rechtzeitig weg, aber ohne Netz bliebe der letzte Stand stehen. */
export const validNotice = (notice: Hinweis | null, now: Date): Hinweis | null => (notice && (!notice.bis || new Date(notice.bis) > now) ? notice : null);
