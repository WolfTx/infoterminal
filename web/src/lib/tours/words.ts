import { duration, number } from '../format';
import type { Lang, Tour } from '../types';
import { monthName, nextStart, offSeason, seasonSpan, type ListedTour } from './tours';

/** Wörter zu Touren, die Terminal und Handy gemeinsam haben */
export const WORDS = {
  de: {
    schwierigkeit: { leicht: 'leicht', mittel: 'mittel', schwer: 'schwer' },
    typ: { spaziergang: 'Spaziergang', wanderung: 'Wanderung', bergtour: 'Bergtour', winter: 'Wintertour', genuss: 'Radtour', rennrad: 'Rennradtour', mtb: 'Mountainbiketour' },
    runde: 'Rundtour',
    tipp: 'Tipp des Hauses',
    hinkommen: 'Hinkommen',
    einkehr: 'Einkehren',
    hinweise: 'Gut zu wissen',
    jetzt: (n: number) => (n === 0 ? 'Keine Tour passt zur Jahreszeit' : n === 1 ? 'Eine Tour passt zur Jahreszeit' : `${n} Touren passen zur Jahreszeit`),
    weitere: (n: number) => `${n === 1 ? 'Eine weitere' : `${n} weitere`} heute nicht, wegen der Lawinengefahr.`,
    keineHeute: 'Heute keine Tour, wegen der Lawinengefahr',
    heuteNicht: 'heute nicht',
    ohneBericht: (n: number) => `${n === 1 ? 'Eine weitere' : `${n} weitere`} erst nach Rückfrage, der Lawinenbericht fehlt gerade.`,
    keineOhneBericht: 'Bitte erst nachfragen, der Lawinenbericht fehlt',
    offen: 'Der Lawinenbericht wird geladen',
    nachfragen: 'erst nachfragen',
    wieder: (monat: string) => `Ab ${monat} geht es wieder los.`,
    spaeter: 'Zu einer anderen Jahreszeit',
    leer: 'Hier stehen noch keine Touren',
    fragen: 'Tipps für Ihren Ausflug bekommen Sie an der Rezeption.',
    ohneStrecke: 'Die Strecke lässt sich gerade nicht laden.',
  },
  it: {
    schwierigkeit: { leicht: 'facile', mittel: 'media', schwer: 'difficile' },
    typ: { spaziergang: 'Passeggiata', wanderung: 'Escursione', bergtour: 'Escursione in alta montagna', winter: 'Itinerario invernale', genuss: 'Giro in bici', rennrad: 'Giro in bici da corsa', mtb: 'Giro in mountain bike' },
    runde: 'percorso ad anello',
    tipp: 'Il consiglio dell’hotel',
    hinkommen: 'Come arrivare',
    einkehr: 'Dove fermarsi',
    hinweise: 'Buono a sapersi',
    jetzt: (n: number) => (n === 0 ? 'Nessun itinerario adatto alla stagione' : n === 1 ? 'Un itinerario adatto alla stagione' : `${n} itinerari adatti alla stagione`),
    weitere: (n: number) => (n === 1 ? 'Un altro oggi è sconsigliato per il pericolo di valanghe.' : `Altri ${n} oggi sono sconsigliati per il pericolo di valanghe.`),
    keineHeute: 'Oggi nessun itinerario, per il pericolo di valanghe',
    heuteNicht: 'oggi no',
    ohneBericht: (n: number) => `${n === 1 ? 'Un altro' : `Altri ${n}`} solo dopo aver chiesto alla reception: ora manca il bollettino valanghe.`,
    keineOhneBericht: 'Chieda prima di partire: manca il bollettino valanghe',
    offen: 'Caricamento del bollettino valanghe',
    nachfragen: 'prima chiedere',
    wieder: (monat: string) => `Da ${monat} si riparte.`,
    spaeter: 'In un’altra stagione',
    leer: 'Qui non ci sono ancora itinerari',
    fragen: 'Per consigli sulle gite può rivolgersi alla reception.',
    ohneStrecke: 'Al momento non è possibile caricare il percorso.',
  },
  en: {
    schwierigkeit: { leicht: 'easy', mittel: 'moderate', schwer: 'difficult' },
    typ: { spaziergang: 'Walk', wanderung: 'Hike', bergtour: 'Mountain hike', winter: 'Winter route', genuss: 'Bike ride', rennrad: 'Road cycling route', mtb: 'Mountain bike route' },
    runde: 'circular',
    tipp: 'Our tip',
    hinkommen: 'Getting there',
    einkehr: 'Food and drink',
    hinweise: 'Good to know',
    jetzt: (n: number) => (n === 0 ? 'No routes for this season' : n === 1 ? 'One route for this season' : `${n} routes for this season`),
    weitere: (n: number) => (n === 1 ? 'One more is not suitable today because of the avalanche danger.' : `${n} more are not suitable today because of the avalanche danger.`),
    keineHeute: 'No routes today because of the avalanche danger',
    heuteNicht: 'not today',
    ohneBericht: (n: number) => `Please ask at reception about ${n === 1 ? 'one more' : `${n}\u00a0more`}: there is no avalanche report right now.`,
    keineOhneBericht: 'Please ask first, there is no avalanche report',
    offen: 'Loading the avalanche report',
    nachfragen: 'ask first',
    wieder: (monat: string) => `The season starts again in ${monat}.`,
    spaeter: 'For another season',
    leer: 'There are no routes here yet',
    fragen: 'Please ask at reception for tips on where to go.',
    ohneStrecke: 'The route cannot be loaded right now.',
  },
} satisfies Record<Lang, unknown>;

/** „Wanderung, Rundtour“ */
export function tourKind({ typ, rundweg }: Tour, lang: Lang): string {
  return rundweg ? `${WORDS[lang].typ[typ]}, ${WORDS[lang].runde}` : WORDS[lang].typ[typ];
}

/** „schwer“; passt die Tour nicht, steht davor, wann sie passt: „Juli bis September · schwer“, „heute nicht · schwer“ */
export function tag(entry: ListedTour, lang: Lang): string {
  const { schwierigkeit, heuteNicht, nachfragen } = WORDS[lang];
  const difficulty = schwierigkeit[entry.tour.schwierigkeit];
  if (entry.fits || entry.obstacle === 'offen') return difficulty;
  const when = offSeason(entry) ? seasonSpan(entry.tour.saison, lang) : entry.obstacle === 'bericht' ? nachfragen : heuteNicht;
  return `${when} · ${difficulty}`;
}

/** Ton zu `tag()`, derselbe wie im Hinweis auf der Tour selbst. Die Jahreszeit allein ist keine Warnung. */
export const warning = ({ obstacle }: ListedTour): 'gefahr' | 'vorsicht' | undefined =>
  obstacle === 'stufe' ? 'gefahr' : obstacle === 'bericht' ? 'vorsicht' : undefined;

/** Überschrift der Übersicht und der Satz darunter: wie viele Touren passen, und was mit den anderen ist */
export function summary(list: ListedTour[], month: number, lang: Lang): { title: string; text: string | null } {
  const t = WORDS[lang];
  const count = (obstacle: ListedTour['obstacle']) => list.filter((entry) => entry.obstacle === obstacle).length;
  const fitting = count(null);
  // Höchstens eines von beiden ist mehr als null: Entweder liegt ein Bericht vor oder nicht.
  const [blocked, unclear] = [count('stufe'), count('bericht')];
  if (list.length === 0) return { title: t.leer, text: t.fragen };
  if (fitting > 0) return { title: t.jetzt(fitting), text: blocked > 0 ? t.weitere(blocked) : unclear > 0 ? t.ohneBericht(unclear) : null };
  if (blocked > 0) return { title: t.keineHeute, text: t.fragen };
  if (unclear > 0) return { title: t.keineOhneBericht, text: t.fragen };
  if (count('offen') > 0) return { title: t.offen, text: t.fragen };
  return { title: t.jetzt(0), text: `${t.wieder(monthName(nextStart(list, month), lang))} ${t.fragen}` };
}

/** „7,2 km“, „2 h 30 min“, „340 m ↑“. Zahl und Einheit bleiben beim Umbrechen zusammen. */
export function facts({ laengeKm, dauerMinuten, aufstieg }: Tour, lang: Lang): string[] {
  return [`${number(laengeKm, lang, 1)} km`, duration(dauerMinuten), `${number(aufstieg, lang)} m ↑`].map((fact) => fact.replaceAll(' ', '\u00a0'));
}
