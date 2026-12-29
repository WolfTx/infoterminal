<script lang="ts">
  import { untrack } from 'svelte';
  import type { Attachment } from 'svelte/attachments';
  import Icon from '../icons/Icon.svelte';
  import type { Lang } from '../types';
  import type { RouteMap } from './engine';
  import { MAP, NUMBER, numberPins, pixelsPerRem, TERMINAL_SCALE, viewOf, widestFrame, type MapLine, type MapMarker, type Margins, type Spot } from './model';
  import RouteSketch from './RouteSketch.svelte';

  /**
   * Wanderkarte mit einer oder vielen Touren. Füllt ihren Rahmen aus; die Höhe gibt die Seite vor.
   *
   * Der Ausschnitt richtet sich nach Touren und Marken und wandert mit, wenn andere kommen.
   * Eine andere Auswahl allein (`selected`) lässt ihn stehen.
   */
  let {
    lang,
    lines,
    markers = [],
    terminal = false,
    interactive = true,
    scale = terminal ? TERMINAL_SCALE : 1,
    padding = terminal ? 3 : 1.75,
    spot = null,
    onselect,
  }: {
    lang: Lang;
    lines: readonly MapLine[];
    markers?: readonly MapMarker[];
    /** Am Terminal: ein Finger bewegt die Karte, alle Daten liegen im Speicher, kein Link führt hinaus. */
    terminal?: boolean;
    /** false für Vorschau und Standbild: keine Schaltflächen, keine Gesten */
    interactive?: boolean;
    /** Größe von Schrift, Linien und Symbolen; 1 = Handy */
    scale?: number;
    /** freier Rand um die Touren in rem */
    padding?: number;
    /** hervorgehobene Stelle, z. B. beim Berühren des Höhenprofils */
    spot?: Spot | null;
    /** Kennung der angetippten Tour oder nummerierten Marke */
    onselect?: (id: string) => void;
  } = $props();

  const TEXT = {
    de: { closer: 'Näher heran', farther: 'Weiter weg', tour: 'Ganze Tour', all: 'Alles zeigen', touch_pan: 'Karte mit zwei Fingern bewegen', wheel_zoom: 'Zum Vergrößern Strg-Taste halten und scrollen' },
    it: { closer: 'Ingrandire', farther: 'Ridurre', tour: 'Tutto il percorso', all: 'Vista completa', touch_pan: 'Per spostare la mappa usi due dita', wheel_zoom: 'Per ingrandire tenga premuto Ctrl e scorra' },
    en: { closer: 'Zoom in', farther: 'Zoom out', tour: 'Whole route', all: 'Show all', touch_pan: 'Use two fingers to move the map', wheel_zoom: 'Hold Ctrl and scroll to zoom' },
  } as const;
  const t = $derived(TEXT[lang]);

  /** Höhe der Schaltflächen in rem je Größenstufe, mindestens aber 3rem */
  const BUTTON = 2.35;

  let frame: HTMLElement;
  let canvas: HTMLElement;
  let width = $state(0);
  let height = $state(0);
  let map = $state.raw<RouteMap | null>(null);
  let ready = $state<'teilweise' | 'vollstaendig' | null>(null);
  let failed = $state(false);
  let canZoomIn = $state(true);
  let canZoomOut = $state(true);

  const button = $derived(Math.max(3, BUTTON * scale));
  /** Maße des Rahmens in rem */
  const size = $derived.by(() => {
    const rem = pixelsPerRem();
    return { width: width / rem, height: height / rem };
  });
  /** In einem flachen Rahmen ist über den Schaltflächen zu wenig Platz für eine Tour. */
  const flat = $derived(interactive && size.height < 2.5 * (padding + button + 1 + scale));
  /**
   * Alle drei nähmen mehr als ein Drittel der Breite ein. Dann bleibt nur die, mit der man
   * zurückfindet; näher heran geht es auch mit zwei Fingern.
   */
  const cramped = $derived(flat && size.width < 3 * (3 * button + 3));
  /** Abstand der Schaltflächen vom unteren Rand. Auf sehr schmalen Handys ist daneben kein Platz für die Quelle. */
  const lift = $derived(size.width < 20 ? 2 : 0.75);
  /** So viel bleibt unten mindestens frei: Platz für die Schaltflächen, sonst nur für eine halbe Marke */
  const below = $derived(interactive && !flat ? lift + button + 0.25 + scale : scale);
  /** Die Tour mit ihren Nummern soll nicht hinter den Schaltflächen verschwinden: Sie bleibt darüber oder daneben. */
  const margins = $derived.by<Margins>(() => {
    if (!flat) return [padding, padding, Math.max(padding, below), padding];
    // Unten mehr als oben: Dort steht rechts die Quelle, und eine Marke soll noch darüber passen.
    const edge = (part: number) => Math.min(padding, size.height / part);
    return [edge(8), padding, edge(4), (cramped ? button : 3 * button + 1.5) + 1.5 + scale];
  });
  /**
   * Breiter wird die Karte nicht, in rem: Ist der Rahmen für die Tour zu flach, füllt sie ihn nicht
   * ganz. „Ganze Tour“ soll halten, was es verspricht.
   */
  const widest = $derived.by(() => {
    const limit = widestFrame(lines, markers, size.height - scale - below);
    // Vor dem ersten Messen gibt es keine Grenze. Mit `none` griffe aber der Übergang unten nicht.
    return limit > 0 ? limit : 999;
  });

  const whole = $derived(lines.length === 1 ? t.tour : t.all);
  /** ohne Beschriftung, nur mit Symbol */
  const narrow = $derived(flat || size.width < 28);

  let hint = $state<'wheel_zoom' | 'touch_pan' | null>(null);
  /** bleibt stehen, während der Hinweis ausblendet */
  let lastHint = $state<'wheel_zoom' | 'touch_pan'>('touch_pan');
  let hintTimer: ReturnType<typeof setTimeout> | undefined;

  const extent = $derived([...lines, ...markers].map(({ id }) => id).join('|'));
  let shownExtent = '';

  $effect(() => {
    let gone = false;
    let created: RouteMap | undefined;
    untrack(async () => {
      try {
        const { createMap } = await import('./engine');
        if (gone) return;
        shownExtent = extent;
        created = await createMap(frame, canvas, { lang, lines, markers }, {
          terminal,
          interactive,
          scale,
          margins,
          onselect: (id) => onselect?.(id),
          onzoom: (closer, farther) => ([canZoomIn, canZoomOut] = [closer, farther]),
          onblocked(gesture) {
            hint = lastHint = gesture;
            clearTimeout(hintTimer);
            hintTimer = setTimeout(() => (hint = null), 1400);
          },
          onready: (complete) => (ready = complete ? 'vollstaendig' : 'teilweise'),
        });
        if (gone) created.destroy();
        else map = created;
      } catch (error) {
        // Kein WebGL, keine Kartendaten: Die Zeichnung bleibt stehen, die Seite funktioniert weiter.
        console.warn('Karte nicht verfügbar:', error);
        failed = !gone;
      }
    });
    return () => {
      gone = true;
      map = null;
      clearTimeout(hintTimer);
      created?.destroy();
    };
  });

  $effect(() => {
    const content = { lang, lines, markers };
    const refit = extent !== shownExtent;
    if (!map) return;
    shownExtent = extent;
    map.update(content, refit);
  });

  $effect(() => {
    if (width > 0 && height > 0) map?.resize(margins);
  });

  const numbers = $derived.by(() => {
    const rem = pixelsPerRem();
    return numberPins({ lines, markers }, viewOf(width, height, margins, rem), NUMBER * scale * rem);
  });

  const pinned =
    (place: Spot, offset?: [number, number]): Attachment<HTMLElement> =>
    (element) =>
      map?.pin(element, place, offset).remove;

  const follow: Attachment<HTMLElement> = (element) => {
    const pin = untrack(() => (map && spot ? map.pin(element, spot) : null));
    $effect(() => {
      if (spot) pin?.move(spot);
    });
    return pin?.remove;
  };

  /** Die Zeichnung bleibt, bis die Karte über ihr eingeblendet ist: Dazwischen blitzte sonst der helle Grund auf. */
  const stay = (_sketch: Element) => ({ duration: 400 });

  /** Ohne Karte springt das Standbild der Tour ein, falls es eines gibt. */
  const still = $derived(failed && lines.length === 1 ? lines[0]! : null);
  let loadedStill = $state<string | null>(null);
</script>

<div
  class={['karte', { terminal }]}
  role="group"
  aria-label={MAP[lang]}
  style:--s={scale}
  style:--knopf="{button}rem"
  style:--nummer={NUMBER}
  style:max-width="{widest}rem"
  data-bereit={ready}
  bind:this={frame}
  bind:clientWidth={width}
  bind:clientHeight={height}
>
  {#if !ready}
    <div out:stay><RouteSketch {lines} {markers} {numbers} {scale} {margins} {spot} {onselect} /></div>
  {/if}
  {#if still}
    <img class="standbild" hidden={loadedStill !== still.id} src="/karten/touren/{still.id}.webp" alt={still.label ?? ''} onload={() => (loadedStill = still.id)} />
  {/if}

  <!-- MapLibre hängt eigene Klassen an die Fläche und an alles, was auf der Karte steckt. Die Seite
       darf deren `class` deshalb nicht mehr ändern. -->
  <div class="flaeche" bind:this={canvas}></div>

  {#if map && ready}
    {#each numbers as { id, number, label, look, place, offset, drop } (id)}
      <!-- MapLibre holt Tropfen und Nummer zu sich in die Karte, die leere Hülle bleibt hier. Ohne sie
           fände Svelte beim Entfernen das Ende des Eintrags nicht und löschte alles dahinter mit. -->
      <div>
        {#if drop}<div class="tropfen" {@attach pinned(place)}><svg aria-hidden="true"><path class={{ blass: look === 'quiet' }} d={drop} /></svg></div>{/if}
        <button
          type="button"
          class="nummer"
          aria-label={label ? `${number}: ${label}` : String(number)}
          aria-pressed={look === 'chosen'}
          disabled={!onselect}
          onclickcapture={(event) => {
            // Sonst sucht die Karte darunter zusätzlich nach einer Linie. Ein gewöhnliches onclick
            // käme dafür zu spät: Das ruft Svelte erst auf, wenn der Klick schon oben angekommen ist.
            event.stopPropagation();
            onselect?.(id);
          }}
          {@attach pinned(place, offset)}><span class={{ leise: look === 'quiet', spitz: drop !== '' }}>{number}</span></button>
      </div>
    {/each}
    {#if spot}<div class="stelle" {@attach follow}></div>{/if}

    {#if interactive}
      <div class="knoepfe" style:bottom="{lift}rem">
        {#if !cramped}
          <button type="button" class="knopf" data-schnell aria-label={t.closer} disabled={!canZoomIn} onclick={() => map?.zoomBy(1)}><Icon name="plus" stroke={2.25} /></button>
          <button type="button" class="knopf" data-schnell aria-label={t.farther} disabled={!canZoomOut} onclick={() => map?.zoomBy(-1)}><Icon name="minus" stroke={2.25} /></button>
        {/if}
        <button type="button" class={['knopf', { ganz: !narrow }]} aria-label={whole} onclick={() => map?.fit()}><Icon name="maximize" stroke={2} />{#if !narrow}{whole}{/if}</button>
      </div>
    {/if}
  {/if}

  {#if interactive && !terminal}
    <p class={['hinweis', { sichtbar: hint !== null }]} aria-hidden="true">{t[lastHint]}</p>
  {/if}

  {#if terminal || !interactive}
    <small class="quelle">© OpenStreetMap</small>
  {:else}
    <a class="quelle" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap</a>
  {/if}
</div>

<style>
  .karte {
    position: relative;
    isolation: isolate;
    width: 100%;
    height: 100%;
    border-radius: inherit;
    overflow: hidden;
    background: var(--farbe-grund, #f6f5f1);
    /* Beim Wechsel der Seite wächst der Rahmen erst auf seine Höhe. Solange bliebe die Karte zu schmal. */
    transition: max-width 0s 400ms;
  }
  /* Wird größer angelegt und verkleinert dargestellt: engine.ts setzt Maße und Verkleinerung. */
  .flaeche {
    position: absolute;
    inset: 0 auto auto 0;
    transform-origin: 0 0;
    opacity: 0;
    /* Bis die Karte da ist, gehört jede Berührung der Zeichnung darunter. */
    pointer-events: none;
    transition: opacity 300ms;
  }
  .karte[data-bereit] .flaeche {
    opacity: 1;
    pointer-events: auto;
  }
  .flaeche :global(.maplibregl-cooperative-gesture-screen) {
    display: none;
  }
  .standbild {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: contain;
    background: var(--farbe-grund, #f6f5f1);
  }
  .standbild[hidden] {
    display: none;
  }

  /* Was auf der Karte steckt, hängt in der verkleinerten Fläche; --gegenmass gleicht das aus. */
  .nummer,
  .stelle {
    --e: calc(1rem * var(--s) * var(--gegenmass));
  }
  /* Nummer, die ihrem Ort ausweichen musste, mit der Spitze zu ihm; unter allen Nummern */
  .tropfen {
    z-index: 0;
    width: 0;
    height: 0;
    pointer-events: none;
  }
  .tropfen svg {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: visible;
    transform: scale(var(--gegenmass));
    transform-origin: 0 0;
    filter: drop-shadow(0 calc(0.06rem * var(--s)) calc(0.15rem * var(--s)) rgb(23 23 23 / 0.35));
  }
  .tropfen path {
    fill: var(--farbe-akzent, #2b4fa3);
    stroke: #fff;
    stroke-width: calc(0.28rem * var(--s));
    stroke-linejoin: round;
    paint-order: stroke;
  }
  .tropfen .blass {
    fill: #fff;
    stroke: var(--farbe-akzent, #2b4fa3);
  }
  /* Etwas größer als die Scheibe, aber rund und knapp: Sonst träfe man am Rand die Nachbarnummer. */
  .nummer {
    z-index: 1;
    display: grid;
    place-items: center;
    width: calc(2.1 * var(--e));
    height: calc(2.1 * var(--e));
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: none;
    cursor: pointer;
  }
  .nummer:disabled {
    pointer-events: none;
  }
  .nummer span {
    display: grid;
    place-items: center;
    width: calc(var(--nummer) * var(--e));
    height: calc(var(--nummer) * var(--e));
    border: calc(0.14 * var(--e)) solid #fff;
    border-radius: 50%;
    background: var(--farbe-akzent, #2b4fa3);
    color: #fff;
    font: 700 calc(0.95 * var(--e)) / 1 var(--schrift-info, sans-serif);
    box-shadow: 0 calc(0.06 * var(--e)) calc(0.3 * var(--e)) rgb(23 23 23 / 0.35);
    transition: transform 200ms;
  }
  .nummer .leise {
    border-color: currentColor;
    background: #fff;
    color: var(--farbe-akzent, #2b4fa3);
  }
  /* Den Rand zeichnet der Tropfen darunter, sonst trennte er die Spitze ab. */
  .nummer:not([aria-pressed='true']) .spitz {
    border-color: transparent;
    background-clip: padding-box;
    box-shadow: none;
  }
  /* Was gerade passt, liegt über den blassen Nummern. */
  .nummer:not(:has(.leise)) {
    z-index: 2;
  }
  .nummer[aria-pressed='true'] {
    z-index: 3;
  }
  .nummer[aria-pressed='true'] span {
    transform: scale(1.25);
  }
  .nummer:focus-visible {
    outline: none;
  }
  .nummer:focus-visible span {
    outline: calc(0.16 * var(--e)) solid var(--fokus, #2b4fa3);
    outline-offset: calc(0.1 * var(--e));
  }
  .stelle {
    z-index: 4;
    width: calc(1.1 * var(--e));
    height: calc(1.1 * var(--e));
    border: calc(0.2 * var(--e)) solid #fff;
    border-radius: 50%;
    background: var(--farbe-anthrazit, #171717);
    box-shadow: 0 0 calc(0.3 * var(--e)) rgb(23 23 23 / 0.5);
    pointer-events: none;
  }

  .knoepfe {
    position: absolute;
    left: 0.75rem;
    display: flex;
    gap: 0.75rem;
  }
  .knopf {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: calc(0.4rem * var(--s));
    min-width: var(--knopf);
    height: var(--knopf);
    padding: 0;
    border: 0;
    border-radius: var(--radius-gross, 0.875rem);
    background: var(--farbe-grund, #f6f5f1);
    color: var(--farbe-anthrazit, #171717);
    font: 600 calc(0.95rem * var(--s)) / 1 var(--schrift-info, sans-serif);
    white-space: nowrap;
    box-shadow: 0 0.1rem 0.6rem rgb(23 23 23 / 0.28);
    cursor: pointer;
    transition: transform 120ms;
  }
  .knopf :global(svg) {
    flex: none;
    width: calc(1.4rem * var(--s));
    height: calc(1.4rem * var(--s));
  }
  .knopf:active:not(:disabled) {
    transform: scale(0.96);
    background: #fff;
  }
  .knopf:disabled {
    color: rgb(23 23 23 / 0.35);
  }
  .ganz {
    padding: 0 calc(0.9rem * var(--s)) 0 calc(0.7rem * var(--s));
  }

  /* Klein und ohne Abdunkeln: Er erscheint auch, wenn jemand nur an der Karte vorbeiblättert. */
  .hinweis {
    position: absolute;
    top: 0.75rem;
    left: 50%;
    max-width: calc(100% - 1.5rem);
    padding: 0.55rem 1rem;
    border-radius: var(--radius-gross, 0.875rem);
    background: rgb(23 23 23 / 0.85);
    color: #fff;
    font-size: 0.9375rem;
    font-weight: 600;
    line-height: 1.3;
    text-align: center;
    pointer-events: none;
    opacity: 0;
    transform: translate(-50%, -0.5rem);
    transition:
      opacity 250ms,
      transform 250ms;
  }
  .hinweis.sichtbar {
    opacity: 1;
    transform: translate(-50%, 0);
  }

  .quelle {
    position: absolute;
    right: 0;
    bottom: 0;
    padding: 0.15em 0.5em;
    border-radius: var(--radius, 0.5rem) 0 0;
    background: rgb(246 245 241 / 0.82);
    color: var(--text-leise, #4a4f57);
    font-size: max(0.8rem, 0.7rem * var(--s));
    line-height: 1.4;
    text-decoration: none;
  }
  /* Am Handy ist sie ein Link und braucht Platz für den Daumen. */
  a.quelle {
    padding-block: 0.3em;
  }
</style>
