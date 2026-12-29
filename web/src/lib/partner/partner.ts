import type { Inhalte, Lang } from '../types';

export type PartnerName = keyof Inhalte['partner'];

/** Überschrift der Angebotsliste. Bei der Reiterhof ohne „Preise“, die gibt es auf Anfrage. „&“ steht nie am Zeilenende. */
export const OFFERS: Record<Lang, Record<PartnerName, string>> = {
  de: { kosmetik: 'Behandlungen &\u00a0Preise', reiterhof: 'Reiten &\u00a0Ausflüge' },
  it: { kosmetik: 'Trattamenti e\u00a0prezzi', reiterhof: 'Equitazione e\u00a0gite' },
  en: { kosmetik: 'Treatments &\u00a0prices', reiterhof: 'Riding activities' },
};
