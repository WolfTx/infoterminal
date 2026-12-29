import { device } from './device';
import { idle } from './idle.svelte';

const CHECK_EVERY = 10 * 60_000;
/**
 * So lange nach dem Start wird noch nichts übernommen. Bedient der alte Worker gerade die ladende
 * Seite, löst Chromium ihn nicht ab und versucht es erst nach fünf Minuten wieder.
 */
const SETTLED = 5000;

/**
 * Holt das Cookie mit dem Zugangscode, solange die Seite verschlossen ist. Der Server setzt es, sobald der Code
 * in einer Adresse steht, aber /terminal kommt aus dem Vorrat und erreicht ihn nicht: Nach einem neuen Code
 * bekäme der Browser sonst nie wieder eine neue Fassung. zugang.html liegt in keinem Vorrat.
 */
async function renewAccess(): Promise<void> {
  if (!device.access) return;
  const address = `/zugang.html?zugang=${encodeURIComponent(device.access)}`;
  await fetch(address, { cache: 'no-store', signal: AbortSignal.timeout(10_000) }).catch(() => undefined);
}

/**
 * Hält das Terminal aktuell und ohne Netz betriebsbereit; die Arbeit macht sw/terminal.ts.
 *
 * Eine neue Fassung kommt in zwei Schritten: Erst übernimmt ihr Worker, dann lädt die Seite neu.
 * Dazwischen können Minuten liegen, weil Chromium den alten Worker erst zu Ende arbeiten lässt.
 * Beides wartet, bis niemand vor dem Bildschirm steht. App.svelte ruft dann proceed().
 */
class Update {
  /** nächster Schritt; null = Die Seite ist auf dem neuesten Stand. */
  next = $state<'uebernehmen' | 'neu laden' | null>(null);
  #registration: ServiceWorkerRegistration | undefined;

  start(): () => void {
    // Ohne Verschlüsselung gibt es Service Worker nur auf dem Gerät selbst (localhost).
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return () => undefined;
    const workers = navigator.serviceWorker;
    let running = workers.controller;
    const changed = () => {
      // Beim allerersten Mal übernimmt der Worker nur die laufende Seite, da ist nichts neu.
      if (running) this.next = 'neu laden';
      running = workers.controller;
    };
    workers.addEventListener('controllerchange', changed);
    void renewAccess(); // gleich, denn auch die Bilder der Webcam brauchen es
    const begin = setTimeout(() => void this.#register(workers), SETTLED);
    const timer = setInterval(() => void this.#check(), CHECK_EVERY);
    return () => {
      clearTimeout(begin);
      clearInterval(timer);
      workers.removeEventListener('controllerchange', changed);
    };
  }

  async #register(workers: ServiceWorkerContainer): Promise<void> {
    try {
      const registration = await workers.register('/sw-terminal.js', { scope: '/terminal', updateViaCache: 'none' });
      this.#registration = registration;
      // Der Browser kann mit dem Laden schon begonnen haben, bevor es diesen Zuhörer gibt.
      const follow = () => registration.installing?.addEventListener('statechange', () => this.#look());
      registration.addEventListener('updatefound', follow);
      follow();
      await this.#check();
    } catch (error) {
      console.error('Vorhalten für den Betrieb ohne Netz nicht möglich', error);
    }
  }

  /** Von selbst sieht der Browser erst nach, wenn die Seite eine Weile nichts mehr abruft. */
  async #check(): Promise<void> {
    this.#look();
    await renewAccess();
    await this.#registration?.update().catch(() => undefined); // ohne Netz beim nächsten Mal
    this.#look();
  }

  #look(): void {
    if (this.next === 'neu laden') return;
    this.next = this.#registration?.waiting && navigator.serviceWorker.controller ? 'uebernehmen' : null;
  }

  proceed(): void {
    if (this.next === 'neu laden') idle.reload();
    else this.#registration?.waiting?.postMessage('uebernehmen');
  }
}

export const update = new Update();
