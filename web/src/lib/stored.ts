/**
 * Merkt sich auf dem Gerät, was zuletzt galt: den Stand der Live-Daten und die Einstellungen. So
 * steht nach einem Neustart ohne Netz sofort etwas da.
 *
 * Eine neue Fassung der Seite kann dieselben Daten anders erwarten. Fände sie dann einen alten Stand
 * vor, käme eine Seite womöglich nie mehr zustande. Darum steht die Fassung im Schlüssel, und was
 * eine andere Fassung hinterlassen hat, verschwindet beim Start.
 */
const PREFIX = 'stand:';

/** Als Fassung dient der Dateiname des Einstiegsskripts: Seine Prüfsumme ändert sich mit jeder Datei, die zur Ansicht gehört. */
function keyOf(name: string): string {
  const entry = document.querySelector<HTMLScriptElement>('script[type="module"]');
  return `${PREFIX}${entry?.src.split('/').at(-1)}:${name}`;
}

/** Was gemerkt ist und wann, in Millisekunden; undefined, wenn es nichts Brauchbares gibt */
export function recall<T>(name: string): { value: T; at: number } | undefined {
  try {
    const kept = localStorage.getItem(keyOf(name));
    return kept === null ? undefined : (JSON.parse(kept) as { value: T; at: number });
  } catch {
    return undefined;
  }
}

export function remember(name: string, value: unknown): void {
  try {
    localStorage.setItem(keyOf(name), JSON.stringify({ value, at: Date.now() }));
  } catch {
    // Speicher voll oder gesperrt: Dann gibt es nach einem Neustart eben keinen letzten Stand.
  }
}

export function forget(name: string): void {
  try {
    localStorage.removeItem(keyOf(name));
  } catch {
    // Speicher gesperrt: Dann ist auch nichts gemerkt.
  }
}

try {
  const own = keyOf('');
  for (const key of Object.keys(localStorage)) if (key.startsWith(PREFIX) && !key.startsWith(own)) localStorage.removeItem(key);
} catch {
  // Speicher gesperrt
}
