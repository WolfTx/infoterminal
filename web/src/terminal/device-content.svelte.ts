import { fetchJson } from '../lib/fetch-json';
import { language } from '../lib/language.svelte';
import type { Lang, TerminalInhalt } from '../lib/types';
import { deviceHeaders } from './device';

/**
 * Inhalte, die es nur am Gerät im Haus gibt, etwa das WLAN-Passwort. Der Server gibt sie nur
 * mit dem Geräteschlüssel heraus; auf den Handy-Seiten kommen sie nicht vor.
 */
class DeviceContent {
  #data = $state.raw<Partial<Record<Lang, TerminalInhalt[]>>>({});

  get list(): TerminalInhalt[] {
    return this.#data[language.current] ?? [];
  }

  async load(langs: readonly Lang[]): Promise<void> {
    await Promise.all(
      langs.map(async (lang) => {
        try {
          const list = await fetchJson<TerminalInhalt[]>(`/api/terminal-inhalte?sprache=${lang}`, { headers: deviceHeaders(), cache: 'no-store' });
          this.#data = { ...this.#data, [lang]: list };
        } catch {
          // Ohne Netz bleibt der letzte Stand stehen.
        }
      }),
    );
  }
}

export const deviceContent = new DeviceContent();
