/**
 * Die Ansicht ist für große Bildschirme gemacht. Ruft sie jemand am Handy auf, zeigt der Browser sie als Ganzes
 * verkleinert, wie jede Seite, die es nicht eigens fürs Handy gibt. Mit zwei Fingern lässt sie sich vergrößern.
 */
const SHORT_SIDE = 1080;
/** Kürzere Seite in Pixeln. Ein Tablet mit 7 Zoll hat schon 600. */
const PHONE = 600;

/** Breite, für die der Browser die Seite anlegen soll; null, wenn der Bildschirm kein Handy ist */
export function phoneWidth(screen: { width: number; height: number }, portrait: boolean): number | null {
  const short = Math.min(screen.width, screen.height);
  if (!(short > 0 && short < PHONE)) return null;
  return portrait ? SHORT_SIDE : Math.round((SHORT_SIDE * Math.max(screen.width, screen.height)) / short);
}

export function fitPhone(): void {
  const portrait = matchMedia('(orientation: portrait)');
  const apply = () => {
    const width = phoneWidth(screen, portrait.matches);
    if (width !== null) document.querySelector('meta[name="viewport"]')?.setAttribute('content', `width=${width}`);
  };
  apply();
  portrait.addEventListener('change', apply);
}
