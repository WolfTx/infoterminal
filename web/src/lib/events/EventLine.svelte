<script lang="ts">
  import { clock } from '../clock.svelte';
  import type { Occurrence } from '../events';
  import { language } from '../language.svelte';
  import { hasMore, isOngoing } from './agenda';
  import HouseMark from './HouseMark.svelte';
  import { FACT, foreignText, hours, isShouting, place, titleLang, when } from './words';

  /**
   * Eine Zeile im Programm: links die Zeit, rechts Titel, Ort und ein Satz dazu. `day` ist der Tag,
   * unter dem die Zeile steht; ohne ihn steht links das Datum. Das Terminal setzt größere Maße
   * über die Variablen im Stil.
   */
  let { item, day }: { item: Occurrence; day: string | null } = $props();

  const SEVERAL = { de: 'mehrere\u00a0Termine', it: 'più\u00a0date', en: 'several\u00a0dates' };
  const lang = $derived(language.current);

  const event = $derived(item.event);
  const time = $derived(when(item, day, lang, clock.now));
  const teaser = $derived(event.kurz ?? event.absaetze[0]);
  const details = $derived(
    [
      place(event),
      event.entfernung !== null && event.entfernung > 0 && `${event.entfernung}\u00a0km`,
      isOngoing(item) && hours(item.date, lang),
      day === null && hasMore(item) && SEVERAL[lang],
      foreignText(event, lang),
      event.anmeldung && `${FACT[lang].anmeldung}: ${event.anmeldung}`,
    ].filter(Boolean),
  );
</script>

<span class="zeile">
  <span class="wann">
    {#if time.before}<small>{time.before}</small>{/if}
    <b class={{ uhr: time.clock }}>{time.main}</b>
    {#if time.after}<small>{time.after}</small>{/if}
  </span>
  <span class="worte">
    <span class={['titel', { laut: isShouting(event.titel) }]} lang={titleLang(event)}>{event.titel}</span>
    <span class="ort">
      {#if event.herkunft === 'haus'}<HouseMark />{details.length > 0 ? ' · ' : ''}{/if}{details.join(' · ')}
    </span>
    {#if teaser}<span class="satz" lang={event.textSprache}>{teaser}</span>{/if}
  </span>
</span>

<style>
  .zeile {
    display: grid;
    grid-template-columns: var(--spalte, 5.5rem) minmax(0, 1fr);
    gap: var(--luecke, 0.75rem);
    align-items: baseline;
    text-align: left;
  }
  .wann,
  .worte {
    display: grid;
    font-size: var(--neben, 0.9375rem);
    line-height: 1.35;
  }
  .wann {
    font-variant-numeric: tabular-nums;
  }
  small,
  .ort {
    font-size: 1em;
    color: var(--text-leise);
  }
  b {
    font-size: var(--datum, 0.9375rem);
    font-weight: 600;
  }
  .uhr {
    font-size: var(--uhr, 1.3125rem);
    font-weight: var(--uhr-gewicht, 600);
    letter-spacing: -0.02em;
    line-height: 1.1;
  }
  .titel,
  .ort,
  .satz {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
    overflow-wrap: anywhere;
  }
  .ort {
    -webkit-line-clamp: 4;
    line-clamp: 4;
  }
  .titel {
    -webkit-line-clamp: 4;
    line-clamp: 4;
    font-size: var(--titel, 1.125rem);
    font-weight: 600;
    line-height: 1.25;
    hyphens: auto;
  }
  .laut {
    font-size: calc(var(--titel, 1.125rem) * 0.86);
    letter-spacing: 0.01em;
  }
  /* Auf schmalen Handys und bei großer Schrift steht die Zeit über dem Titel, sonst zerfallen lange Wörter. */
  @media (width < 24rem) {
    .zeile {
      grid-template-columns: minmax(0, 1fr);
      gap: 0.2rem;
    }
    .wann {
      display: flex;
      align-items: baseline;
      gap: 0.4em;
    }
  }
</style>
