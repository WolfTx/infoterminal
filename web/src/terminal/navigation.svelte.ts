import { language } from '../lib/language.svelte';
import { resetRadius } from '../lib/radius.svelte';
import { buildPath, parentRoute, parseRoute, type Route, type Topic } from '../lib/route';
import type { Lang } from '../lib/types';

const HOME: Route = { lang: 'de', topic: null, id: null };

/**
 * Wo sich der Gast befindet. Der Verlauf ist eine eigene Liste statt der des Browsers: So
 * führt „Zurück“ nie aus der Anwendung, und der Rücksprung zum Start leert ihn.
 */
class Navigation {
  route = $state.raw<Route>(HOME);
  /** So weit ist auf dieser Seite geblättert, in Pixeln. Lesen und schreiben darf das nur ScrollArea. */
  top = 0;
  #trail: { route: Route; top: number }[] = [];

  constructor() {
    this.#open(parseRoute(location.hash.slice(1)));
    // Nur für die Entwicklung und für Tests: Adresse von Hand ändern
    addEventListener('hashchange', () => this.#open(parseRoute(location.hash.slice(1), language.current)));
  }

  get isHome(): boolean {
    return this.route.topic === null;
  }

  go(topic: Topic, id: string | null = null): void {
    const target: Route = { lang: language.current, topic, id };
    if (buildPath(target) === buildPath(this.route)) return;
    this.#trail.push({ route: this.route, top: this.top });
    this.#open(target);
  }

  /** Eine Seite ersetzen, ohne dass „Zurück“ dorthin führt, z. B. von Tour zu Tour blättern */
  replace(topic: Topic, id: string | null = null): void {
    this.#open({ lang: language.current, topic, id });
  }

  /** Dieselbe Seite wieder von oben, z. B. wenn ein anderer Umkreis die Liste ändert */
  restart(): void {
    this.#open({ ...this.route }, 0);
  }

  /** Dorthin, wo der Gast zuletzt war, auch an die Stelle im Text oder in der Liste */
  back(): void {
    const last = this.#trail.pop();
    this.#open({ ...(last?.route ?? parentRoute(this.route)), lang: language.current }, last?.top);
  }

  home(): void {
    this.#trail = [];
    this.#open({ ...HOME, lang: language.current });
  }

  setLanguage(lang: Lang): void {
    this.#open({ ...this.route, lang });
  }

  /** Grundstellung für den nächsten Gast */
  reset(): void {
    this.#trail = [];
    resetRadius();
    this.#open(HOME);
  }

  /** Jede Seite beginnt oben. Wechselt nur die Sprache, bleibt die Stelle stehen. */
  #open(route: Route, top = route.topic === this.route.topic && route.id === this.route.id ? this.top : 0): void {
    language.current = route.lang;
    this.top = top;
    this.route = route;
    const hash = `#${buildPath(route)}`;
    if (location.hash !== hash) history.replaceState(null, '', hash);
  }
}

export const navigation = new Navigation();
