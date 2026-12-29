<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { dayToDate, isoDay, shortWeekday, time } from '../../lib/format';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { board, countdown, deviation } from '../../lib/transit/board';
  import type { Abfahrt, Abfahrten } from '../../lib/types';
  import Stand from '../../lib/Stand.svelte';
  import Tap from './Tap.svelte';

  let { count = 4 }: { count?: number } = $props();

  const T = {
    de: { titel: 'Nächste Abfahrten ab Gand', jetzt: 'jetzt', min: 'min', faellt: 'fällt aus', statt: 'statt', keine: 'Heute fährt hier kein Bus mehr.', weg: 'Die Abfahrten lassen sich gerade nicht abrufen.' },
    it: { titel: 'Prossime partenze da Gand', jetzt: 'ora', min: 'min', faellt: 'soppressa', statt: 'invece delle', keine: 'Oggi non partono più autobus da qui.', weg: 'Al momento le partenze non sono disponibili.' },
    en: { titel: 'Next departures from Gand', jetzt: 'now', min: 'min', faellt: 'cancelled', statt: 'instead of', keine: 'No more buses from here today.', weg: 'Departures are not available right now.' },
  };
  const t = $derived(T[language.current]);

  const departures = useLive<Abfahrten>(() => `/api/abfahrten?halt=gand&sprache=${language.current}`, 60);
  const today = $derived(isoDay(clock.now));
  const { days, next, over } = $derived(board(departures.data?.abfahrten ?? [], clock.now));
  /** Ein alter Stand, in dem alles vorbei ist, sagt nichts darüber, ob heute noch etwas fährt. */
  const unknown = $derived(!next && (departures.loading || departures.stale || !departures.data));
  const rows = $derived(days.flatMap(({ day, departures: list }) => list.map((departure) => ({ day, departure }))).slice(0, over ? count - 1 : count));
</script>

{#snippet row(day: string, d: Abfahrt)}
  {const left = $derived(countdown(d, clock.now))}
  {const moved = $derived(!d.faelltAus && deviation(d) !== 0)}
  <li class={{ faellt: d.faelltAus }}>
    <span class="linie">{d.linie}</span>
    <span class="ziel">{d.ziel}</span>
    <span class="wann">
      {#if d.faelltAus}
        <s>{time(d.geplant, language.current)}</s> {t.faellt}
      {:else if left === null}
        {#if day !== today}{shortWeekday(dayToDate(day), language.current)}{/if}
        <b>{time(d.erwartet, language.current)}</b>
      {:else}
        <b>{left === 0 ? t.jetzt : left}</b>{left === 0 ? '' : ` ${t.min}`}
      {/if}
    </span>
    {#if moved}<small>{left === null ? '' : time(d.erwartet, language.current)} {t.statt} {time(d.geplant, language.current)}</small>{/if}
  </li>
{/snippet}

<section aria-label={t.titel}>
  <h2>{t.titel}</h2>
  {#if unknown}
    {#if !departures.loading}<p class="leer">{t.weg}</p>{/if}
  {:else if over}
    <p class="leer">{t.keine}</p>
  {/if}
  {#if rows.length > 0}
    <ol>
      {#each rows as { day, departure }}{@render row(day, departure)}{/each}
    </ol>
    <Stand source={departures} />
  {/if}
  <Tap topic="fahrplaene" />
</section>

<style>
  section {
    display: flex;
    flex-direction: column;
    height: 100%;
  }
  /* Zeigt nur ganze Zeilen: Was nicht mehr hineinpasst, bricht in eine verdeckte Spalte um. */
  ol {
    flex: 0 1 auto;
    display: flex;
    flex-flow: column wrap;
    min-height: 0;
    margin-top: 0.4rem;
    overflow: hidden;
  }
  li {
    display: grid;
    grid-template-columns: 4.25rem minmax(0, 1fr) auto;
    align-items: center;
    column-gap: 1rem;
    width: 100%;
    padding: 0.55rem 0;
    font-size: 1.5rem;
    line-height: 1.25;
  }
  li + li {
    border-top: 1px solid var(--linie);
  }
  .linie {
    padding: 0.15rem 0;
    border-radius: 0.3rem;
    background: var(--farbe-braun);
    color: #fff;
    font-weight: 650;
    text-align: center;
    font-variant-numeric: tabular-nums;
  }
  .ziel {
    text-wrap: balance;
  }
  .wann {
    text-align: right;
    white-space: nowrap;
    font-variant-numeric: tabular-nums;
  }
  small {
    grid-column: 2 / -1;
    text-align: right;
    font-size: var(--text-klein);
    font-weight: 600;
    color: var(--stufe-behinderung);
  }
  b {
    font-weight: 650;
  }
  .faellt .ziel {
    text-decoration: line-through;
  }
  .faellt .wann {
    color: var(--stufe-sperre);
    font-weight: 600;
  }
  .leer {
    margin-top: 0.75rem;
    color: var(--text-leise);
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .leer {
      margin-top: 0.4rem;
      font-size: 1.1875rem;
      line-height: 1.3;
    }
    li {
      grid-template-columns: 3.25rem minmax(0, 1fr) auto;
      column-gap: 0.6rem;
      padding: 0.4rem 0;
      font-size: 1.1875rem;
    }
    li:nth-child(n + 4) {
      display: none;
    }
  }
</style>
