import type { HausKontakt, Lang, Tour, TourLinie } from '../types';

/** [lon, lat, …]; weitere Werte (Höhe, Strecke) stören nicht. */
export type LinePoint = readonly [number, number, ...number[]];

export interface MapLine {
  id: string;
  points: readonly LinePoint[];
  /** hervorgehoben; alle anderen treten dann zurück */
  selected?: boolean;
  /** tritt zurück, auch wenn nichts hervorgehoben ist */
  quiet?: boolean;
  /** steht als Schaltfläche auf der Linie */
  number?: number;
  /** Name der Tour, für Vorleseprogramme */
  label?: string;
}

export type MarkerKind = 'start' | 'ziel' | 'einkehr' | 'punkt' | 'haltestelle' | 'parkplatz' | 'haus' | 'ort';

export interface MapMarker {
  id: string;
  lat: number;
  lon: number;
  kind: MarkerKind;
  label: string;
  selected?: boolean;
  /** steht als Schaltfläche an der Stelle, statt Symbol und Name */
  number?: number;
}

/** Am Terminal erscheinen Schrift, Linien und Symbole so viel größer als auf dem Handy (in rem gerechnet). */
export const TERMINAL_SCALE = 1.7;

/** Was die Karte zeigt */
export interface MapContent {
  lang: Lang;
  lines: readonly MapLine[];
  markers: readonly MapMarker[];
}

export interface Spot {
  lon: number;
  lat: number;
}

/** Stelle im Rahmen, von links und von oben */
type Position = [x: number, y: number];

/** [West, Süd, Ost, Nord] */
export type Frame = [number, number, number, number];

/** Ausschnitt der Kartendaten; muss zu REGION in werkzeuge/karten/bauen.sh passen. */
export const REGION: Frame = [10.42, 46.38, 11.25, 46.78];

/** Gipfel, Hütten und Haltestellen; siehe tiles.ts */
export const POINTS = 'karte://punkte';

/** Lage auf der flachen Karte (Mercator), 0 bis 1 über die ganze Erde, y nach Süden */
export function toPlane(lon: number, lat: number): [number, number] {
  return [(lon + 180) / 360, (1 - Math.asinh(Math.tan((lat * Math.PI) / 180)) / Math.PI) / 2];
}

/** Pixel je rem; am Terminal wechselt der Wert mit der Fenstergröße. */
export function pixelsPerRem(): number {
  return parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
}

const METERS_AROUND_EARTH = 40_075_017;

export function metersBetween(a: Spot, b: Spot): number {
  const [ax, ay] = toPlane(a.lon, a.lat);
  const [bx, by] = toPlane(b.lon, b.lat);
  return Math.hypot(ax - bx, ay - by) * METERS_AROUND_EARTH * Math.cos((a.lat * Math.PI) / 180);
}

type Emphasis = Pick<MapLine, 'selected' | 'quiet'>;

/**
 * Wie kräftig etwas erscheint. Eine einzelne Auswahl steht groß da; sind mehrere hervorgehoben,
 * bleiben sie, wie sie sind, und nur die übrigen treten zurück.
 */
export function emphasis(item: Emphasis, all: readonly Emphasis[]): 'normal' | 'quiet' | 'chosen' {
  if (item.quiet) return 'quiet';
  const chosen = all.filter((other) => other.selected).length;
  if (chosen === 0) return 'normal';
  if (!item.selected) return 'quiet';
  return chosen === 1 ? 'chosen' : 'normal';
}

/** Kürzeste Seite des Ausschnitts, damit ein einzelner Punkt nicht bis auf den Hof herangeholt wird */
const MIN_SPAN = 0.012;

/**
 * Rahmen um alles, was gezeigt wird. Neben einer Tour zählt das Haus nicht: Es dient dort der
 * Orientierung und soll eine am Talende nicht klein machen. Bei einem Ort sieht man so den ganzen Weg.
 */
export function frameOf(lines: readonly MapLine[], markers: readonly MapMarker[]): Frame {
  const points: LinePoint[] = lines.flatMap((line) => line.points as LinePoint[]);
  const relevant = points.length > 0 ? markers.filter((marker) => marker.kind !== 'haus') : markers;
  for (const { lon, lat } of relevant) points.push([lon, lat]);
  if (points.length === 0) return [10.66, 46.45, 10.9, 46.64];
  let [west, south, east, north] = [Infinity, Infinity, -Infinity, -Infinity];
  for (const [lon, lat] of points) {
    west = Math.min(west, lon);
    east = Math.max(east, lon);
    south = Math.min(south, lat);
    north = Math.max(north, lat);
  }
  const growLon = Math.max(0, MIN_SPAN * 1.45 - (east - west)) / 2;
  const growLat = Math.max(0, MIN_SPAN - (north - south)) / 2;
  return [west - growLon, south - growLat, east + growLon, north + growLat];
}

/** Freier Rand um die Touren: oben, rechts, unten, links */
export type Margins = [number, number, number, number];

/** Maße des Rahmens und freier Rand, alles in derselben Einheit */
export interface View {
  width: number;
  height: number;
  margins: Margins;
}

/**
 * `margins` in rem, `rem` in der Einheit von Breite und Höhe. Mehr als die Hälfte bekommt der Rand
 * nie: In einem winzigen Rahmen bliebe sonst kein Platz für die Tour.
 */
export function viewOf(width: number, height: number, margins: Margins, rem: number): View {
  const [top, right, bottom, left] = margins.map((value) => value * rem) as Margins;
  const across = Math.min(1, (width * 0.5) / (left + right || 1));
  const down = Math.min(1, (height * 0.5) / (top + bottom || 1));
  return { width, height, margins: [top * down, right * across, bottom * down, left * across] };
}

/**
 * Rechnet Orte in Stellen des Rahmens um, sodass Touren und Marken ihn bis auf den Rand ausfüllen.
 * Genau so liegt danach auch die Karte: Wo ihre Daten enden, rückt sie nicht weiter hinaus.
 */
export function projection(lines: readonly MapLine[], markers: readonly MapMarker[], { width, height, margins: [top, right, bottom, left] }: View): (lon: number, lat: number) => [number, number] {
  const [x0, y0, x1, y1] = planeOf(frameOf(lines, markers));
  const [edgeLeft, edgeTop, edgeRight, edgeBottom] = planeOf(REGION);
  const size = Math.max(width / (edgeRight - edgeLeft), height / (edgeBottom - edgeTop), Math.min((width - left - right) / (x1 - x0), (height - top - bottom) / (y1 - y0)));
  const middleX = left + (width - left - right) / 2 - ((x0 + x1) / 2) * size;
  const middleY = top + (height - top - bottom) / 2 - ((y0 + y1) / 2) * size;
  const originX = Math.min(-edgeLeft * size, Math.max(width - edgeRight * size, middleX));
  const originY = Math.min(-edgeTop * size, Math.max(height - edgeBottom * size, middleY));
  return (lon, lat) => {
    const [x, y] = toPlane(lon, lat);
    return [originX + x * size, originY + y * size];
  };
}

/**
 * Breiter darf ein Rahmen nicht sein, wenn alles darin `inner` hoch Platz haben soll. Weiter hinaus
 * als bis zu den Rändern der Kartendaten geht es nicht, und je flacher der Rahmen, desto näher ist das.
 */
export function widestFrame(lines: readonly MapLine[], markers: readonly MapMarker[], inner: number): number {
  const [, top, , bottom] = planeOf(frameOf(lines, markers));
  const [left, , right] = planeOf(REGION);
  return ((right - left) / (bottom - top)) * inner;
}

/** Ausschnitt auf der flachen Karte: links, oben, rechts, unten */
function planeOf([west, south, east, north]: Frame): [number, number, number, number] {
  return [...toPlane(west, north), ...toPlane(east, south)];
}

/**
 * Sucht für jede Nummer einen Platz auf ihrer Linie, möglichst weit weg von den anderen: Im
 * Talgrund laufen viele Touren übereinander, und verdeckte Nummern kann niemand antippen.
 */
export function numberSpots(lines: readonly MapLine[], markers: readonly MapMarker[]): Map<string, Spot> {
  const spots = new Map<string, Spot>();
  for (const { id, lon, lat, number } of markers) if (number !== undefined) spots.set(id, { lon, lat });

  const [left, top, right, bottom] = planeOf(frameOf(lines, markers));
  /** Ab hier stören sich zwei Nummern nicht mehr. */
  const enough = Math.max(right - left, bottom - top) / 6;

  const fixed = markers.map(({ lon, lat }) => toPlane(lon, lat));
  const numbered = lines.filter(({ number, points }) => number !== undefined && points.length > 0).map((line) => ({ id: line.id, places: placesAlong(line, 40), at: null as Place | null }));
  // Jede Nummer rückt dorthin, wo sie den anderen am wenigsten im Weg ist. Nach einigen Runden stehen alle gut.
  for (let round = 0; round < 10; round++) {
    for (const own of numbered) {
      const others = [...fixed, ...numbered.flatMap(({ at }) => (at && at !== own.at ? [at.plane] : []))];
      let least = Infinity;
      for (const place of own.places) {
        const crowding = others.reduce((sum, [x, y]) => sum + Math.max(0, 1 - Math.hypot(place.plane[0] - x, place.plane[1] - y) / enough) ** 2, 0);
        // Sonst gewinnt die Mitte der Tour.
        const cost = crowding + 0.02 * place.fromMiddle;
        if (cost < least) [own.at, least] = [place, cost];
      }
    }
  }
  for (const { id, at } of numbered) if (at) spots.set(id, at.spot);
  return spots;
}

interface Place {
  spot: Spot;
  plane: [number, number];
  /** 0 in der Mitte der Linie, 1 an ihren Enden */
  fromMiddle: number;
}

/** Stellen auf einer Linie, die sie in `count` gleich lange Stücke teilen */
export function placesAlong({ points }: MapLine, count: number): Place[] {
  if (points.length === 0) return [];
  const corners = points.map(([lon, lat]) => toPlane(lon, lat));
  const lengths = corners.map(([x, y], i) => (i === 0 ? 0 : Math.hypot(x - corners[i - 1]![0], y - corners[i - 1]![1])));
  const total = lengths.reduce((sum, length) => sum + length, 0);
  const places: Place[] = [];
  let passed = 0;
  let next = 1;
  for (let step = 1; step < count; step++) {
    const wanted = (total * step) / count;
    while (next < points.length - 1 && passed + lengths[next]! < wanted) passed += lengths[next++]!;
    const [a, b] = [points[next - 1]!, points[next] ?? points[next - 1]!];
    const t = lengths[next] ? (wanted - passed) / lengths[next]! : 0;
    const spot = { lon: a[0] + (b[0] - a[0]) * t, lat: a[1] + (b[1] - a[1]) * t };
    places.push({ spot, plane: toPlane(spot.lon, spot.lat), fromMiddle: Math.abs((2 * step) / count - 1) });
  }
  return places;
}

/** Durchmesser einer Nummer in rem, auf dem Handy; 0.14 davon sind ringsum heller Rand. */
export const NUMBER = 1.75;

/** Nummer auf der Karte, eine Schaltfläche der Seite */
export interface NumberPin {
  id: string;
  number: number;
  label?: string | undefined;
  look: ReturnType<typeof emphasis>;
  place: Spot;
  /** So weit steht sie neben ihrem Ort, in der Einheit des Rahmens. */
  offset: Position;
  /** Bedeckt sie ihren Ort nicht mehr, läuft sie wie ein Tropfen auf ihn zu: SVG-Pfad um den Ort, sonst leer */
  drop: string;
}

/** Stellt die Nummern auf, jede an ihren Ort. `size` ist ihr Durchmesser in der Einheit des Rahmens. */
export function numberPins({ lines, markers }: Pick<MapContent, 'lines' | 'markers'>, view: View, size: number): NumberPin[] {
  const places = numberSpots(lines, markers);
  const all: readonly (MapLine | MapMarker)[] = [...lines, ...markers];
  const pins = all.flatMap((item) => {
    const { id, number, label } = item;
    const place = places.get(id);
    return place && number !== undefined ? [{ id, number, label, place, look: emphasis(item, all) }] : [];
  });
  const project = projection(lines, markers, view);
  const spots = pins.map(({ place }) => project(place.lon, place.lat));
  const symbols = markers.filter(({ number }) => number === undefined).map(({ lon, lat }) => project(lon, lat));
  const offsets = spread(spots, size, view, symbols);
  return pins.map((pin, i) => ({ ...pin, offset: offsets[i]!, drop: dropOf(offsets[i]!, size) }));
}

/** Kreis um `x`, `y` ohne den hellen Rand, vom Ort aus mit zwei Tangenten zur Spitze ergänzt */
function dropOf([x, y]: Position, size: number): string {
  const away = Math.hypot(x, y);
  if (away < size * 0.45) return '';
  const radius = size * 0.42;
  const along = 1 - (radius / away) ** 2;
  const across = (radius / away) * Math.sqrt(along);
  return `M0 0L${x * along - y * across} ${y * along + x * across}A${radius} ${radius} 0 1 0 ${x * along + y * across} ${y * along - x * across}Z`;
}

/**
 * Rückt auseinander, was sich verdeckt, bis `apart` dazwischen liegt. `fixed` gehört zur Karte und
 * bleibt stehen. Ergebnis ist der Versatz jeder Stelle: so klein wie möglich, und nie hinaus auf
 * den Rand, dort liegen die Schaltflächen.
 */
export function spread(spots: readonly Readonly<Position>[], apart: number, { width, height, margins: [top, right, bottom, left] }: View, fixed: readonly Readonly<Position>[] = []): Position[] {
  const moving = spots.map(([x, y]): Position => [x, y]);
  const all = [...moving, ...fixed.map(([x, y]): Position => [x, y])];
  const rounds = 80;
  for (let round = 0; round < rounds; round++) {
    // Anfangs zieht es jede zurück an ihren Ort, sonst bliebe sie weiter weg als nötig.
    const pull = round < rounds / 2 ? 0.15 : 0;
    moving.forEach((at, i) => {
      at[0] += (spots[i]![0] - at[0]) * pull;
      at[1] += (spots[i]![1] - at[1]) * pull;
    });
    moving.forEach((a, i) => {
      for (let j = i + 1; j < all.length; j++) {
        const b = all[j]!;
        const [dx, dy] = [b[0] - a[0], b[1] - a[1]];
        const distance = Math.hypot(dx, dy);
        if (distance >= apart) continue;
        // Zwei am selben Fleck wissen nicht, wohin; dann entscheidet die Reihenfolge.
        const [ux, uy] = distance > 0 ? [dx / distance, dy / distance] : [Math.cos(j * 2.4), Math.sin(j * 2.4)];
        const both = j < moving.length;
        const push = (apart - distance) / (both ? 2 : 1);
        a[0] -= ux * push;
        a[1] -= uy * push;
        if (both) {
          b[0] += ux * push;
          b[1] += uy * push;
        }
      }
    });
    moving.forEach((at, i) => {
      const [x, y] = spots[i]!;
      at[0] = Math.max(Math.min(left, x), Math.min(Math.max(width - right, x), at[0]));
      at[1] = Math.max(Math.min(top, y), Math.min(Math.max(height - bottom, y), at[1]));
    });
  }
  return moving.map(([x, y], i) => [x - spots[i]![0], y - spots[i]![1]]);
}

/**
 * Was liegt an der angetippten Stelle? Marken gehen vor Linien; ohne Nummer, wie das Haus, dienen
 * sie nur der Orientierung. `reach` ist der Fangbereich in Einheiten der flachen Karte.
 */
export function hit(spot: Spot, reach: number, lines: readonly MapLine[], markers: readonly MapMarker[]): string | null {
  const [x, y] = toPlane(spot.lon, spot.lat);
  let nearest: string | null = null;
  let distance = reach;
  for (const marker of markers) {
    if (marker.number === undefined) continue;
    const [mx, my] = toPlane(marker.lon, marker.lat);
    const d = Math.hypot(mx - x, my - y);
    if (d < distance) [nearest, distance] = [marker.id, d];
  }
  if (nearest) return nearest;
  for (const line of lines) {
    let [ax, ay] = [NaN, NaN];
    for (const point of line.points) {
      const [bx, by] = toPlane(point[0], point[1]);
      const length = (bx - ax) ** 2 + (by - ay) ** 2;
      const t = length > 0 ? Math.min(1, Math.max(0, ((x - ax) * (bx - ax) + (y - ay) * (by - ay)) / length)) : 0;
      const d = Math.hypot(x - ax - t * (bx - ax), y - ay - t * (by - ay));
      if (d < distance) [nearest, distance] = [line.id, d];
      [ax, ay] = [bx, by];
    }
  }
  return nearest;
}

/** So heißt die Karte für Vorleseprogramme. */
export const MAP: Record<Lang, string> = { de: 'Karte', it: 'Mappa', en: 'Map' };

const START: Record<Lang, string> = { de: 'Start', it: 'Partenza', en: 'Start' };
const END: Record<Lang, string> = { de: 'Ziel', it: 'Arrivo', en: 'Finish' };

/**
 * Marken einer Tour: Start, Einkehr und Wegpunkte, das Ziel nur, wenn es woanders liegt, dazu das
 * Haus. Was fast am selben Ort liegt oder gleich heißt, erscheint einmal.
 */
export function tourMarkers(tour: Tour, line: TourLinie | undefined, house: HausKontakt, lang: Lang): MapMarker[] {
  const { lat, lon } = tour.start;
  const fromHouse = metersBetween(tour.start, house) < 150;
  const markers: MapMarker[] = [fromHouse ? { id: 'start', kind: 'haus', label: `${START[lang]}: ${house.name}`, lat, lon } : { id: 'start', kind: 'start', label: START[lang], lat, lon }];
  const add = (marker: MapMarker) => {
    if (!markers.some((m) => m.label === marker.label || metersBetween(m, marker) < 80)) markers.push(marker);
  };
  const last = line?.punkte.at(-1);
  if (last && !tour.rundweg) add({ id: 'ziel', kind: 'ziel', label: END[lang], lon: last[0], lat: last[1] });
  tour.einkehr.forEach(({ name, lat, lon }, i) => {
    if (lat !== undefined && lon !== undefined) add({ id: `einkehr-${i}`, kind: 'einkehr', label: name, lat, lon });
  });
  tour.wegpunkte.forEach(({ name, lat, lon }, i) => add({ id: `punkt-${i}`, kind: 'punkt', label: name, lat, lon }));
  if (!fromHouse) markers.push(houseMarker(house));
  return markers;
}

export function houseMarker({ name, lat, lon }: HausKontakt): MapMarker {
  return { id: 'haus', kind: 'haus', label: name, lat, lon };
}

// ---------------------------------------------------------------------------
// Höhenprofil
// ---------------------------------------------------------------------------

type ProfilePoint = TourLinie['punkte'][number];

/** Stelle auf der Tour: Ort, Höhe in m, Strecke in m ab Start */
export interface ProfileSpot extends Spot {
  height: number;
  distance: number;
}

/**
 * Stelle nach `distance` Metern, zwischen den Punkten der Linie gemittelt: Auf gleichmäßigen
 * Hängen liegen sie weit auseinander, die Marke soll dem Finger trotzdem ohne Sprünge folgen.
 */
export function spotAt(points: readonly ProfilePoint[], distance: number): ProfileSpot {
  let low = 0;
  let high = points.length - 1;
  while (high - low > 1) {
    const middle = (low + high) >> 1;
    if (points[middle]![3] <= distance) low = middle;
    else high = middle;
  }
  const [a, b] = [points[low]!, points[high]!];
  const t = b[3] > a[3] ? Math.min(1, Math.max(0, (distance - a[3]) / (b[3] - a[3]))) : 0;
  const mix = (i: 0 | 1 | 2 | 3) => a[i] + (b[i] - a[i]) * t;
  return { lon: mix(0), lat: mix(1), height: mix(2), distance: mix(3) };
}

/** Weiter weg als das liegt eine Hütte nicht mehr „an“ der Tour. */
const BESIDE_THE_WAY = 400;

/** Einkehr und Wegpunkte in der Reihenfolge der Tour, bei Hin- und Rückweg nur auf dem Hinweg */
export function stopsAlong(points: readonly ProfilePoint[], markers: readonly MapMarker[]): (ProfileSpot & { label: string; id: string })[] {
  return markers
    .filter(({ kind }) => kind === 'einkehr' || kind === 'punkt')
    .flatMap((marker) => {
      const away = points.map(([lon, lat]) => metersBetween(marker, { lon, lat }));
      const nearest = Math.min(...away);
      if (nearest > BESIDE_THE_WAY) return [];
      const [lon, lat, height, distance] = points[away.findIndex((d) => d <= nearest + 40)]!;
      return [{ id: marker.id, label: marker.label, lon, lat, height, distance }];
    })
    .sort((a, b) => a.distance - b.distance);
}

/** Halt am höchsten Punkt: der nächste von allen, die höchstens `reach` Meter davor oder dahinter und kaum tiefer liegen */
export function stopAtTop<T extends ProfileSpot>(stops: readonly T[], [, , height, distance]: ProfilePoint, reach: number): T | undefined {
  const away = (stop: T) => Math.abs(stop.distance - distance);
  return stops.filter((stop) => away(stop) < reach && height - stop.height < 15).sort((a, b) => away(a) - away(b))[0];
}

/** Runde Werte für eine Achse, höchstens `count` Schritte */
export function ticks(from: number, to: number, count: number): number[] {
  const rough = (to - from) / Math.max(1, count);
  const power = 10 ** Math.floor(Math.log10(rough));
  const step = [1, 2, 2.5, 5, 10].map((factor) => factor * power).find((value) => value >= rough) ?? 10 * power;
  const values: number[] = [];
  for (let i = Math.ceil(from / step - 1e-9); i * step <= to + step * 1e-9; i++) values.push(Number((i * step).toFixed(6)));
  return values;
}
