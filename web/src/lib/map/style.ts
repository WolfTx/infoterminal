import type { ExpressionSpecification, FilterSpecification, GeoJSONSourceSpecification, LayerSpecification, StyleSpecification, SymbolLayerSpecification } from 'maplibre-gl';
import { emphasis, NUMBER, numberPins, POINTS, projection, REGION, type MapContent, type MapLine, type MapMarker, type NumberPin, type View } from './model';
import { NAME_LEADING, NAME_SIZE, namePlaces, RANK, wrapName } from './names';

/**
 * Der Stil rechnet in „gedachten Pixeln“: Alles ist dreimal so groß gezeichnet, wie es auf einem
 * Handy erscheint, und die Seite verkleinert die Karte wieder (engine.ts). So bleibt es bei einem
 * einzigen Stil: Am Terminal verkleinert sie weniger, dann wachsen Schrift, Linien und Symbole
 * gemeinsam. Und die Karte greift zu feineren Kacheln: Pfade gibt es erst ab Zoom 13, sie sollen
 * aber schon zu sehen sein, wenn eine ganze Tour auf den Bildschirm passt.
 */
export const UNIT = 3;

/** Hausfarbe aus tokens.css, mit festem Wert, falls die Seite sie nicht setzt */
function houseColor(name: string, fallback: string): string {
  return getComputedStyle(document.documentElement).getPropertyValue(`--farbe-${name}`).trim() || fallback;
}

export const COLORS = {
  paper: houseColor('grund', '#f6f5f1'),
  ink: houseColor('anthrazit', '#171717'),
  route: houseColor('akzent', '#2b4fa3'),
  routeQuiet: '#97a9d6',
  forestSign: houseColor('gruen', '#3b6a47'),
  quietSign: '#7d705e',
  transit: '#3f5f7d',
  summit: '#4a3b2c',

  forest: '#d3e0c4',
  scrub: '#e2e9d0',
  meadow: '#eff0dc',
  farmland: '#f2eddb',
  wetland: '#dfe9de',
  rock: '#e9e4da',
  glacier: '#e9f3f7',
  glacierEdge: '#a9cad8',
  settlement: '#eadfce',
  building: '#cfbda5',
  water: '#a6cbd9',
  waterLine: '#7fb1c5',
  waterText: '#2f6780',
  glacierText: '#47788c',
  contour: '#b99a6e',
  contourText: '#8a6d42',
  cliff: '#a8967c',
  road: '#ffffff',
  mainRoad: '#fff3d0',
  roadEdge: '#bfae93',
  track: '#94795a',
  path: '#6e553b',
  rail: '#7a746b',
  border: '#8d7f8f',
  placeText: '#2b2621',
  quietText: '#5d5142',
};

const REGULAR = ['noto-sans-regular'];
const MEDIUM = ['noto-sans-medium'];
const ITALIC = ['noto-sans-italic'];

const px = (value: number) => value * UNIT;

/** Maße, die mit dem Hineinzoomen wachsen: Paare aus Zoomstufe und Größe */
function byZoom(...stops: [zoom: number, size: number][]): ExpressionSpecification {
  return ['interpolate', ['exponential', 1.5], ['zoom'], ...stops.flatMap(([zoom, size]) => [zoom, px(size)])] as unknown as ExpressionSpecification;
}

function oneOf(field: string, ...values: string[]): FilterSpecification {
  return ['in', ['get', field], ['literal', values]];
}

const roads = { source: 'region', 'source-layer': 'roads' } as const;
const landuse = { source: 'region', 'source-layer': 'landuse' } as const;
const water = { source: 'region', 'source-layer': 'water' } as const;

function area(id: string, color: string, ...kinds: string[]): LayerSpecification {
  return { id, type: 'fill', ...landuse, filter: oneOf('kind', ...kinds), paint: { 'fill-color': color } };
}

const TRACK: FilterSpecification = ['all', ['==', ['get', 'kind'], 'path'], ['==', ['get', 'kind_detail'], 'track']];
const CYCLEWAY: FilterSpecification = ['all', ['==', ['get', 'kind'], 'path'], ['==', ['get', 'kind_detail'], 'cycleway']];
/** Gehsteige und Parkplatzgassen lassen die Orte nur unruhig aussehen. */
const FOOTPATH: FilterSpecification = ['all', ['==', ['get', 'kind'], 'path'], ['in', ['get', 'kind_detail'], ['literal', ['path', 'footway', 'steps', 'bridleway', 'pedestrian']]]];
const MAIN_ROAD: FilterSpecification = ['in', ['get', 'kind'], ['literal', ['major_road', 'highway']]];
const MINOR_ROAD: FilterSpecification = ['all', ['==', ['get', 'kind'], 'minor_road'], ['!', ['in', ['get', 'kind_detail'], ['literal', ['driveway', 'alley', 'parking_aisle']]]]];

/** Die Waale des Vinschgaus gehören auf eine Wanderkarte. Kanäle ohne Namen und die „Canali di gronda“ sind Stollen im Berg. */
const WAAL: ExpressionSpecification = ['all', ['in', ['get', 'kind'], ['literal', ['canal', 'ditch', 'drain']]], ['has', 'name'], ['!', ['in', 'Canale', ['get', 'name']]]];
/** Nur Bahnen, mit denen Gäste fahren: Werksbahnen der Stauseen heißen nach dem Betreiber oder gar nicht. */
const CABLE_CAR_NAME: ExpressionSpecification = ['coalesce', ['get', 'name:de'], ['get', 'name'], ''];
const CABLE_CAR: ExpressionSpecification = ['all', ['==', ['get', 'kind'], 'aerialway'], ['!=', CABLE_CAR_NAME, ''], ...['Alperia', 'Privat', 'außer Betrieb'].map((word): ExpressionSpecification => ['!', ['in', word, CABLE_CAR_NAME]])];

/** Kennungen aus Wikidata. Das Dorf heißt in den Kartendaten „Thal“, im Fahrplan und am Schild „Martell Dorf“. */
const MARTELL_DORF = 'Q18474813';
const GOLDRAIN = 'Q1535983';
const LATSCH = 'Q419816';

const IS_LINE: ExpressionSpecification = ['==', ['geometry-type'], 'LineString'];
const IS_RIVER: ExpressionSpecification = ['==', ['get', 'kind'], 'river'];
const IS_STREAM: ExpressionSpecification = ['any', ['==', ['get', 'kind'], 'stream'], WAAL];

const MAIN_WIDTH: [number, number][] = [[10, 1], [12, 1.8], [14, 3.2], [16, 7], [17, 11]];
const MINOR_WIDTH: [number, number][] = [[12, 0.4], [13, 0.8], [14, 1.3], [16, 4], [17, 7.5]];
const widen = (stops: [number, number][], by: number) => byZoom(...stops.map(([zoom, size]): [number, number] => [zoom, size + by]));

/** Gelände, Gewässer und Wege, von unten nach oben */
function ground(): LayerSpecification[] {
  return [
    { id: 'paper', type: 'background', paint: { 'background-color': COLORS.paper } },
    area('meadow', COLORS.meadow, 'meadow', 'grass', 'grassland', 'village_green', 'park', 'garden', 'recreation_ground', 'golf_course'),
    area('farmland', COLORS.farmland, 'farmland', 'allotments'),
    area('rock', COLORS.rock, 'bare_rock', 'sand'),
    area('scrub', COLORS.scrub, 'scrub'),
    area('forest', COLORS.forest, 'forest', 'wood'),
    area('wetland', COLORS.wetland, 'wetland'),
    area('settlement', COLORS.settlement, 'residential', 'commercial', 'industrial', 'school', 'hospital', 'cemetery', 'railway'),
    area('glacier', COLORS.glacier, 'glacier'),
    {
      id: 'relief',
      type: 'hillshade',
      source: 'relief',
      paint: {
        'hillshade-method': 'igor',
        'hillshade-illumination-direction': 315,
        'hillshade-exaggeration': 0.5,
        'hillshade-shadow-color': 'rgba(84, 70, 52, 0.62)',
        'hillshade-highlight-color': 'rgba(255, 255, 255, 0.75)',
      },
    },
    { id: 'glacier-edge', type: 'line', ...landuse, filter: ['==', ['get', 'kind'], 'glacier'], paint: { 'line-color': COLORS.glacierEdge, 'line-width': px(0.7) } },
    {
      id: 'contours',
      type: 'line',
      source: 'contours',
      'source-layer': 'hoehenlinien',
      paint: { 'line-color': COLORS.contour, 'line-width': ['case', ['get', 'haupt'], px(0.8), px(0.4)], 'line-opacity': ['interpolate', ['linear'], ['zoom'], 12, 0.35, 13.5, 0.7] },
    },
    { id: 'cliffs', type: 'line', source: 'region', 'source-layer': 'earth', filter: ['==', ['get', 'kind'], 'cliff'], minzoom: 13.5, paint: { 'line-color': COLORS.cliff, 'line-width': px(0.8) } },

    { id: 'lakes', type: 'fill', ...water, filter: ['==', ['geometry-type'], 'Polygon'], paint: { 'fill-color': COLORS.water, 'fill-outline-color': COLORS.waterLine } },
    {
      id: 'rivers',
      type: 'line',
      ...water,
      filter: ['all', IS_LINE, IS_RIVER],
      layout: { 'line-cap': 'round', 'line-join': 'round' },
      paint: { 'line-color': COLORS.waterLine, 'line-width': byZoom([10, 0.8], [13, 1.6], [16, 4]) },
    },
    {
      id: 'streams',
      type: 'line',
      ...water,
      filter: ['all', IS_LINE, IS_STREAM],
      layout: { 'line-cap': 'round', 'line-join': 'round' },
      paint: { 'line-color': COLORS.waterLine, 'line-width': byZoom([12, 0.5], [14, 0.9], [16, 2]) },
    },
    {
      id: 'borders',
      type: 'line',
      source: 'region',
      'source-layer': 'boundaries',
      filter: oneOf('kind', 'country', 'region'),
      paint: { 'line-color': COLORS.border, 'line-width': px(1.1), 'line-dasharray': [5, 2, 1, 2], 'line-opacity': 0.7 },
    },
    { id: 'buildings', type: 'fill', source: 'region', 'source-layer': 'buildings', minzoom: 13.5, paint: { 'fill-color': COLORS.building } },

    { id: 'minor-road-edges', type: 'line', ...roads, filter: MINOR_ROAD, layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': COLORS.roadEdge, 'line-width': widen(MINOR_WIDTH, 1) } },
    { id: 'main-road-edges', type: 'line', ...roads, filter: MAIN_ROAD, layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': COLORS.roadEdge, 'line-width': widen(MAIN_WIDTH, 1.2) } },
    {
      id: 'tracks',
      type: 'line',
      ...roads,
      filter: TRACK,
      layout: { 'line-join': 'round' },
      // Blendet erst beim Hineinzoomen ein: Die Feldwege der Obstwiesen decken sonst den Talboden zu.
      paint: { 'line-color': COLORS.track, 'line-width': byZoom([12, 0.6], [14, 1.2], [16, 2.2]), 'line-opacity': ['interpolate', ['linear'], ['zoom'], 12.6, 0, 13.4, 0.3, 14.4, 1] },
    },
    {
      id: 'path-edges',
      type: 'line',
      ...roads,
      filter: FOOTPATH,
      minzoom: 12.5,
      layout: { 'line-join': 'round' },
      paint: { 'line-color': COLORS.paper, 'line-width': byZoom([13, 2.4], [15, 3.4], [17, 5]), 'line-opacity': 0.55 },
    },
    {
      id: 'paths',
      type: 'line',
      ...roads,
      filter: FOOTPATH,
      minzoom: 12.5,
      layout: { 'line-join': 'round' },
      paint: { 'line-color': COLORS.path, 'line-width': byZoom([13, 0.95], [15, 1.5], [17, 2.4]), 'line-dasharray': [3, 1.6] },
    },
    {
      id: 'fixed-ropes',
      type: 'line',
      ...roads,
      filter: oneOf('kind_detail', 'via_ferrata', 'ladder'),
      minzoom: 12.5,
      layout: { 'line-cap': 'round' },
      paint: { 'line-color': COLORS.ink, 'line-width': byZoom([13, 1.3], [17, 2.8]), 'line-dasharray': [0.1, 2.2] },
    },
    { id: 'minor-roads', type: 'line', ...roads, filter: MINOR_ROAD, layout: { 'line-cap': 'round', 'line-join': 'round' }, paint: { 'line-color': COLORS.road, 'line-width': byZoom(...MINOR_WIDTH) } },
    { id: 'cycleways', type: 'line', ...roads, filter: CYCLEWAY, layout: { 'line-join': 'round' }, paint: { 'line-color': COLORS.track, 'line-width': byZoom([12, 0.9], [14, 1.4], [16, 2.6]) } },
    {
      id: 'main-roads',
      type: 'line',
      ...roads,
      filter: MAIN_ROAD,
      layout: { 'line-cap': 'round', 'line-join': 'round' },
      // Im Berg verschwindet die Straße nicht, sie wird nur blasser.
      paint: { 'line-color': ['case', ['has', 'is_tunnel'], COLORS.paper, COLORS.mainRoad], 'line-width': byZoom(...MAIN_WIDTH) },
    },
    { id: 'rails', type: 'line', ...roads, filter: ['all', ['==', ['get', 'kind'], 'rail'], ['!=', ['get', 'kind_detail'], 'miniature']], paint: { 'line-color': COLORS.rail, 'line-width': byZoom([10, 0.9], [14, 1.8], [16, 3]) } },
    {
      id: 'rail-sleepers',
      type: 'line',
      ...roads,
      filter: ['all', ['==', ['get', 'kind'], 'rail'], ['!=', ['get', 'kind_detail'], 'miniature']],
      minzoom: 11.5,
      paint: { 'line-color': COLORS.paper, 'line-width': byZoom([12, 0.5], [14, 0.9], [16, 1.6]), 'line-dasharray': [4, 4] },
    },
    { id: 'cable-cars', type: 'line', ...roads, filter: CABLE_CAR, minzoom: 11.5, paint: { 'line-color': COLORS.rail, 'line-width': byZoom([12, 0.7], [16, 1.4]) } },
    // Querstriche: das übliche Zeichen für eine Seilbahn
    { id: 'cable-car-ticks', type: 'line', ...roads, filter: CABLE_CAR, minzoom: 11.5, paint: { 'line-color': COLORS.rail, 'line-width': byZoom([12, 4], [16, 7]), 'line-dasharray': [0.2, 1.8] } },
  ];
}

const ROUTE_WIDTH: [number, number][] = [[10, 2.2], [12, 3], [14, 3.8], [16, 5.5]];

/** Touren: erst die zurücktretenden, darüber die gewählte, jede mit hellem Rand */
function routes(): LayerSpecification[] {
  const line = (id: string, state: 'normal' | 'quiet' | 'chosen', color: string, by: number): LayerSpecification => ({
    id,
    type: 'line',
    source: 'routes',
    filter: ['==', ['get', 'state'], state],
    layout: { 'line-cap': 'round', 'line-join': 'round' },
    paint: { 'line-color': color, 'line-width': widen(ROUTE_WIDTH, by) },
  });
  return [
    line('quiet-route-edges', 'quiet', COLORS.paper, 1.4),
    line('quiet-routes', 'quiet', COLORS.routeQuiet, -0.6),
    line('route-edges', 'normal', COLORS.paper, 2.4),
    line('routes', 'normal', COLORS.route, 0),
    line('chosen-route-edge', 'chosen', '#ffffff', 4.4),
    line('chosen-route', 'chosen', COLORS.route, 1.4),
    {
      id: 'route-direction',
      type: 'symbol',
      source: 'routes',
      filter: ['==', ['get', 'state'], 'chosen'],
      minzoom: 11.5,
      layout: { 'symbol-placement': 'line', 'symbol-spacing': px(70), 'icon-image': 'pfeil', 'icon-allow-overlap': true, 'icon-ignore-placement': true },
    },
  ];
}

/** Namen und Symbole. Die unwichtigen zuerst: Bei Platzmangel gewinnt, was weiter hinten steht. */
function labels({ lang, lines, markers }: MapContent, pins: readonly NumberPin[], view: View): LayerSpecification[] {
  const own = lang === 'it' ? 'it' : 'de';
  const pointName: ExpressionSpecification = ['get', own];
  const tileName: ExpressionSpecification = ['coalesce', ['get', `name:${own}`], ['get', 'name']];
  // de-DE statt de-IT und it-IT: Nur so steht der Punkt auch in vierstelligen Höhen (2.264 m).
  const height: ExpressionSpecification = ['number-format', ['get', 'hoehe'], { locale: lang === 'en' ? 'en-GB' : 'de-DE' }];
  const nameAndHeight: ExpressionSpecification = ['case', ['has', 'hoehe'], ['format', pointName, {}, '\n', {}, height, { 'font-scale': 0.9 }], pointName];
  const halo = { 'text-halo-color': COLORS.paper, 'text-halo-width': px(1.3), 'text-halo-blur': px(0.3) };

  // Steht eine Marke der Seite auf einer Hütte, soll die Karte dieselbe Hütte nicht noch einmal nennen.
  const covered = markers.filter((marker) => marker.kind !== 'start' && marker.kind !== 'haltestelle' && marker.kind !== 'parkplatz').map(({ lon, lat }) => [lon, lat]);
  const points = (kind: string): ExpressionSpecification => {
    const type: ExpressionSpecification = ['==', ['get', 'art'], kind];
    const visible: ExpressionSpecification = ['<=', ['coalesce', ['get', 'ab'], 0], ['zoom']];
    return covered.length > 0 ? ['all', type, visible, ['>', ['distance', { type: 'MultiPoint', coordinates: covered }], 180]] : ['all', type, visible];
  };
  const beside: SymbolLayerSpecification['layout'] = { 'text-variable-anchor': ['left', 'right', 'bottom', 'top'], 'text-justify': 'auto', 'text-line-height': 1.1 };

  const places = { source: 'region', 'source-layer': 'places' } as const;
  const placeName: ExpressionSpecification = ['match', ['get', 'wikidata'], MARTELL_DORF, lang === 'it' ? 'Martello Paese' : 'Martell Dorf', tileName];
  // Ebenso ein Dorf, das schon als Wegpunkt dasteht.
  const said = markers.filter(({ number }) => number === undefined).map(({ label }) => label);
  const settlement = (...kinds: string[]): ExpressionSpecification => ['all', ['in', ['get', 'kind_detail'], ['literal', kinds]], ['!', ['in', placeName, ['literal', said]]]];

  // Name an der Marke; die Plätze dafür stehen in names.ts.
  const named: SymbolLayerSpecification['layout'] = {
    'text-field': ['get', 'label'],
    'text-font': MEDIUM,
    'text-size': px(NAME_SIZE),
    // Umbrochen sind sie schon.
    'text-max-width': 99,
    'text-line-height': NAME_LEADING,
    'text-justify': 'auto',
    'text-variable-anchor-offset': byIndex(namePlaces(lines, markers, view, projection(lines, markers, view), px(NAME_SIZE)), ['left', [1, 0]]),
  };

  return [
    {
      id: 'contour-heights',
      type: 'symbol',
      source: 'contours',
      'source-layer': 'hoehenlinien',
      filter: ['get', 'haupt'],
      minzoom: 13,
      layout: { 'symbol-placement': 'line', 'symbol-spacing': px(260), 'text-field': ['number-format', ['get', 'hoehe'], { locale: lang === 'en' ? 'en-GB' : 'de-DE' }], 'text-font': REGULAR, 'text-size': px(11), 'text-padding': px(12) },
      paint: { 'text-color': COLORS.contourText, ...halo },
    },
    {
      id: 'field-names',
      type: 'symbol',
      ...places,
      filter: ['in', ['get', 'kind_detail'], ['literal', ['farm', 'isolated_dwelling', 'locality']]],
      minzoom: 14,
      layout: { 'text-field': tileName, 'text-font': REGULAR, 'text-size': px(11.5), 'text-max-width': 8, 'text-padding': px(4) },
      paint: { 'text-color': COLORS.quietText, ...halo },
    },
    {
      id: 'stream-names',
      type: 'symbol',
      ...water,
      filter: ['all', IS_LINE, ['has', 'name'], ['any', IS_RIVER, IS_STREAM]],
      minzoom: 12.5,
      layout: { 'symbol-placement': 'line', 'symbol-spacing': px(300), 'text-field': tileName, 'text-font': ITALIC, 'text-size': px(11.5), 'text-letter-spacing': 0.04, 'text-padding': px(10) },
      paint: { 'text-color': COLORS.waterText, ...halo },
    },
    {
      id: 'restaurants',
      type: 'symbol',
      source: 'points',
      filter: points('einkehr'),
      minzoom: 14.5,
      layout: { 'icon-image': 'einkehr', 'text-field': pointName, 'text-font': REGULAR, 'text-size': px(11.5), 'text-optional': true, 'text-radial-offset': 0.8, ...beside },
      paint: { 'text-color': COLORS.quietText, ...halo },
    },
    {
      id: 'saddles',
      type: 'symbol',
      source: 'points',
      filter: points('sattel'),
      minzoom: 13,
      layout: { 'icon-image': 'sattel', 'text-field': nameAndHeight, 'text-font': REGULAR, 'text-size': px(11.5), 'text-optional': true, 'text-radial-offset': 0.7, ...beside },
      paint: { 'text-color': COLORS.summit, ...halo },
    },
    {
      id: 'glaciers',
      type: 'symbol',
      source: 'points',
      filter: points('gletscher'),
      minzoom: 12,
      layout: { 'text-field': pointName, 'text-font': ITALIC, 'text-size': px(12), 'text-max-width': 7 },
      paint: { 'text-color': COLORS.glacierText, 'text-halo-color': COLORS.glacier, 'text-halo-width': px(1.3) },
    },
    {
      id: 'lake-names',
      type: 'symbol',
      source: 'points',
      filter: points('see'),
      layout: { 'text-field': pointName, 'text-font': ITALIC, 'text-size': px(12), 'text-max-width': 7 },
      paint: { 'text-color': COLORS.waterText, ...halo },
    },
    {
      id: 'bus-stops',
      type: 'symbol',
      source: 'points',
      filter: points('bus'),
      minzoom: 13,
      layout: {
        'icon-image': 'bus',
        'icon-padding': px(3),
        'text-field': ['step', ['zoom'], '', 14.5, pointName],
        'text-font': REGULAR,
        'text-size': px(11.5),
        'text-optional': true,
        'text-radial-offset': 0.85,
        ...beside,
      },
      paint: { 'text-color': COLORS.transit, ...halo },
    },
    {
      id: 'shelters',
      type: 'symbol',
      source: 'points',
      filter: points('biwak'),
      minzoom: 12.5,
      layout: { 'icon-image': 'biwak', 'text-field': nameAndHeight, 'text-font': REGULAR, 'text-size': px(11.5), 'text-optional': true, 'text-radial-offset': 0.8, ...beside },
      paint: { 'text-color': COLORS.quietText, ...halo },
    },
    {
      id: 'hamlets',
      type: 'symbol',
      ...places,
      filter: settlement('hamlet'),
      minzoom: 12.5,
      layout: { 'text-field': tileName, 'text-font': REGULAR, 'text-size': px(12.5), 'text-max-width': 8, 'text-padding': px(4) },
      paint: { 'text-color': COLORS.placeText, ...halo },
    },
    {
      id: 'summits',
      type: 'symbol',
      source: 'points',
      filter: points('gipfel'),
      layout: { 'icon-image': 'gipfel', 'text-field': nameAndHeight, 'text-font': MEDIUM, 'text-size': px(12), 'text-radial-offset': 0.65, 'symbol-sort-key': ['get', 'rang'], 'icon-padding': px(4), ...beside },
      paint: { 'text-color': COLORS.summit, ...halo },
    },
    {
      id: 'huts',
      type: 'symbol',
      source: 'points',
      filter: points('huette'),
      minzoom: 12,
      layout: { 'icon-image': 'huette', 'icon-size': ['interpolate', ['linear'], ['zoom'], 12, 0.7, 13.5, 1], 'text-field': ['step', ['zoom'], '', 13, nameAndHeight], 'text-font': MEDIUM, 'text-size': px(12), 'text-optional': true, 'text-radial-offset': 0.9, 'text-max-width': 8, ...beside },
      paint: { 'text-color': COLORS.forestSign, ...halo },
    },
    {
      id: 'stations',
      type: 'symbol',
      source: 'points',
      filter: points('bahnhof'),
      minzoom: 11.5,
      layout: { 'icon-image': 'bahnhof' },
    },
    {
      id: 'villages',
      type: 'symbol',
      ...places,
      filter: settlement('village'),
      layout: {
        'text-field': placeName,
        'text-font': MEDIUM,
        'text-size': byZoom([10, 12.5], [14, 16]),
        'text-max-width': 8,
        'text-padding': px(4),
        'text-variable-anchor': ['center', 'top', 'bottom', 'left', 'right'],
        'text-radial-offset': 0.4,
        // Bei Platzmangel gewinnt, wo Bus und Bahn zum Hotel halten, danach der größere Ort.
        'symbol-sort-key': ['match', ['get', 'wikidata'], [MARTELL_DORF, GOLDRAIN, LATSCH], -1e6, ['-', ['coalesce', ['get', 'population'], 0]]],
      },
      paint: { 'text-color': COLORS.placeText, ...halo },
    },
    {
      id: 'towns',
      type: 'symbol',
      ...places,
      filter: settlement('town', 'city'),
      layout: { 'text-field': tileName, 'text-font': MEDIUM, 'text-size': byZoom([10, 15], [14, 20]), 'text-max-width': 8 },
      paint: { 'text-color': COLORS.placeText, ...halo },
    },
    // Wegpunkte weichen den wichtigeren Marken und erscheinen beim Hineinzoomen. Diese stehen immer
    // da; weil ihre Symbole zuoberst liegen, bekommen sie zuerst Platz, und kein Name verdeckt eines.
    // Liegt eine Hütte am Start, steht dessen Symbol über ihrem.
    { id: 'waypoints', type: 'symbol', source: 'markers', filter: IS_WAYPOINT, layout: { ...sign, ...named, 'text-optional': true }, paint: signPaint },
    { id: 'marker-names', type: 'symbol', source: 'markers', filter: IS_MARKER, layout: { 'symbol-sort-key': ['get', 'rank'], ...named }, paint: signPaint },
    { id: 'markers', type: 'symbol', source: 'markers', filter: IS_MARKER, layout: { ...sign, 'icon-allow-overlap': true, 'symbol-sort-key': ['-', ['get', 'rank']] } },
    // Die Nummern selbst sind Schaltflächen der Seite; hier wird nur ihr Platz frei gehalten.
    { id: 'numbers', type: 'symbol', source: 'markers', filter: IS_NUMBER, layout: { 'icon-image': 'platzhalter', 'icon-allow-overlap': true, 'icon-offset': byIndex(pins.map(({ offset }) => offset), [0, 0]) } },
  ];
}

const IS_NUMBER: ExpressionSpecification = ['==', ['get', 'kind'], 'nummer'];
const IS_WAYPOINT: ExpressionSpecification = ['==', ['get', 'kind'], 'punkt'];
const IS_MARKER: ExpressionSpecification = ['!', ['any', IS_NUMBER, IS_WAYPOINT]];

/** Marken der Seite */
const sign: SymbolLayerSpecification['layout'] = { 'icon-image': ['concat', 'marke-', ['get', 'kind']], 'symbol-sort-key': ['get', 'rank'] };
const signPaint: SymbolLayerSpecification['paint'] = { 'text-color': COLORS.ink, 'text-halo-color': '#ffffff', 'text-halo-width': px(1.8), 'text-halo-blur': px(0.2) };

/** Für jede Marke ein eigener Wert, nach ihrem `index` */
function byIndex(values: readonly unknown[], otherwise: unknown): ExpressionSpecification {
  const choices = values.flatMap((value, i) => [i, ['literal', value]]);
  return (choices.length > 0 ? ['match', ['get', 'index'], ...choices, ['literal', otherwise]] : ['literal', otherwise]) as unknown as ExpressionSpecification;
}

function routeData(lines: readonly MapLine[]): GeoJSONSourceSpecification {
  return {
    type: 'geojson',
    data: {
      type: 'FeatureCollection',
      features: lines.map((line) => ({
        type: 'Feature',
        geometry: { type: 'LineString', coordinates: line.points.map(([lon, lat]) => [lon, lat]) },
        // Eine einzelne Tour ist immer die gewählte.
        properties: { state: lines.length === 1 ? 'chosen' : emphasis(line, lines) },
      })),
    },
    // Serpentinen sollen auch herausgezoomt Serpentinen bleiben.
    tolerance: 0.2,
  };
}

function markerData(markers: readonly MapMarker[], pins: readonly NumberPin[]): GeoJSONSourceSpecification {
  const point = (lon: number, lat: number, properties: Record<string, unknown>) => ({ type: 'Feature' as const, geometry: { type: 'Point' as const, coordinates: [lon, lat] }, properties });
  return {
    type: 'geojson',
    data: {
      type: 'FeatureCollection',
      features: [
        ...markers.flatMap(({ lon, lat, kind, label, number }, index) => (number === undefined ? [point(lon, lat, { index, kind, label: wrapName(label).join('\n'), rank: RANK[kind] })] : [])),
        ...pins.map(({ place: { lon, lat } }, index) => point(lon, lat, { index, kind: 'nummer' })),
      ],
    },
  };
}

/**
 * Die ganze Karte als Stil, samt Touren und Marken. Ändert sich etwas, wird der Stil neu gebaut
 * und MapLibre übernimmt nur die Unterschiede.
 */
export function mapStyle(content: MapContent, view: View): StyleSpecification {
  const pins = numberPins(content, view, px(NUMBER * 16));
  return {
    version: 8,
    glyphs: `${location.origin}/karten/schrift/{fontstack}/{range}.pbf`,
    // Namen blenden schnell um, sonst wirkt die Karte beim Zoomen träge.
    transition: { duration: 200, delay: 0 },
    sources: {
      region: { type: 'vector', tiles: ['karte://region/{z}/{x}/{y}'], bounds: REGION, minzoom: 8, maxzoom: 15, sparse: true },
      relief: { type: 'raster-dem', tiles: ['karte://gelaende/{z}/{x}/{y}'], bounds: REGION, minzoom: 8, maxzoom: 12, tileSize: 512, encoding: 'terrarium' },
      contours: { type: 'vector', tiles: ['karte://hoehenlinien/{z}/{x}/{y}'], bounds: REGION, minzoom: 11, maxzoom: 12 },
      points: { type: 'geojson', data: POINTS, maxzoom: 15 },
      routes: routeData(content.lines),
      markers: markerData(content.markers, pins),
    },
    layers: [...ground(), ...routes(), ...labels(content, pins, view)],
  };
}
