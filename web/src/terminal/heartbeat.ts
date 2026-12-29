import { fetchJson } from '../lib/fetch-json';
import { device, deviceHeaders } from './device';

const EVERY = 60_000;

export interface Pulse {
  pfad: string;
  sprache: string;
  zustand: string;
}

/**
 * Meldet dem Server jede Minute, dass die Anzeige lebt. Bleibt das aus, obwohl der Server
 * erreichbar ist, hängt die Seite: Dann startet der Wächter auf dem Gerät den Browser neu. Im
 * Kiosk tut er das auch, wenn sie länger „verdeckt“ meldet: Dort hat nichts über ihr zu liegen.
 */
export function heartbeat(pulse: () => Pulse): () => void {
  if (!device.key) return () => undefined;
  const send = () =>
    void fetchJson('/api/lebenszeichen', {
      method: 'POST',
      headers: { ...deviceHeaders(), 'Content-Type': 'application/json' },
      body: JSON.stringify(pulse()),
    }).catch(() => undefined);
  send();
  const timer = setInterval(send, EVERY);
  return () => clearInterval(timer);
}
