import type { Lang, Notrufnummer } from '../types';

/** \u00AD: Trennstelle für das kleinste Handy und die schmale Karte hochkant */
const T = {
  de: { meldungen: 'Verkehrs\u00ADmeldungen', nah: 'Martelltal, Vinschgau und Pässe', weitere: 'Übriges Südtirol und\u00A0A22', keine: 'keine Meldung', eine: 'eine Meldung', mehrere: 'Meldungen', panne: 'Panne & Notruf' },
  it: { meldungen: 'Viabilità', nah: 'Val Martello, Val Venosta e passi', weitere: 'Resto dell’Alto Adige e\u00A0A22', keine: 'nessuna segnalazione', eine: 'una segnalazione', mehrere: 'segnalazioni', panne: 'Soccorso ed emergenze' },
  en: { meldungen: 'Traffic reports', nah: 'Martell Valley, Vinschgau and passes', weitere: 'Rest of South Tyrol and\u00A0A22', keine: 'no reports', eine: 'one report', mehrere: 'reports', panne: 'Breakdown & emergency' },
};

/**
 * Was sich unter „Verkehr & Panne“ auswählen lässt: am Terminal als Karten, am Handy als Liste.
 * `elsewhere` ist die Zahl der Meldungen im übrigen Land, undefined ohne Daten.
 */
export function trafficViews(emergency: Notrufnummer, elsewhere: number | undefined, lang: Lang) {
  const t = T[lang];
  const count = elsewhere === undefined ? undefined : elsewhere === 0 ? t.keine : elsewhere === 1 ? t.eine : `${elsewhere} ${t.mehrere}`;
  return {
    nah: { id: null, title: t.meldungen, line: t.nah, icon: 'traffic-cone' },
    weitere: { id: 'weitere', title: t.weitere, line: count, icon: 'map' },
    panne: { id: 'panne', title: t.panne, line: `${emergency.titel} ${emergency.nummer}`, icon: 'wrench' },
  };
}
