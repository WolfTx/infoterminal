/**
 * Hält den Bildschirm an, solange das Terminal etwas zeigt. Das Kiosk-Gerät hat keinen
 * Bildschirmschoner, ein gewöhnlicher PC würde die Vorführung damit verdunkeln. Nachts gibt das
 * Terminal den Bildschirm frei, dann gelten wieder die Einstellungen des Rechners.
 */
export function keepAwake(): () => void {
  let lock: WakeLockSentinel | undefined;
  let over = false;

  async function request(): Promise<void> {
    if (document.visibilityState !== 'visible') return;
    try {
      const granted = await navigator.wakeLock.request('screen');
      if (over) void granted.release();
      else lock = granted;
    } catch {
      // Gibt es nur auf dem Gerät selbst oder über HTTPS. Ohne geht es auch.
    }
  }

  void request();
  // Der Browser gibt den Bildschirm frei, sobald das Fenster verdeckt ist.
  document.addEventListener('visibilitychange', request);
  return () => {
    over = true;
    document.removeEventListener('visibilitychange', request);
    void lock?.release();
  };
}
