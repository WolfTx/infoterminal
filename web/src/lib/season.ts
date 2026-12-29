import { isoDay } from './format';

/** Monat in Südtirol, 1–12 */
export function monthOf(now: Date): number {
  return Number(isoDay(now).slice(5, 7));
}

/** Passt der Monat (1–12) zur Saison? Winterrouten gehen über den Jahreswechsel, z. B. 12 bis 3. */
export function inSeason(season: { von: number; bis: number }, month: number): boolean {
  return season.von <= season.bis ? month >= season.von && month <= season.bis : month >= season.von || month <= season.bis;
}
