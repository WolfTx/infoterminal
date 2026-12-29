import type { BahnStatus, Fahrplaene, Lang } from '../types';
import { liftState } from './lift';

const NOTES = {
  de: { title: 'Hinweise zu Bus und Bahn', line: 'Letzter Bus zurück' },
  it: { title: 'Informazioni su autobus e treni', line: 'Ultimo autobus di ritorno' },
  en: { title: 'Bus and train information', line: 'Last bus back' },
};

/** Was sich unter „Fahrpläne & Bahnen“ auswählen lässt: am Terminal als Karten, am Handy als Liste */
export function transitViews(plans: Fahrplaene, states: BahnStatus[] | null, lang: Lang, now: Date) {
  const { title, line } = NOTES[lang];
  return [
    ...plans.haltestellen.map((h) => ({ id: h.id, title: h.titel, line: undefined, icon: h.art === 'bahn' ? 'train-front' : 'bus-front' })),
    ...(plans.hinweise.length > 0 ? [{ id: 'hinweise', title, line: plans.letzteBusse.length > 0 ? line : undefined, icon: 'info' }] : []),
    ...plans.bahnen.map((b) => ({ id: b.id, title: b.titel, line: liftState(b, states, lang, now)?.short, icon: 'cable-car' })),
  ];
}
