/**
 * Platz hinter der letzten Karte, damit auch am rechten Ende vorne eine ganze Karte steht und nicht
 * der Rest der vorigen mit halben Wörtern. `starts` sind die linken Kanten der Karten, `full` ist die
 * Länge der Reihe, `width` der sichtbare Teil davon.
 */
export function endSpace(starts: readonly number[], full: number, width: number): number {
  const end = full - width;
  const reachable = starts.filter((start) => start >= end);
  return end > 0 && reachable.length > 0 ? Math.min(...reachable) - end : 0;
}
