/**
 * Alles, was MapLibre braucht. Die Seite lädt diese Datei erst, wenn wirklich eine Karte
 * erscheint: Sie ist mit Abstand das größte Stück der App.
 */
import 'maplibre-gl/dist/maplibre-gl.css';
// „worker“ statt nur „url“: So endet die gebaute Datei auf .js, und jeder Server liefert sie mit dem richtigen Typ.
import workerUrl from 'maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url';
import { Map as MapLibre, Marker, prewarm, setWorkerUrl } from 'maplibre-gl';
import { frameOf, hit, MAP, pixelsPerRem, REGION, toPlane, viewOf, type MapContent, type Margins, type Spot, type View } from './model';
import { mapStyle, UNIT } from './style';
import { drawSymbol } from './symbols';
import { openTiles } from './tiles';

let worker: Promise<void> | undefined;

/**
 * Den Helfer von MapLibre holt die Seite selbst und startet ihn aus dem Speicher. Überließe sie
 * das dem Browser, ginge der Abruf am Service Worker des Terminals vorbei (der ist nur für
 * /terminal zuständig), und ohne Netz gäbe es keine Karte.
 */
function loadWorker(): Promise<void> {
  worker ??= (async () => {
    // Beim Entwickeln besteht er aus vielen Dateien, die einander nachladen.
    if (import.meta.env.DEV) return setWorkerUrl(workerUrl);
    const response = await fetch(workerUrl);
    if (!response.ok) throw new Error(`${workerUrl}: HTTP ${response.status}`);
    setWorkerUrl(URL.createObjectURL(new Blob([await response.arrayBuffer()], { type: 'text/javascript' })));
  })();
  // Nach einem Fehlschlag versucht es die nächste Karte neu.
  worker.catch(() => (worker = undefined));
  return worker;
}

/** Am Terminal: Kartendaten in den Speicher holen und die Helfer starten, bevor jemand eine Tour öffnet */
export async function prepare(): Promise<void> {
  await Promise.all([loadWorker(), openTiles(true)]);
  prewarm();
}

export interface Settings {
  terminal: boolean;
  interactive: boolean;
  /** Vergrößerung von Schrift, Linien und Symbolen gegenüber dem Handy */
  scale: number;
  /** freier Rand um Touren und Marken in rem */
  margins: Margins;
  onselect(id: string): void;
  /** Grenzen des Zooms, für die Schaltflächen */
  onzoom(canZoomIn: boolean, canZoomOut: boolean): void;
  /** Ein Finger oder das Mausrad allein bewegt die Karte auf dem Handy nicht. */
  onblocked(gesture: 'wheel_zoom' | 'touch_pan'): void;
  /** Die Karte kann erscheinen. Kommt ein zweites Mal, wenn erst danach alles da ist, und nie, solange nichts zu sehen wäre. */
  onready(complete: boolean): void;
}

const MAX_ZOOM = 16.5;
/** Beim Anpassen an eine kurze Tour nicht so nah heran, dass die Umgebung verloren geht */
const MAX_FIT_ZOOM = 15;
/** Fangbereich um den Finger */
const REACH = 16;

export type RouteMap = Awaited<ReturnType<typeof createMap>>;

/**
 * @param frame sichtbarer Rahmen der Karte
 * @param canvas Kind des Rahmens; wird größer angelegt und verkleinert dargestellt, siehe UNIT
 */
export async function createMap(frame: HTMLElement, canvas: HTMLElement, initial: MapContent, settings: Settings) {
  await Promise.all([loadWorker(), openTiles(settings.terminal)]);

  let content = initial;
  let margins = settings.margins;
  let touched = false;
  /** Zoomstufe, auf die gerade zugesteuert wird: Zweimal schnell „+“ soll zwei Stufen ergeben. */
  let target: number | null = null;
  let shrink = 1;
  let rem = 16;

  function layout(): number {
    rem = pixelsPerRem();
    shrink = UNIT / (settings.scale * (rem / 16));
    canvas.style.width = `${Math.round(frame.clientWidth * shrink)}px`;
    canvas.style.height = `${Math.round(frame.clientHeight * shrink)}px`;
    canvas.style.transform = `scale(${1 / shrink})`;
    canvas.style.setProperty('--gegenmass', String(shrink));
    return devicePixelRatio / shrink;
  }
  const view = (): View => viewOf(canvas.clientWidth, canvas.clientHeight, margins, rem * shrink);

  const pixelRatio = layout();
  const map = new MapLibre({
    container: canvas,
    style: mapStyle(content, view()),
    validateStyle: import.meta.env.DEV,
    pixelRatio,
    trackResize: false,
    attributionControl: false,
    interactive: settings.interactive,
    cooperativeGestures: settings.interactive && !settings.terminal,
    dragRotate: false,
    touchPitch: false,
    maxPitch: 0,
    maxBounds: REGION,
    maxZoom: MAX_ZOOM,
    renderWorldCopies: false,
    clickTolerance: 5 * UNIT,
    fadeDuration: settings.interactive ? 200 : 0,
    refreshExpiredTiles: false,
  });
  map.touchZoomRotate.disableRotation();
  map.keyboard.disableRotation();
  /** MapLibre benennt die Fläche selbst, aber nur einmal und auf Englisch. */
  const name = () => map.getCanvas().setAttribute('aria-label', MAP[content.lang]);
  name();

  map.setMissingStyleImageResolver(async (id) => {
    const symbol = drawSymbol(id, map.getPixelRatio());
    if (symbol) map.addImage(id, symbol.image, { pixelRatio: symbol.pixelRatio });
  });

  // Vorher kennt MapLibre keine Unterschiede und würde alles neu aufbauen.
  let loaded = false;
  map.once('style.load', () => {
    loaded = true;
    restyle();
  });
  /** Baut den Stil neu; MapLibre übernimmt nur, was sich geändert hat. */
  function restyle(): void {
    if (loaded) map.setStyle(mapStyle(content, view()), { diff: true });
  }

  const reported = new Set<string>();
  map.on('error', ({ error }) => {
    // Fehlt eine Quelle, scheitert jede einzelne Kachel; eine Meldung genügt.
    if (reported.has(error.message)) return;
    reported.add(error.message);
    console.warn('Karte:', error.message);
  });

  function fit(animate: boolean): void {
    const [west, south, east, north] = frameOf(content.lines, content.markers);
    const [top, right, bottom, left] = view().margins;
    touched = false;
    target = null;
    map.fitBounds([west, south, east, north], { padding: { top, right, bottom, left }, maxZoom: MAX_FIT_ZOOM, animate, duration: 700 });
  }

  function reportZoom(): void {
    const zoom = target ?? map.getZoom();
    settings.onzoom(zoom < map.getMaxZoom() - 0.05, zoom > lowestZoom() + 0.05);
  }

  /** Weiter hinaus geht es nicht, sonst endet die Karte vor dem Bildrand. */
  function lowestZoom(): number {
    const [left, top] = toPlane(REGION[0], REGION[3]);
    const [right, bottom] = toPlane(REGION[2], REGION[1]);
    return Math.log2(Math.max(canvas.clientWidth / (right - left), canvas.clientHeight / (bottom - top)) / 512);
  }

  map.on('zoomend', () => {
    target = null;
    reportZoom();
  });
  map.on('movestart', (event) => {
    if ('originalEvent' in event && event.originalEvent) touched = true;
  });
  map.on('click', ({ lngLat }) => {
    const reach = (REACH * UNIT) / (512 * 2 ** map.getZoom());
    const id = hit({ lon: lngLat.lng, lat: lngLat.lat }, reach, content.lines, content.markers);
    if (id) settings.onselect(id);
  });
  map.on('cooperativegestureprevented', ({ gestureType }) => settings.onblocked(gestureType));

  // Fertig zeigen, nach vier Sekunden auch halb: Auf einer langsamen Leitung ist eine Karte, die sich
  // füllt, besser als gar keine. Ohne Kacheln und Namen wäre sie aber nur ein Strich auf leerem Grund,
  // auch wenn MapLibre meldet, dass nichts mehr aussteht. So lange bleibt die Zeichnung stehen.
  let tiles = false;
  map.on('sourcedata', ({ source, tile }) => {
    // Touren und Marken bringt die Seite selbst mit, als GeoJSON.
    if (source.type !== 'geojson' && tile?.state === 'loaded') tiles = true;
  });
  const showFilling = () => {
    if (!tiles || !map.isSourceLoaded('markers')) return;
    map.off('render', showFilling);
    settings.onready(false);
  };
  const patience = setTimeout(() => {
    map.on('render', showFilling);
    map.triggerRepaint();
  }, 4000);
  map.on('idle', () => {
    if (!tiles) return;
    clearTimeout(patience);
    map.off('render', showFilling);
    settings.onready(true);
  });

  fit(false);

  return {
    /** Der Rahmen hat andere Maße. Einen Ausschnitt, den jemand selbst gewählt hat, lässt das stehen. */
    resize(next: Margins): void {
      margins = next;
      map.setPixelRatio(layout());
      restyle();
      if (!touched) fit(false);
      reportZoom();
      // Neue Maße leeren die Fläche. Ohne das bliebe sie hell, solange der Rahmen beim Wechsel der Seite wächst.
      map.redraw();
    },
    /** Übernimmt neue Touren, Marken oder eine andere Sprache; `refit` passt danach den Ausschnitt an. */
    update(next: MapContent, refit: boolean): void {
      if (next.lang === content.lang && next.lines === content.lines && next.markers === content.markers) return;
      content = next;
      name();
      restyle();
      if (refit) fit(loaded);
    },
    fit: () => fit(true),
    zoomBy(steps: number): void {
      touched = true;
      const next = Math.min(map.getMaxZoom(), Math.max(lowestZoom(), (target ?? map.getZoom()) + steps));
      map.easeTo({ zoom: next, duration: 300 });
      target = next; // Nicht vorher: easeTo beendet eine laufende Fahrt, und deren zoomend löscht das Ziel.
      reportZoom();
    },
    /** Hängt ein Element der Seite an eine Stelle der Karte, auf Wunsch um einige Pixel versetzt. */
    pin(element: HTMLElement, spot: Spot, [dx, dy] = [0, 0]) {
      const marker = new Marker({ element, subpixelPositioning: true, offset: [dx * shrink, dy * shrink] }).setLngLat([spot.lon, spot.lat]).addTo(map);
      return {
        move: (next: Spot) => marker.setLngLat([next.lon, next.lat]),
        remove: () => marker.remove(),
      };
    },
    /** Gibt den WebGL-Kontext frei. Der Browser erlaubt nur wenige; am Terminal wäre nach einigen Seiten Schluss. */
    destroy(): void {
      clearTimeout(patience);
      map.remove();
    },
  };
}
