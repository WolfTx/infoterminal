import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { duration, parseGpx, withName } from '../../scripts/gpx.mjs';

const file = readFileSync(join(import.meta.dirname, '../../../inhalte/touren/plimaschlucht.gpx'), 'utf8');
const names = (xml: string) => [...xml.matchAll(/<name>([^<]*)<\/name>/g)].map(([, name]) => name);

describe('GPX zum Herunterladen', () => {
  it('trägt den Namen von der Seite, die Strecke bleibt dieselbe', () => {
    const italian = withName(file, 'Sentiero della Gola del Plima');
    expect(names(italian)).toEqual(['Sentiero della Gola del Plima', 'Sentiero della Gola del Plima']);
    expect(parseGpx(italian)).toEqual(parseGpx(file));
  });

  it('gibt auch einer Strecke ohne Namen einen und verträgt Sonderzeichen', () => {
    expect(withName('<gpx><trk>\n<trkseg/></trk></gpx>', 'Laas & Marmor <neu>')).toBe('<gpx><trk>\n<name>Laas &amp; Marmor &lt;neu&gt;</name>\n<trkseg/></trk></gpx>');
  });

  it('lässt Namen von Wegpunkten in Ruhe', () => {
    expect(names(withName('<gpx><wpt><name>Hütte</name></wpt><trk><name>Alt</name></trk></gpx>', 'Neu'))).toEqual(['Hütte', 'Neu']);
  });
});

describe('Dauer aus Strecke und Höhenmetern', () => {
  it('zählt zu Fuß die größere der beiden Zeiten ganz, die kleinere halb', () => {
    expect(duration('wanderung', 8, { up: 300, down: 0 })).toBe(150);
    expect(duration('winter', 4, { up: 300, down: 500 })).toBe(150);
  });

  it('hängt mit dem Rad von der Art ab, bergab kostet es keine Zeit', () => {
    expect(['rennrad', 'genuss', 'mtb'].map((typ) => duration(typ, 30, { up: 0, down: 900 }))).toEqual([90, 120, 180]);
    expect(duration('mtb', 10, { up: 1000, down: 1000 })).toBe(150);
  });
});
