/**
 * Welche Zeile einer geblätterten Liste gerade oben steht: die erste, deren Oberkante noch zu sehen
 * ist, sonst die letzte. Ein Pixel Spiel, weil gemessene Maße gerundet sind.
 */
export function topmost(tops: number[], edge: number): number {
  const index = tops.findIndex((top) => top >= edge - 1);
  return index < 0 ? tops.length - 1 : index;
}
