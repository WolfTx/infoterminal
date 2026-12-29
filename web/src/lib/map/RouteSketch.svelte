<script lang="ts">
  import { emphasis, pixelsPerRem, projection, viewOf, type MapLine, type MapMarker, type Margins, type NumberPin, type Spot } from './model';
  import { arrange, NAME_LEADING, NAME_SIZE, wrapName } from './names';

  /**
   * Die Touren als schlichte Zeichnung auf Grund: steht da, solange die Karte lädt, und bleibt
   * stehen, wenn das Gerät keine Karte zeichnen kann. Der Ausschnitt ist derselbe wie auf der
   * Karte, deshalb springt beim Wechsel nichts.
   */
  let {
    lines,
    markers,
    numbers,
    scale,
    margins,
    spot,
    onselect,
  }: {
    lines: readonly MapLine[];
    markers: readonly MapMarker[];
    numbers: readonly NumberPin[];
    scale: number;
    /** freier Rand in rem */
    margins: Margins;
    spot?: Spot | null;
    onselect?: ((id: string) => void) | undefined;
  } = $props();

  let width = $state(0);
  let height = $state(0);

  const view = $derived(viewOf(width, height, margins, pixelsPerRem()));
  const project = $derived(projection(lines, markers, view));

  const paths = $derived(
    lines
      .map((line) => ({
        id: line.id,
        quiet: emphasis(line, lines) === 'quiet',
        path: line.points.map(([lon, lat], i) => `${i === 0 ? 'M' : 'L'}${project(lon, lat).map((value) => value.toFixed(1)).join(' ')}`).join(''),
      }))
      .sort((a, b) => Number(b.quiet) - Number(a.quiet)),
  );
  const pins = $derived(
    numbers.map(({ place, offset: [dx, dy], ...pin }) => {
      const [x, y] = project(place.lon, place.lat);
      return { ...pin, place: [x, y], x: x + dx, y: y + dy };
    }),
  );
  const em = $derived((NAME_SIZE / 16) * scale * pixelsPerRem());
  /** Orte ohne Nummer; `side` sagt, an welcher Seite ihr Name ausgerichtet ist. */
  const places = $derived(
    arrange(lines, markers, view, project, em, pins.map(({ x, y }) => [x, y])).map(({ marker: { id, kind, label }, at: [x, y], name }) => {
      if (!name) return { id, kind, x, y, name };
      const [left, top, right] = name.box;
      const side = name.anchor.endsWith('left') ? 'links' : name.anchor.endsWith('right') ? 'rechts' : 'mitte';
      return { id, kind, x, y, name: { text: wrapName(label).join('\n'), side, top, left: { links: left, mitte: (left + right) / 2, rechts: right }[side] } };
    }),
  );
  const touched = $derived(spot ? project(spot.lon, spot.lat) : null);
</script>

<div class="skizze" style:--s={scale} bind:clientWidth={width} bind:clientHeight={height}>
  {#if width > 0 && height > 0}
    <svg {width} {height} aria-hidden="true">
      {#each paths as { id, path, quiet } (id)}
        <path class="rand" d={path} />
        <path class={['linie', { leise: quiet }]} d={path} />
      {/each}
      {#each places as { id, kind, x, y } (id)}<circle class={kind} cx={x} cy={y} />{/each}
      {#each pins as { id, place, look, drop } (id)}
        <path class={['tropfen', { blass: look === 'quiet' }]} d={drop} transform="translate({place})" />
      {/each}
      {#if touched}<circle class="stelle" cx={touched[0]} cy={touched[1]} />{/if}
    </svg>
    {#each places as { id, name } (id)}
      {#if name}<span class={['name', name.side]} style:left="{name.left}px" style:top="{name.top}px" style:font-size="{em}px" style:line-height={NAME_LEADING} aria-hidden="true">{name.text}</span>{/if}
    {/each}
    {#each pins as { id, number, look, x, y, drop } (id)}
      <button type="button" class={{ blass: look === 'quiet', spitz: drop !== '' }} style:left="{x}px" style:top="{y}px" disabled={!onselect} onclick={() => onselect?.(id)}>{number}</button>
    {/each}
  {/if}
</div>

<style>
  .skizze {
    position: absolute;
    inset: 0;
    overflow: hidden;
    background: var(--farbe-grund, #f6f5f1);
  }
  svg {
    display: block;
  }
  path {
    fill: none;
    stroke-linecap: round;
    stroke-linejoin: round;
  }
  .rand {
    stroke: #fff;
    stroke-width: calc(0.55rem * var(--s));
  }
  .linie {
    stroke: var(--farbe-akzent, #2b4fa3);
    stroke-width: calc(0.28rem * var(--s));
  }
  .leise {
    stroke: #97a9d6;
  }
  circle {
    fill: var(--farbe-akzent, #2b4fa3);
    stroke: #fff;
    stroke-width: calc(0.15rem * var(--s));
    r: calc(0.6rem * var(--s));
  }
  .tropfen {
    fill: var(--farbe-akzent, #2b4fa3);
    stroke: #fff;
    stroke-width: calc(0.28rem * var(--s));
    paint-order: stroke;
  }
  .tropfen.blass {
    fill: #fff;
    stroke: var(--farbe-akzent, #2b4fa3);
  }
  .stelle,
  .ziel {
    fill: var(--farbe-anthrazit, #171717);
  }
  .stelle {
    r: calc(0.5rem * var(--s));
  }
  .einkehr {
    fill: var(--farbe-boden, #182c44);
  }
  .punkt {
    fill: #fff;
    stroke: var(--farbe-akzent, #2b4fa3);
    r: calc(0.32rem * var(--s));
  }
  .name {
    position: absolute;
    font-weight: 600;
    white-space: pre;
  }
  .mitte {
    text-align: center;
    transform: translateX(-50%);
  }
  .rechts {
    text-align: right;
    transform: translateX(-100%);
  }
  button {
    position: absolute;
    display: grid;
    place-items: center;
    width: calc(1rem * var(--nummer) * var(--s));
    height: calc(1rem * var(--nummer) * var(--s));
    border: calc(0.14rem * var(--s)) solid #fff;
    border-radius: 50%;
    background: var(--farbe-akzent, #2b4fa3);
    color: #fff;
    font: 700 calc(0.95rem * var(--s)) / 1 var(--schrift-info, sans-serif);
    transform: translate(-50%, -50%);
  }
  button.blass {
    border-color: currentColor;
    background: #fff;
    color: var(--farbe-akzent, #2b4fa3);
  }
  button.spitz {
    border-color: transparent;
    background-clip: padding-box;
  }
</style>
