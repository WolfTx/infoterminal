<script lang="ts">
  import Stand from '../Stand.svelte';
  import { clock } from '../clock.svelte';
  import { dayMonth, dayToDate, isoDay } from '../format';
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import type { useLive } from '../live.svelte';
  import Times from '../Times.svelte';
  import type { Bahn, BahnStatus } from '../types';
  import { hoursFrom, liftState } from './lift';

  /** Seilbahn oder Sessellift: ob sie fährt und wann, dann wohin und zu welchem Preis */
  let { lift, source, heading = 'h3' }: { lift: Bahn; source: ReturnType<typeof useLive<BahnStatus[]>>; heading?: 'h2' | 'h3' } = $props();

  const T = {
    de: { unbekannt: 'Ob die Bahn fährt, ist gerade nicht bekannt. Bitte rufen Sie vorher an.', vorbehalt: 'Bei starkem Wind oder Wartung kann die Bahn stehen; im Zweifel rufen Sie vorher an.', saison: 'Saison', preise: 'Preise' },
    it: { unbekannt: 'Al momento non sappiamo se l’impianto è in funzione. Telefoni prima di partire.', vorbehalt: 'In caso di vento forte o manutenzione l’impianto può essere fermo: nel dubbio telefoni prima.', saison: 'Stagione', preise: 'Prezzi' },
    en: { unbekannt: 'We cannot tell right now whether the lift is running. Please call before you set off.', vorbehalt: 'The lift may stop in strong winds or for maintenance, so call ahead if in doubt.', saison: 'Season', preise: 'Prices' },
  };
  const t = $derived(T[language.current]);

  const status = $derived(liftState(lift, source.data, language.current, clock.now));
  const day = (iso: string) => dayMonth(dayToDate(iso), language.current);
  const hours = $derived(hoursFrom(lift, isoDay(clock.now)).map((z) => ({ was: `${day(z.von)} – ${day(z.bis)}`, wann: z.text })));
</script>

<div class="zustand">
  {#if status}
    <p class={['aussage', { zu: status.closed }]}>{#if status.closed}<span class="symbol"><Icon name="x" stroke={3} /></span>{/if}{status.line}</p>
    {#if status.pause}<p>{status.pause}</p>{/if}
    {#if status.closed}<Stand {source} />{:else}<p class="vorbehalt">{t.vorbehalt}</p>{/if}
  {:else if !source.loading}
    <p>{t.unbekannt}</p>
  {/if}
</div>
<Times times={[{ was: t.saison, wann: lift.saison }, ...hours]} />
<div class="fliesstext">{@html lift.textHtml}</div>
{#if lift.preise.length > 0}
  <svelte:element this={heading} class="preise">{t.preise}</svelte:element>
  <dl>
    {#each lift.preise as { was, preis }}
      <div><dt>{was}</dt><dd>{preis}</dd></div>
    {/each}
  </dl>
{/if}

<style>
  .zustand {
    margin: 0.75rem 0 1rem;
  }
  .aussage {
    font-size: var(--text-gross);
    font-weight: 600;
    line-height: 1.3;
    text-wrap: balance;
  }
  .zu {
    display: flex;
    align-items: center;
    gap: 0.5em;
    color: var(--stufe-sperre);
  }
  .vorbehalt {
    margin-top: 0.5rem;
    font-size: var(--text-klein);
    line-height: 1.4;
    text-wrap: pretty;
    color: var(--text-leise);
  }
  .symbol {
    flex: none;
    width: 1.3em;
    height: 1.3em;
    padding: 0.25em;
    border-radius: 50%;
    background: currentColor;
  }
  .symbol :global(svg) {
    color: #fff;
  }
  .fliesstext,
  .preise {
    margin-top: 1.5rem;
  }
  dl {
    margin-top: 0.75rem;
    border-bottom: 1px solid var(--linie);
  }
  dl div {
    display: flex;
    justify-content: space-between;
    gap: 1.5rem;
    padding: 0.5em 0;
    border-top: 1px solid var(--linie);
    line-height: 1.35;
  }
  dd {
    flex: none;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
  }
  /* Bei großer Schrift steht der Preis unter dem, wofür er gilt. */
  @media (width < 19rem) {
    dl div {
      display: block;
    }
  }
</style>
