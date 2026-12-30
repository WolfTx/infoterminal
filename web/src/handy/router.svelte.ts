import { language } from '../lib/language.svelte';
import { adoptRadius } from '../lib/radius.svelte';
import { buildPath, parseRoute, type Route, type Topic } from '../lib/route';
import { LANGS, type Lang } from '../lib/types';

/** Beim ersten Besuch ohne Sprache in der Adresse zählt die Sprache des Handys. */
function preferred(): Lang {
  for (const tag of navigator.languages) {
    const lang = tag.slice(0, 2).toLowerCase() as Lang;
    if (LANGS.includes(lang)) return lang;
  }
  return 'en';
}

/** Adressen der Handy-Ansicht: echte Pfade, damit sich jede Seite teilen und merken lässt. */
class Router {
  route = $state.raw<Route>(parseRoute(location.pathname, preferred()));
  /** Der Gast hat die Seite schon gewechselt. Beim ersten Laden kümmert sich der Browser um den Fokus. */
  moved = false;
  /** Mit dieser Adresse kam der Gast. Gleich danach steht darin nur noch die Seite mit ihrer Sprache. */
  readonly entry = new URL(location.href);
  /** kam über den QR-Code am Terminal */
  readonly scanned: boolean;

  constructor() {
    const asked = new URLSearchParams(location.search);
    this.scanned = asked.has('q');
    adoptRadius(this.route.topic, asked.get('umkreis'));
    language.current = this.route.lang;
    history.replaceState(null, '', buildPath(this.route) + location.hash);
    addEventListener('popstate', () => this.#read());
    document.addEventListener('click', (event) => this.#follow(event));
  }

  href(topic: Topic | null, id: string | null = null, lang: Lang = this.route.lang): string {
    return buildPath({ lang, topic, id });
  }

  /** Wechselt die Seite ohne Link, z. B. beim Antippen einer Nummer auf der Karte. */
  go(topic: Topic | null, id: string | null = null): void {
    this.#open(this.href(topic, id));
  }

  #open(path: string): void {
    // Auch dieselbe Adresse gilt neu: So versucht es ein zweites Tippen auf die Sprache noch einmal.
    if (path !== location.pathname) history.pushState(null, '', path);
    this.#read();
    scrollTo(0, 0);
  }

  #read(): void {
    const { topic, id } = this.route;
    this.route = parseRoute(location.pathname, preferred());
    if (this.route.topic === topic && this.route.id === id) return;
    // Der angetippte Link kann stehen bleiben („Zurück“, Fußzeile). Den Fokus nimmt die neue Überschrift (ui/Title.svelte).
    this.moved = true;
    (document.activeElement as HTMLElement | null)?.blur();
  }

  /** Links innerhalb der Anwendung wechseln die Seite ohne Neuladen. */
  #follow(event: MouseEvent): void {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = (event.target as Element).closest('a');
    if (!link || link.origin !== location.origin || link.target || link.hasAttribute('download')) return;
    const path = link.pathname.split('/')[1] ?? '';
    if (!LANGS.includes(path as Lang)) return;
    event.preventDefault();
    this.#open(link.pathname);
  }
}

export const router = new Router();
