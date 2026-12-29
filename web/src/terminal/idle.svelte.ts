import { time } from '../lib/format';

export type Mode = 'aktiv' | 'ruhe' | 'nacht';

/** So viele Sekunden vor dem Rücksprung erscheint der Hinweis darauf. */
const NOTICE = 20;
/** Merker im sessionStorage: In diesem Zustand hat die Seite neu geladen und soll darin bleiben. */
const RESTING = 'ruhezustand';
/** Merker daneben: die Betriebszeiten, die beim Neuladen galten */
const HOURS = 'betriebszeiten';

export interface IdleRules {
  /** Sekunden bis zum Rücksprung auf der aktuellen Seite */
  limit: number;
  /** Sekunden bis zum Ruhezustand */
  rest: number;
  /** null = immer an, undefined = noch nicht bekannt */
  hours: { von: string; bis: string } | null | undefined;
  /** Startseite in Grundstellung: Es gibt nichts zurückzusetzen. */
  pristine: boolean;
  /** Kiosk, an dem seit dem Start noch niemand war: Außerhalb der Betriebszeit wird er gar nicht erst hell. */
  fresh: boolean;
}

/** Liegt der Zeitpunkt in der Betriebszeit? Auch Zeiten über Mitternacht (06:30 bis 00:30). */
export function withinHours(now: Date, hours: IdleRules['hours']): boolean {
  if (!hours || !hours.von || !hours.bis || hours.von === hours.bis) return true;
  const clock = time(now, 'de');
  return hours.von < hours.bis ? clock >= hours.von && clock < hours.bis : clock >= hours.von || clock < hours.bis;
}

/**
 * Entscheidet nach der Zeit seit der letzten Berührung, was zu tun ist. Reine Funktion, damit
 * sie sich ohne Warten prüfen lässt.
 */
export function decide(mode: Mode, idleSeconds: number, now: Date, rules: IdleRules): { mode: Mode; reset: boolean; remaining: number | null } {
  if (mode === 'aktiv') {
    // Das Gerät startet jede Nacht neu, und niemand steht davor.
    if (rules.fresh && !withinHours(now, rules.hours)) return { mode: 'nacht', reset: false, remaining: null };
    if (idleSeconds >= Math.max(rules.rest, rules.limit)) {
      return { mode: withinHours(now, rules.hours) ? 'ruhe' : 'nacht', reset: true, remaining: null };
    }
    if (rules.pristine) return { mode, reset: false, remaining: null };
    if (idleSeconds >= rules.limit) return { mode, reset: true, remaining: null };
    const left = Math.ceil(rules.limit - idleSeconds);
    return { mode, reset: false, remaining: left <= NOTICE ? left : null };
  }
  // Ohne Betriebszeiten bleibt es, wie es ist: nachts dunkel.
  if (rules.hours === undefined) return { mode, reset: false, remaining: null };
  return { mode: withinHours(now, rules.hours) ? 'ruhe' : 'nacht', reset: false, remaining: null };
}

class Idle {
  mode = $state<Mode>('aktiv');
  /** Restsekunden kurz vor dem Rücksprung, sonst null */
  remaining = $state<number | null>(null);
  /** Sekunden seit der letzten Berührung, jede Sekunde neu gezählt */
  seconds = $state(0);
  /** zählt die Rücksprünge; Bausteine können darauf mit ihrer Grundstellung reagieren */
  resets = $state(0);
  /** Jemand hat den Bildschirm seit dem Laden der Seite berührt. */
  touched = $state(false);
  #last = performance.now();
  #kept = -Infinity;
  #hours: IdleRules['hours'];

  /** Niemand steht davor: Es ist Ruhe oder Nacht, oder seit dem Laden hat niemand etwas berührt. */
  get unattended(): boolean {
    return this.mode !== 'aktiv' || !this.touched;
  }

  /** Lädt die Seite neu. Ruhe, Nacht und Betriebszeiten gelten danach weiter. */
  reload(): void {
    if (this.mode !== 'aktiv') sessionStorage.setItem(RESTING, this.mode);
    if (this.#hours !== undefined) sessionStorage.setItem(HOURS, JSON.stringify(this.#hours));
    location.reload();
  }

  /** Vor dem ersten Bild: sonst blitzte die Startseite auf und nachts der helle Ruhezustand. */
  resume(rules: () => IdleRules): void {
    const mode = sessionStorage.getItem(RESTING);
    const hours = sessionStorage.getItem(HOURS);
    sessionStorage.removeItem(RESTING);
    sessionStorage.removeItem(HOURS);
    if (mode === 'ruhe' || mode === 'nacht') this.mode = mode;
    this.touched = mode === 'aktiv';
    if (hours !== null) this.#hours = JSON.parse(hours) as IdleRules['hours'];
    this.mode = this.#decide(rules()).mode;
  }

  /** Eine neue Fassung kennt die Betriebszeiten erst, wenn der Server antwortet. Bis dahin gelten die, die zuletzt bekannt waren. */
  #decide(rules: IdleRules): ReturnType<typeof decide> {
    if (rules.hours !== undefined) this.#hours = rules.hours;
    return decide(this.mode, this.seconds, new Date(), { ...rules, hours: this.#hours });
  }

  /** Jede Berührung zählt neu. */
  touch(): void {
    this.#last = performance.now();
    this.seconds = 0;
    if (this.remaining === null) return;
    this.remaining = null;
    this.#kept = this.#last;
  }

  /** Diese Berührung galt dem Hinweis vor dem Rücksprung. Für Flächen, die sonst selbst etwas auslösen. */
  get answered(): boolean {
    return performance.now() - this.#kept < 1000;
  }

  wake(): void {
    this.touch();
    this.touched = true;
    this.mode = 'aktiv';
    // Lädt die Seite in diesem Augenblick schon neu, soll sie nicht wieder einschlafen.
    if (sessionStorage.getItem(RESTING)) sessionStorage.setItem(RESTING, 'aktiv');
  }

  start(rules: () => IdleRules, onreset: () => void): () => void {
    const events = ['pointerdown', 'pointermove', 'keydown', 'wheel'] as const;
    const touched = (event: Event) => {
      if (this.mode !== 'aktiv') return;
      this.touch();
      // Steht ein Mauszeiger über der Seite, meldet der Browser nach dem Laden von selbst eine Bewegung.
      if (event.type !== 'pointermove') this.touched = true;
    };
    for (const event of events) addEventListener(event, touched, { capture: true, passive: true });
    const timer = setInterval(() => {
      this.seconds = (performance.now() - this.#last) / 1000;
      const result = this.#decide(rules());
      this.remaining = result.remaining;
      if (result.reset) {
        this.resets += 1;
        onreset();
      }
      this.mode = result.mode;
    }, 1000);
    return () => {
      clearInterval(timer);
      for (const event of events) removeEventListener(event, touched, { capture: true });
    };
  }
}

export const idle = new Idle();
