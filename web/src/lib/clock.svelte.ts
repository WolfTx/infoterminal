/**
 * Uhr der Oberfläche. Springt zur vollen Minute weiter; mehr braucht die Anzeige nicht, und
 * es hält die Zahl der Neuzeichnungen klein.
 */
class Clock {
  now = $state(new Date());
  #timer: ReturnType<typeof setTimeout> | undefined;

  start(): () => void {
    const tick = () => {
      this.now = new Date();
      this.#timer = setTimeout(tick, 60_000 - (Date.now() % 60_000) + 20);
    };
    tick();
    // Nach dem Ruhezustand des Rechners stehen Zeitgeber; beim Aufwachen sofort nachziehen.
    const wake = () => document.visibilityState === 'visible' && (this.now = new Date());
    document.addEventListener('visibilitychange', wake);
    return () => {
      clearTimeout(this.#timer);
      document.removeEventListener('visibilitychange', wake);
    };
  }
}

export const clock = new Clock();
