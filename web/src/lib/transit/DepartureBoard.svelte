<script lang="ts">
  import { clock } from '../clock.svelte';
  import { daysBetween, dayToDate, isoDay, longDate, time } from '../format';
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import type { useLive } from '../live.svelte';
  import type { Abfahrt, Abfahrten, Haltestelle } from '../types';
  import { board, countdown, deviation } from './board';

  /**
   * Abfahrtstafel: vorne die Zeit aus dem Fahrplan, hinten was bis dahin bleibt. Die nächste
   * Abfahrt steht groß. Die Minuten laufen mit der Uhr weiter, auch wenn der Abruf ausfällt.
   */
  let { stop, source }: { stop: Haltestelle; source: ReturnType<typeof useLive<Abfahrten>> } = $props();

  const T = {
    de: {
      in: 'in', jetzt: 'jetzt', morgen: 'Morgen', gleis: (s: string) => `Gleis ${s}`,
      puenktlich: 'pünktlich', spaeter: (n: number) => `${n} min später`, frueher: (n: number) => `${n} min früher`, faelltAus: 'fällt aus',
      ende: { bus: 'Heute fährt hier kein Bus mehr.', bahn: 'Heute fährt hier kein Zug und kein Bus mehr.' },
      weg: 'Die Abfahrten lassen sich gerade nicht abrufen.', sonst: 'Den Fahrplan finden Sie auch auf suedtirolmobil.info.',
      sprache: '',
    },
    it: {
      in: 'tra', jetzt: 'ora', morgen: 'Domani', gleis: (s: string) => `binario ${s}`,
      puenktlich: 'in orario', spaeter: (n: number) => `${n} min di ritardo`, frueher: (n: number) => `${n} min di anticipo`, faelltAus: 'corsa soppressa',
      ende: { bus: 'Per oggi da qui non partono più autobus.', bahn: 'Per oggi da qui non partono più treni né autobus.' },
      weg: 'Al momento le partenze non sono disponibili.', sonst: 'Trova gli orari anche su altoadigemobilita.info.',
      sprache: '',
    },
    en: {
      in: 'in', jetzt: 'now', morgen: 'Tomorrow', gleis: (s: string) => `platform ${s}`,
      puenktlich: 'on time', spaeter: (n: number) => `${n} min late`, frueher: (n: number) => `${n} min early`, faelltAus: 'cancelled',
      ende: { bus: 'No more buses from here today.', bahn: 'No more trains or buses from here today.' },
      weg: 'Departures are not available right now.', sonst: 'You can also find the timetable at suedtirolmobil.info.',
      sprache: 'In German: ',
    },
  };
  const t = $derived(T[language.current]);

  const today = $derived(isoDay(clock.now));
  const { days, next, over } = $derived(board(source.data?.abfahrten ?? [], clock.now));
  /** Ein alter Stand, in dem alles vorbei ist, sagt nichts darüber, ob heute noch etwas fährt. */
  const unknown = $derived(!next && (source.loading || source.stale || !source.data));

  function dayName(day: string): string {
    const date = longDate(dayToDate(day), language.current);
    return daysBetween(today, day) === 1 ? `${t.morgen}, ${date}` : date;
  }
</script>

{#snippet row(departure: Abfahrt)}
  {const left = $derived(countdown(departure, clock.now))}
  {const late = $derived(deviation(departure))}
  <li class={{ naechste: departure === next, spaeter: left === null, 'faellt-aus': departure.faelltAus }}>
    <time class="plan" datetime={departure.geplant}>{time(departure.geplant, language.current)}</time>
    <span class="linie">{departure.linie}</span>
    <span class="ziel">{departure.ziel}</span>
    <span class="dazu">
      {#if departure.steig}<span>{t.gleis(departure.steig)}</span>{/if}
      {#if departure.faelltAus}
        <strong>{t.faelltAus}</strong>
      {:else if late !== 0}
        <strong>{late > 0 ? t.spaeter(late) : t.frueher(-late)}</strong>
      {:else if departure === next && departure.echtzeit && !source.stale}
        <span>{t.puenktlich}</span>
      {/if}
    </span>
    <span class="rest">
      {#if left !== null && !departure.faelltAus}
        {#if left === 0}<b>{t.jetzt}</b>{:else}{t.in} <b>{left}</b> min{/if}
      {/if}
    </span>
  </li>
{/snippet}

<div class="tafel">
  {#each source.data?.meldungen ?? [] as message}
    <p class="meldung"><span class="symbol"><Icon name="info" /></span><span>{t.sprache}<span lang={language.current === 'it' ? 'it' : 'de'}>{message}</span></span></p>
  {/each}
  {#if unknown}
    {#if !source.loading}<p class="ansage">{t.weg} {t.sonst}</p>{/if}
  {:else if over}
    <p class="ansage">{t.ende[stop.art]} {next ? '' : t.sonst}</p>
  {/if}
  {#each days as { day, departures } (day)}
    {#if day !== today}<h3>{dayName(day)}</h3>{/if}
    <ol>
      {#each departures as departure}{@render row(departure)}{/each}
    </ol>
  {/each}
</div>

<style>
  .tafel {
    container-type: inline-size;
  }
  .meldung {
    display: flex;
    gap: 0.6em;
    margin-bottom: 1rem;
    line-height: 1.4;
    overflow-wrap: anywhere;
  }
  .symbol {
    flex: none;
    width: 1.4em;
    height: 1.4em;
    color: var(--stufe-hinweis);
  }
  .ansage {
    margin-bottom: 1rem;
    font-size: var(--text-gross);
  }
  h3 {
    margin: 1.5rem 0 0.75rem;
    font-size: var(--text-gross);
  }
  ol {
    display: grid;
    grid-template-columns: auto auto minmax(0, 1fr) auto auto;
    column-gap: 1.5rem;
    border-bottom: 1px solid var(--linie);
  }
  li {
    display: grid;
    grid-template-columns: subgrid;
    grid-column: 1 / -1;
    align-items: center;
    padding: 0.7rem 0;
    border-top: 1px solid var(--linie);
    font-size: 1.75rem;
    line-height: 1.25;
    font-variant-numeric: tabular-nums;
  }
  .plan {
    font-weight: 600;
  }
  .linie {
    justify-self: start;
    min-width: 3.55em; /* so breit wie „B250“, damit am Handy die Ziele untereinander stehen */
    padding: 0.12em 0.45em;
    border-radius: 0.3rem;
    background: var(--farbe-braun);
    color: #fff;
    font-size: 0.875em;
    font-weight: 650;
    text-align: center;
  }
  .ziel {
    text-wrap: balance;
  }
  .dazu {
    display: flex;
    gap: 1.25rem;
    font-size: var(--text-normal);
    color: var(--text-leise);
  }
  .dazu strong {
    font-weight: 600;
    color: var(--stufe-behinderung);
  }
  .rest {
    text-align: right;
    white-space: nowrap;
  }
  .rest b {
    font-weight: 650;
  }
  .faellt-aus .plan,
  .faellt-aus .ziel {
    text-decoration: line-through;
  }
  .faellt-aus strong {
    color: var(--stufe-sperre);
  }
  .naechste {
    padding: 0.9rem 0;
    font-size: 2.75rem;
  }
  .naechste .ziel {
    font-weight: 600;
  }
  .naechste .linie {
    font-size: 0.75em;
  }
  .naechste .rest b {
    font-size: 1.6em;
    font-weight: 450;
    line-height: 1;
    letter-spacing: -0.03em;
  }
  /* 10 Zoll und hochkant */
  @container (width < 70rem) {
    ol {
      column-gap: 1rem;
    }
    li {
      padding: 0.55rem 0;
      font-size: 1.375rem;
    }
    .naechste {
      font-size: 2rem;
    }
    .dazu {
      font-size: 1.1875rem;
    }
  }
  /* Handy: Zusätze unter dem Ziel; die nächste Abfahrt beginnt mit einer eigenen Zeile für die Minuten, ab einer Stunde für die Uhrzeit */
  @container (width < 34rem) {
    ol {
      display: block;
    }
    li {
      grid-template: 'plan linie ziel rest' '. . dazu dazu' / auto auto minmax(0, 1fr) auto;
      column-gap: 0.65rem;
      font-size: 1.0625rem;
    }
    .plan {
      grid-area: plan;
    }
    .linie {
      grid-area: linie;
    }
    .ziel {
      grid-area: ziel;
    }
    .dazu {
      grid-area: dazu;
      font-size: 0.9375rem;
    }
    .rest {
      grid-area: rest;
    }
    .naechste {
      grid-template: 'rest rest' 'linie ziel' 'plan dazu' / auto minmax(0, 1fr);
      gap: 0.4rem 0.75rem;
      font-size: 1.5rem;
    }
    .naechste .rest {
      text-align: left;
    }
    .naechste .plan {
      font-size: 1.0625rem;
    }
    .naechste .rest b {
      font-size: 2.1em;
    }
    .naechste.spaeter {
      grid-template-areas: 'plan plan' 'linie ziel' 'dazu dazu';
    }
    .naechste.spaeter .plan {
      font-size: 2.25rem;
      font-weight: 450;
    }
    .naechste.spaeter .rest {
      display: none;
    }
  }
  /* Sehr schmale oder stark vergrößerte Handys: Ortsnamen sollen nicht mitten im Wort umbrechen */
  @container (width < 19rem) {
    li {
      column-gap: 0.45rem;
      font-size: 1rem;
    }
    .linie {
      min-width: 3.1em;
      padding-inline: 0.25em;
    }
  }
  /* Noch enger bliebe neben den Minuten vom Ort nur ein Buchstabe je Zeile. Sie rücken darunter. */
  @container (width < 17.5rem) {
    li:not(.naechste) {
      grid-template: 'plan linie ziel' '. . rest' '. . dazu' / auto auto minmax(0, 1fr);
    }
    .rest {
      text-align: left;
    }
  }
</style>
