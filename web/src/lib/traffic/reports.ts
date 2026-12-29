import { dayMonth, daysBetween, dayToDate } from '../format';
import type { Lang, Notrufnummer, Verkehrsmeldung } from '../types';

export type Area = Verkehrsmeldung['gebiet'];

/**
 * Meldungen, die an diesem Tag gelten, nach Gebiet und darin das Wichtigste zuerst. Der Server
 * schickt nur Gültiges, aber ohne Netz steht hier womöglich noch der Stand von gestern.
 */
export function byArea(reports: Verkehrsmeldung[], today: string): Record<Area, Verkehrsmeldung[]> {
  const areas: Record<Area, Verkehrsmeldung[]> = { martell: [], vinschgau: [], paesse: [], weitere: [] };
  for (const report of reports) {
    if ((report.von ?? today) <= today && (report.bis ?? today) >= today) areas[report.gebiet].push(report);
  }
  for (const list of Object.values(areas)) list.sort((a, b) => rank(a) - rank(b) || b.schwere - a.schwere);
  return areas;
}

/** Ein Stau auf der Autobahn betrifft mehr Gäste als die Wintersperre in einem Seitental; Radwege stehen am Ende. */
function rank({ art, strasse }: Verkehrsmeldung): number {
  if (art === 'radweg') return 2;
  return strasse.startsWith('A22') ? 0 : 1;
}

/** „bis 13. Februar“; das Jahr steht erst dabei, wenn es mehr als ein halbes hin ist. */
export function until(day: string, today: string, lang: Lang): string {
  if (day === today) return { de: 'nur noch heute', it: 'termina oggi', en: 'ends today' }[lang];
  const date = dayMonth(dayToDate(day), lang) + (daysBetween(today, day) > 183 ? ` ${day.slice(0, 4)}` : '');
  if (lang === 'it') return /^(8|11) /.test(date) ? `fino all’${date}` : `fino al ${date}`;
  return lang === 'de' ? `bis ${date}` : `until ${date}`;
}

/** Der Notruf steht immer vorne, egal wie die Inhalte sortiert sind. */
export function emergencyFirst(numbers: Notrufnummer[]): Notrufnummer[] {
  return [...numbers].sort((a, b) => Number(b.nummer === '112') - Number(a.nummer === '112'));
}
