<script lang="ts">
  import { clock } from '../clock.svelte';
  import { degrees, number, percent, time } from '../format';
  import WeatherIcon from '../icons/WeatherIcon.svelte';
  import { language } from '../language.svelte';
  import type { Wetter } from '../types';
  import { current, isNight } from './current';

  /** Das Wetter jetzt: Himmel und Temperatur groß, darunter die Messwerte der Station */
  let { weather }: { weather: Wetter } = $props();

  const T = {
    de: {
      gemessen: (zeit: string, ort: string, hoehe: string) => `Gemessen um ${zeit}\u00a0Uhr in ${ort} auf ${hoehe}\u00a0m`,
      vorhersage: 'Vorhersage für Martell',
      wind: 'Wind',
      richtung: { N: 'aus Nord', NO: 'aus Nordost', O: 'aus Ost', SO: 'aus Südost', S: 'aus Süd', SW: 'aus Südwest', W: 'aus West', NW: 'aus Nordwest' } as Record<string, string>,
      still: 'windstill',
      boeen: 'Böen',
      feuchte: 'Luftfeuchte',
      schnee: 'Schneehöhe',
    },
    it: {
      gemessen: (zeit: string, ort: string, hoehe: string) => `Misurato alle ${zeit} in ${ort}, a ${hoehe}\u00a0m`,
      vorhersage: 'Previsioni per Martello',
      wind: 'Vento',
      richtung: { N: 'da nord', NE: 'da nord\u2011est', E: 'da est', SE: 'da sud\u2011est', S: 'da sud', SO: 'da sud\u2011ovest', O: 'da ovest', NO: 'da nord\u2011ovest' } as Record<string, string>,
      still: 'assente',
      boeen: 'Raffiche',
      feuchte: 'Umidità',
      schnee: 'Neve al suolo',
    },
    en: {
      gemessen: (zeit: string, ort: string, hoehe: string) => `Measured at ${zeit} in ${ort}, ${hoehe}\u00a0m`,
      vorhersage: 'Forecast for Martell',
      wind: 'Wind',
      richtung: { N: 'from the north', NE: 'from the north\u2011east', E: 'from the east', SE: 'from the south\u2011east', S: 'from the south', SW: 'from the south\u2011west', W: 'from the west', NW: 'from the north\u2011west' } as Record<string, string>,
      still: 'calm',
      boeen: 'Gusts',
      feuchte: 'Humidity',
      schnee: 'Snow depth',
    },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const now = $derived(current(weather));
  const facts = $derived.by(() => {
    const station = weather.jetzt;
    if (!station) return [];
    const list: { name: string; value: string }[] = [];
    if (station.windKmh !== null) {
      const speed = Math.round(station.windKmh);
      const from = speed > 0 && station.windRichtung ? t.richtung[station.windRichtung] : undefined;
      list.push({ name: from ? `${t.wind} ${from}` : t.wind, value: speed > 0 ? `${speed} km/h` : t.still });
    }
    if (station.boeenKmh !== null) list.push({ name: t.boeen, value: `${Math.round(station.boeenKmh)} km/h` });
    if (station.feuchte !== null) list.push({ name: t.feuchte, value: percent(station.feuchte, lang) });
    if (station.schneehoeheCm !== null) list.push({ name: t.schnee, value: `${Math.round(station.schneehoeheCm)} cm` });
    return list;
  });
</script>

{#if now}
  <div class="jetzt">
    {#if now.code}<span class="symbol"><WeatherIcon code={now.code} night={isNight(clock.now, weather.berge)} /></span>{/if}
    {#if now.temperature !== null}<span class="grad">{degrees(now.temperature)}</span>{/if}
  </div>
  <p class="himmel">{now.description}</p>
  <p class="woher">{now.station ? t.gemessen(time(now.station.gemessen, lang), now.station.station, number(now.station.hoehe, lang)) : t.vorhersage}</p>
{/if}
{#if facts.length}
  <dl>
    {#each facts as fact (fact.name)}
      <div>
        <dt>{fact.name}</dt>
        <dd>{fact.value}</dd>
      </div>
    {/each}
  </dl>
{/if}

<style>
  .jetzt {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75em;
  }
  .symbol {
    flex: none;
    width: 5.25em;
    height: 5.25em;
  }
  .grad {
    font-size: 5em;
    font-weight: 300;
    line-height: 1;
    letter-spacing: -0.045em;
    font-variant-numeric: tabular-nums;
  }
  .himmel {
    margin-top: 0.35em;
    font-size: 1.25em;
    font-weight: 600;
    line-height: 1.25;
  }
  .woher,
  dt {
    font-size: max(0.7917em, var(--text-klein));
    line-height: 1.35;
    color: var(--text-leise);
  }
  .woher {
    margin-top: 0.25em;
    text-wrap: pretty;
  }
  dl {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    align-items: end;
    gap: 0.75em 1em;
    margin-top: 1.1em;
  }
  dd {
    font-weight: 500;
    line-height: 1.3;
    font-variant-numeric: tabular-nums;
  }
</style>
