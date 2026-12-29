/**
 * Was der Starter des Geräts der Seite mitgibt: Bilddiagonale (?zoll=65), im Kiosk kiosk=1 und den
 * Geräteschlüssel (#schluessel=…). Der Schlüssel steht hinter dem Rautezeichen, damit er nie in
 * einem Serverprotokoll landet, und verschwindet nach dem Lesen aus der Adresse. Lässt der Server in
 * der Vorführung nur mit Code herein, steht auch der in der Adresse (?zugang=…).
 */
const KEY = 'geraeteschluessel';
const INCHES = 'zoll';

function remember(name: string, value: string | null): string | null {
  try {
    if (value !== null) localStorage.setItem(name, value);
    return localStorage.getItem(name);
  } catch {
    return value;
  }
}

function read(): { key: string | null; inches: number | null; kiosk: boolean; access: string | null } {
  const query = new URLSearchParams(location.search);
  const fromHash = /^#schluessel=([0-9a-f]{16,128})$/i.exec(location.hash)?.[1] ?? null;
  const key = remember(KEY, fromHash);
  const inches = Number(remember(INCHES, query.get('zoll')));
  if (fromHash) history.replaceState(null, '', location.pathname + location.search);
  // Nicht gemerkt: Startet jemand das Terminal von Hand, etwa zum Vorführen, ist es kein Kiosk.
  const kiosk = query.get('kiosk') === '1';
  return { key, inches: inches >= 7 && inches <= 120 ? inches : null, kiosk, access: query.get('zugang') };
}

export const device = read();

/** Kopfzeilen für Abrufe, die nur dem Gerät erlaubt sind */
export function deviceHeaders(): Record<string, string> {
  return device.key ? { 'X-Geraeteschluessel': device.key } : {};
}
