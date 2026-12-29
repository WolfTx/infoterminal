import { clock } from './clock.svelte';
import { fetchJson } from './fetch-json';
import { isoDay } from './format';
import { language } from './language.svelte';
import { LANGS, type Bild, type Inhalte, type Lang } from './types';
import { onDay } from './validity';

class Content {
  #data = $state.raw<Partial<Record<Lang, Inhalte>>>({});
  readonly #running: Partial<Record<Lang, Promise<void>>> = {};
  #today = $derived(isoDay(clock.now));
  /** ohne Hinweise und Links, die heute nicht gelten */
  #current = $derived.by(() => {
    const data = this.#data[language.current] ?? Object.values(this.#data)[0];
    return data && onDay(data, this.#today);
  });
  failed = $state(false);

  /** Inhalte in der gewählten Sprache, solange sie laden in einer schon vorhandenen */
  get current(): Inhalte | undefined {
    return this.#current;
  }

  has(lang: Lang): boolean {
    return this.#data[lang] !== undefined;
  }

  /** Ist die Sprache schon unterwegs, gilt derselbe Abruf. */
  load(lang: Lang): Promise<void> {
    if (this.#data[lang]) return Promise.resolve();
    return (this.#running[lang] ??= this.#fetch(lang).finally(() => delete this.#running[lang]));
  }

  async #fetch(lang: Lang): Promise<void> {
    try {
      const data = await fetchJson<Inhalte>(`/inhalte/${lang}.json`, { cache: 'no-cache' });
      this.#data = { ...this.#data, [lang]: data };
      this.failed = false;
    } catch (error) {
      console.error(`Inhalte ${lang} nicht geladen`, error);
      this.failed = this.current === undefined;
    }
  }

  /** Am Terminal liegen alle Sprachen bereit, damit das Umschalten sofort wirkt. */
  async loadAll(first: Lang): Promise<void> {
    await this.load(first);
    await Promise.all(LANGS.map((lang) => this.load(lang)));
  }

  image(id: string | undefined): Bild | undefined {
    return id ? this.current?.bilder[id] : undefined;
  }
}

export const content = new Content();
