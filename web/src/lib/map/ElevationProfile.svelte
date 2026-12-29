<script lang="ts">
  import { number } from '../format';
  import type { Lang, TourLinie } from '../types';
  import { metersBetween, spotAt, stopAtTop, stopsAlong, TERMINAL_SCALE, ticks, type MapMarker, type ProfileSpot } from './model';

  /**
   * Höhenprofil einer Tour. Füllt seinen Rahmen aus; die Höhe gibt die Seite vor.
   * Berühren oder Ziehen zeigt Höhe und Strecke und meldet die Stelle, damit die Karte sie markiert.
   */
  let {
    lang,
    points,
    summit,
    markers = [],
    terminal = false,
    scale = terminal ? TERMINAL_SCALE : 1,
    onhover,
  }: {
    lang: Lang;
    points: TourLinie['punkte'];
    /** Höhe des höchsten Punkts laut Tourbeschreibung: Das Geländemodell weicht um einige Meter ab, und daneben soll dieselbe Zahl stehen. */
    summit?: number | undefined;
    /** dieselben Marken wie auf der Karte; Einkehr und Wegpunkte erscheinen im Profil */
    markers?: readonly MapMarker[];
    terminal?: boolean;
    /** Größe von Schrift und Linien; 1 = Handy */
    scale?: number;
    onhover?: (spot: ProfileSpot | null) => void;
  } = $props();

  const TEXT = {
    de: { title: 'Höhenprofil', spot: 'Stelle auf der Tour', start: 'Start', end: 'Ende', highest: 'Höchster Punkt', after: (km: string) => `nach ${km} km` },
    it: { title: 'Profilo altimetrico', spot: 'Punto del percorso', start: 'Partenza', end: 'Fine', highest: 'Punto più alto', after: (km: string) => `dopo ${km} km` },
    en: { title: 'Elevation profile', spot: 'Point on the route', start: 'Start', end: 'End', highest: 'Highest point', after: (km: string) => `after ${km} km` },
  } as const;
  const t = $derived(TEXT[lang]);
  const meters = (value: number) => `${number(Math.round(value), lang)} m`;
  /** Genauer als auf 10 m ist das Geländemodell nicht. */
  const roughly = (value: number) => meters(Math.round(value / 10) * 10);
  const kilometers = (value: number) => number(value / 1000, lang, 1);

  let width = $state(0);
  let height = $state(0);
  /** Schriftgröße in Pixeln; alle Abstände hängen daran. */
  let em = $state(16);
  let figure: HTMLElement;
  $effect(() => {
    // Hängt an der Breite, weil am Terminal mit ihr auch der Maßstab wechselt.
    if (width > 0 && scale > 0) em = parseFloat(getComputedStyle(figure).fontSize);
  });

  const total = $derived(points.at(-1)?.[3] ?? 0);
  const highest = $derived(points.reduce((best, point) => (point[2] > best[2] ? point : best), points[0]!));
  const summitHeight = $derived(meters(summit ?? highest?.[2] ?? 0));
  const stops = $derived(stopsAlong(points, markers));

  /**
   * Mindestens 250 m Höhenspanne: Sonst sähe der Spaziergang im Tal so steil aus wie der Weg
   * auf den Gipfel.
   */
  const range = $derived.by(() => {
    const heights = points.map((point) => point[2]);
    const [low, high] = [Math.min(...heights), Math.max(...heights)];
    const missing = Math.max(0, 250 - (high - low));
    return { low: low - missing / 2 - (high - low) * 0.06, high: high + missing / 2 };
  });

  /** Zeilen für die Namen. In einem niedrigen Rahmen teilen sie sich eine mit der Höhe des höchsten Punkts. */
  const rows = $derived(height > 13 * em ? 2 : 1);
  const shared = $derived(height < 10 * em);
  const baseline = $derived((row: number) => (shared ? 1.2 : row * 1.45 + 1) * em);
  const plot = $derived({ left: 4.6 * em, right: width - 0.6 * em, top: ((stops.length === 0 || shared ? 0 : rows * 1.45) + 1.9) * em, bottom: height - 1.8 * em });
  const x = $derived((distance: number) => plot.left + (total > 0 ? distance / total : 0) * (plot.right - plot.left));
  const y = $derived((value: number) => plot.bottom - ((value - range.low) / (range.high - range.low)) * (plot.bottom - plot.top));

  const line = $derived(points.map(([, , h, d], i) => `${i === 0 ? 'M' : 'L'}${x(d).toFixed(1)} ${y(h).toFixed(1)}`).join(''));
  /** So viele runde Höhen, wie sauber untereinander passen */
  const heightTicks = $derived.by(() => {
    for (let count = Math.max(3, Math.floor((plot.bottom - plot.top) / (2.2 * em))); count > 1; count--) {
      const values = ticks(range.low, range.high, count);
      if (values.length < 2 || y(values[0]!) - y(values[1]!) >= 1.15 * em) return values;
    }
    return ticks(range.low, range.high, 1);
  });
  const distanceTicks = $derived(ticks(0, total / 1000, Math.max(2, Math.floor((plot.right - plot.left) / (4.5 * em)))));

  /**
   * Angabe über dem höchsten Punkt; am Rand rückt sie herein. Steht dort die Hütte, zu der die
   * Tour führt, und gibt es nur eine Zeile, stehen Name und Höhe zusammen.
   */
  const peak = $derived.by(() => {
    const at = x(highest[3]);
    const stop = shared ? stopAtTop(stops, highest, (1.2 * em * total) / (plot.right - plot.left)) : undefined;
    const text = [stop?.label, summitHeight].filter(Boolean).join(', ');
    const half = textWidth(text) / 2;
    const middle = Math.min(Math.max(at, plot.left + half), plot.right - half);
    return { at, text, stop: stop?.id, middle, left: middle - half, right: middle + half };
  });

  let measuring: CanvasRenderingContext2D | null = null;
  function textWidth(text: string): number {
    measuring ??= document.createElement('canvas').getContext('2d')!;
    measuring.font = `600 ${em}px ${getComputedStyle(figure).fontFamily}`;
    return measuring.measureText(text).width;
  }

  /**
   * Namen über dem Profil, jeder mit einem Faden zu seinem Punkt. Kein Name darf einen anderen
   * oder dessen Faden berühren. Was in keine Zeile passt, behält nur den Punkt; auf der Karte
   * steht der Name.
   */
  const names = $derived.by(() => {
    const placed: { id: string; label: string; row: number; left: number; right: number; at: number; end: number }[] = [];
    const peakX = peak.at;
    for (const { id, label, distance, height: h } of stops) {
      if (id === peak.stop) continue;
      const at = x(distance);
      const wide = textWidth(label);
      for (let row = 0; row < rows; row++) {
        // Die Halte kommen der Reihe nach, was schon steht, steht also links; nur der höchste Punkt kann rechts liegen.
        const blocked = placed.map((other) => (other.row === row ? other.right + em : other.row < row ? other.at + 0.5 * em : -Infinity));
        let end = plot.right;
        if (shared && at <= peakX) end = peak.left - 0.6 * em;
        else if (shared) blocked.push(peak.right + 0.6 * em);
        const left = Math.max(plot.left, ...blocked, Math.min(at - wide / 2, end - wide));
        const threadHitsName = placed.some((other) => other.row > row && at > other.left - 0.4 * em && at < other.right + 0.4 * em);
        if (left > at || left + wide < at || left + wide > end + 1 || threadHitsName) continue;
        // Am höchsten Punkt steht schon seine Höhe; der Faden endet darüber.
        const thread = !shared && Math.abs(at - peakX) < 2.4 * em ? Math.min(y(h), y(highest[2]) - 1.75 * em) : y(h);
        placed.push({ id, label, row, left, right: left + wide, at, end: thread });
        break;
      }
    }
    return placed;
  });

  /** Punkte, die einander verdecken würden, erscheinen einmal; einer mit Namen geht vor. */
  const dots = $derived.by(() => {
    const named = new Set(names.map(({ id }) => id));
    const shown: typeof stops = [];
    for (const stop of [...stops.filter(({ id }) => named.has(id)), ...stops.filter(({ id }) => !named.has(id))]) {
      const at = x(stop.distance);
      if ([peak.at, ...shown.map(({ distance }) => x(distance))].every((other) => Math.abs(other - at) > 0.9 * em)) shown.push(stop);
    }
    return shown;
  });

  let spot = $state<ProfileSpot | null>(null);
  /** Hütte oder Wegpunkt an der berührten Stelle, auf dem Hinweg wie auf dem Rückweg */
  const reached = $derived.by(() => {
    const at = spot;
    return at && stops.find((stop) => metersBetween(stop, at) < Math.max(60, total * 0.008))?.label;
  });
  let readoutWidth = $state(0);
  let forget: ReturnType<typeof setTimeout> | undefined;

  function show(distance: number): void {
    clearTimeout(forget);
    spot = spotAt(points, Math.min(total, Math.max(0, distance)));
    onhover?.(spot);
  }
  function hide(): void {
    clearTimeout(forget);
    if (spot) onhover?.(null);
    spot = null;
  }
  function follow(event: PointerEvent): void {
    // Mit der Maus genügt Zeigen, der Finger muss aufliegen.
    if (event.pointerType !== 'mouse' && event.type === 'pointermove' && event.buttons === 0) return;
    const box = figure.getBoundingClientRect();
    show(((event.clientX - box.left - plot.left) / (plot.right - plot.left)) * total);
  }
  function release(event: PointerEvent): void {
    clearTimeout(forget);
    // Unter dem Finger sieht man nichts: Die Ablesung bleibt nach dem Loslassen noch stehen.
    if (event.pointerType === 'mouse') hide();
    else forget = setTimeout(hide, 5000);
  }
  function step(event: KeyboardEvent): void {
    const by = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 }[event.key];
    if (event.key === 'Escape') return hide();
    if (by === undefined) return;
    event.preventDefault();
    show((spot?.distance ?? 0) + (by * total) / 50);
  }

  // Eine andere Tour: Die alte Stelle gibt es dort nicht.
  $effect(() => {
    void points;
    return hide;
  });
</script>

<figure class="profil" style:--s={scale} aria-label={t.title} bind:this={figure} bind:clientWidth={width} bind:clientHeight={height}>
  {#if width > 0 && height > 0 && points.length > 1}
    <svg {width} {height} aria-hidden="true">
      {#each heightTicks as value (value)}
        <line class="gitter" x1={plot.left} x2={plot.right} y1={y(value)} y2={y(value)} />
        <text class="achse" x={plot.left - 0.6 * em} y={y(value)} text-anchor="end" dominant-baseline="central">{meters(value)}</text>
      {/each}
      {#each distanceTicks as value, i (value)}
        <text class="achse" x={x(value * 1000)} y={height - 0.35 * em} text-anchor={i === 0 ? 'start' : x(value * 1000) > plot.right - 1.5 * em ? 'end' : 'middle'}>{number(value, lang, 1)} km</text>
      {/each}

      <path class="flaeche" d="{line}L{plot.right} {plot.bottom}L{plot.left} {plot.bottom}Z" />

      <g class={{ blass: spot }}>
        {#each names as { id, label, left, row, at, end } (id)}
          {#if end > baseline(row) + em}<line class="faden" x1={at} x2={at} y1={baseline(row) + 0.35 * em} y2={end} />{/if}
          <text class="name" x={left} y={baseline(row)}>{label}</text>
        {/each}
      </g>

      <path class="linie" d={line} />

      {#each dots as { id, distance, height: h } (id)}
        <circle class="halt" cx={x(distance)} cy={y(h)} />
      {/each}
      <g class={{ blass: spot }}>
        <circle class="gipfel" cx={peak.at} cy={y(highest[2])} />
        <text class="name" x={peak.middle} y={y(highest[2]) - 0.7 * em} text-anchor="middle">{peak.text}</text>
      </g>

      {#if spot}
        <line class="lot" x1={x(spot.distance)} x2={x(spot.distance)} y1={1.9 * em} y2={plot.bottom} />
        <circle class="stelle" cx={x(spot.distance)} cy={y(spot.height)} />
      {/if}
    </svg>

    {#if spot}
      <p class="anzeige" bind:clientWidth={readoutWidth} style:left="{Math.min(Math.max(x(spot.distance) - readoutWidth / 2, 0), width - readoutWidth)}px" aria-hidden="true">
        <strong>{roughly(spot.height)}</strong>
        {t.after(kilometers(spot.distance))}{#if reached}, {reached}{/if}
      </p>
    {/if}

    <div
      class="griff"
      role="slider"
      tabindex="0"
      aria-label={t.spot}
      aria-valuemin="0"
      aria-valuemax={Math.round(total)}
      aria-valuenow={Math.round(spot?.distance ?? 0)}
      aria-valuetext={spot ? [roughly(spot.height), t.after(kilometers(spot.distance)), reached].filter(Boolean).join(', ') : `${t.start}, ${roughly(points[0]![2])}`}
      onpointerdown={follow}
      onpointermove={follow}
      onpointerup={release}
      onpointercancel={release}
      onpointerleave={release}
      onkeydown={step}
      onblur={hide}
    ></div>
  {/if}

  <figcaption class="nur-vorlesen">
    {t.start}: {roughly(points[0]?.[2] ?? 0)}. {t.highest}: {summitHeight}, {t.after(kilometers(highest?.[3] ?? 0))}.
    {#each stops as { id, label, height: h, distance } (id)}{label}: {roughly(h)}, {t.after(kilometers(distance))}.{' '}{/each}
    {t.end}: {roughly(points.at(-1)?.[2] ?? 0)}, {t.after(kilometers(total))}.
  </figcaption>
</figure>

<style>
  .profil {
    position: relative;
    width: 100%;
    height: 100%;
    margin: 0;
    font-family: var(--schrift-info, sans-serif);
    font-size: calc(0.75rem * var(--s));
    line-height: 1.2;
    color: var(--text, #171717);
  }
  svg {
    position: absolute;
    inset: 0;
    overflow: visible;
  }
  .gitter {
    stroke: var(--linie, #d5d4cd);
    stroke-width: 1;
  }
  .achse {
    fill: var(--text-leise, #4a4f57);
    font-variant-numeric: tabular-nums;
  }
  .flaeche {
    fill: var(--farbe-akzent, #2b4fa3);
    opacity: 0.1;
  }
  .linie {
    fill: none;
    stroke: var(--farbe-akzent, #2b4fa3);
    stroke-width: calc(0.15rem * var(--s));
    stroke-linecap: round;
    stroke-linejoin: round;
  }
  .faden {
    stroke: var(--text-leise, #4a4f57);
    stroke-width: 1;
    opacity: 0.45;
  }
  .name {
    fill: var(--text, #171717);
    font-weight: 600;
  }
  circle {
    stroke: var(--farbe-grund, #f6f5f1);
    stroke-width: calc(0.125rem * var(--s));
    r: calc(0.3rem * var(--s));
  }
  .halt {
    fill: var(--farbe-boden, #182c44);
  }
  .gipfel {
    fill: var(--farbe-akzent, #2b4fa3);
  }
  .stelle {
    fill: var(--farbe-anthrazit, #171717);
    r: calc(0.4rem * var(--s));
  }
  .lot {
    stroke: var(--farbe-anthrazit, #171717);
    stroke-width: 1;
  }
  .blass {
    opacity: 0.25;
  }
  g {
    transition: opacity 200ms;
  }
  .anzeige {
    position: absolute;
    top: 0;
    padding: 0.25em 0.7em 0.3em;
    border-radius: var(--radius, 0.5rem);
    background: var(--farbe-anthrazit, #171717);
    color: #fff;
    white-space: nowrap;
    pointer-events: none;
  }
  .anzeige strong {
    margin-right: 0.35em;
    font-size: 1.15em;
    font-weight: 650;
  }
  /* Die ganze Fläche ist Griff. Senkrecht wischen blättert weiterhin die Seite. */
  .griff {
    position: absolute;
    inset: 0;
    touch-action: pan-y;
    cursor: crosshair;
  }
  .griff:focus-visible {
    outline: 0.2rem solid var(--fokus, #2b4fa3);
    outline-offset: 0.1rem;
  }
</style>
