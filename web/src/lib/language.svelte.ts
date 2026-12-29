import type { Lang } from './types';

class Language {
  #current = $state<Lang>('de');

  get current(): Lang {
    return this.#current;
  }

  set current(lang: Lang) {
    this.#current = lang;
    document.documentElement.lang = lang;
  }
}

/** Die gerade gewählte Sprache. Beide Ansichten benutzen dieselbe Stelle. */
export const language = new Language();
