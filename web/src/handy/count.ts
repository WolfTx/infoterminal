import { router } from './router.svelte';

/**
 * Meldet dem eigenen Server, dass eine Seite über den QR-Code geöffnet wurde. Es geht nur das
 * Thema mit, ohne Kennung und ohne Cookie. Ist die Zählung abgeschaltet, verwirft der Server sie.
 */
export function countScan(): void {
  if (!router.scanned) return;
  const thema = router.route.topic ?? 'start';
  void fetch('/api/zaehlung', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ thema }), keepalive: true }).catch(() => undefined);
}
