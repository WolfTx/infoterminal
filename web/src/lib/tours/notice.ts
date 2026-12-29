import { capital, number } from '../format';
import type { Lang, LawinenStufe, Tour } from '../types';
import { elevation, levelBetween, levelWord, NO_REPORT, TREE_LINE, validUntil, type Danger } from '../weather/avalanche';
import { monthName, type RatedTour } from './tours';

/** Was man vor dem Losgehen wissen muss, in einer Zeile unter dem Namen der Tour */
export interface Notice {
  /** gefahr: Wer jetzt geht, bringt sich in Gefahr. vorsicht: Wie groß sie ist, lässt sich gerade nicht sagen. */
  tone: 'gefahr' | 'vorsicht' | 'ruhig';
  text: string;
  /** Lawinenstufe, von der die Zeile spricht; sie steht als Schild davor */
  level?: LawinenStufe['stufe'];
  /** Begründung und Rat, für den Anfang der Beschreibung */
  more: string[];
}

/** Zeichen zum Ton, im Hinweis und auf den Karten der Auswahl */
export const TONE_ICONS: Record<Notice['tone'], string> = { gefahr: 'triangle-alert', vorsicht: 'circle-alert', ruhig: 'info' };

const T = {
  de: {
    gefahr: (stufe: number, wort: string, lage: string) => `Lawinengefahr Stufe\u00a0${stufe}, ${wort}, ${lage}`,
    heuteNicht: 'Heute nicht',
    hoch: (hoehe: string) => `Die Tour führt bis auf ${hoehe}\u00a0m.`,
    zwischen: (tief: string, hoch: string) => `Die Tour liegt zwischen ${tief} und ${hoch}\u00a0m.`,
    tal: 'Lawinen können bis ins Tal reichen.',
    steil: 'Der Weg führt durch steiles Gelände.',
    wege: 'Gehen Sie nur auf geräumten oder gespurten Wegen.',
    rat: 'Fragen Sie an der Rezeption, welche Wege heute geräumt oder gespurt sind. Wo die Gefahr am größten ist, steht im Lawinenbericht.',
    gilt: (bis: string) => `Der Bericht gilt bis ${bis}.`,
    winter: (von: string, bis: string) => `Das ist eine Wintertour, geeignet von ${von} bis ${bis}.`,
    jetztNicht: (von: string, bis: string) => `Passt jetzt nicht, geeignet von ${von} bis ${bis}.`,
    lawinen: 'Dort ist jetzt mit Schnee, Eis und Lawinen zu rechnen.',
    schnee: 'Auf der Strecke ist jetzt mit Schnee und Eis zu rechnen.',
  },
  it: {
    gefahr: (stufe: number, wort: string, lage: string) => `pericolo valanghe di grado\u00a0${stufe}, ${wort}, ${lage}`,
    heuteNicht: 'Oggi no',
    hoch: (hoehe: string) => `L’itinerario sale fino a ${hoehe}\u00a0m.`,
    zwischen: (tief: string, hoch: string) => `L’itinerario si svolge tra ${tief} e ${hoch}\u00a0m.`,
    tal: 'Le valanghe possono arrivare fino al fondovalle.',
    steil: 'L’itinerario attraversa terreno ripido.',
    wege: 'Percorra solo strade sgomberate o sentieri battuti.',
    rat: 'Chieda alla reception quali percorsi oggi sono sgomberati o battuti. Il bollettino valanghe indica dove il pericolo è maggiore.',
    gilt: (bis: string) => `Il bollettino è valido fino ${bis}.`,
    winter: (von: string, bis: string) => `È un itinerario invernale. Periodo consigliato: da ${von} a ${bis}.`,
    jetztNicht: (von: string, bis: string) => `Non adatto alla stagione. Periodo consigliato: da ${von} a ${bis}.`,
    lawinen: 'In questo periodo lassù bisogna aspettarsi neve, ghiaccio e valanghe.',
    schnee: 'In questo periodo lungo il percorso bisogna aspettarsi neve e ghiaccio.',
  },
  en: {
    gefahr: (stufe: number, wort: string, lage: string) => `avalanche danger level\u00a0${stufe}, ${wort}, ${lage}`,
    heuteNicht: 'Not today',
    hoch: (hoehe: string) => `The route climbs to ${hoehe}\u00a0m.`,
    zwischen: (tief: string, hoch: string) => `The route lies between ${tief} and ${hoch}\u00a0m.`,
    tal: 'Avalanches can reach the valley floor.',
    steil: 'The route crosses steep terrain.',
    wege: 'Keep to cleared or packed paths.',
    rat: 'Ask at reception which paths have been cleared or packed today. The avalanche report shows where the danger is greatest.',
    gilt: (bis: string) => `The report is valid until ${bis}.`,
    winter: (von: string, bis: string) => `This is a winter route. Best time: ${von} to ${bis}.`,
    jetztNicht: (von: string, bis: string) => `Not suitable right now. Best time: ${von} to ${bis}.`,
    lawinen: 'Expect snow, ice and avalanche danger up there at this time of year.',
    schnee: 'Expect snow and ice along the way at this time of year.',
  },
};

/** null: Es gibt nichts zu beachten. Mehr als eine Zeile steht nie da; was sie verdrängt, kommt in die Beschreibung. */
export function notice(entry: RatedTour, danger: Danger, now: Date, lang: Lang): Notice | null {
  const { achtung } = entry.tour;
  const first = season(entry, lang) ?? avalanche(entry, danger, now, lang);
  if (!first) return achtung ? { tone: 'ruhig', text: achtung, more: [] } : null;
  return achtung ? { ...first, more: [...first.more, achtung] } : first;
}

function season({ tour, obstacle }: RatedTour, lang: Lang): Notice | null {
  const t = T[lang];
  const months = [monthName(tour.saison.von, lang), monthName(tour.saison.bis, lang)] as const;
  switch (obstacle) {
    case 'winter':
      return { tone: 'ruhig', text: t.winter(...months), more: [] };
    case 'lawinen':
      return { tone: 'gefahr', text: t.jetztNicht(...months), more: [`${t.hoch(number(tour.hoechsterPunkt, lang))} ${t.lawinen}`] };
    case 'schnee':
      return { tone: 'ruhig', text: t.jetztNicht(...months), more: [t.schnee] };
    case 'zeit':
      return { tone: 'ruhig', text: t.jetztNicht(...months), more: [] };
    default:
      return null;
  }
}

/** Bei Wintertouren immer, beim übrigen Wandern erst ab Stufe 4: Dann ist auch das Tal nicht mehr sicher. */
function avalanche({ tour, obstacle }: RatedTour, danger: Danger, now: Date, lang: Lang): Notice | null {
  const winter = tour.typ === 'winter';
  if (tour.art !== 'wandern' || (!danger && obstacle !== 'bericht')) return null;
  const t = T[lang];
  if (!danger || danger === 'unbekannt') return winter ? { tone: 'vorsicht', text: NO_REPORT[lang], more: obstacle === 'bericht' ? [t.steil] : [] } : null;
  if (!winter && danger.hoechste < 4) return null;

  const worst = danger.stufen.find(({ stufe }) => stufe === danger.hoechste)!;
  const onTour = levelBetween(danger, tour.tiefsterPunkt, tour.hoechsterPunkt);
  const say = (level: LawinenStufe) => t.gefahr(level.stufe, levelWord(level.stufe, lang), elevation(level, lang));

  if (danger.hoechste >= 4 || obstacle === 'stufe') {
    const level = danger.hoechste >= 4 || onTour?.stufe !== danger.hoechste ? worst : onTour;
    const lead = obstacle === 'stufe' ? `${t.heuteNicht}: ${say(level)}` : capital(say(level));
    return { tone: 'gefahr', level: level.stufe, text: [`${lead}.`, reason(tour, level, level === onTour, lang)].filter(Boolean).join(' '), more: [t.rat] };
  }
  if (danger.hoechste === 3) return { tone: 'ruhig', level: 3, text: `${capital(say(worst))}. ${t.wege}`, more: [t.rat] };
  const level = onTour ?? worst;
  return { tone: 'ruhig', level: level.stufe, text: `${capital(say(level))}. ${t.gilt(validUntil(danger, now, lang))}`, more: [] };
}

/** Was die Stufe mit der Tour zu tun hat. Gilt sie in allen Höhenlagen, ist das schon gesagt. */
function reason({ tiefsterPunkt, hoechsterPunkt }: Tour, { stufe, von, bis }: LawinenStufe, onTour: boolean, lang: Lang): string | null {
  const t = T[lang];
  const high = number(hoechsterPunkt, lang);
  if (stufe >= 4 && (!onTour || hoechsterPunkt < TREE_LINE)) return t.tal;
  // Auf der Tour selbst gilt weniger, darüber oder daneben aber nicht.
  if (!onTour) return t.steil;
  // Liegt die Gefahr weiter unten, erklärt der höchste Punkt allein nichts.
  if (bis !== null) return t.zwischen(number(tiefsterPunkt, lang), high);
  return von === null ? null : t.hoch(high);
}
