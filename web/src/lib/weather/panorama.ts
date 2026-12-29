import skyline from '../skyline.json';
import type { Bergwetter } from '../types';

/**
 * Rechnet die Bergansicht aus: Höhen werden zu Lagen, und die Beschriftungen bekommen Plätze, an
 * denen sich keine zwei überdecken. Maßeinheit ist 1em der Grundschrift, gemessen von links oben.
 */
export interface Box {
  x: number;
  y: number;
  w: number;
  h: number;
}

export interface Mark {
  kind: 'freezing' | 'snow';
  name: string;
  value: string;
  metres: number;
}

export interface Scene {
  width: number;
  height: number;
  /** Seitenrand, um den die Höhenachse eingerückt ist */
  inset: number;
  /** Bis hierher reichen die Beschriftungen; am Terminal steht rechts davon der QR-Code. */
  clear: number;
  /** alle Tage, zwischen denen man umschalten kann: So bleiben die Berge dabei stehen. */
  days: Bergwetter[];
  /** Null- und Schneefallgrenze des gezeigten Tages, die wichtigere zuerst */
  marks: Mark[];
  /** Namen der Gipfel in der gewählten Sprache, soweit sie vom deutschen abweichen */
  names: Record<string, string>;
  home: { name: string; value: string; metres: number; lon: number };
}

type Segments = [from: number, to: number][];

/** Schriftgrößen von Name und Wert; mit `stacked` stehen sie untereinander. */
interface MarkLabel extends Box {
  name: number;
  value: number;
  stacked: boolean;
}

export interface Panorama {
  /** schmale Ansicht: nur die hohen Gipfel, ohne Höhenangabe */
  narrow: boolean;
  /** Ausschnitt der Silhouette in der Breite, siehe Skyline.svelte */
  start: number;
  end: number;
  from: number;
  to: number;
  steps: { metres: number; label: Box; segments: Segments }[];
  marks: { mark: Mark; label: MarkLabel | undefined; segments: Segments }[];
  /** `stem` ist der senkrechte Strich vom Namen zum Berg. */
  summits: { name: string; metres: number; label: Box; stem: Box }[];
  /** `sign` ist das Zeichen auf der Höhe des Hauses, der Name steht am Stiel darunter oder darüber; `short`: nur die Höhe. */
  home: { sign: Box; label: Box; stem: Box; short: boolean } | undefined;
}

/** Schriftgrößen der Grenzen. Die Nullgradgrenze ist die Aussage des Bildes. */
const TEXT = { freezing: { name: 1.6, value: 3 }, snow: { name: 1.25, value: 1.25 } };
const STEPS = [1000, 2000, 3000, 4000];
/**
 * Gipfel von rechts nach links, jeder an der Spitze der Silhouette. Die liegt im vereinfachten
 * Höhenmodell bis zu einige hundert Meter neben der vermessenen und etwas tiefer; `ridge` ist ihre
 * Höhe, denn der Strich soll den Berg treffen.
 */
const SUMMITS = skyline.gipfel
  .map(({ name, hoehe, x }) => {
    const nearby = skyline.ebenen[0]!.punkte.filter(([position]) => Math.abs(position! - x) < 0.02);
    const [top, ridge] = nearby.reduce((highest, point) => (point[1]! > highest[1]! ? point : highest)) as [number, number];
    return { name, metres: hoehe, x: top, ridge };
  })
  .reverse();
const LINE = 1.25;
/** Luft neben einer Beschriftung und zwischen einer Grenze und ihrer Linie */
const AIR = 0.4;
const GAP = 0.15;
/** Hauszeichen: halber Durchmesser und Länge des Stiels */
const SIGN = 1;
const STEM = 0.45;
/** Ausschnitt der Silhouette in Grad östlicher Länge, siehe werkzeuge/silhouette.py */
const EAST = 10.945;
const WEST = 10.505;

/** Reichlich geschätzt: Schmale Buchstaben sind etwa halb so breit wie die übrigen. */
const widthOf = (text: string) => [...text].reduce((sum, letter) => sum + (/[fijlrt.,\s]/.test(letter) ? 0.33 : 0.62), 0);
const overlaps = (a: Box, b: Box) => a.x < b.x + b.w && b.x < a.x + a.w && a.y < b.y + b.h && b.y < a.y + a.h;
const free = (box: Box, taken: Box[]) => !taken.some((other) => overlaps(box, other));

/** Eine waagrechte Linie setzt bei jeder Beschriftung aus, die sie sonst durchstreichen würde. */
function interrupt(y: number, from: number, to: number, boxes: Box[]): Segments {
  const segments: Segments = [];
  let start = from;
  for (const box of boxes.filter((b) => y > b.y && y < b.y + b.h).sort((a, b) => a.x - b.x)) {
    if (box.x > start) segments.push([start, box.x]);
    start = Math.max(start, box.x + box.w);
  }
  if (start < to) segments.push([start, to]);
  return segments.filter(([a, b]) => b - a > 1.5);
}

export function panorama({ width, height, inset, clear, days, marks, names, home }: Scene): Panorama {
  const narrow = width < 45;
  const wide = width > 75;
  const axis = inset + (wide ? 9.3 : 4.2);
  const axisLine = wide ? LINE : 1.05 * LINE;
  const summitLines = (narrow ? 1 : 2) * LINE;
  /** Ganz schmal steht der Name der Königsspitze eine Zeile höher, sonst träfe er den des Ortlers. */
  const raised = (name: string) => (narrow && name === 'Königsspitze' ? 1.4 * LINE : 0);

  // Maßstab: so groß, wie es geht, wenn über und unter jeder Höhe so viel frei bleibt, wie ihre
  // Beschriftung braucht. Die Nullgradgrenze soll auch im Sommer auf ihrer Linie Platz haben.
  const [freezing, snow] = [days.flatMap((day) => day.nullgrad ?? []), days.flatMap((day) => day.schneefallgrenze ?? [])];
  const snowRoom = 1.1 * (narrow ? 2 : 1) * TEXT.snow.value + 2 * GAP;
  const above: [metres: number, room: number][] = [
    ...SUMMITS.map((peak): [number, number] => [peak.metres, 0.7 + summitLines + raised(peak.name) + GAP]),
    ...freezing.map((metres): [number, number] => [metres, 1.1 * TEXT.freezing.value + 2 * GAP]),
    ...snow.map(({ bis }): [number, number] => [bis, snowRoom]),
  ];
  const below: [metres: number, room: number][] = [
    [home.metres, SIGN + STEM + LINE + GAP],
    [STEPS[0]!, axisLine + GAP],
    ...freezing.map((metres): [number, number] => [metres, 1]),
    ...snow.map(({ von, bis }): [number, number] => [(von + bis) / 2, snowRoom]),
  ];
  const metresPerEm = Math.max(...above.flatMap(([high, up]) => below.map(([low, down]) => (high - low) / (height - up - down))));
  const to = Math.max(...above.map(([metres, room]) => metres + room * metresPerEm));
  const from = Math.min(...below.map(([metres, room]) => metres - room * metresPerEm));
  const toY = (metres: number) => (to - metres) / metresPerEm;

  // Ausschnitt: ganz links das Hasenöhrl, rechts so viel, dass auch der Name des Ortlers noch im
  // freien Teil steht. Schmal beginnt er erst mit dem Haus gleich neben der Höhenachse; mindestens
  // 1em, damit er in einem Rahmen fast ohne Breite nicht rückwärts läuft.
  const [ortler, house] = [SUMMITS[0]!.x, (EAST - home.lon) / (EAST - WEST)];
  const last = clear - 2.8;
  const first = axis + SIGN + GAP;
  const emPerShare = narrow ? Math.max(1, (last - first) / (ortler - house)) : Math.min(width, last / ortler);
  const start = narrow ? house - first / emPerShare : 0;
  const toX = (share: number) => (share - start) * emPerShare;

  const steps = STEPS.map((metres) => ({ metres, label: { x: 0, y: toY(metres) - axisLine, w: axis, h: 2 * axisLine } }));

  // Gipfel: Name mitten  über der Spitze, außer hinter der Höhenachse. Ortler und Königsspitze stehen
  // dafür zu nah beisammen und weichen einander aus, der Cevedale rückt nach.
  const summits: Panorama['summits'] = [];
  for (const peak of SUMMITS) {
    const x = toX(peak.x);
    if (x < axis + 2) continue;
    const name = names[peak.name] ?? peak.name;
    const w = Math.max(widthOf(name), narrow ? 0 : widthOf('0.000 m')) + AIR;
    const label = { x: Math.max(axis, x - w / 2), y: toY(peak.metres) - 0.7 - summitLines - raised(peak.name), w, h: summitLines };
    for (const other of summits.filter((summit) => overlaps(label, summit.label))) {
      if (summits.length === 1) other.label.x += (label.x + w - other.label.x) / 2;
      label.x = other.label.x - w;
    }
    if (raised(peak.name)) summits[0]!.label.x = Math.max(summits[0]!.label.x, x + GAP);
    const bottom = label.y + label.h;
    summits.push({ name, metres: peak.metres, label, stem: { x, y: bottom, w: 0, h: toY(peak.ridge) - bottom } });
  }

  // Das Haus steht im Tal vor den Ketten: sein Zeichen auf der wirklichen Höhe, der Name darunter
  // oder, wenn dort eine Grenze verläuft, darüber. Ist für einen langen Namen nirgends Platz, bleibt die Höhe.
  const [homeX, homeY] = [toX(house), toY(home.metres)];
  const crossings = ({ y, h }: Box) => marks.filter((mark) => toY(mark.metres) > y && toY(mark.metres) < y + h).length;
  const homesWith = (text: string, short: boolean) => {
    const w = widthOf(text) + AIR;
    return [homeY + SIGN + STEM, homeY - SIGN - STEM - LINE].map((y) => ({
      sign: { x: homeX - SIGN, y: homeY - SIGN, w: 2 * SIGN, h: 2 * SIGN },
      label: { x: Math.max(axis, homeX - w / 2), y, w, h: LINE },
      stem: { x: homeX, y: y > homeY ? y - STEM : y + LINE, w: 0, h: STEM },
      short,
    })).sort((a, b) => crossings(a.label) - crossings(b.label));
  };
  const homes = [...homesWith(`${home.name} ${home.value}`, false), ...homesWith(home.value, true)];

  const boxesOf = ({ sign, label, stem }: (typeof homes)[number]): Box[] => [sign, label, stem];

  // Grenzen: die Nullgradgrenze steht auf ihrer Linie, die Schneefallgrenze hängt unter ihrer, aber
  // nie eine jenseits der anderen. Bevor sie einen Gipfelnamen oder das Haus verdrängen, wechseln sie
  // die Seite, stehen zweizeilig oder werden etwas kleiner.
  const settled: Box[] = steps.map((step) => step.label);
  const spare = [...summits.map(({ label, stem }) => [label, stem]), boxesOf(homes[0]!), boxesOf(homes[2]!)];
  const settledMarks = marks.map((mark) => {
    const y = toY(mark.metres);
    const others = marks.filter((other) => other !== mark).map((other) => toY(other.metres));
    const text = TEXT[mark.kind];
    const [nameWidth, valueWidth] = [widthOf(mark.name) * text.name, widthOf(mark.value) * text.value];
    const places = [false, true].flatMap((stacked) => {
      const natural = (stacked ? Math.max(nameWidth, valueWidth) : nameWidth + valueWidth) + 2 * AIR;
      const most = Math.min(1, (clear - axis) / natural);
      return [1, 0.9, 0.8].flatMap((shrink) => {
        const size = most * shrink;
        if (text.name * size < 1) return [];
        const [w, h] = [natural * size, 1.1 * ((stacked ? text.name : 0) + text.value) * size];
        const middle = (axis + clear - w) / 2;
        const columns = Array.from({ length: Math.floor(2 * (clear - axis - w) + 1.01) }, (_, i) => axis + i / 2).sort((a, b) => Math.abs(a - middle) - Math.abs(b - middle));
        const [on, under] = [y - GAP - h, y + GAP];
        return (mark.kind === 'freezing' ? [on, under] : [under, on]).flatMap((top, i) =>
          columns.map((x) => ({
            label: { x, y: top, w, h, stacked, name: text.name * size, value: text.value * size },
            cost: i + (stacked ? 2 : 0) + 20 * (1 - shrink),
          })),
        );
      });
    });
    const label = places
      .filter(({ label }) => label.y >= 0 && label.y + label.h <= height && others.every((other) => (other < y ? label.y > other : label.y + label.h < other)) && free(label, settled))
      .map(({ label, cost }) => ({ label, cost: cost + 10 * spare.filter((boxes) => !free(label, boxes)).length }))
      .sort((a, b) => a.cost - b.cost)[0]?.label;
    if (label) settled.push(label);
    return { mark, label };
  });

  const freeSummits = summits.filter(({ label, stem }) => free(label, settled) && free(stem, settled));
  settled.push(...freeSummits.map((summit) => summit.label));
  const freeHome = homes.find((place) => boxesOf(place).every((box) => free(box, settled)));
  if (freeHome) settled.push(freeHome.label);

  const line = (metres: number) => interrupt(toY(metres), axis, width, settled);
  return {
    narrow,
    start,
    end: start + width / emPerShare,
    from,
    to,
    steps: steps.map((step) => ({ ...step, segments: line(step.metres) })),
    marks: settledMarks.map((entry) => ({ ...entry, segments: line(entry.mark.metres) })),
    summits: freeSummits,
    home: freeHome,
  };
}
