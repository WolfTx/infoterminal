<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { capital, dayToDate, degrees, isoDay, shortWeekday, time } from '../../lib/format';
  import WeatherIcon from '../../lib/icons/WeatherIcon.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import type { Wetter } from '../../lib/types';
  import { current, isNight, measuredAt, stillValid } from '../../lib/weather/current';
  import Stand from '../../lib/Stand.svelte';
  import Tap from './Tap.svelte';

  const T = {
    de: { titel: 'Wetter in Martell', heute: 'Heute', keine: 'Das Wetter lässt sich gerade nicht abrufen.' },
    it: { titel: 'Meteo a Martello', heute: 'Oggi', keine: 'Al momento il meteo non è disponibile.' },
    en: { titel: 'Weather in Martell', heute: 'Today', keine: 'Weather information is not available right now.' },
  };
  const t = $derived(T[language.current]);

  const weather = useLive<Wetter>(() => `/api/wetter?sprache=${language.current}`, 600);
  const today = $derived(isoDay(clock.now));
  const valid = $derived(weather.data && stillValid(weather.data, clock.now));
  const now = $derived(valid && current(valid));
  const days = $derived(valid?.tage.slice(0, 5) ?? []);
  const temperature = $derived(now?.temperature ?? days[0]?.max);
</script>

<section aria-label={t.titel}>
  <h2>{t.titel}</h2>
  {#if valid && now && temperature !== undefined}
    <div class="jetzt">
      {#if now.code}<span class="symbol"><WeatherIcon code={now.code} night={isNight(clock.now, valid.berge)} /></span>{/if}
      <span class="grad">{degrees(temperature)}</span>
      <span class="worte">
        <strong>{now.description}</strong>
        {#if now.station}<small>{measuredAt(now.station, language.current)}, {time(now.station.gemessen, language.current)}</small>{/if}
      </span>
    </div>
    <ol>
      {#each days as day (day.datum)}
        <li>
          <span>{day.datum === today ? t.heute : capital(shortWeekday(dayToDate(day.datum), language.current))}</span>
          <span class="klein"><WeatherIcon code={day.code} label={day.beschreibung} /></span>
          <span class="werte"><b>{degrees(day.max)}</b> {degrees(day.min)}</span>
        </li>
      {/each}
    </ol>
    <Stand source={weather} />
  {:else if !weather.loading}
    <p class="leer">{t.keine}</p>
  {/if}
  <Tap topic="wetter" />
</section>

<style>
  .jetzt {
    display: flex;
    align-items: center;
    gap: 1rem;
    margin-top: 0.25rem;
  }
  .symbol {
    flex: none;
    width: 6rem;
    height: 6rem;
  }
  .grad {
    font-size: 5rem;
    font-weight: 300;
    line-height: 1;
    letter-spacing: -0.04em;
    font-variant-numeric: tabular-nums;
  }
  .worte {
    display: grid;
    line-height: 1.25;
    min-width: 0;
  }
  strong {
    font-weight: 600;
  }
  small {
    font-size: var(--text-klein);
    color: var(--text-leise);
    text-wrap: balance;
  }
  ol {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    margin-top: 0.75rem;
    border-top: 1px solid var(--linie);
    padding-top: 0.6rem;
  }
  li {
    display: grid;
    justify-items: center;
    font-size: 1.1875rem;
    line-height: 1.3;
  }
  .klein {
    width: 2.75rem;
    height: 2.75rem;
  }
  .werte {
    color: var(--text-leise);
    font-variant-numeric: tabular-nums;
  }
  b {
    font-weight: 650;
    color: var(--text);
  }
  .leer {
    color: var(--text-leise);
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .jetzt {
      gap: 0.6rem;
    }
    .symbol {
      width: 3.75rem;
      height: 3.75rem;
    }
    .grad {
      font-size: 3.25rem;
    }
    .worte {
      font-size: 1.125rem;
    }
    small {
      font-size: 0.9375rem;
    }
    ol {
      margin-top: 0.4rem;
      padding-top: 0.35rem;
    }
    li {
      font-size: 1rem;
    }
    .klein {
      width: 2.25rem;
      height: 2.25rem;
    }
  }
</style>
