<script lang="ts">
  import { clock } from '../clock.svelte';
  import { capital, dayToDate, daysBetween, degrees, isoDay, number, percent, weekday } from '../format';
  import Icon from '../icons/Icon.svelte';
  import WeatherIcon from '../icons/WeatherIcon.svelte';
  import { language } from '../language.svelte';
  import type { WetterTag } from '../types';

  /** Die nächsten Tage: breit als Spalten, schmal als Zeilen */
  let { days }: { days: WetterTag[] } = $props();

  const T = {
    de: { tage: 'Die nächsten Tage', nah: ['Heute', 'Morgen'], hoechst: 'Höchstwert', tiefst: 'Tiefstwert', regen: 'Regenwahrscheinlichkeit', sonne: 'Sonnenstunden' },
    it: { tage: 'I prossimi giorni', nah: ['Oggi', 'Domani'], hoechst: 'Massima', tiefst: 'Minima', regen: 'Probabilità di pioggia', sonne: 'Ore di sole' },
    en: { tage: 'The next few days', nah: ['Today', 'Tomorrow'], hoechst: 'High', tiefst: 'Low', regen: 'Chance of rain', sonne: 'Hours of sunshine' },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
  const today = $derived(isoDay(clock.now));
</script>

<div class="tage">
  <ol aria-label={t.tage}>
    {#each days as day (day.datum)}
      <li>
        <span class="name">{t.nah[daysBetween(today, day.datum)] ?? capital(weekday(dayToDate(day.datum), lang))}</span>
        <span class="himmel"><WeatherIcon code={day.code} label={day.beschreibung} /></span>
        <span class="werte">
          <span class="nur-vorlesen">{t.hoechst}</span><b>{degrees(day.max)}</b>
          <span class="nur-vorlesen">{t.tiefst}</span><span class="tief">{degrees(day.min)}</span>
        </span>
        <span class="dazu">
          {#if day.regenProzent !== null}<span class="regen"><i><Icon name="droplets" /></i><span class="nur-vorlesen">{t.regen}</span>{percent(day.regenProzent, lang)}</span>{/if}
          {#if day.sonnenstunden !== null}<span class="sonne"><i><Icon name="sun" /></i><span class="nur-vorlesen">{t.sonne}</span>{number(day.sonnenstunden, lang)} h</span>{/if}
        </span>
      </li>
    {/each}
  </ol>
</div>

<style>
  .tage {
    container-type: inline-size;
  }
  ol {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    border-top: 1px solid var(--linie);
  }
  li {
    display: grid;
    grid-template: 'name name' 'himmel werte' 'himmel dazu' / 3.1em 1fr;
    align-items: center;
    column-gap: 0.6em;
    padding: 0.8em 0.5em 0 0;
    line-height: 1.25;
    font-variant-numeric: tabular-nums;
  }
  .name {
    grid-area: name;
    font-weight: 600;
  }
  .himmel {
    grid-area: himmel;
    height: 3.1em;
  }
  .werte {
    grid-area: werte;
    display: flex;
    align-items: baseline;
    gap: 0.6em;
  }
  b {
    font-size: 1.35em;
    font-weight: 600;
  }
  .tief,
  .dazu {
    color: var(--text-leise);
  }
  .tief {
    font-size: 1.1em;
  }
  .dazu {
    grid-area: dazu;
    display: flex;
    flex-wrap: wrap;
    gap: 0 0.9em;
    font-size: max(0.7917em, var(--text-klein));
  }
  .dazu span:not(.nur-vorlesen) {
    display: flex;
    align-items: center;
    gap: 0.3em;
    white-space: nowrap;
  }
  i {
    width: 1.2em;
    height: 1.2em;
  }
  .regen i {
    color: var(--wetter-regen);
  }
  .sonne i {
    color: var(--wetter-warm);
  }
  @container (width < 34rem) {
    ol {
      display: block;
    }
    li {
      grid-template: 'name himmel werte' 'dazu himmel werte' / 1fr 2.6em 6.2em;
      padding: 0.45em 0;
      border-bottom: 1px solid var(--linie);
    }
    .himmel {
      height: 2.6em;
    }
    /* Höchst- und Tiefstwerte rechtsbündig untereinander */
    .werte {
      display: grid;
      grid-template-columns: 1fr 2.9em;
      gap: 0;
      justify-items: end;
    }
  }
  /* Bei großer Schrift steht der Tag über Himmel und Werten. */
  @container (width < 16rem) {
    li {
      grid-template: 'name name' 'himmel werte' 'dazu dazu' / 1fr 6.2em;
    }
  }
</style>
