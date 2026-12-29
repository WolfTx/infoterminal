import { isoDay } from '../format';
import type { GuestPass } from '../types';

export type Season = GuestPass['saisonen'][number];

/** Saisonen, die heute laufen; erster und letzter Tag zählen mit. Zwischen zwei Saisonen ist die Liste leer. */
export function runningSeasons(seasons: Season[], now: Date): Season[] {
  const today = isoDay(now);
  return seasons.filter((season) => season.von <= today && season.bis >= today);
}
