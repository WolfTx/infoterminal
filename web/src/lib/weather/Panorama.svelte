<script lang="ts">
  import { content } from '../content.svelte';
  import { degrees, number } from '../format';
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import Skyline from '../Skyline.svelte';
  import type { Bergwetter } from '../types';
  import { panorama, type Mark } from './panorama';

  /**
   * Die Ortlergruppe als Höhenskala: Temperaturen, Nullgradgrenze und Schneefallgrenze stehen an
   * ihrer wirklichen Höhe, und was über der Nullgradgrenze liegt, ist in Frostfarbe getaucht.
   * Füllt seinen Rahmen. Verdeckt etwas dessen rechte Seite, sagt `--verdeckt`, wie breit: Dort
   * steht dann keine Beschriftung.
   */
  let { day, days }: { day: Bergwetter; days: Bergwetter[] } = $props();

  const T = {
    de: { ansicht: 'Temperaturen im Gebirge', nullgrad: 'Nullgradgrenze', schnee: 'Schneefallgrenze', namen: {} },
    it: { ansicht: 'Temperature in montagna', nullgrad: 'Zero termico', schnee: 'Limite delle nevicate', namen: { Hasenöhrl: 'Orecchia di Lepre', Zufrittspitze: 'Gioveretto', Königsspitze: 'Gran Zebrù', Ortler: 'Ortles' } },
    en: { ansicht: 'Temperatures in the mountains', nullgrad: 'Freezing level', schnee: 'Snow line', namen: {} },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
  const metres = (value: number) => `${number(value, lang)}\u00a0m`;

  let box = $state<HTMLElement>();
  let pixelWidth = $state(0);
  let pixelHeight = $state(0);
  const style = $derived(pixelWidth && box ? getComputedStyle(box) : undefined);
  const em = $derived(parseFloat(style?.fontSize ?? '16'));
  const padding = (side: 'paddingLeft' | 'paddingRight') => parseFloat(style?.[side] ?? '0') / em;

  const temperatures = $derived<Record<number, number | null>>({ 1000: day.temp1000, 2000: day.temp2000, 3000: day.temp3000, 4000: day.temp4000 });
  const snow = $derived(day.schneefallgrenze);
  const marks = $derived.by(() => {
    const list: Mark[] = [];
    if (day.nullgrad !== null) list.push({ kind: 'freezing', name: t.nullgrad, value: metres(day.nullgrad), metres: day.nullgrad });
    if (snow) list.push({ kind: 'snow', name: t.schnee, value: snow.von === snow.bis ? metres(snow.von) : `${number(snow.von, lang)}–${metres(snow.bis)}`, metres: (snow.von + snow.bis) / 2 });
    return list;
  });
  const house = $derived(content.current!.haus.kontakt);
  const home = $derived({ name: house.name, value: metres(house.hoehe), metres: house.hoehe, lon: house.lon });
  const view = $derived(
    panorama({ width: pixelWidth / em, height: pixelHeight / em, inset: padding('paddingLeft'), clear: pixelWidth / em - padding('paddingRight'), days, marks, names: t.namen, home }),
  );
  const top = (value: number) => `${((view.to - value) / (view.to - view.from)) * 100}%`;
</script>

{#snippet ridges()}
  <Skyline from={view.from} to={view.to} start={view.start} end={view.end} />
{/snippet}

<figure aria-label={t.ansicht} bind:this={box} bind:clientWidth={pixelWidth} bind:clientHeight={pixelHeight}>
  {#if pixelWidth && pixelHeight}
    <div class="kette" aria-hidden="true">
      {@render ridges()}
      {#if day.nullgrad !== null}
        <div class="frost" style:clip-path="inset(0 0 calc(100% - {top(day.nullgrad)}) 0)">{@render ridges()}</div>
      {/if}
    </div>
    <div class="dunst" style:top={top(1500)}></div>
    {#if snow}<div class="schneefall" style:top={top(snow.bis)} style:bottom="calc(100% - {top(snow.von)})"></div>{/if}

    {#each view.steps as step (step.metres)}
      {const temperature = $derived(temperatures[step.metres])}
      {#each step.segments as [from, to] (from)}
        <div class="linie" style:top={top(step.metres)} style:left="{from}em" style:width="{to - from}em"></div>
      {/each}
      <p class={['stufe', { gestapelt: step.label.w < 10 }]} style:top={top(step.metres)}>
        {#if temperature != null}<b>{degrees(temperature)}</b>{/if}
        <span>{metres(step.metres)}</span>
      </p>
    {/each}

    {#each view.summits as { name, metres: height, label, stem } (name)}
      <div class="stiel" style:left="{stem.x}em" style:top="{stem.y}em" style:height="{stem.h}em"></div>
      <p class="gipfel" style:left="{label.x}em" style:top="{label.y}em" style:width="{label.w}em">
        <b>{name}</b>
        {#if !view.narrow}<span>{metres(height)}</span>{/if}
      </p>
    {/each}

    {#each view.marks as { mark, label, segments } (mark.kind)}
      {#each segments as [from, to] (from)}
        <div class={['linie grenze', { schnee: mark.kind === 'snow' }]} style:top={top(mark.metres)} style:left="{from}em" style:width="{to - from}em"></div>
      {/each}
      {#if label}
        <p class={['marke', { untereinander: label.stacked }]} style:left="{label.x}em" style:top="{label.y}em" style:width="{label.w}em">
          <span style:font-size="{label.name}em">{mark.name}</span> <b style:font-size="{label.value}em">{mark.value}</b>
        </p>
      {/if}
    {/each}

    {#if view.home}
      {const { sign, label, stem, short } = $derived(view.home)}
      <div class="stiel" style:left="{stem.x}em" style:top="{stem.y}em" style:height="{stem.h}em"></div>
      <i style:left="{sign.x}em" style:top="{sign.y}em" style:width="{sign.w}em" style:height="{sign.h}em"><Icon name="house" stroke={2.5} /></i>
      <p class="haus" style:left="{label.x}em" style:top="{label.y}em" style:width="{label.w}em">{#if !short}<b>{home.name}</b>{/if} {home.value}</p>
    {/if}
  {/if}
</figure>

<style>
  figure {
    /* Jede Kette hebt sich etwa 1,8 : 1 von dem ab, was hinter ihr steht. */
    --gruen-hinten: var(--farbe-boden-dunst);
    --gruen-vorne: #698d75;
    --frost-hinten: #9ebbd1;
    --frost-vorne: #6289a9;
    --grenze: #12324b;
    position: relative;
    height: 100%;
    /* rückt nur die Beschriftungen ein; das Bild reicht bis an den Rand */
    padding: 0 var(--verdeckt, 0) 0 var(--rand);
    overflow: hidden;
    font-size: var(--text-klein);
    line-height: 1.25;
  }
  .kette {
    position: absolute;
    inset: 0;
    --farbe-boden: var(--gruen-vorne);
    --farbe-boden-dunst: var(--gruen-hinten);
  }
  .frost {
    position: absolute;
    inset: 0;
    --farbe-boden: var(--frost-vorne);
    --farbe-boden-dunst: var(--frost-hinten);
  }
  /* Dunst im Tal: Unten endet das Bild in der Farbe, mit der am Terminal der Boden beginnt. */
  .dunst {
    position: absolute;
    inset: auto 0 0;
    background: linear-gradient(transparent, var(--farbe-boden-dunst));
  }
  .schneefall {
    position: absolute;
    inset-inline: 0;
    background: rgb(255 255 255 / 0.25);
  }
  .linie {
    position: absolute;
    border-top: 1px solid rgb(23 23 23 / 0.2);
  }
  .grenze {
    margin-top: -0.12em;
    border-top: 0.24em solid var(--grenze);
  }
  .grenze.schnee {
    margin-top: -0.09em;
    border-top: 0.18em dashed var(--grenze);
  }
  p,
  i,
  .stiel {
    position: absolute;
    white-space: nowrap;
  }
  b {
    font-weight: 600;
  }
  .stufe {
    left: 0;
    transform: translateY(-50%);
    display: flex;
    align-items: center;
    gap: 0.6em;
    padding-left: var(--rand);
  }
  .stufe b {
    min-width: 2.4em;
    font-size: 2em;
    font-weight: 450;
    line-height: 1;
    letter-spacing: -0.03em;
  }
  .gestapelt {
    display: grid;
    gap: 0;
  }
  .gestapelt b {
    font-size: 1.5em;
  }
  .stiel {
    margin-left: -0.05em;
    border-left: 0.1em solid var(--text);
  }
  .gipfel,
  .haus {
    text-align: center;
  }
  .gipfel > * {
    display: block;
  }
  .marke {
    display: flex;
    justify-content: center;
    align-items: baseline;
    gap: 0 0.4em;
    line-height: 1.1;
  }
  .untereinander {
    flex-direction: column;
    align-items: center;
  }
  .marke b {
    letter-spacing: -0.02em;
  }
  i {
    display: grid;
    padding: 0.28em;
    border: 0.12em solid var(--farbe-grund);
    border-radius: 50%;
    background: var(--farbe-akzent);
    color: var(--farbe-grund);
  }
</style>
