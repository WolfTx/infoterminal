import { placesAlong, type MapLine, type MapMarker, type View } from './model';

/** Schriftgröße der Namen an den Marken; alle Maße hier sind Vielfache davon. */
export const NAME_SIZE = 13.5;
export const NAME_LEADING = 1.1;
/** längere Namen brechen um */
const NAME_WIDTH = 8;

/**
 * Platz eines Namens, wie MapLibre ihn nennt: Bei „left“ liegt die linke Kante an der Marke, der
 * Name steht also rechts davon, bei „bottom“ darüber.
 */
type Anchor = 'left' | 'right' | 'bottom' | 'top' | 'bottom-left' | 'bottom-right' | 'top-left' | 'top-right';
type Offset = [number, number];
type NamePlaces = [Anchor, Offset, ...(Anchor | Offset)[]];

type Position = [x: number, y: number];
type Box = [left: number, top: number, right: number, bottom: number];
type Project = (lon: number, lat: number) => Position;

interface NamePlace {
  anchor: Anchor;
  offset: Offset;
  /** Fläche, die der Name dort einnimmt */
  box: Box;
}

/** Bei Platzmangel gewinnt die kleinere Zahl. */
export const RANK: Record<MapMarker['kind'], number> = { start: 0, ziel: 1, haus: 2, einkehr: 3, ort: 4, haltestelle: 5, parkplatz: 6, punkt: 7 };

/** Abstand zur Mitte der Marke, daneben und darüber oder darunter */
const GAPS: Partial<Record<MapMarker['kind'], [across: number, down: number]>> = { punkt: [0.7, 0.7], ort: [0.8, 1.1] };
const GAP: [number, number] = [1.05, 1.35];

/** Breite und Höhe der Quellenangabe; am Handy ist sie im Verhältnis größer, das zählt. */
const SOURCE = [8.6, 1.8] as const;

/** So viel Luft bleibt zum Bildrand, wenn es geht. */
const EDGE = 0.5;

/** Halbe Größe der Marken, der Wegpunkte und der Nummern */
const SIGN = 0.85;
const DOT = 0.5;
const DISC = 1;

/** So viel rückt MapLibre einen Namen über oder unter der Marke von selbst wieder heran. */
const BASELINE = 7 / 24;

/** Rechts liest es sich am leichtesten. Woanders steht der Name nur, wenn er dort weniger vom Weg verdeckt. */
const RELUCTANCE: Record<Anchor, number> = { left: 0, right: 0.3, 'bottom-left': 0.6, 'bottom-right': 0.7, bottom: 0.8, top: 1, 'top-left': 1, 'top-right': 1.1 };

/** Buchstabenbreiten der Kartenschrift, in Gruppen; alle übrigen 0.57 */
const WIDTHS: [letters: RegExp, width: number][] = [[/[iljI.,:'’ -]/, 0.26], [/[tfr]/, 0.38], [/[cszvy]/, 0.48], [/[mwMW]/, 0.88], [/\p{Lu}/u, 0.64]];

function widthOf(text: string): number {
  return [...text].reduce((sum, letter) => sum + (WIDTHS.find(([letters]) => letters.test(letter))?.[1] ?? 0.57), 0);
}

/**
 * Bricht einen Namen in möglichst gleich lange Zeilen um. MapLibre könnte das auch, aber dann
 * wüsste hier niemand, wie groß er wird.
 */
export function wrapName(name: string): string[] {
  const whole = widthOf(name);
  const rows = Math.ceil(whole / NAME_WIDTH);
  // Die schmalste Breite, bei der diese Zahl von Zeilen reicht
  for (let limit = whole / rows; limit < whole; limit += 0.25) {
    const lines: string[] = [];
    for (const word of name.split(' ')) {
      const longer = `${lines.at(-1)} ${word}`;
      if (lines.length > 0 && widthOf(longer) <= limit) lines[lines.length - 1] = longer;
      else lines.push(word);
    }
    if (lines.length <= rows) return lines;
  }
  return [name];
}

/**
 * Plätze für den Namen jeder Marke, die besten zuerst; MapLibre nimmt den ersten, an dem noch
 * nichts steht. MapLibre selbst weiß nicht, wo das Bild endet, wo die Schaltflächen liegen und
 * dass der Weg wichtiger ist als sein Name.
 *
 * @param project rechnet Orte in Stellen des Rahmens um
 * @param em Schriftgröße in der Einheit des Rahmens
 */
export function namePlaces(lines: readonly MapLine[], markers: readonly MapMarker[], view: View, project: Project, em: number): NamePlaces[] {
  return rankPlaces(lines, markers, view, project, em).map((places) => places.flatMap(({ anchor, offset }) => [anchor, offset]) as NamePlaces);
}

function rankPlaces(lines: readonly MapLine[], markers: readonly MapMarker[], { width, height, margins }: View, project: Project, em: number): NamePlace[][] {
  const steps = lines.map((line) => placesAlong(line, 200).map(({ spot }) => project(spot.lon, spot.lat)));
  const spots = markers.map(({ lon, lat }) => project(lon, lat));
  // In einem flachen Rahmen liegen die Schaltflächen links neben der Tour, sonst darunter.
  const buttonsBeside = margins[3] > margins[1];

  return markers.map(({ kind, label }, own) => {
    const [across, down] = GAPS[kind] ?? GAP;
    const rows = wrapName(label);
    const [wide, tall] = [Math.max(...rows.map(widthOf)), rows.length * NAME_LEADING];
    const [x, y] = spots[own]!;
    const inset = across * 0.8;
    // Wegpunkte weichen den übrigen Marken, und was auf derselben Stelle liegt, sieht man nicht.
    const others = spots.filter(([px, py], i) => (kind === 'punkt' || markers[i]!.kind !== 'punkt') && Math.hypot(px - x, py - y) > em);
    const offsets: Record<Anchor, Offset> = {
      left: [across, 0],
      right: [-across, 0],
      bottom: [0, -down],
      top: [0, down],
      'bottom-left': [-inset, -down],
      'bottom-right': [inset, -down],
      'top-left': [-inset, down],
      'top-right': [inset, down],
    };
    const places = (Object.keys(offsets) as Anchor[]).map((anchor): NamePlace => {
      const [dx, dy] = offsets[anchor];
      const left = x + (dx - (anchor.endsWith('left') ? 0 : anchor.endsWith('right') ? wide : wide / 2)) * em;
      const top = y + (anchor.startsWith('bottom') ? dy + BASELINE - tall : anchor.startsWith('top') ? dy - BASELINE : -tall / 2) * em;
      return { anchor, offset: [dx, dy], box: [left, top, left + wide * em, top + tall * em] };
    });

    const ranked = places.flatMap((place) => {
      const [left, top, right, bottom] = place.box;
      // Der Platz der Schaltflächen steckt in den Rändern.
      const start = buttonsBeside && bottom > height * 0.65 ? margins[3] * 0.85 : 0;
      const floor = buttonsBeside ? height : height - Math.max(0, Math.min(margins[2] * 0.8, margins[2] - tall * 0.65 * em));
      if (left < start || right > width || top < 0 || bottom > floor) return [];
      // Unten rechts steht die Quelle der Karte.
      if (bottom > height - SOURCE[1] * em && right > width - SOURCE[0] * em) return [];
      const tight = Math.min(left - start, width - right, top, height - bottom) < EDGE * em;
      const hidden = steps.reduce((sum, points) => {
        const inside = points.filter(([px, py]) => px > left && px < right && py > top && py < bottom).length;
        return sum + inside * stepLength(points);
      }, 0);
      // Steht er einer anderen Marke näher als der eigenen, hieße scheinbar diese so. Waagrecht
      // zählt der Abstand halb: Was daneben steht, liest man zusammen.
      const gap = ([px, py]: Position) => Math.hypot(Math.max(left - px, 0, px - right) / 2, Math.max(top - py, 0, py - bottom));
      const misleading = others.some((other) => gap(other) < gap([x, y]) + 0.3 * em);
      return [{ ...place, cost: hidden / em + (misleading ? 4 : 0) + (tight ? 2 : 0) + RELUCTANCE[place.anchor] }];
    });
    if (ranked.length > 0) return ranked.sort((a, b) => a.cost - b.cost);
    // Passt er nirgends ganz ins Bild, steht er daneben. Liegt schon die Marke draußen, bleibt er es
    // auch: Sonst ragte nur sein Ende herein.
    const beyond = x < 0 ? 'right' : x > width ? 'left' : y < 0 ? 'bottom' : y > height ? 'top' : null;
    return places.filter(({ anchor }) => (beyond ? anchor === beyond : anchor === 'left' || anchor === 'right'));
  });
}

interface Sign {
  marker: MapMarker;
  at: Position;
  name: NamePlace | null;
}

/**
 * Marken und Namen für die Skizze, die wichtigsten zuletzt. Sie stehen, wo sie auch auf der Karte
 * stehen: Jeder Name nimmt den ersten Platz, an dem noch nichts ist. Findet er keinen, fehlt er, und
 * ein Wegpunkt unter einer anderen Marke fehlt ganz.
 *
 * @param numbers Stellen der Nummern im Rahmen
 */
export function arrange(lines: readonly MapLine[], markers: readonly MapMarker[], view: View, project: Project, em: number, numbers: readonly Position[] = []): Sign[] {
  const places = rankPlaces(lines, markers, view, project, em);
  const signs = markers
    .map((marker, i) => ({ marker, at: project(marker.lon, marker.lat), places: places[i]! }))
    .filter(({ marker }) => marker.number === undefined)
    .sort((a, b) => RANK[a.marker.kind] - RANK[b.marker.kind]);

  const around = ([x, y]: Position, reach: number): Box => [x - reach * em, y - reach * em, x + reach * em, y + reach * em];
  const taken = [...numbers.map((at) => around(at, DISC)), ...signs.filter(({ marker }) => marker.kind !== 'punkt').map(({ at }) => around(at, SIGN))];
  const free = ([left, top, right, bottom]: Box) => !taken.some((other) => left < other[2] && right > other[0] && top < other[3] && bottom > other[1]);

  return signs
    .flatMap(({ marker, at, places }) => {
      const dot = marker.kind === 'punkt' ? [around(at, DOT)] : [];
      if (!dot.every(free)) return [];
      const name = places.find(({ box }) => free(box)) ?? null;
      taken.push(...dot, ...(name ? [name.box] : []));
      return [{ marker, at, name }];
    })
    .reverse();
}

/** Mittlerer Abstand zwischen zwei Stellen des Weges */
function stepLength(points: readonly Position[]): number {
  let sum = 0;
  for (let i = 1; i < points.length; i++) sum += Math.hypot(points[i]![0] - points[i - 1]![0], points[i]![1] - points[i - 1]![1]);
  return sum / Math.max(1, points.length - 1);
}
