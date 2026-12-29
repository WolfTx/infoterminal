<script lang="ts">
  import { clock } from '../clock.svelte';
  import { capital, degrees, isoDay, number, time, weekday } from '../format';
  import WeatherIcon from '../icons/WeatherIcon.svelte';
  import { language } from '../language.svelte';
  import type { Bergwetter, WetterStunde } from '../types';
  import { isNight } from './current';
  import { curve } from './curve';

  /**
   * Verlauf der nächsten Stunden: oben der Himmel, dann die Temperatur als Linie mit den Werten
   * an den Punkten, unten der Niederschlag. Unter null Grad wechselt die Linie die Farbe.
   */
  let { hours, mountains }: { hours: WetterStunde[]; mountains: Bergwetter[] } = $props();

  const T = {
    de: { verlauf: 'Verlauf der nächsten Stunden', trocken: (stunden: number) => `Kein Niederschlag in den nächsten ${stunden} Stunden` },
    it: { verlauf: 'Andamento delle prossime ore', trocken: (stunden: number) => `Nessuna precipitazione nelle prossime ${stunden} ore` },
    en: { verlauf: 'The next few hours', trocken: (stunden: number) => `No rain or snow in the next ${stunden} hours` },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const line = $derived(curve(hours.map((hour) => hour.temperatur)));
  const amounts = $derived(hours.map((hour) => hour.niederschlagMm ?? 0));
  /** Fehlt eine Menge, ist nicht gesagt, dass es trocken bleibt. */
  const dry = $derived(hours.every((hour) => hour.niederschlagMm === 0));
  /** Voller Balken ab 5 mm in drei Stunden; sonst sähe Nieseln wie ein Wolkenbruch aus. */
  const full = $derived(Math.max(5, ...amounts));
  /** Spätabends gehört schon der erste Wert zum nächsten Tag. */
  const newDay = $derived(hours.map((hour, i) => isoDay(hour.zeit) !== isoDay(hours[i - 1]?.zeit ?? clock.now)));
  /** Am Handy steht nur jede zweite Uhrzeit da, und zwar so, dass der Tageswechsel dabei ist. */
  const labelled = $derived(Math.max(0, newDay.indexOf(true)) % 2);
  const gradient = $props.id();
</script>

<figure aria-label={t.verlauf} style:--spalten={hours.length}>
  <ol>
    {#each hours as hour, i (hour.zeit)}
      {const point = $derived(line.points[i]!)}
      <li>
        <span class="himmel"><WeatherIcon code={hour.code} label={hour.beschreibung} night={isNight(hour.zeit, mountains)} /></span>
        <span class="feld">
          <b style:top="{point.y}%">{degrees(hour.temperatur)}</b>
          <i class={{ frost: hour.temperatur < 0 }} style:top="{point.y}%"></i>
        </span>
        <span class="regen">
          {#if amounts[i]! > 0}<i style:height="{(amounts[i]! / full) * 100}%"></i>{/if}
        </span>
        {#if !dry}<span class="menge">{#if amounts[i]! > 0}{number(amounts[i]!, lang, amounts[i]! < 10 ? 1 : 0)} mm{/if}</span>{/if}
        <span class={['zeit', { 'nur-breit': i % 2 !== labelled }]}>{time(hour.zeit, lang)}</span>
        {#if newDay[i]}<span class="tag">{capital(weekday(hour.zeit, lang))}</span>{/if}
      </li>
    {/each}
  </ol>
  <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
    <linearGradient id={gradient} gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="100">
      <stop class="warm" offset="{line.freezing}%" />
      <stop class="frost" offset="{line.freezing}%" />
    </linearGradient>
    <path d={line.path} stroke="url(#{gradient})" vector-effect="non-scaling-stroke" />
  </svg>
  {#if dry}<p>{t.trocken(hours.length * 3)}</p>{/if}
</figure>

<style>
  figure {
    --frost: var(--stufe-hinweis);
    --himmel: min(2.5em, 100cqw / var(--spalten));
    --luft: 1.6em;
    --feld: var(--kurve, 5em);
    container-type: inline-size;
    position: relative;
  }
  ol {
    display: grid;
    grid-template-columns: repeat(var(--spalten), minmax(0, 1fr));
  }
  li {
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 0;
    line-height: 1.3;
    font-variant-numeric: tabular-nums;
  }
  .himmel {
    width: var(--himmel);
    height: var(--himmel);
  }
  .feld {
    position: relative;
    align-self: stretch;
    height: var(--feld);
    margin-top: var(--luft);
  }
  svg {
    position: absolute;
    z-index: -1;
    top: calc(var(--himmel) + var(--luft));
    left: calc(50% / var(--spalten));
    width: calc(100% - 100% / var(--spalten));
    height: var(--feld);
    overflow: visible;
  }
  path {
    fill: none;
    stroke-width: 0.17em;
    stroke-linecap: round;
  }
  stop.warm {
    stop-color: var(--wetter-warm);
  }
  stop.frost {
    stop-color: var(--frost);
  }
  .feld b {
    position: absolute;
    left: 50%;
    translate: -50% calc(-100% - 0.35em);
    white-space: nowrap;
    font-size: min(1em, 5.2cqw);
    font-weight: 600;
    line-height: 1.1;
    text-shadow:
      0 0 0.2em var(--farbe-grund),
      0 0 0.2em var(--farbe-grund),
      0 0 0.2em var(--farbe-grund);
  }
  .feld i {
    position: absolute;
    left: 50%;
    width: 0.55em;
    height: 0.55em;
    translate: -50% -50%;
    border: 0.11em solid var(--farbe-grund);
    border-radius: 50%;
    box-sizing: content-box;
    background: var(--wetter-warm);
  }
  .feld .frost {
    background: var(--frost);
  }
  .regen {
    display: flex;
    justify-content: center;
    align-items: end;
    align-self: stretch;
    height: 1.7em;
    margin-top: 0.9em;
    border-bottom: 1px solid var(--linie);
  }
  .regen i {
    width: 42%;
    min-height: 0.12em;
    border-radius: 0.17em 0.17em 0 0;
    background: var(--wetter-regen);
  }
  .menge,
  .zeit,
  .tag,
  p {
    font-size: max(0.7917em, 0.8125rem);
  }
  .menge {
    min-height: 1.2em;
    margin-top: 0.25em;
    text-align: center;
    line-height: 1.2;
    white-space: nowrap;
  }
  .zeit {
    margin-top: 0.25em;
    color: var(--text-leise);
  }
  .menge + .zeit {
    margin-top: 0;
  }
  .tag {
    font-weight: 600;
    white-space: nowrap;
  }
  p {
    position: absolute;
    left: 0;
    right: 0;
    top: calc((var(--himmel) + var(--luft) + var(--feld) + 1.3em) / 0.7917);
    text-align: center;
    color: var(--text-leise);
  }
  @container (width < 30rem) {
    /* Zahl und Einheit untereinander, sonst stoßen die Spalten zusammen */
    .menge {
      width: min-content;
      min-height: 2.4em;
      white-space: normal;
    }
    .nur-breit {
      visibility: hidden;
    }
    /* Mittig ragte „Donnerstag“ über den Bildrand. */
    li:first-child .tag {
      align-self: flex-start;
    }
  }
</style>
