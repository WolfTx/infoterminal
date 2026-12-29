import { LANGS, type Lang } from './types';

export const TOPICS = [
  'wetter',
  'veranstaltungen',
  'wandern',
  'radfahren',
  'sehenswertes',
  'fahrplaene',
  'guestpass',
  'verkehr',
  'haus',
  'zimmer',
  'kosmetik',
  'reiterhof',
  'fernsehen',
  'impressum',
  'datenschutz',
  'quellen',
] as const;

export type Topic = (typeof TOPICS)[number];

/** Eine Seite. Dieselbe Form am Terminal (hinter #) und auf dem Handy (Pfad). */
export interface Route {
  lang: Lang;
  /** null = Startseite */
  topic: Topic | null;
  /** Tour, Ort, Zimmer, Veranstaltung oder Abschnitt */
  id: string | null;
}

/** Eine verstümmelte Adresse wie „%E0%A4%A“ zählt als leer, statt die ganze Seite scheitern zu lassen. */
function decode(part: string): string {
  try {
    return decodeURIComponent(part);
  } catch {
    return '';
  }
}

export function parseRoute(path: string, fallback: Lang = 'de'): Route {
  const [lang, topic, id] = path.split(/[?#]/)[0]!.split('/').filter(Boolean).map(decode);
  const known = LANGS.includes(lang as Lang);
  return {
    lang: known ? (lang as Lang) : fallback,
    topic: known && TOPICS.includes(topic as Topic) ? (topic as Topic) : null,
    id: known && topic && id ? id : null,
  };
}

export function buildPath({ lang, topic, id }: Route): string {
  return `/${lang}${topic ? `/${topic}` : ''}${topic && id ? `/${encodeURIComponent(id)}` : ''}`;
}

/** Übergeordnete Seite, falls es keinen Verlauf gibt */
export function parentRoute(route: Route): Route {
  if (route.id) return { ...route, id: null };
  if (route.topic === 'zimmer') return { ...route, topic: 'haus' };
  return { lang: route.lang, topic: null, id: null };
}
