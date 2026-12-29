/** Danach gilt der Server als nicht erreichbar. Sonst belegte ein hängender Abruf für immer eine der sechs Verbindungen, die der Browser zu ihm hält. */
const PATIENCE = 20_000;

/**
 * Holt JSON vom eigenen Server und wirft bei jedem Fehlercode und wenn er zu lange braucht. Auch eine
 * Fehlerantwort wird abgeschlossen: Bliebe sie ungelesen, hielte der Browser sie offen, im Dauerbetrieb
 * jede Minute eine mehr.
 */
export async function fetchJson<T>(url: string, init?: RequestInit): Promise<T> {
  // AbortSignal.timeout() kennen iPhones erst ab iOS 16. Ältere sind nicht vorgesehen, aber dort soll nicht gleich jede Seite ausfallen.
  const limit = new AbortController();
  const timer = setTimeout(() => limit.abort(), PATIENCE);
  try {
    const response = await fetch(url, { signal: limit.signal, ...init });
    if (!response.ok) {
      await response.body?.cancel();
      throw new Error(`${url}: HTTP ${response.status}`);
    }
    return (await response.json()) as T;
  } finally {
    clearTimeout(timer);
  }
}
