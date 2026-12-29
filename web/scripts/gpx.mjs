/** Kleine Helfer für GPX-Linien. Punkte sind [lon, lat, Höhe, Strecke in m]. */

export function parseGpx(xml) {
  const points = [];
  for (const match of xml.matchAll(/<trkpt\b([^>]*)>([\s\S]*?)<\/trkpt>/g)) {
    const lat = Number(/\blat="([^"]+)"/.exec(match[1])?.[1]);
    const lon = Number(/\blon="([^"]+)"/.exec(match[1])?.[1]);
    const ele = /<ele>([^<]+)<\/ele>/.exec(match[2])?.[1];
    if (Number.isFinite(lat) && Number.isFinite(lon)) points.push([lon, lat, ele === undefined ? NaN : Number(ele)]);
  }
  return points;
}

/** Dieselbe Strecke unter diesem Namen. Ihn zeigt nach dem Laden die Wander-App des Gastes. */
export function withName(xml, name) {
  const text = name.replace(/[&<>]/g, (sign) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' })[sign]);
  return xml.replace(/<(metadata|trk)>(\s*<name>[^<]*<\/name>)?/g, (_, element) => `<${element}>\n<name>${text}</name>`);
}

const RAD = Math.PI / 180;

export function distance([lon1, lat1], [lon2, lat2]) {
  const a = Math.sin(((lat2 - lat1) * RAD) / 2) ** 2 + Math.cos(lat1 * RAD) * Math.cos(lat2 * RAD) * Math.sin(((lon2 - lon1) * RAD) / 2) ** 2;
  return 2 * 6371008.8 * Math.asin(Math.sqrt(a));
}

export function withDistance(points) {
  let sum = 0;
  return points.map((p, i) => {
    if (i > 0) sum += distance(points[i - 1], p);
    return [p[0], p[1], p[2], sum];
  });
}

/**
 * Auf- und Abstieg in Metern. Zählt erst ab 8 m Unterschied zum letzten Umkehrpunkt, sonst
 * summiert sich das Rauschen des Höhenmodells zu Höhenmetern, die niemand geht.
 */
export function climb(points, threshold = 8) {
  let up = 0;
  let down = 0;
  let reference = points[0][2];
  for (const [, , ele] of points) {
    const difference = ele - reference;
    if (difference >= threshold) {
      up += difference;
      reference = ele;
    } else if (difference <= -threshold) {
      down -= difference;
      reference = ele;
    }
  }
  return { up, down };
}

/** Was man in einer Stunde schafft: km in der Ebene, Höhenmeter hinauf und hinunter. Zu Fuß nach DIN 33466, mit dem Rad gröber geschätzt. */
const ON_FOOT = { km: 4, up: 300, down: 500 };
const BY_BIKE = { rennrad: { km: 20, up: 500 }, genuss: { km: 15, up: 500 }, mtb: { km: 10, up: 500 } };

/** Dauer in Minuten ohne Pausen für eine Tour dieser Art (`typ`). Von Strecke und Höhe zählt der kleinere Wert halb. */
export function duration(typ, km, { up, down }) {
  const pace = BY_BIKE[typ] ?? ON_FOOT;
  const flat = km / pace.km;
  const steep = up / pace.up + down / (pace.down ?? Infinity);
  return 60 * (Math.max(flat, steep) + Math.min(flat, steep) / 2);
}

/** Douglas-Peucker mit Toleranz in Metern, behält Anfang und Ende. */
export function simplify(points, tolerance) {
  if (points.length < 3) return points;
  const scaleX = Math.cos(points[0][1] * RAD) * 111320;
  const scaleY = 110540;
  const keep = new Uint8Array(points.length);
  keep[0] = 1;
  keep[points.length - 1] = 1;
  const stack = [[0, points.length - 1]];
  while (stack.length > 0) {
    const [first, last] = stack.pop();
    const [ax, ay] = [points[first][0] * scaleX, points[first][1] * scaleY];
    const [bx, by] = [points[last][0] * scaleX, points[last][1] * scaleY];
    const [dx, dy] = [bx - ax, by - ay];
    const length = dx * dx + dy * dy;
    let worst = tolerance;
    let index = -1;
    for (let i = first + 1; i < last; i++) {
      const [px, py] = [points[i][0] * scaleX, points[i][1] * scaleY];
      const t = length === 0 ? 0 : Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / length));
      // Höhenfehler zählt mit, damit das Profil nicht eckig wird
      const height = points[first][2] + (points[last][2] - points[first][2]) * t;
      const d = Math.max(Math.hypot(px - ax - t * dx, py - ay - t * dy), Math.abs(points[i][2] - height));
      if (d > worst) [worst, index] = [d, i];
    }
    if (index > 0) {
      keep[index] = 1;
      stack.push([first, index], [index, last]);
    }
  }
  return points.filter((_, i) => keep[i]);
}
