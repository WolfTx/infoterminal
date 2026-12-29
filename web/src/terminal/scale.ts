/**
 * Maßstab der Terminal-Ansicht.
 *
 * Grundlage ist ein 16:9-Bildschirm von 120 × 67,5 rem. Auf 65 Zoll entspricht 1rem damit
 * 1,2 cm, unabhängig davon, ob der Fernseher 1920 oder 3840 Pixel meldet. Auf kleineren
 * Geräten würde alles mitschrumpfen, auch die Schaltflächen. Deshalb wächst dort die Dichte:
 * größere Elemente, weniger auf einmal.
 *
 * Für quer stehende Geräte gibt es zwei Aufteilungen: die große ab 120 rem Breite und die für
 * kleine Geräte unter 92 rem. Dazwischen passt keine von beiden, die Dichte überspringt das.
 * Hochkant gibt es nur eine; dort schrumpft alles mit.
 */
const WIDTH = 120;
const HEIGHT = 67.5;

/** Unter dieser Breite gilt quer die Aufteilung für kleine Geräte; in den Stilen @container seite (width < 92rem). */
export const NARROW = 92;
/** So viel Fläche braucht sie mindestens: 10 Zoll im Format 16:10 bei 1,6-facher Dichte. */
const LEAST = { width: 75, height: 46.875 };

/** Kleinste Schaltfläche (3rem) soll auch auf kleinen Geräten rund 1,5 cm groß sein. */
const MIN_BUTTON_CM = 1.5;
const BUTTON_REM = 3;

export interface Screen {
  /** Fenster in CSS-Pixeln */
  width: number;
  height: number;
  /** Bilddiagonale in Zoll, falls bekannt */
  inches: number | null;
  /** feste Vorgabe aus den Einstellungen */
  factor: 'auto' | number;
}

export function density(screen: Screen): number {
  const { width, height, factor } = screen;
  const wanted = factor === 'auto' ? forFingers(screen) : factor;
  if (wanted <= 1) return Math.max(wanted, 0.75);
  if (width < height) return 1;
  const unit = baseUnit(width, height);
  const most = Math.min(width / unit / LEAST.width, height / unit / LEAST.height);
  const narrow = (width / unit / NARROW) * 1.001;
  if (narrow > most) return 1; // sehr breit und niedrig
  if (wanted < narrow) return factor === 'auto' ? 1 : narrow;
  return Math.min(wanted, most);
}

/** Dichte, bei der die kleinste Schaltfläche groß genug zum Antippen ist */
function forFingers({ width, height, inches }: Screen): number {
  if (inches === null) return 1;
  const pixelCm = (inches * 2.54) / Math.hypot(width, height);
  return Math.max(MIN_BUTTON_CM / (baseUnit(width, height) * BUTTON_REM * pixelCm), 1);
}

/** Pixel je rem ohne Dichte. Hochkant zählt die Höhe als lange Seite. */
function baseUnit(width: number, height: number): number {
  return width >= height ? Math.min(width / WIDTH, height / HEIGHT) : Math.min(width / HEIGHT, height / WIDTH);
}

export function rootFontSize(screen: Screen): number {
  return Math.round(baseUnit(screen.width, screen.height) * density(screen) * 100) / 100;
}

/** Hält die Schriftgröße der Wurzel an Fenstergröße und Einstellung. */
export function keepScale(inches: number | null, factor: () => 'auto' | number): () => void {
  const apply = () => {
    const size = rootFontSize({ width: innerWidth, height: innerHeight, inches, factor: factor() });
    document.documentElement.style.fontSize = `${size}px`;
  };
  apply();
  addEventListener('resize', apply);
  return () => removeEventListener('resize', apply);
}
