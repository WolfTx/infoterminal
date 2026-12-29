import type { Component } from 'svelte';
import type { Topic } from './route';

/** Eine Themenseite. `id` ist der letzte Teil der Adresse: Tour, Ort, Zimmer, Termin oder Abschnitt. */
export type TopicPage = Component<{ id: string | null }>;
type Loader = () => Promise<{ default: TopicPage }>;

/**
 * Themenseiten werden einzeln geladen. Das Handy holt so nur, was gebraucht wird; das Terminal
 * lädt nach dem Start alle im Voraus, damit jeder Wechsel sofort da ist.
 */
export class Pages {
  #loaded = $state.raw<Partial<Record<Topic, TopicPage>>>({});
  failed = $state(false);
  readonly #loaders: Record<Topic, Loader>;

  constructor(loaders: Record<Topic, Loader>) {
    this.#loaders = loaders;
  }

  get(topic: Topic): TopicPage | undefined {
    return this.#loaded[topic];
  }

  async load(topic: Topic): Promise<void> {
    if (this.#loaded[topic]) return;
    try {
      const { default: page } = await this.#loaders[topic]();
      this.#loaded = { ...this.#loaded, [topic]: page };
      this.failed = false;
    } catch (error) {
      console.error(`Seite ${topic} nicht geladen`, error);
      this.failed = true;
    }
  }

  /** Lädt, was noch fehlt. */
  async loadAll(): Promise<void> {
    for (const topic of Object.keys(this.#loaders) as Topic[]) await this.load(topic);
  }
}
