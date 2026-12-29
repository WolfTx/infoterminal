import { content } from '../lib/content.svelte';
import { language } from '../lib/language.svelte';

/** So lange nach den Inhalten sind in aller Regel auch Bilder und Schriften geladen. */
const SETTLED = 3000;

/**
 * Hält vor, was der Gast geöffnet hat, damit es auch ohne Empfang noch da ist (sw/handy.ts).
 *
 * Service Worker gibt es nur über HTTPS. In der Vorführung rufen Handys die Seiten über die
 * Adresse im Hausnetz ab; dort entfällt das Vorhalten, sonst ändert sich nichts.
 */
export async function keepOffline(): Promise<void> {
  if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return;
  try {
    await navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' });
    const registration = await navigator.serviceWorker.ready;
    // Auf langsamem Netz sind die Inhalte noch unterwegs, und zwar am neuen Worker vorbei.
    await content.load(language.current);
    await new Promise((resolve) => setTimeout(resolve, SETTLED));
    const loaded = performance
      .getEntriesByType('resource')
      .map((entry) => new URL(entry.name))
      .filter((url) => url.origin === location.origin)
      .map((url) => url.pathname);
    // Erst jetzt nachsehen: Nach einer Aktualisierung ist inzwischen ein neuer Worker zuständig.
    registration.active?.postMessage([...new Set(loaded)]);
  } catch (error) {
    console.error('Vorhalten für den Gebrauch ohne Netz nicht möglich', error);
  }
}
