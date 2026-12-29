import { HOUSE } from '../lib/house';
import type { Topic } from '../lib/route';
import { TOPIC_INFO } from '../lib/topics';
import type { Lang } from '../lib/types';

/**
 * Titel des Fensters: Überschrift der Seite, Thema, Hotel. Daran erkennt der Gast sie unter seinen
 * Tabs, im Verlauf, als Lesezeichen und in dem Link, den er weiterschickt.
 */
export function windowTitle(heading: string, topic: Topic | null, lang: Lang): string {
  if (!topic) return HOUSE;
  // Geschützte Zeichen und Trennstellen regeln nur den Umbruch auf der Seite.
  const plain = (text: string) => text.replaceAll('\u00ad', '').replaceAll('\u2011', '-').replaceAll('\u00a0', ' ');
  return [...new Set([plain(heading), plain(TOPIC_INFO[topic].title[lang]), HOUSE])].join(' · ');
}
