import type { SymbolName } from './icons/registry';
import type { Topic } from './route';
import type { Lang } from './types';

/** Themengruppe: bestimmt nur die Begleitfarbe */
export type Group = 'draussen' | 'unterwegs' | 'haus';

export interface TopicInfo {
  icon: SymbolName;
  group: Group;
  title: Record<Lang, string>;
}

export const TOPIC_INFO: Record<Topic, TopicInfo> = {
  wetter: { icon: 'cloud-sun', group: 'draussen', title: { de: 'Wetter & Webcam', it: 'Meteo e webcam', en: 'Weather & webcam' } },
  veranstaltungen: { icon: 'calendar-days', group: 'haus', title: { de: 'Veranstaltungen', it: 'Eventi', en: 'Events' } },
  wandern: { icon: 'mountain', group: 'draussen', title: { de: 'Wandern', it: 'Escursioni', en: 'Hiking' } },
  radfahren: { icon: 'bike', group: 'draussen', title: { de: 'Radfahren', it: 'In bicicletta', en: 'Cycling' } },
  sehenswertes: { icon: 'binoculars', group: 'draussen', title: { de: 'Sehenswertes', it: 'Da vedere', en: 'Places to see' } },
  fahrplaene: { icon: 'bus-front', group: 'unterwegs', title: { de: 'Fahrpläne & Bahnen', it: 'Orari e funivie', en: 'Buses, trains & lifts' } },
  guestpass: { icon: 'ticket', group: 'unterwegs', title: { de: 'Guest Pass', it: 'Guest Pass', en: 'Guest Pass' } },
  verkehr: { icon: 'traffic-cone', group: 'unterwegs', title: { de: 'Verkehr & Panne', it: 'Traffico e soccorso', en: 'Traffic & breakdown help' } },
  haus: { icon: 'house', group: 'haus', title: { de: 'Unser Haus & Zimmer', it: 'L’hotel e le camere', en: 'Our hotel & rooms' } },
  zimmer: { icon: 'bed-double', group: 'haus', title: { de: 'Zimmer', it: 'Camere', en: 'Rooms' } },
  kosmetik: { icon: 'flower-2', group: 'haus', title: { de: 'Alpenstudio', it: 'Alpenstudio', en: 'Alpenstudio' } },
  reiterhof: { icon: 'paw-print', group: 'haus', title: { de: 'Reiterhof', it: 'Reiterhof', en: 'Reiterhof' } },
  fernsehen: { icon: 'tv', group: 'unterwegs', title: { de: 'Fernsehen', it: 'Televisione', en: 'Television' } },
  impressum: { icon: 'info', group: 'haus', title: { de: 'Impressum', it: 'Note legali', en: 'Legal notice' } },
  datenschutz: { icon: 'shield-check', group: 'haus', title: { de: 'Datenschutz', it: 'Privacy', en: 'Privacy' } },
  quellen: { icon: 'book-open', group: 'haus', title: { de: 'Quellen', it: 'Fonti', en: 'Sources' } },
};
