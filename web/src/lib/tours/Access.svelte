<script lang="ts">
  import { number } from '../format';
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import type { Tour } from '../types';

  /** Wo die Tour beginnt und wie man hinkommt. Mit `timetable` führt die Haltestelle zu ihren Abfahrten. */
  let { tour, timetable }: { tour: Tour; timetable?: string | undefined } = $props();

  const T = {
    de: { start: 'Start', zufuss: 'min zu Fuß zum Start', markierung: 'Markierung' },
    it: { start: 'Partenza', zufuss: 'min a piedi fino alla partenza', markierung: 'Segnavia' },
    en: { start: 'Start', zufuss: 'min walk to the start', markierung: 'Trail no.' },
  };
  const t = $derived(T[language.current]);
  const stop = $derived(tour.start.haltestelle);
</script>

<ul>
  <li>
    <span class="symbol"><Icon name="flag" /></span>
    <span>{t.start}: <b>{tour.start.name}</b>, {number(tour.start.hoehe, language.current)}&nbsp;m</span>
  </li>
  {#if stop}
    <li>
      <span class="symbol"><Icon name="bus-front" /></span>
      <span>
        {#each stop.linien as line, i (i)}<span class="linie">{line}</span>{' '}{/each}
        {#if timetable}<a href={timetable}>{stop.name}</a>{:else}{stop.name}{/if}{#if stop.gehminuten > 0}, {stop.gehminuten}&nbsp;{t.zufuss}{/if}{#if stop.nur}, {stop.nur}{/if}
      </span>
    </li>
  {/if}
  {#if tour.start.parkplatz}
    <li>
      <span class="symbol"><Icon name="square-parking" /></span>
      <span>{tour.start.parkplatz}</span>
    </li>
  {/if}
  {#if tour.wegnummern.length > 0}
    <li>
      <span class="symbol"><Icon name="signpost" /></span>
      <span>{t.markierung} {tour.wegnummern.join(', ')}</span>
    </li>
  {/if}
</ul>

<style>
  ul {
    display: grid;
    gap: 0.4em;
    line-height: 1.3;
  }
  li {
    display: flex;
    gap: 0.6em;
  }
  .symbol {
    flex: none;
    width: 1.35em;
    height: 1.35em;
    color: var(--text-leise);
  }
  /* Am Handy hoch genug für den Daumen */
  a {
    padding-block: 0.75rem;
  }
  .linie {
    display: inline-block;
    padding: 0 0.4em;
    border-radius: 0.25em;
    background: var(--farbe-braun);
    color: #fff;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
  }
</style>
