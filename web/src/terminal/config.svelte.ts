import { fetchJson } from '../lib/fetch-json';
import { recall, remember } from '../lib/stored';
import type { TerminalConfig } from '../lib/types';

const STORAGE = 'konfiguration';

/** Gilt, bis der Server geantwortet hat, und wenn er beim allerersten Start nicht antwortet. */
const DEFAULTS: TerminalConfig = {
  version: '',
  basisAdresse: '',
  demo: false,
  markierungen: false,
  zeitlimitSekunden: 90,
  ruhezustandMinuten: 3,
  ruhezustand: 'bilder',
  startbild: 'webcam',
  betriebszeiten: null,
  groesse: 'auto',
  fernsehen: {
    aktiv: false,
    streams: { de: '', it: '', en: '' },
    relais: { de: '', it: '', en: '' },
    lautstaerkeStart: 0.3,
    lautstaerkeHoechstens: 0.6,
    zeitlimitMinuten: 10,
    tonSekunden: 90,
  },
};

class Config {
  #recalled = recall<TerminalConfig>(STORAGE)?.value;
  current = $state.raw<TerminalConfig>({ ...DEFAULTS, ...this.#recalled });
  /** Falsch, solange nur die Vorgaben gelten, weil der Server seit einer neuen Fassung noch nicht geantwortet hat. */
  known = $state(this.#recalled !== undefined);

  async load(): Promise<void> {
    try {
      const fresh = { ...DEFAULTS, ...(await fetchJson<TerminalConfig>('/api/konfiguration', { cache: 'no-store' })) };
      // Meist stimmt die letzte Adresse wieder, sobald das Netz zurück ist.
      fresh.basisAdresse ||= this.current.basisAdresse;
      this.current = fresh;
      this.known = true;
      remember(STORAGE, fresh);
    } catch {
      // Server nicht erreichbar: Die gemerkten Einstellungen gelten weiter.
    }
  }
}

export const config = new Config();
