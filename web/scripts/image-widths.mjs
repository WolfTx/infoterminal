/** Breiten, in denen ein Bild ausgeliefert wird. Der Browser nimmt je nach Bildschirm die passende. */
const STEPS = [480, 960, 1600, 2560];
/** Reicht für gut die Hälfte eines 4K-Fernsehers, mehr nimmt ein Bild auf keiner Seite ein. */
const LARGEST = 2560;
/** Im Ruhezustand füllt es ihn ganz. */
const LARGEST_AT_REST = 3840;

/** Nie breiter als die Vorlage: Hochgerechnet wird ein Bild größer, aber nicht schärfer. */
export function imageWidths(width, atRest) {
  const largest = Math.min(width, atRest ? LARGEST_AT_REST : LARGEST);
  // Eine Stufe knapp unter der größten kostet Platz und erspart niemandem etwas.
  return [...STEPS.filter((step) => step < 0.85 * largest), largest];
}
