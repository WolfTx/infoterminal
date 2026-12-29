import type { Webcam } from './types';

/** Startseite und Ruhezustand teilen es sich. So steht es nach einem Seitenwechsel gleich wieder da. */
let arrived = $state.raw<Webcam | null>(null);

/**
 * Das neueste Bild der Webcam, das wirklich da ist. Es wird geladen, auch solange das Fernsehen darüber läuft. Bis
 * es ankommt, gilt das davor: Bei totem Netz steht erst nach einer Minute fest, dass es nicht kommt
 * (sw/terminal.ts), und so lange bliebe die Fläche leer.
 */
export function useArrived(newest: () => Webcam | null) {
  $effect(() => {
    const next = newest();
    if (!next?.gross?.url) return;
    const image = new Image();
    image.onload = () => (arrived = next);
    image.src = next.gross.url;
    return () => (image.onload = null);
  });
  return {
    get current(): Webcam | null {
      return newest() && arrived;
    },
  };
}
