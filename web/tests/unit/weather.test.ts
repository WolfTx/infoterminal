import { describe, expect, it } from 'vitest';
import { percent } from '../../src/lib/format';
import skyline from '../../src/lib/skyline.json';
import type { Bergwetter, Lawinen, LawinenStufe, Webcam, Wetter } from '../../src/lib/types';
import { avalanches, avalanchesFrom, byElevation, elevation, levelBetween, levelWord, validUntil } from '../../src/lib/weather/avalanche';
import { current, inSentence, isNight, measuredAt, stillValid } from '../../src/lib/weather/current';
import { curve } from '../../src/lib/weather/curve';
import { choose, framesOf, positionOf } from '../../src/lib/weather/frames';
import { panorama, type Box, type Mark, type Panorama } from '../../src/lib/weather/panorama';
import sample from '../muster/wetter.de.json';

const weather = sample.daten as Wetter;
const at = (clock: string, day = '2026-12-23') => new Date(`${day}T${clock}:00+01:00`);
const NOTHING: Wetter = { jetzt: null, tage: [], stunden: [], land: null, berge: [], lawinen: null };

describe('Was vom letzten Stand noch gilt', () => {
  it('beginnt mit den laufenden drei Stunden', () => {
    expect(stillValid(weather, at('12:15')).stunden[0]!.zeit).toBe('2026-12-23T15:00:00+01:00');
    expect(stillValid(weather, at('15:00')).stunden[0]!.zeit).toBe('2026-12-23T15:00:00+01:00');
  });

  it('lässt alte Messwerte und abgelaufene Lawinenstufen fallen', () => {
    const noon = stillValid(weather, at('12:15'));
    expect([noon.jetzt, noon.lawinen, noon.land]).toEqual([weather.jetzt, weather.lawinen, weather.land]);
    const evening = stillValid(weather, at('19:30'));
    expect([evening.jetzt, evening.lawinen, evening.land]).toEqual([null, null, weather.land]);
  });

  it('beginnt nach Mitternacht mit dem neuen Tag und lässt den Text zum alten fallen', () => {
    expect(stillValid(weather, at('23:59')).land).toEqual(weather.land);
    const { tage, berge, land } = stillValid(weather, at('00:00', '2026-12-24'));
    expect([tage[0]!.datum, berge[0]!.datum, land]).toEqual(['2026-12-24', '2026-12-24', null]);
  });

  it('nimmt bis zum neuen Bericht den gestrigen Text zu heute', () => {
    const morning = { ...weather, tage: weather.tage.slice(1), berge: weather.berge.slice(1) };
    expect(stillValid(morning, at('08:00', '2026-12-24')).land).toEqual(weather.land);
    expect(stillValid({ ...morning, berge: [] }, at('08:00', '2026-12-24')).land).toEqual(weather.land);
  });

  it('behält nach Wochen ohne Verbindung nichts', () => {
    expect(stillValid(weather, at('12:00', '2027-01-20'))).toEqual(NOTHING);
  });
});

describe('Lawinenbericht, der gerade gilt', () => {
  const report = { hoechste: 3, stufen: [{ stufe: 3, von: null, bis: null }], gueltigVon: '2026-12-22T17:00:00+01:00', gueltigBis: '2026-12-23T17:00:00+01:00' } as unknown as Lawinen;
  const danger = (iso: string, lawinen: Lawinen | null = report) => avalanches({ ...NOTHING, lawinen }, new Date(iso));

  it('zeigt den gültigen und überbrückt die Zeit bis zum nächsten', () => {
    expect(danger('2026-12-23T12:15:00+01:00')).toBe(report);
    expect(danger('2026-12-23T18:59:00+01:00')).toBe(report);
  });

  it('zeigt im Winter nie eine abgelaufene Stufe', () => {
    expect(danger('2026-12-23T19:01:00+01:00')).toBe('unbekannt');
    expect(danger('2026-12-26T09:00:00+01:00')).toBe('unbekannt');
  });

  it('zeigt keinen, der erst später gilt', () => {
    expect(danger('2026-12-20T12:00:00+01:00')).toBe('unbekannt');
    expect(danger('2026-07-15T10:00:00+02:00')).toBeNull();
  });

  it('nimmt keinen, in dem die höchste Stufe nirgends steht: Das läse sich wie eine Entwarnung', () => {
    const unusable = [{ hoechste: undefined }, { hoechste: 4 }, { stufen: [] }].map((part) => ({ ...report, ...part }) as Lawinen);
    expect(unusable.map((lawinen) => danger('2026-12-23T12:15:00+01:00', lawinen))).toEqual(['unbekannt', 'unbekannt', 'unbekannt']);
  });

  it('zählt beim Laden, wenn er noch gilt; ob einer fehlt, steht erst danach fest', () => {
    const [valid, expired] = ['2026-12-23T12:15:00+01:00', '2026-12-26T09:00:00+01:00'].map((iso) => new Date(iso)) as [Date, Date];
    const source = (loading: boolean, lawinen: Lawinen | null) => ({ data: { ...NOTHING, lawinen }, loading });
    expect(avalanchesFrom(source(true, report), valid)).toBe(report);
    expect([avalanchesFrom(source(true, report), expired), avalanchesFrom(source(true, null), valid), avalanchesFrom({ data: null, loading: true }, valid)]).toEqual([null, null, null]);
    expect([avalanchesFrom(source(false, report), expired), avalanchesFrom({ data: null, loading: false }, valid)]).toEqual(['unbekannt', 'unbekannt']);
    expect(avalanchesFrom({ data: null, loading: false }, new Date('2026-07-15T10:00:00+02:00'))).toBeNull();
  });

  it('unterscheidet fehlende im Winter vom Sommer', () => {
    expect(danger('2027-01-10T10:00:00+01:00', null)).toBe('unbekannt');
    expect(danger('2026-07-15T10:00:00+02:00', null)).toBeNull();
    expect(avalanches(null, new Date('2027-01-10T10:00:00+01:00'))).toBe('unbekannt');
  });
});

describe('Das Wetter jetzt', () => {
  const { jetzt, tage, stunden } = weather;

  it('nimmt den Messwert vor der Vorhersage', () => {
    expect(current(weather)).toEqual({ code: stunden[0]!.code, description: stunden[0]!.beschreibung, temperature: jetzt!.temperatur, station: jetzt });
  });

  it('nimmt ohne Messwert die Vorhersage und nennt dann keine Station', () => {
    expect(current({ ...weather, jetzt: null })).toMatchObject({ temperature: stunden[0]!.temperatur, station: null });
    expect(current({ ...weather, jetzt: { ...jetzt!, temperatur: null } })).toMatchObject({ temperature: stunden[0]!.temperatur, station: null });
    expect(current({ ...NOTHING, tage })).toMatchObject({ code: tage[0]!.code, temperature: null });
  });

  it('nennt zum Messwert die Höhe der Station', () => {
    expect((['de', 'it', 'en'] as const).map((lang) => measuredAt({ ...jetzt!, station: 'Hintermartell', hoehe: 1720 }, lang))).toEqual(['Hintermartell, 1.720\u00a0m', 'Hintermartell, 1.720\u00a0m', 'Hintermartell, 1,720\u00a0m']);
  });

  it('zeigt auch den Messwert allein, ganz ohne Werte aber nichts', () => {
    expect(current({ ...NOTHING, jetzt })).toEqual({ code: undefined, description: '', temperature: jetzt!.temperatur, station: jetzt });
    expect(current(NOTHING)).toBeUndefined();
  });

  it('setzt die Beschreibung klein in den Satz, Nebel nicht', () => {
    expect(['Heiter', 'Bedeckt, mäßiger Schneefall', 'Nebel', 'Hochnebel', 'Poco nuvoloso'].map(inSentence)).toEqual(['heiter', 'bedeckt, mäßiger Schneefall', 'Nebel', 'Hochnebel', 'poco nuvoloso']);
  });

  it('kennt Tag und Nacht aus den Sonnenzeiten, notfalls ohne sie', () => {
    expect(['07:55', '07:56', '16:32', '16:33'].map((clock) => isNight(at(clock), weather.berge))).toEqual([true, false, false, true]);
    expect(['06:59', '07:00', '18:59', '19:00'].map((clock) => isNight(at(clock), []))).toEqual([true, false, false, true]);
  });
});

it('schreibt Prozente nach Landesart', () => {
  expect([percent(77, 'de'), percent(5, 'it'), percent(100, 'en')]).toEqual(['77\u00a0%', '5%', '100%']);
});

describe('Temperaturkurve', () => {
  it('macht aus einem Grad Unterschied keinen Wettersturz', () => {
    expect(curve([3, 3, 3]).points.map((point) => point.y)).toEqual([50, 50, 50]);
    const [first, second] = curve([0, 1]).points;
    expect(first!.y - second!.y).toBeCloseTo(12.5);
  });

  it('nutzt bei großen Unterschieden die ganze Höhe', () => {
    expect(curve([31, 15, 23]).points).toEqual([{ x: 0, y: 0 }, { x: 50, y: 100 }, { x: 100, y: 50 }]);
  });

  it('schwingt zwischen zwei Werten nie über sie hinaus', () => {
    for (const values of [[24, 29, 31, 27, 20, 17, 15, 18], [-14, -15, -23, -23, 5], [0, 2, 1, 0, 0, -1, -1, 0, 2, 5]]) {
      const { path } = curve(values);
      const ends = path.split('C').map((part) => part.replace('M', '').trim().split(' ').map(Number));
      ends.slice(1).forEach(([, y1, , y2, , end], i) => {
        const start = ends[i]!.at(-1)!;
        for (const y of [y1!, y2!]) {
          expect(y).toBeGreaterThanOrEqual(Math.min(start, end!) - 0.01);
          expect(y).toBeLessThanOrEqual(Math.max(start, end!) + 0.01);
        }
      });
    }
  });

  it('wechselt knapp unter null Grad die Farbe', () => {
    expect(curve([5, 0]).freezing).toBe(100 * (0.5 + 3 / 8));
    expect([curve([5, 20]).freezing, curve([-5, -20]).freezing]).toEqual([100, 0]);
  });
});

describe('Bergansicht', () => {
  const NAMES: Record<string, string> = { Hasenöhrl: 'Orecchia di Lepre', Zufrittspitze: 'Gioveretto', Königsspitze: 'Gran Zebrù', Ortler: 'Ortles' };
  const LANGUAGES = [
    { names: {}, freezing: 'Nullgradgrenze', snow: 'Schneefallgrenze' },
    { names: NAMES, freezing: 'Zero termico', snow: 'Limite delle nevicate' },
  ];
  /** Breite, Höhe und Seitenrand in em, dazu die Breite, die der QR-Code frei lässt */
  const SIZES: Record<string, [number, number, number, number]> = {
    fernseher: [106.7, 22.2, 2.2, 77.3],
    tablet: [56, 17, 0.6, 56],
    hochkant: [60, 44.4, 2.2, 60],
    handy: [27.9, 21.7, 1.3, 27.9],
    'kleines Handy': [22.9, 21.7, 1.3, 22.9],
    'Handy quer': [60, 21.7, 1.3, 60],
  };
  const HOME = { name: 'Berghotel Muster', value: '1.270 m', metres: 1270, lon: 10.7814 };
  const LEVELS = Array.from({ length: 107 }, (_, i) => i * 50);
  const day = (values: Partial<Bergwetter>) => ({ ...weather.berge[0]!, nullgrad: null, schneefallgrenze: null, ...values });
  const thousands = (metres: number) => (metres < 1000 ? `${metres}` : `${Math.floor(metres / 1000)}.${String(metres % 1000).padStart(3, '0')}`);

  function draw(size: string, nullgrad: number | null, snow: number | null, { names, freezing, snow: snowName } = LANGUAGES[0]!, further: Bergwetter[] = []): Panorama {
    const [width, height, inset, clear] = SIZES[size]!;
    const marks: Mark[] = [];
    if (nullgrad !== null) marks.push({ kind: 'freezing', name: freezing, value: `${thousands(nullgrad)} m`, metres: nullgrad });
    if (snow !== null) marks.push({ kind: 'snow', name: snowName, value: `${thousands(snow - 100)}–${thousands(snow)} m`, metres: snow - 50 });
    const days = [day({ nullgrad, schneefallgrenze: snow === null ? null : { von: snow - 100, bis: snow } }), ...further];
    return panorama({ width, height, inset, clear, marks, days, names, home: HOME });
  }
  const heightIn = (size: string, view: Panorama) => (metres: number) => ((view.to - metres) / (view.to - view.from)) * SIZES[size]![1];

  /** Alles, was sich überdeckt, aus dem freien Teil ragt, durchstrichen ist oder abseits seiner Linie steht */
  function flaws(size: string, view: Panorama): string[] {
    const [, height, , clear] = SIZES[size]!;
    const toY = heightIn(size, view);
    const labels: [string, Box][] = [
      ...view.steps.map((step): [string, Box] => [`${step.metres} m`, step.label]),
      ...view.summits.map((summit): [string, Box] => [summit.name, summit.label]),
      ...view.marks.flatMap(({ mark, label }): [string, Box][] => (label ? [[mark.name, label]] : [])),
      ...(view.home ? [['Haus', view.home.label] as [string, Box]] : []),
    ];
    const boxes: [string, Box][] = [...labels, ...(view.home ? [['Hauszeichen', view.home.sign] as [string, Box]] : [])];
    const lines = [...view.steps.map(({ metres, segments }) => ({ metres, segments })), ...view.marks.map(({ mark, segments }) => ({ metres: mark.metres, segments }))];
    /** Berühren dürfen sie sich, gerechnet wird mit Kommazahlen. */
    const [near, apart] = [(a: number, b: number) => a < b - 0.01, 0.2];
    const found: string[] = [];
    for (const { mark, label } of view.marks) {
      const y = toY(mark.metres);
      if (!label) found.push(`${mark.name} ohne Beschriftung`);
      else if (label.y > y + apart || label.y + label.h < y - apart) found.push(`${mark.name} abseits der Linie`);
      else if (label.name < 1) found.push(`${mark.name} zu klein`);
    }
    boxes.forEach(([name, a], i) => {
      if (near(a.y, 0) || near(height, a.y + a.h) || near(clear, a.x + a.w)) found.push(`${name} ragt hinaus`);
      for (const [other, b] of boxes.slice(i + 1)) if (near(a.x, b.x + b.w) && near(b.x, a.x + a.w) && near(a.y, b.y + b.h) && near(b.y, a.y + a.h)) found.push(`${name} auf ${other}`);
      for (const { name: peak, stem } of view.summits) {
        if (near(a.x, stem.x) && near(stem.x, a.x + a.w) && near(stem.y, a.y + a.h) && near(a.y, stem.y + stem.h)) found.push(`${name} auf dem Strich zu ${peak}`);
      }
    });
    for (const [name, a] of labels) {
      for (const { metres, segments } of lines) {
        if (near(a.y, toY(metres)) && near(toY(metres), a.y + a.h) && segments.some(([from, to]) => near(from, a.x + a.w) && near(a.x, to))) found.push(`${name} durchstrichen`);
      }
    }
    return found;
  }

  it.each(Object.keys(SIZES))('hält alle Beschriftungen auseinander und im freien Teil, von 0 bis 5300 m: %s', (size) => {
    const found: string[] = [];
    for (const texts of LANGUAGES) {
      for (const nullgrad of LEVELS) {
        for (const snow of [null, nullgrad, nullgrad - 200, nullgrad - 500]) {
          if (snow !== null && snow < 100) continue;
          found.push(...flaws(size, draw(size, nullgrad, snow, texts)).map((flaw) => `${nullgrad}/${snow}: ${flaw}`));
        }
      }
    }
    expect(found).toEqual([]);
  });

  it.each(['fernseher', 'hochkant'])('zeigt immer alle Gipfel und das Haus: %s', (size) => {
    for (const texts of LANGUAGES) {
      for (const nullgrad of LEVELS) {
        for (const snow of [null, Math.max(100, nullgrad - 200)]) {
          const { summits, home } = draw(size, nullgrad, snow, texts);
          expect([summits.length, home !== undefined], `${nullgrad}/${snow}`).toEqual([5, true]);
        }
      }
    }
  });

  it('verdrängt mit der Nullgradgrenze auch auf Tablet und Handy keinen Gipfel und nicht das Haus', () => {
    for (const nullgrad of LEVELS) {
      expect([draw('tablet', nullgrad, null).summits.length, draw('tablet', nullgrad, null).home !== undefined], `${nullgrad}`).toEqual([5, true]);
      const phone = draw('handy', nullgrad, null);
      expect([phone.summits.map((summit) => summit.name), phone.home !== undefined], `${nullgrad}`).toEqual([['Ortler', 'Königsspitze', 'Cevedale'], true]);
    }
  });

  it('macht die Nullgradgrenze zur großen Aussage auf ihrer Linie', () => {
    const smallest = { fernseher: 3, tablet: 3, hochkant: 3, handy: 2.7, 'kleines Handy': 2, 'Handy quer': 3 };
    for (const [size, least] of Object.entries(smallest)) {
      for (const nullgrad of [1600, 2100, 2500]) {
        const view = draw(size, nullgrad, null);
        const { label } = view.marks[0]!;
        expect(label!.value, `${size} ${nullgrad}`).toBeGreaterThanOrEqual(least);
        expect(heightIn(size, view)(nullgrad) - label!.y - label!.h, `${size} ${nullgrad}`).toBeCloseTo(0.15);
      }
    }
  });

  it('hat Silhouette bis an den rechten Rand', () => {
    const last = skyline.ebenen.map((ridge) => ridge.punkte.at(-1)![0]!);
    for (const size of Object.keys(SIZES)) expect(draw(size, 1600, null).end, size).toBeLessThanOrEqual(Math.min(...last));
  });

  it.each(Object.keys(SIZES))('setzt jeden Strich auf eine Spitze der Silhouette: %s', (size) => {
    const view = draw(size, null, null);
    const toX = (share: number) => ((share - view.start) / (view.end - view.start)) * SIZES[size]![0];
    for (const { name, stem } of view.summits) {
      const nearby = skyline.ebenen[0]!.punkte.map(([x, y]) => ({ distance: Math.abs(toX(x!) - stem.x), y: y! })).filter(({ distance }) => distance < 0.5);
      const top = Math.max(...nearby.map(({ y }) => y));
      expect(nearby.find(({ distance }) => distance < 0.001)?.y, name).toBe(top);
      expect(stem.y + stem.h, name).toBeCloseTo(heightIn(size, view)(top));
    }
  });

  it('setzt das Haus auf seine Höhe und den Namen am Stiel darunter, bei einer Grenze dort darüber', () => {
    for (const [nullgrad, side] of [[1600, 1], [null, 1], [900, -1]] as const) {
      const view = draw('fernseher', nullgrad, null);
      const { sign, label, stem } = view.home!;
      expect(sign.y + sign.h / 2).toBeCloseTo(heightIn('fernseher', view)(HOME.metres));
      expect(Math.sign(label.y - sign.y), `${nullgrad}`).toBe(side);
      const [upper, lower] = side > 0 ? [sign, label] : [label, sign];
      expect(stem.y, `${nullgrad}`).toBeCloseTo(upper.y + upper.h);
      expect(stem.y + stem.h, `${nullgrad}`).toBeCloseTo(lower.y);
    }
  });

  it('lässt die Berge stehen, wenn man zwischen den Tagen umschaltet', () => {
    const [today, tomorrow] = [day({ nullgrad: 1600 }), day({ nullgrad: 4600, schneefallgrenze: { von: 300, bis: 400 } })];
    const section = ({ start, end, from, to }: Panorama) => [start, end, from, to];
    expect(section(draw('fernseher', 1600, null, LANGUAGES[0], [tomorrow]))).toEqual(section(draw('fernseher', 4600, 400, LANGUAGES[0], [today])));
  });

  it('wächst mit den Grenzen und kommt ohne sie aus', () => {
    const plain = draw('fernseher', null, null);
    expect(plain.marks).toEqual([]);
    expect(draw('fernseher', 2000, null)).toMatchObject({ from: plain.from, to: plain.to });
    expect(draw('fernseher', 300, null).from).toBeLessThan(200);
    expect(draw('fernseher', 5200, null).to).toBeGreaterThan(5500);
  });

  it('läuft in einem Rahmen fast ohne Breite nicht rückwärts', () => {
    const { start, end } = panorama({ width: 2.6, height: 21.7, inset: 1.3, clear: 2.6, marks: [], days: [day({})], names: {}, home: HOME });
    expect(end).toBeGreaterThan(start);
  });
});

describe('Lawinengefahr', () => {
  const plain = (text: string) => text.replaceAll('\u00a0', ' ');
  const zone = (von: LawinenStufe['von'], bis: LawinenStufe['bis'], stufe: LawinenStufe['stufe'] = 2): LawinenStufe => ({ stufe, von, bis });

  it('nennt die Stufen wie die Warndienste', () => {
    expect([levelWord(1, 'de'), levelWord(5, 'de'), levelWord(3, 'it'), levelWord(4, 'en')]).toEqual(['gering', 'sehr groß', 'marcato', 'high']);
  });

  it('beschreibt die Höhenlage', () => {
    expect(plain(elevation(zone(2200, null), 'de'))).toBe('oberhalb von 2.200 m');
    expect(plain(elevation(zone(null, 'waldgrenze'), 'it'))).toBe('sotto il limite del bosco');
    expect(plain(elevation(zone('waldgrenze', 2600), 'en'))).toBe('above the tree line, below 2,600 m');
    expect(plain(elevation(zone(null, null), 'de'))).toBe('in allen Höhenlagen');
  });

  it('sagt, bis wann der Bericht gilt', () => {
    const report = { ...weather.lawinen!, gueltigBis: '2026-12-31T17:00:00+01:00' };
    const until = (day: string, lang: 'de' | 'it' | 'en') => plain(validUntil(report, at('18:00', day), lang));
    expect([until('2026-12-31', 'de'), until('2026-12-30', 'it'), until('2026-12-30', 'en')]).toEqual(['heute, 17:00 Uhr', 'alle 17:00 di domani', '17:00 tomorrow']);
    expect(until('2026-12-28', 'de')).toMatch(/31\.12\., 17:00 Uhr$/);
    expect(until('2026-12-28', 'it')).toMatch(/^alle 17:00 di .*31\/12$/);
  });

  it('ordnet von oben nach unten', () => {
    expect(byElevation([zone(null, 'waldgrenze', 1), zone('waldgrenze', 2600, 2), zone(2600, null, 3)]).map(({ stufe }) => stufe)).toEqual([3, 2, 1]);
  });

  it('kennt die höchste Stufe, in die ein Weg zwischen zwei Höhen kommt', () => {
    const on = (stufen: LawinenStufe[], low: number, high: number) => levelBetween({ ...weather.lawinen!, stufen }, low, high)?.stufe;
    const usual = [zone('waldgrenze', null, 3), zone(null, 'waldgrenze', 2)];
    expect([on(usual, 1462, 1560), on(usual, 1540, 1999), on(usual, 1540, 2000), on(usual, 2046, 2261)]).toEqual([2, 2, 3, 3]);
    expect([on([zone(null, null, 1)], 660, 900), on([zone(2200, null, 2)], 1462, 1560)]).toEqual([1, undefined]);
    // Nasser Schnee im Frühjahr: unten gefährlicher als oben
    expect(on([zone(null, 2200, 3), zone(2200, null, 2)], 2046, 2261)).toBe(3);
  });
});

describe('Tagesverlauf der Webcam', () => {
  const camera = (count: number, last = '16:00'): Webcam => {
    const end = at(last).getTime();
    const verlauf = Array.from({ length: count }, (_, i) => ({ zeit: new Date(end - (count - 1 - i) * 600_000).toISOString(), url: `${i}.jpg` }));
    const picture = { url: 'jetzt.jpg', breite: 1600, hoehe: 900 };
    return { titel: '', fremdeQuelle: null, beispiel: false, aufgenommen: at(last).toISOString(), gross: picture, klein: picture, verlauf };
  };

  it('beginnt mit dem aktuellen Bild und zeigt es nicht doppelt', () => {
    expect(framesOf(camera(4)).map((frame) => frame.url)).toEqual(['jetzt.jpg', '2.jpg', '1.jpg', '0.jpg']);
    expect(framesOf(camera(0)).map((frame) => frame.url)).toEqual(['jetzt.jpg']);
  });

  it('nennt bei Beispielbildern keine Uhrzeit', () => {
    expect(framesOf(camera(2)).map((frame) => frame.time)).toEqual([at('16:00').toISOString(), at('15:50').toISOString()]);
    expect(framesOf({ ...camera(2), beispiel: true })).toEqual([{ time: null, url: 'jetzt.jpg' }, { time: null, url: '0.jpg' }]);
  });

  it('wählt aus vielen Bildern zwölf und behält das früheste', () => {
    const urls = framesOf(camera(60)).map((frame) => frame.url);
    expect(urls).toHaveLength(12);
    expect(new Set(urls).size).toBe(12);
    expect(urls.at(-1)).toBe('0.jpg');
  });

  it('bleibt beim gewählten Bild, wenn neue dazukommen, und sonst beim aktuellen', () => {
    const [before, after] = [framesOf(camera(4)), framesOf(camera(5, '16:10'))];
    const chosen = choose(before, 2);
    expect([before[2]!.url, positionOf(before, chosen)]).toEqual(['1.jpg', 2]);
    expect(after[positionOf(after, chosen)]!.url).toBe('1.jpg');
    expect(positionOf(after, choose(before, 0))).toBe(0);
    expect(positionOf([], chosen)).toBe(0);

    const samples = framesOf({ ...camera(3), beispiel: true });
    expect(positionOf(samples, choose(samples, 2))).toBe(2);
    expect(positionOf(samples, chosen), 'Die Kamera ist ausgefallen').toBe(0);
  });

  it('nimmt das nächstgelegene, wenn das gewählte beim Verteilen herausfällt', () => {
    const chosen = choose(framesOf(camera(60)), 3)!;
    const after = framesOf(camera(63, '16:30'));
    expect(after.some((frame) => frame.time === chosen.time)).toBe(false);
    const gap = Math.abs(Date.parse(after[positionOf(after, chosen)]!.time!) - Date.parse(chosen.time!));
    expect(gap).toBeLessThanOrEqual(30 * 60_000);
  });
});
