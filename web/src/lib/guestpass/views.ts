import type { GuestPass, Lang } from '../types';
import { runningSeasons } from './seasons';
import { WORDS } from './words';

/** Was sich zum Guest Pass auswählen lässt: am Terminal als Karten, am Handy als Liste. Ohne laufende Saison gibt es keine Extras. */
export function passViews(pass: GuestPass, lang: Lang, now: Date) {
  const t = WORDS[lang];
  const seasons = runningSeasons(pass.saisonen, now);
  return [
    { id: null, title: t.gilt, line: t.regeln, icon: 'ticket' },
    ...(seasons.length > 0 ? [{ id: 'extras', title: t.extras, line: seasons.map((season) => season.titel).join(', '), icon: 'badge-check' }] : []),
    ...(pass.fragen.length > 0 ? [{ id: 'fragen', title: t.fragen, line: t.antworten(pass.fragen.length), icon: 'message-circle' }] : []),
  ];
}
