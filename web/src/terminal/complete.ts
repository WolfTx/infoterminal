import { idle } from './idle.svelte';

const TRIES = 'neu-geladen';

/** Von einem gescheiterten Stilblatt bleibt in Chromium ein leeres, dessen Regeln man nicht lesen darf. */
function arrived(sheet: CSSStyleSheet): boolean {
  try {
    return sheet.cssRules.length > 0;
  } catch {
    return false;
  }
}

/**
 * Wechselt beim Laden das Netz, lässt Chromium einzelne Dateien fallen. Ohne Stile oder Schriften
 * bliebe die Seite verunstaltet stehen, und der Wächter hielte sie für gesund, denn das Programm
 * läuft ja. Deshalb lädt sie sich dann selbst neu.
 */
export async function reloadIfIncomplete(): Promise<void> {
  // Ein Modul läuft erst, wenn die Stile da oder gescheitert sind.
  const styles = [...document.styleSheets].every(arrived);
  const fonts = await Promise.allSettled([...document.fonts].map((font) => font.load()));
  if (styles && fonts.every((font) => font.status === 'fulfilled')) return sessionStorage.removeItem(TRIES);
  // Fehlt die Datei wirklich, soll der Bildschirm nicht im Sekundentakt flackern: 2, 8, 32 Sekunden, dann jede Minute.
  const tries = Number(sessionStorage.getItem(TRIES));
  sessionStorage.setItem(TRIES, `${tries + 1}`);
  setTimeout(() => idle.reload(), Math.min(2000 * 4 ** tries, 60_000));
}
