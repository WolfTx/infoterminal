<script lang="ts">
  import { duration, number } from '../format';
  import { language } from '../language.svelte';
  import type { Tour } from '../types';
  import { WORDS } from './words';

  /** Eckdaten einer Tour: groß der Wert, darunter, was er bedeutet */
  let { tour }: { tour: Tour } = $props();

  const T = {
    de: { wandern: 'Gehzeit', rad: 'Fahrzeit', laenge: 'Länge', aufstieg: 'Aufstieg', abstieg: 'Abstieg', hoechster: 'höchster Punkt', schwierigkeit: 'Schwierigkeit' },
    it: { wandern: 'a piedi', rad: 'in sella', laenge: 'lunghezza', aufstieg: 'salita', abstieg: 'discesa', hoechster: 'punto più alto', schwierigkeit: 'difficoltà' },
    en: { wandern: 'walking time', rad: 'riding time', laenge: 'distance', aufstieg: 'ascent', abstieg: 'descent', hoechster: 'highest point', schwierigkeit: 'difficulty' },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
  const meters = (value: number) => `${number(value, lang)} m`;
  const figures = $derived([
    { value: duration(tour.dauerMinuten), label: t[tour.art] },
    { value: `${number(tour.laengeKm, lang, 1)} km`, label: t.laenge },
    { value: WORDS[lang].schwierigkeit[tour.schwierigkeit], label: t.schwierigkeit },
    { value: meters(tour.aufstieg), label: t.aufstieg },
    { value: meters(tour.abstieg), label: t.abstieg },
    { value: meters(tour.hoechsterPunkt), label: t.hoechster },
  ]);
</script>

<dl>
  {#each figures as { value, label } (label)}
    <div>
      <dt>{label}</dt>
      <dd>{value}</dd>
    </div>
  {/each}
</dl>

<style>
  dl {
    display: grid;
    grid-template-columns: repeat(3, auto);
    justify-content: space-between;
    gap: 0.75em 0.5em;
  }
  div {
    display: flex;
    flex-direction: column-reverse;
    justify-content: flex-end;
  }
  dt {
    font-size: max(0.8em, var(--text-klein));
    line-height: 1.3;
    color: var(--text-leise);
  }
  dd {
    font-size: 1.125em;
    font-weight: 600;
    line-height: 1.3;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }
  /* Bei großer Schrift haben drei Spalten nicht nebeneinander Platz. */
  @media (width < 19rem) {
    dl {
      grid-template-columns: repeat(2, auto);
    }
  }
</style>
