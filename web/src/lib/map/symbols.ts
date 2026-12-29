import { COLORS, UNIT } from './style';

/**
 * Kartensymbole auf einem Raster von 24 × 24. Ausgefüllte Formen statt der feinen Linien der
 * Oberfläche: Auf der Karte sind sie klein und müssen sich vom Gelände abheben.
 */
interface Shape {
  path: string;
  fill?: string;
  stroke?: string;
  width?: number;
}

interface Drawing {
  /** Kantenlänge im Maßstab der Karte, siehe UNIT */
  size: number;
  shapes: Shape[];
}

const SQUARE = 'M6 1h12a5 5 0 0 1 5 5v12a5 5 0 0 1-5 5H6a5 5 0 0 1-5-5V6a5 5 0 0 1 5-5z';
const ROUND = 'M12 1a11 11 0 1 1 0 22a11 11 0 1 1 0-22z';
const HOUSE = 'M12 5l7.5 6.6h-2V19h-3.7v-4.6h-3.6V19H6.5v-7.4h-2z';
const FLAG = 'M8 5h1.7v.9h8.1l-2.2 3 2.2 3H9.7V19H8z';
const CUTLERY = 'M7 5h1v4h.8V5h1v4h.8V5h1v4.4c0 1.1-.7 2-1.7 2.3V19H8.7v-7.3C7.7 11.4 7 10.5 7 9.4zM16.8 5v14h-1.9v-5.2h-1.4V9.6c0-2.6 1.3-4.3 3.3-4.6z';
const BUS = 'M7.5 5h9A2.5 2.5 0 0 1 19 7.5V17h-1.3v2h-2.4v-2H8.7v2H6.3v-2H5V7.5A2.5 2.5 0 0 1 7.5 5zM7 8v4.5h10V8zM8 14.2a.9.9 0 1 0 0 1.8a.9.9 0 1 0 0-1.8zM16 14.2a.9.9 0 1 0 0 1.8a.9.9 0 1 0 0-1.8z';
const TRAIN = 'M9 4.5h6a3.5 3.5 0 0 1 3.5 3.5v6a3 3 0 0 1-2.2 2.9l1.7 2.6h-2.1L14.3 17H9.7l-1.6 2.5H6l1.7-2.6A3 3 0 0 1 5.5 14V8A3.5 3.5 0 0 1 9 4.5zM7.5 8v3.5h9V8zM12 13.2a1 1 0 1 0 0 2a1 1 0 1 0 0-2z';
const PARKING = 'M8 5h5.3a4.3 4.3 0 0 1 0 8.6h-2.7V19H8zM10.6 7.4v3.8h2.5a1.9 1.9 0 0 0 0-3.8z';

function plate(size: number, path: string, color: string, sign: string): Drawing {
  return {
    size,
    shapes: [
      { path, fill: color, stroke: COLORS.paper, width: 1.6 },
      { path: sign, fill: COLORS.paper },
    ],
  };
}

const DRAWINGS: Record<string, Drawing> = {
  // Grundkarte
  gipfel: { size: 11, shapes: [{ path: 'M12 3.5L21.5 20H2.5z', fill: COLORS.summit, stroke: COLORS.paper, width: 2.5 }] },
  sattel: {
    size: 11,
    shapes: [
      { path: 'M4 4c5 4 5 12 0 16M20 4c-5 4-5 12 0 16', stroke: COLORS.paper, width: 6 },
      { path: 'M4 4c5 4 5 12 0 16M20 4c-5 4-5 12 0 16', stroke: COLORS.summit, width: 3 },
    ],
  },
  huette: plate(15, SQUARE, COLORS.forestSign, HOUSE),
  biwak: plate(12, SQUARE, COLORS.quietSign, HOUSE),
  einkehr: plate(12, SQUARE, COLORS.quietSign, CUTLERY),
  bus: plate(13, SQUARE, COLORS.transit, BUS),
  bahnhof: plate(16, SQUARE, COLORS.transit, TRAIN),

  // Marken der Seite
  'marke-start': plate(23, ROUND, COLORS.route, FLAG),
  'marke-ziel': plate(23, ROUND, COLORS.ink, FLAG),
  'marke-einkehr': plate(21, SQUARE, COLORS.forestSign, CUTLERY),
  'marke-haltestelle': plate(21, SQUARE, COLORS.transit, BUS),
  'marke-parkplatz': plate(21, SQUARE, COLORS.transit, PARKING),
  'marke-haus': plate(23, ROUND, COLORS.route, HOUSE),
  'marke-ort': { size: 17, shapes: [{ path: 'M12 2.5a9.5 9.5 0 1 1 0 19a9.5 9.5 0 1 1 0-19z', fill: COLORS.route, stroke: COLORS.paper, width: 4 }] },
  'marke-punkt': { size: 13, shapes: [{ path: 'M12 3a9 9 0 1 1 0 18a9 9 0 1 1 0-18z', fill: COLORS.paper, stroke: COLORS.route, width: 5 }] },
  /** Zeigt die Gehrichtung. Schmaler als die Linie, sonst sieht sie zerschnitten aus. */
  pfeil: { size: 5, shapes: [{ path: 'M8.5 5l7 7-7 7', stroke: COLORS.paper, width: 4.5 }] },
  /** hält den Platz unter einer Nummer frei, damit dort kein Name der Karte steht */
  platzhalter: { size: 26, shapes: [] },
};

/**
 * Zeichnet ein Symbol genau in der Auflösung, in der es am Bildschirm erscheint.
 * `pixelRatio` ist das Verhältnis der Karte (Bildschirmpunkte je gedachtem Pixel).
 */
export function drawSymbol(id: string, pixelRatio: number): { image: ImageData; pixelRatio: number } | null {
  const drawing = DRAWINGS[id];
  if (!drawing) return null;
  const size = drawing.size * UNIT;
  const width = Math.max(2, Math.round(size * pixelRatio));
  const canvas = document.createElement('canvas');
  canvas.width = canvas.height = width;
  const context = canvas.getContext('2d', { willReadFrequently: true })!;
  context.scale(width / 24, width / 24);
  context.lineCap = context.lineJoin = 'round';
  for (const { path, fill, stroke, width: lineWidth = 1 } of drawing.shapes) {
    const shape = new Path2D(path);
    if (stroke) {
      context.strokeStyle = stroke;
      context.lineWidth = lineWidth;
      context.stroke(shape);
    }
    if (fill) {
      context.fillStyle = fill;
      context.fill(shape, 'evenodd');
    }
  }
  return { image: context.getImageData(0, 0, width, width), pixelRatio: width / size };
}
