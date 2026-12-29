import { describe, expect, it } from 'vitest';
import type { HausKontakt, Tour, TourLinie } from '../../src/lib/types';
import { emphasis, frameOf, hit, houseMarker, numberPins, numberSpots, projection, REGION, spotAt, spread, stopAtTop, stopsAlong, ticks, toPlane, tourMarkers, viewOf, widestFrame, type MapLine, type MapMarker } from '../../src/lib/map/model';
import { arrange, namePlaces, wrapName } from '../../src/lib/map/names';

const house = { name: 'Berghotel Muster', lat: 46.5574, lon: 10.7848 } as HausKontakt;
const marker = (id: string, lon: number, lat: number, more: Partial<MapMarker> = {}): MapMarker => ({ id, lon, lat, kind: 'punkt', label: id, ...more });
const line = (id: string, points: [number, number][], more: Partial<MapLine> = {}): MapLine => ({ id, points, ...more });
const apart = (a: readonly [number, number], b: readonly [number, number]) => Math.hypot(a[0] - b[0], a[1] - b[1]);

describe('frameOf', () => {
  it('nimmt das Haus nur dazu, wenn keine Tour da ist', () => {
    const home = houseMarker(house);
    expect(frameOf([line('tour', [[10.68, 46.48], [10.72, 46.51]])], [home])).toEqual([10.68, 46.48, 10.72, 46.51]);
    expect(frameOf([], [marker('burg', 10.97, 46.65), home])).toEqual([house.lon, house.lat, 10.97, 46.65]);
  });

  it('zeigt auch um einen einzelnen Ort herum etwas Umgebung', () => {
    const [west, south, east, north] = frameOf([], [marker('a', 10.7, 46.5)]);
    expect(east - west).toBeGreaterThan(0.01);
    expect(north - south).toBeGreaterThan(0.01);
  });
});

describe('projection', () => {
  it('füllt den Rahmen bis auf den Rand', () => {
    const view = viewOf(1000, 600, [3, 3, 6, 3], 16);
    const place = projection([line('tour', [[10.7, 46.5], [10.705, 46.55]])], [], view);
    expect(place(10.705, 46.55)[1]).toBeCloseTo(48);
    expect(place(10.7, 46.5)[1]).toBeCloseTo(600 - 96);
  });

  it('lässt der Tour auch in einem winzigen Rahmen die Hälfte', () => {
    expect(viewOf(100, 60, [3, 3, 6, 3], 16).margins).toEqual([10, 25, 20, 25]);
  });

  it('rückt nicht über die Kartendaten hinaus', () => {
    const [west, south, east, north] = REGION;
    const place = projection([line('tal', [[west + 0.01, south + 0.01], [west + 0.02, north - 0.01]])], [], viewOf(1600, 300, [3, 3, 3, 20], 16));
    expect(place(west, north)[0]).toBeLessThanOrEqual(0.001);
    expect(place(west, north)[1]).toBeLessThanOrEqual(0.001);
    expect(place(east, south)[0]).toBeGreaterThanOrEqual(1599.999);
    expect(place(east, south)[1]).toBeGreaterThanOrEqual(299.999);
  });
});

describe('widestFrame', () => {
  it('ist so breit, dass die kleinste Zoomstufe gerade noch die ganze Tour zeigt', () => {
    // vom Etschtal bis ans Talende, wie die Rennradtour
    const tour = line('tal', [[10.685, 46.49], [10.83, 46.62]]);
    const heightAt = (width: number) => {
      const place = projection([tour], [], viewOf(width, 200, [20, 20, 20, 20], 1));
      return place(10.685, 46.49)[1] - place(10.83, 46.62)[1];
    };
    const widest = widestFrame([tour], [], 160);
    expect(heightAt(widest)).toBeCloseTo(160);
    expect(heightAt(widest * 1.2)).toBeGreaterThan(190);
  });
});

describe('numberSpots', () => {
  it('trennt Nummern auch dann, wenn alle Touren denselben Weg nehmen', () => {
    const way: [number, number][] = [[10.7, 46.5], [10.74, 46.53], [10.79, 46.57]];
    const spots = [...numberSpots([1, 2, 3, 4].map((number) => line(`tour${number}`, way, { number })), []).values()].map(({ lon, lat }) => toPlane(lon, lat));
    // Ein Sechstel des Ausschnitts: am Terminal rund 70 Pixel, eine Nummer ist 48 groß.
    const height = toPlane(10.7, 46.5)[1] - toPlane(10.7, 46.57)[1];
    for (const [i, a] of spots.entries()) for (const b of spots.slice(i + 1)) expect(apart(a, b)).toBeGreaterThan(height / 6.5);
  });

  it('lässt nummerierte Orte, wo sie sind, und vergibt sonst nichts', () => {
    const spots = numberSpots([line('ohne', [[10.7, 46.5], [10.8, 46.6]])], [marker('burg', 10.75, 46.6, { number: 1 }), marker('haus', 10.78, 46.55)]);
    expect([...spots]).toEqual([['burg', { lon: 10.75, lat: 46.6 }]]);
  });

  it('kommt mit einer Linie ohne Ausdehnung zurecht', () => {
    expect(numberSpots([line('punkt', [[10.7, 46.5]], { number: 1 }), line('leer', [], { number: 2 })], []).get('punkt')).toEqual({ lon: 10.7, lat: 46.5 });
  });
});

describe('spread', () => {
  const view = { width: 1000, height: 600, margins: [40, 40, 100, 40] as [number, number, number, number] };
  const place = (spots: [number, number][], fixed: [number, number][] = []) => spread(spots, 48, view, fixed).map(([dx, dy], i): [number, number] => [spots[i]![0] + dx, spots[i]![1] + dy]);

  it('trennt, was sich berührt, und lässt alles andere stehen', () => {
    const [a, b, c] = place([[200, 200], [230, 200], [500, 200]]);
    expect(apart(a!, b!)).toBeGreaterThan(47);
    expect(apart(a!, [200, 200])).toBeLessThan(10);
    expect(c).toEqual([500, 200]);
  });

  it('findet auch im Gedränge um das Haus für jede Nummer einen Platz', () => {
    const house: [number, number] = [500, 300];
    const spots = place([[501, 279], [520, 267], [520, 267], [440, 320], [450, 368]], [house]);
    const all = [...spots, house];
    for (const [i, a] of all.entries()) for (const b of all.slice(i + 1)) expect(apart(a, b)).toBeGreaterThan(46);
    for (const [i, own] of [[501, 279], [520, 267], [520, 267]].entries()) expect(apart(spots[i]!, own as [number, number])).toBeLessThan(60);
  });

  it('schiebt keine Nummer unter die Schaltflächen am unteren Rand', () => {
    for (const [, y] of place([[300, 499], [300, 500], [305, 498]])) expect(y).toBeLessThanOrEqual(500);
  });
});

describe('numberPins', () => {
  const view = { width: 1000, height: 600, margins: [40, 40, 100, 40] as [number, number, number, number] };

  it('zeigt mit einer Spitze hin, sobald eine Nummer neben ihrem Ort steht', () => {
    const spots = [marker('a', 10.7, 46.5, { number: 1 }), marker('b', 10.7, 46.5, { number: 2 }), marker('c', 10.8, 46.55, { number: 3 })];
    const [a, b, c] = numberPins({ lines: [], markers: spots }, view, 48);
    expect(a!.drop).toMatch(/^M0 0L[^NaN]+Z$/);
    expect(b!.drop).toMatch(/^M0 0L[^NaN]+Z$/);
    expect(c).toMatchObject({ id: 'c', number: 3, offset: [0, 0], drop: '' });
  });
});

describe('hit', () => {
  const way = line('tour', [[10.7, 46.5], [10.8, 46.5]]);

  it('findet die nächste Linie, aber nur in Reichweite', () => {
    expect(hit({ lon: 10.75, lat: 46.5001 }, 1e-5, [way], [])).toBe('tour');
    expect(hit({ lon: 10.75, lat: 46.6 }, 1e-5, [way], [])).toBeNull();
  });

  it('zieht nummerierte Marken vor und übergeht das Haus', () => {
    const spot = { lon: 10.75, lat: 46.5 };
    expect(hit(spot, 1e-5, [way], [marker('burg', 10.75, 46.5, { number: 1 })])).toBe('burg');
    expect(hit(spot, 1e-5, [], [marker('haus', 10.75, 46.5)])).toBeNull();
  });
});

describe('emphasis', () => {
  it('hebt eine einzelne Auswahl hervor und lässt bei mehreren nur den Rest zurücktreten', () => {
    const [on, off] = [{ selected: true }, { selected: false }];
    expect([emphasis(off, [off, off]), emphasis(on, [on, off]), emphasis(on, [on, on, off]), emphasis(off, [on, off])]).toEqual(['normal', 'chosen', 'normal', 'quiet']);
  });

  it('lässt zurücktreten, was gerade nicht passt, auch wenn gar nichts passt', () => {
    const [fits, later] = [{ quiet: false }, { quiet: true }];
    expect([emphasis(fits, [fits, later]), emphasis(later, [fits, later]), emphasis(later, [later, later])]).toEqual(['normal', 'quiet', 'quiet']);
  });
});

describe('tourMarkers', () => {
  const tour = {
    start: { name: 'Parkplatz', lat: 46.49, lon: 10.69 },
    rundweg: false,
    einkehr: [{ name: 'Zufallhütte', lat: 46.48, lon: 10.68 }, { name: 'ohne Lage' }],
    wegpunkte: [{ name: 'Zufallhütte', lat: 46.481, lon: 10.682 }, { name: 'Kanzel', lat: 46.485, lon: 10.685 }],
  } as Tour;
  const way = { punkte: [[10.69, 46.49, 2050, 0], [10.7, 46.5, 2100, 1500]] } as TourLinie;

  it('nennt jeden Ort einmal, Start und Ziel in der Sprache des Gastes', () => {
    const labels = (lang: 'de' | 'it') => tourMarkers(tour, way, house, lang).map(({ label }) => label);
    expect(labels('de')).toEqual(['Start', 'Ziel', 'Zufallhütte', 'Kanzel', 'Berghotel Muster']);
    expect(labels('it').slice(0, 2)).toEqual(['Partenza', 'Arrivo']);
  });

  it('zeigt am Haus das Haus, auch wenn die Tour dort beginnt', () => {
    const round = { ...tour, rundweg: true, einkehr: [], wegpunkte: [], start: { ...tour.start, lat: house.lat, lon: house.lon } };
    expect(tourMarkers(round, way, house, 'de')).toEqual([{ id: 'start', kind: 'haus', label: 'Start: Berghotel Muster', lat: house.lat, lon: house.lon }]);
  });
});

describe('Höhenprofil', () => {
  const points: TourLinie['punkte'] = [[10.7, 46.5, 1000, 0], [10.71, 46.5, 1100, 1000], [10.72, 46.5, 1000, 2000]];

  it('mittelt zwischen den Punkten und bleibt auf der Tour', () => {
    expect(spotAt(points, 500)).toMatchObject({ height: 1050, distance: 500 });
    expect(spotAt(points, -5).distance).toBe(0);
    expect(spotAt(points, 9999).distance).toBe(2000);
  });

  it('reiht Halte nach der Strecke und übergeht, was abseits liegt', () => {
    const stops = stopsAlong(points, [marker('hinten', 10.72, 46.5), marker('vorn', 10.71, 46.5), marker('weit weg', 10.71, 46.55), marker('start', 10.7, 46.5, { kind: 'start' })]);
    expect(stops.map(({ id }) => id)).toEqual(['vorn', 'hinten']);
  });

  it('ordnet dem höchsten Punkt den nächsten Halt zu, nicht den ersten', () => {
    const stop = (id: string, distance: number, height: number) => ({ id, distance, height, lon: 10.7, lat: 46.5 });
    const stops = [stop('muehle', 1935, 1918), stop('gasthof', 2181, 1931), stop('kapelle', 2300, 1880)];
    expect(stopAtTop(stops, [10.7, 46.5, 1931, 2190], 300)?.id).toBe('gasthof');
    expect(stopAtTop(stops, [10.7, 46.5, 1931, 2190], 5)).toBeUndefined();
  });

  it('teilt Achsen rund', () => {
    expect(ticks(1033, 2071, 4)).toEqual([1500, 2000]);
    expect(ticks(0, 7.2, 4)).toEqual([0, 2, 4, 6]);
    expect(ticks(0, 0.9, 4)).toEqual([0, 0.25, 0.5, 0.75]);
  });
});

describe('wrapName', () => {
  it('bricht lange Namen in gleichmäßige Zeilen um', () => {
    expect(wrapName('Café Hölderle')).toEqual(['Café Hölderle']);
    expect(wrapName('Start: Berghotel Muster')).toEqual(['Start: Berghotel', 'Muster']);
    expect(wrapName('Hofschank Angerguterkeller, Kastelbell')).toEqual(['Hofschank', 'Angerguterkeller,', 'Kastelbell']);
    expect(wrapName('Donaudampfschifffahrtsgesellschaftskapitän')).toHaveLength(1);
  });
});

describe('namePlaces', () => {
  const view = { width: 1000, height: 600, margins: [40, 40, 100, 40] as [number, number, number, number] };
  // Statt der Karte ein einfaches Raster: Länge und Breite sind hier Pixel.
  const grid = (x: number, y: number): [number, number] => [x, y];
  const first = (lines: MapLine[], x: number, y: number, label = 'Lyfialm') => namePlaces(lines, [marker('a', x, y, { label, kind: 'einkehr' })], view, grid, 20)[0]!.filter((entry) => typeof entry === 'string');

  it('schreibt am liebsten rechts neben die Marke', () => {
    expect(first([], 500, 300)[0]).toBe('left');
  });

  it('weicht am Bildrand aus', () => {
    expect(first([], 970, 300)).not.toContain('left');
    expect(first([], 30, 300)).not.toContain('right');
    expect(first([], 500, 10)).not.toContain('bottom');
  });

  it('lässt Luft zum Rand, solange es woanders Platz gibt', () => {
    // Rechts passte der Name gerade noch hinein, stieße aber fast an.
    const places = first([], 903, 300);
    expect(places[0]).toBe('right');
    expect(places).toContain('left');
  });

  it('zeigt von einer Marke außerhalb des Bildes auch den Namen nicht', () => {
    expect(first([], -40, 300)).toEqual(['right']);
    expect(first([], 1040, 300)).toEqual(['left']);
    expect(first([], 500, -40)).toEqual(['bottom']);
    expect(first([], 500, 640)).toEqual(['top']);
  });

  it('schreibt einen Namen nicht dicht neben eine andere Marke', () => {
    const pair = [marker('oben', 550, 300, { label: 'Gasthof Zufritt', kind: 'einkehr' }), marker('unten', 502, 332, { label: 'Alpengasthof Schönblick', kind: 'einkehr' })];
    // Ein Wegpunkt am selben Ort liegt unter dem Symbol und stört nicht.
    const [upper, lower] = namePlaces([], [...pair, marker('punkt', 496, 336, { label: 'Straßenende' })], view, grid, 20).map((places) => places[0]);
    expect([upper, lower]).toEqual(['left', 'right']);
  });

  it('schreibt nichts hinter die Schaltflächen am unteren Rand', () => {
    expect(first([], 300, 500).some((anchor) => String(anchor).startsWith('top'))).toBe(false);
  });

  it('hält in einem flachen Rahmen nur die Quellenangabe frei', () => {
    const flat = { width: 1000, height: 220, margins: [28, 48, 55, 260] as [number, number, number, number] };
    const places = (x: number, y: number) => namePlaces([], [marker('a', x, y, { label: 'Start', kind: 'start' })], flat, grid, 20)[0]!;
    expect(places(500, 165)[0]).toBe('left');
    expect(places(500, 165)).toContain('top');
    expect(places(880, 205)).not.toContain('left');
    const long = namePlaces([], [marker('a', 500, 150, { label: 'Hofschank Angerguterkeller, Kastelbell', kind: 'einkehr' })], flat, grid, 20)[0]!;
    expect(long.some((anchor) => String(anchor).startsWith('top'))).toBe(false);
  });

  it('gibt einen Platz auch dann an, wenn der Name nirgends ganz hineinpasst', () => {
    expect(first([], 500, 300, 'x'.repeat(200))).toEqual(['left', 'right']);
  });
});

describe('arrange', () => {
  const view = { width: 1000, height: 600, margins: [40, 40, 100, 40] as [number, number, number, number] };
  const place = (markers: MapMarker[], numbers: [number, number][] = []) => arrange([], markers, view, (x, y) => [x, y], 20, numbers).map(({ marker, name }) => [marker.id, name?.anchor ?? null]);
  const start = marker('start', 500, 300, { label: 'Start', kind: 'start' });

  it('lässt einen Namen der Skizze einer Nummer ausweichen, wie auf der Karte', () => {
    expect(place([start])).toEqual([['start', 'left']]);
    expect(place([start], [[540, 300]])).toEqual([['start', 'right']]);
  });

  it('lässt den Namen weg, wenn ringsum alles besetzt ist', () => {
    const around: [number, number][] = [-40, 0, 40].flatMap((dx) => [-40, 0, 40].map((dy): [number, number] => [500 + dx, 300 + dy]));
    expect(place([start], around)).toEqual([['start', null]]);
  });

  it('gibt wichtigen Marken zuerst Platz und zeichnet sie zuoberst', () => {
    const hut = marker('huette', 500, 305, { label: 'Gasthof Zufritt', kind: 'einkehr' });
    expect(place([hut])).toEqual([['huette', 'left']]);
    expect(place([start, hut])).toEqual([['huette', 'right'], ['start', 'left']]);
  });

  it('zeigt keinen Wegpunkt unter einer anderen Marke', () => {
    const point = (x: number) => marker('punkt', x, 300, { label: 'Straßenende', kind: 'punkt' });
    expect(place([start, point(510)]).map(([id]) => id)).toEqual(['start']);
    expect(place([start, point(400)]).map(([id]) => id)).toEqual(['punkt', 'start']);
  });
});
