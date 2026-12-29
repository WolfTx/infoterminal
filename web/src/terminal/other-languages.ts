import { loadOtherLanguages } from '../lib/live.svelte';
import { idle } from './idle.svelte';

/** Erst holt die Seite, was sie selbst braucht. */
const SETTLED = 10_000;
const LOOK_EVERY = 60_000;

/**
 * Hält in ruhigen Momenten auch in den anderen Sprachen bereit, was die Startseite an Live-Daten zeigt:
 * solange niemand davorsteht, nicht nachts, und nicht, wenn eine neue Fassung wartet (updating). Jeder
 * Abruf hielte den alten Service Worker wach, und die neue käme erst Minuten später an die Reihe.
 */
export function keepOtherLanguages(updating: () => boolean): () => void {
  const quiet = () => !updating() && (idle.mode === 'ruhe' || (idle.mode === 'aktiv' && !idle.touched));
  const look = () => void loadOtherLanguages(quiet);
  const first = setTimeout(look, SETTLED);
  const timer = setInterval(look, LOOK_EVERY);
  return () => {
    clearTimeout(first);
    clearInterval(timer);
  };
}
