import type { Webcam } from '../types';

export interface Frame {
  /** null beim Beispielbild: Eine Uhrzeit gäbe dem Foto den Anschein einer Aufnahme von heute. */
  time: string | null;
  url: string;
}

/**
 * Bilder des Tages, das aktuelle zuerst. Die Kamera liefert alle paar Minuten eines; gezeigt
 * werden höchstens zwölf, gleichmäßig verteilt, damit man in wenigen Schritten am Morgen ist.
 */
export function framesOf({ beispiel, aufgenommen, gross, verlauf }: Webcam): Frame[] {
  const earlier = verlauf.filter((frame) => new Date(frame.zeit) < new Date(aufgenommen)).reverse();
  const step = Math.max(1, (earlier.length - 1) / 10);
  const chosen = Array.from({ length: Math.min(earlier.length, 11) }, (_, i) => earlier[Math.round(i * step)]!);
  const time = (moment: string) => (beispiel ? null : moment);
  return [{ time: time(aufgenommen), url: gross.url }, ...chosen.map((frame) => ({ time: time(frame.zeit), url: frame.url }))];
}

/**
 * Wo das gewählte Bild jetzt steht; ohne Wahl gilt immer das aktuelle. Mit jeder neuen Aufnahme rücken
 * die übrigen weiter, und manche fallen heraus. Dann gilt die, die zeitlich am nächsten liegt.
 */
export function positionOf(frames: Frame[], chosen: Frame | null): number {
  if (!chosen) return 0;
  const { time, url } = chosen;
  if (time === null) return Math.max(0, frames.findIndex((frame) => frame.url === url));
  const gaps = frames.map((frame) => (frame.time ? Math.abs(Date.parse(frame.time) - Date.parse(time)) : Infinity));
  return Math.max(0, gaps.indexOf(Math.min(...gaps)));
}

/** Das Bild an dieser Stelle wählen. Wer das aktuelle nimmt, will auch das nächste sehen, sobald es kommt. */
export const choose = (frames: Frame[], position: number): Frame | null => (position > 0 ? frames[position] : undefined) ?? null;
