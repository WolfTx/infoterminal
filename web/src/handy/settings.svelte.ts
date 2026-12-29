import { fetchJson } from '../lib/fetch-json';
import { marks } from '../lib/marks.svelte';
import type { TerminalConfig } from '../lib/types';

/** Einstellungen des Servers, die auch am Handy gelten. */
class Settings {
  /** Vorführung: Der Streifen ganz oben sagt, dass es das Haus nicht gibt. */
  demo = $state(false);
  /** Läuft am Bildschirm im Haus ein Fernsehsender? Sonst fehlt das Thema in der Liste. */
  television = $state(false);
  #asked: Promise<void> | undefined;

  /** Fragt den Server nur einmal, auch wenn schon der Start die Antwort gebraucht hat. */
  load(): Promise<void> {
    return (this.#asked ??= this.#ask());
  }

  async #ask(): Promise<void> {
    try {
      const config = await fetchJson<TerminalConfig>('/api/konfiguration', { cache: 'no-store' });
      marks.show = config.markierungen;
      this.demo = config.demo;
      this.television = config.fernsehen.aktiv;
    } catch {
      // Ohne Netz gelten die Grundwerte.
    }
  }
}

export const settings = new Settings();
