import { encode } from 'uqr';

export interface QrShape {
  /** Module je Seite, ohne Ruhezone */
  size: number;
  /** ein einziger SVG-Pfad; waagrechte Folgen sind zusammengefasst, damit keine Haarlinien entstehen */
  path: string;
}

/** QR-Code als Pfad, Fehlerkorrektur M (15 %): Fingerabdrücke und Spiegelungen am Fernseher. */
export function qrShape(text: string): QrShape {
  const { data, size } = encode(text, { ecc: 'M', border: 0 });
  let path = '';
  for (let y = 0; y < size; y++) {
    const row = data[y]!;
    for (let x = 0; x < size; x++) {
      if (!row[x]) continue;
      let width = 1;
      while (x + width < size && row[x + width]) width++;
      path += `M${x} ${y}h${width}v1h-${width}z`;
      x += width;
    }
  }
  return { size, path };
}

/** Inhalt eines QR-Codes, der ein Handy mit einem WLAN verbindet */
export function wifiPayload(name: string, password: string, kind: 'WPA' | 'offen'): string {
  const escape = (s: string) => s.replace(/([\\;,:"])/g, '\\$1');
  return kind === 'offen' ? `WIFI:T:nopass;S:${escape(name)};;` : `WIFI:T:WPA;S:${escape(name)};P:${escape(password)};;`;
}
