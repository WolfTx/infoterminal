export interface Curve {
  /** Lage der Werte in Prozent der Fläche, y von oben */
  points: { x: number; y: number }[];
  /** SVG-Pfad im Koordinatenraum 0 0 100 100 */
  path: string;
  /** Höhe des Farbwechsels in Prozent, auf die Fläche begrenzt: 0 = alles Frost, 100 = kein Frost */
  freezing: number;
}

/** Grad, die die Fläche mindestens abdeckt; sonst sähe ein Grad Unterschied wie ein Wettersturz aus. */
const MIN_RANGE = 8;

/** Temperaturkurve durch mindestens zwei Werte. Die Linie schwingt zwischen den Punkten nie über. */
export function curve(values: number[]): Curve {
  const high = Math.max(...values);
  const low = Math.min(...values);
  const range = Math.max(high - low, MIN_RANGE);
  const toY = (value: number) => 50 + (((high + low) / 2 - value) / range) * 100;
  const step = 100 / (values.length - 1);
  const points = values.map((value, i) => ({ x: i * step, y: toY(value) }));

  // Steigung je Punkt: harmonisches Mittel der Nachbarabschnitte, an Hoch- und Tiefpunkten waagrecht
  const rise = points.slice(1).map((point, i) => point.y - points[i]!.y);
  const slope = points.map((_, i) => {
    const before = rise[i - 1] ?? rise[i]!;
    const after = rise[i] ?? before;
    return before * after > 0 ? (2 * before * after) / (before + after) : 0;
  });
  const at = (x: number, y: number) => `${x.toFixed(2)} ${y.toFixed(2)}`;
  const path = points.map(({ x, y }, i) => {
    if (i === 0) return `M${at(x, y)}`;
    const last = points[i - 1]!;
    return `C${at(last.x + step / 3, last.y + slope[i - 1]! / 3)} ${at(x - step / 3, y - slope[i]! / 3)} ${at(x, y)}`;
  });
  // Knapp unter null Grad, sonst wäre ein Stück genau auf null halb warm und halb Frost.
  return { points, path: path.join(''), freezing: Math.min(100, Math.max(0, toY(-0.5))) };
}
