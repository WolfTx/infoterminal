<script lang="ts">
  import { HOUSE } from '../lib/house';
  import { clock } from '../lib/clock.svelte';
  import { capital, degrees, longDate, time } from '../lib/format';
  import Icon from '../lib/icons/Icon.svelte';
  import WeatherIcon from '../lib/icons/WeatherIcon.svelte';
  import { language } from '../lib/language.svelte';
  import { useLive } from '../lib/live.svelte';
  import type { Topic } from '../lib/route';
  import { safe } from '../lib/safe';
  import Safe from '../lib/Safe.svelte';
  import { TOPIC_INFO } from '../lib/topics';
  import type { Hinweis, Wetter } from '../lib/types';
  import { validNotice } from '../lib/validity';
  import { current, isNight, measuredAt, stillValid } from '../lib/weather/current';
  import { router } from './router.svelte';
  import { settings } from './settings.svelte';
  import Title from './ui/Title.svelte';

  const T = {
    de: { titel: `Willkommen im ${HOUSE}`, hinweis: 'Hinweis des Hauses', deutsch: '' },
    it: { titel: `Benvenuti al ${HOUSE}`, hinweis: 'Avviso dell’hotel', deutsch: 'solo in tedesco' },
    en: { titel: `Welcome to the ${HOUSE}`, hinweis: 'A note from the hotel', deutsch: 'in German only' },
  };
  const t = $derived(T[language.current]);
  const LIST: Topic[] = ['wetter', 'veranstaltungen', 'wandern', 'radfahren', 'sehenswertes', 'fahrplaene', 'guestpass', 'verkehr', 'haus', 'zimmer', 'kosmetik', 'reiterhof'];
  const topics = $derived<Topic[]>(settings.television ? [...LIST, 'fernsehen'] : LIST);

  const weather = useLive<Wetter>(() => `/api/wetter?sprache=${language.current}`, 900);
  const notice = useLive<Hinweis | null>(() => `/api/hinweis?sprache=${language.current}`, 300);
  const valid = $derived(safe(null, () => weather.data && stillValid(weather.data, clock.now)));
  const now = $derived(safe(null, () => valid && current(valid)));
  const note = $derived(safe(null, () => validNotice(notice.data, clock.now)));
</script>

<div class="titel"><Title title={t.titel} /></div>
<p class="heute">
  <span class="datum">{capital(longDate(clock.now, language.current))}</span>
  <Safe name="Wetter">
    {#if valid && now && now.temperature !== null}
      <a href={router.href('wetter')}>
        {#if now.code}<span class="himmel"><WeatherIcon code={now.code} label={now.description} night={isNight(clock.now, valid.berge)} /></span>{/if}
        {degrees(now.temperature)}
      </a>
      {#if now.station}<small>{measuredAt(now.station, language.current)}, {time(now.station.gemessen, language.current)}</small>{/if}
    {/if}
  </Safe>
</p>

<Safe name="Hinweis">
  {#if note?.text}
    <section class="hinweis">
      <h2>{t.hinweis}</h2>
      <!-- Auf Deutsch gibt es ihn immer, die anderen Sprachen sind in der Verwaltung freiwillig. -->
      {#if t.deutsch && note.textSprache === 'de'}<p class="sprache">{t.deutsch}</p>{/if}
      <p lang={note.textSprache}>{note.text}</p>
    </section>
  {/if}
</Safe>

<ul>
  {#each topics as topic (topic)}
    <li>
      <a href={router.href(topic)} class={TOPIC_INFO[topic].group}>
        <span class="symbol"><Icon name={TOPIC_INFO[topic].icon} stroke={1.6} /></span>
        {TOPIC_INFO[topic].title[language.current]}
        <span class="pfeil"><Icon name="chevron-right" /></span>
      </a>
    </li>
  {/each}
</ul>

<style>
  .titel {
    margin-top: 1rem;
  }
  /* Der Ort der Messung steht unter der Temperatur; braucht sie eine eigene Zeile, daneben. */
  .heute {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    column-gap: 0.5rem;
    margin-top: 0.4rem;
    color: var(--text-leise);
  }
  .datum {
    margin-right: auto;
  }
  .heute small {
    font-size: var(--text-klein);
    text-align: right;
  }
  .heute a {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    color: var(--text);
    font-size: 1.5rem;
    font-weight: 450;
    text-decoration: none;
  }
  .himmel {
    width: 2.75rem;
    height: 2.75rem;
  }
  .hinweis {
    margin-top: 1rem;
    padding: 0.85rem 1rem 1rem 1.25rem;
    border-radius: var(--radius);
    background: var(--farbe-weiss);
    box-shadow: inset 0.3rem 0 0 var(--farbe-akzent);
  }
  .hinweis h2 {
    font-size: 1.1875rem;
  }
  .sprache {
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
  ul {
    margin-top: 1.25rem;
  }
  li a {
    display: flex;
    align-items: center;
    gap: 1rem;
    min-height: 3.75rem;
    border-top: 1px solid var(--linie);
    color: var(--text);
    font-size: 1.1875rem;
    font-weight: 600;
    text-decoration: none;
    overflow-wrap: anywhere;
  }
  li:last-child a {
    border-bottom: 1px solid var(--linie);
  }
  .draussen {
    --akzent: var(--gruppe-draussen);
  }
  .unterwegs {
    --akzent: var(--gruppe-unterwegs);
  }
  .haus {
    --akzent: var(--gruppe-haus);
  }
  .symbol,
  .pfeil {
    flex: none;
  }
  .symbol {
    width: 1.875rem;
    height: 1.875rem;
    color: var(--akzent);
  }
  .pfeil {
    width: 1.25rem;
    height: 1.25rem;
    margin-left: auto;
    color: var(--text-leise);
  }
  /* Bei großer Schrift braucht das längste Wort den Platz des Pfeils und etwas vom Abstand. */
  @media (width < 17.5rem) {
    li a {
      gap: 0.75rem;
    }
    .pfeil {
      display: none;
    }
  }
</style>
