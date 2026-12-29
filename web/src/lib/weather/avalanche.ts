import { daysBetween, isoDay, number, shortDate, time } from '../format';
import { safe } from '../safe';
import { monthOf } from '../season';
import type { Lang, Lawinen, LawinenStufe, Wetter } from '../types';
import { stillValid } from './current';

/** In diesen Monaten rechnet man mit Schnee, und es gibt Lawinenberichte. */
export function isWinter(month: number): boolean {
  return month >= 11 || month <= 4;
}

/** Gültiger Lawinenbericht, siehe avalanches() */
export type Danger = Lawinen | 'unbekannt' | null;

/** Neue Berichte erscheinen zum Beginn ihrer Gültigkeit; so früh darf einer höchstens da sein. */
const AHEAD = 2 * 3_600_000;

/**
 * Der gültige Lawinenbericht. „unbekannt“: Es ist Winter, aber es liegt keiner vor. Dann darf
 * nirgends eine alte Stufe stehen, auch nicht ohne Netz, und ebenso wenig gar nichts: Wer keinen
 * Bericht sieht, hält das für Entwarnung. null: Im Sommer gibt es keine Berichte.
 */
export function avalanches(weather: Wetter | null, now: Date): Danger {
  const report = weather && stillValid(weather, now).lawinen;
  // Steht die höchste Stufe nirgends in der Liste, ist der Bericht unbrauchbar und läse sich wie eine Entwarnung.
  const readable = report?.stufen.some(({ stufe }) => stufe === report.hoechste);
  if (report && readable && new Date(report.gueltigVon).getTime() - now.getTime() < AHEAD) return report;
  return isWinter(monthOf(now)) ? 'unbekannt' : null;
}

/**
 * Die Lawinengefahr aus der Live-Quelle. Ein gemerkter Bericht, der noch gilt, zählt vom ersten Bild an. Dass keiner
 * vorliegt, steht dagegen erst nach dem Abruf fest; bis dahin null, sonst blitzte der Satz dazu nur kurz auf.
 */
export function avalanchesFrom(source: { data: Wetter | null; loading: boolean }, now: Date): Danger {
  const danger = safe(avalanches(null, now), () => avalanches(source.data, now));
  return source.loading && danger === 'unbekannt' ? null : danger;
}

/** Zu „unbekannt“, für alle Seiten im selben Wortlaut. Er stimmt auch, wenn nur die Verbindung fehlt. */
export const NO_REPORT: Record<Lang, string> = {
  de: 'Wir können gerade keinen gültigen Lawinenbericht zeigen. Bitte fragen Sie an der Rezeption.',
  it: 'Al momento non possiamo mostrarLe un bollettino valanghe valido. Si informi alla reception.',
  en: 'We cannot show a valid avalanche report at the moment. Please ask at reception.',
};

/** Die fünf Gefahrenstufen im Wortlaut der europäischen Lawinenwarndienste */
const LEVELS: Record<Lang, readonly string[]> = {
  de: ['gering', 'mäßig', 'erheblich', 'groß', 'sehr groß'],
  it: ['debole', 'moderato', 'marcato', 'forte', 'molto forte'],
  en: ['low', 'moderate', 'considerable', 'high', 'very high'],
};

export const levelWord = (level: LawinenStufe['stufe'], lang: Lang): string => LEVELS[lang][level - 1]!;

/** Farben der europäischen Gefahrenskala, für `background`. Sie stehen immer zusammen mit Zahl und Wort. */
const COLORS = ['#ccff66', '#ffff00', '#ff9900', '#ff0000', 'repeating-conic-gradient(#ff0000 0 25%, #171717 0 50%) 0 0 / 1.5em 1.5em'];

export const levelColor = (level: LawinenStufe['stufe']): string => COLORS[level - 1]!;

const T = {
  de: {
    ueber: 'oberhalb', unter: 'unterhalb', hoehe: (metres: string) => `von ${metres}`, wald: 'der Waldgrenze', alle: 'in allen Höhenlagen',
    nah: ['heute', 'morgen'], bis: (day: string, clock: string) => `${day}, ${clock}\u00a0Uhr`,
  },
  it: {
    ueber: 'sopra', unter: 'sotto', hoehe: (metres: string) => `i ${metres}`, wald: 'il limite del bosco', alle: 'a tutte le quote',
    nah: ['oggi', 'domani'], bis: (day: string, clock: string) => `alle\u00a0${clock} di ${day}`,
  },
  en: {
    ueber: 'above', unter: 'below', hoehe: (metres: string) => metres, wald: 'the tree line', alle: 'at all elevations',
    nah: ['today', 'tomorrow'], bis: (day: string, clock: string) => `${clock} ${day}`,
  },
};

/** Höhenlage einer Stufe in Worten: „oberhalb von 2.200 m“, „unterhalb der Waldgrenze“ */
export function elevation({ von, bis }: LawinenStufe, lang: Lang): string {
  const t = T[lang];
  const place = (limit: number | 'waldgrenze') => (limit === 'waldgrenze' ? t.wald : t.hoehe(`${number(limit, lang)}\u00a0m`));
  return [von !== null && `${t.ueber} ${place(von)}`, bis !== null && `${t.unter} ${place(bis)}`].filter(Boolean).join(', ') || t.alle;
}

/** Ende der Gültigkeit, wie es nach „gilt bis“ steht: „heute, 17:00 Uhr“, „(valido fino) alle 17:00 di oggi“ */
export function validUntil({ gueltigBis }: Lawinen, now: Date, lang: Lang): string {
  const { nah, bis } = T[lang];
  return bis(nah[daysBetween(isoDay(now), isoDay(gueltigBis))] ?? shortDate(gueltigBis, lang), time(gueltigBis, lang));
}

/** Die Berichte nennen die Waldgrenze ohne Zahl. Gerechnet wird mit 2.000 m, eher zu tief als zu hoch. */
export const TREE_LINE = 2000;
const metres = (limit: number | 'waldgrenze') => (limit === 'waldgrenze' ? TREE_LINE : limit);

/** Höchste Lage zuerst, wie am Berg: Wer keine Obergrenze hat, steht oben. */
export function byElevation(levels: LawinenStufe[]): LawinenStufe[] {
  const top = ({ bis }: LawinenStufe) => (bis === null ? Infinity : metres(bis));
  return [...levels].sort((a, b) => top(b) - top(a));
}

/**
 * Die höchste Stufe, in die man zwischen diesen Höhen kommt; eine Grenze zählt zu beiden Lagen.
 * undefined: Der Bericht bewertet dort nichts.
 */
export function levelBetween({ stufen }: Lawinen, low: number, high: number): LawinenStufe | undefined {
  return stufen
    .filter(({ von, bis }) => (von === null || high >= metres(von)) && (bis === null || low <= metres(bis)))
    .sort((a, b) => b.stufe - a.stufe)[0];
}
