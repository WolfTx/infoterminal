import type Hls from 'hls.js/light';
import type { Attachment } from 'svelte/attachments';
import { deviceHeaders } from './device';

export type TvStatus = 'aus' | 'laedt' | 'laeuft' | 'gestoert';

/** Wartezeiten nach einer Störung in Sekunden; die letzte gilt für alle weiteren Versuche */
const RETRY = [5, 10, 30, 60];
/** Ohne sichtbaren Platz läuft der Stream noch kurz weiter, damit „Zurück“ nicht neu puffert. */
const LINGER = 45_000;
/** So lange darf das Bild stehen, bevor neu verbunden wird. */
const STALL = 15_000;

/** Das Relais des eigenen Servers arbeitet nur für das Gerät. Der Sender bekommt den Schlüssel nie. */
function identify(request: XMLHttpRequest, address: string): void {
  if (new URL(address, location.href).origin !== location.origin) return;
  request.open('GET', address);
  for (const [name, value] of Object.entries(deviceHeaders())) request.setRequestHeader(name, value);
}

/**
 * Das Fernsehbild. Es gibt genau ein Video-Element, das zwischen Startseite, Fernsehseite und
 * Ruhezustand umzieht. So läuft das Bild beim Wechsel weiter, statt jedes Mal neu zu laden.
 *
 * Bei einer Störung zeigen die Seiten etwas anderes. Neue Versuche laufen dann im Hintergrund,
 * und erst wenn wieder ein Bild da ist, wechselt der Zustand zurück. So flackert nichts.
 */
class Tv {
  status = $state<TvStatus>('aus');
  /** Ton an. Erlaubt der Browser keinen, geht er von selbst wieder aus. */
  sound = $state(false);
  #video = Object.assign(document.createElement('video'), { muted: true, playsInline: true, autoplay: true, disablePictureInPicture: true });
  #slots: HTMLElement[] = [];
  /** direkt beim Sender, dann über den eigenen Server */
  #urls: string[] = [];
  #source = 0;
  #failures = 0;
  #hls: Hls | null = null;
  #run = 0;
  #retry: ReturnType<typeof setTimeout> | undefined;
  #linger: ReturnType<typeof setTimeout> | undefined;
  #position = 0;
  #since = 0;

  constructor() {
    this.#video.setAttribute('aria-hidden', 'true');
    this.#video.addEventListener('playing', () => {
      this.status = 'laeuft';
      this.#failures = 0;
      this.#since = performance.now();
      if (this.#slots.length === 0) this.#leave();
    });
    setInterval(() => this.#watch(), 3000);
  }

  setSources(urls: string[]): void {
    const next = urls.filter(Boolean);
    if (next.join() === this.#urls.join()) return;
    this.#urls = next;
    this.#source = 0;
    this.#failures = 0;
    if (next.length === 0) this.#stop();
    else if (this.#slots.length > 0 || this.status === 'gestoert') void this.#connect();
    // Gerade zeigt es niemand: Wer zurückkommt, soll nicht den Sender in der alten Sprache vorfinden.
    else this.#stop();
  }

  /** Ton nur auf ausdrücklichen Wunsch, sonst stumm */
  setSound(volume: number | null): void {
    this.sound = volume !== null;
    this.#video.muted = volume === null;
    if (volume !== null) this.#video.volume = Math.min(Math.max(volume, 0), 1);
    if (this.#hls) this.#play();
  }

  /** Platz für das Bild: `<div {@attach tv.slot}></div>` */
  slot: Attachment<HTMLElement> = (node) => {
    this.#slots.push(node);
    this.#place();
    return () => {
      this.#slots = this.#slots.filter((other) => other !== node);
      this.#place();
    };
  };

  /** Auf Wunsch des Gastes sofort neu versuchen */
  retry(): void {
    this.#failures = 0;
    if (this.#urls.length > 0) void this.#connect();
  }

  #place(): void {
    clearTimeout(this.#linger);
    const slot = this.#slots.at(-1);
    if (!slot) return this.#leave();
    if (this.#video.parentElement !== slot) slot.append(this.#video);
    this.#since = performance.now();
    if (this.#hls) this.#play();
    else if (this.#urls.length > 0 && this.status === 'aus') void this.#connect();
  }

  /**
   * Niemand zeigt das Bild. Während einer Störung laufen die Versuche trotzdem weiter. Ob eine ist, entscheidet
   * sich erst nach der Frist: Räumt eine Seite den Platz gerade wegen der Störung, sieht Svelte dabei noch den
   * Zustand davor. Der leere Platz käme sonst alle 45 Sekunden wieder.
   */
  #leave(): void {
    clearTimeout(this.#linger);
    this.#linger = setTimeout(() => {
      if (this.status !== 'gestoert') this.#stop();
    }, LINGER);
  }

  #play(): void {
    this.#video.play().catch((error: DOMException) => {
      // Mit Ton verboten (kein Kiosk-Schalter, keine Berührung): lieber stumm als gar nicht. Jeder
      // andere Fehler heißt nur, dass inzwischen neu geladen wird oder das Bild umzieht.
      if (error.name === 'NotAllowedError' && !this.#video.muted) this.setSound(null);
    });
  }

  async #connect(): Promise<void> {
    const run = ++this.#run;
    this.#release();
    const url = this.#urls[this.#source];
    if (!url) return;
    if (this.status !== 'gestoert') this.status = 'laedt';
    this.#since = performance.now();
    this.#position = this.#video.currentTime;
    try {
      const { default: Player } = await import('hls.js/light');
      if (run !== this.#run) return;
      const hls = new Player({ backBufferLength: 12, maxBufferLength: 30, maxMaxBufferLength: 48, liveSyncDurationCount: 2, xhrSetup: identify });
      this.#hls = hls;
      hls.on(Player.Events.ERROR, (_event, data) => {
        if (data.fatal && this.#hls === hls) this.#failed();
      });
      hls.loadSource(url);
      hls.attachMedia(this.#video);
      this.#play();
    } catch {
      if (run === this.#run) this.#failed();
    }
  }

  #failed(): void {
    this.#release();
    this.#source += 1;
    if (this.#source < this.#urls.length) {
      this.#retry = setTimeout(() => void this.#connect(), 500);
      return;
    }
    this.#source = 0;
    this.status = 'gestoert';
    const wait = RETRY[Math.min(this.#failures, RETRY.length - 1)]!;
    this.#failures += 1;
    this.#retry = setTimeout(() => void this.#connect(), wait * 1000);
  }

  /**
   * hls.js meldet nicht jeden Stillstand. Bewegt sich die Zeit nicht, wird neu verbunden. Ohne Platz
   * hält der Browser das Bild an; das ist keine Störung.
   */
  #watch(): void {
    if (!this.#hls || (this.#slots.length === 0 && this.status !== 'gestoert')) return;
    if (this.#video.currentTime !== this.#position) {
      this.#position = this.#video.currentTime;
      this.#since = performance.now();
    } else if (performance.now() - this.#since > STALL) {
      this.#failed();
    }
  }

  #release(): void {
    clearTimeout(this.#retry);
    this.#hls?.destroy();
    this.#hls = null;
  }

  #stop(): void {
    this.#run += 1;
    clearTimeout(this.#linger);
    this.#release();
    this.#source = 0;
    this.status = 'aus';
  }
}

export const tv = new Tv();
