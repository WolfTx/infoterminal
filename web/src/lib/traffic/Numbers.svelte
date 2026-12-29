<script lang="ts">
  import Icon from '../icons/Icon.svelte';
  import OpenMark from '../OpenMark.svelte';
  import { telHref } from '../phone';
  import type { Notrufnummer } from '../types';

  /** Nummern für Notfall und Panne; am Handy zum Antippen, am Terminal nur zum Lesen */
  let { numbers, links = false, heading = 'h3' }: { numbers: Notrufnummer[]; links?: boolean; heading?: 'h2' | 'h3' } = $props();
</script>

{#snippet number(value: string, note?: string)}
  <p class="nummer">
    {#if links}<a href={telHref(value)}><span class="symbol"><Icon name="phone" /></span>{value}</a>{:else}<b>{value}</b>{/if}
    {#if note}<span class="zusatz">{note}</span>{/if}
  </p>
{/snippet}

<ul>
  {#each numbers as item (item.id)}
    <li class={{ wichtig: item.wichtig }}>
      <svelte:element this={heading} class="titel">{item.titel} <OpenMark stand={item.stand} /></svelte:element>
      {@render number(item.nummer)}
      {#if item.zusatz}{@render number(item.zusatz.nummer, item.zusatz.text)}{/if}
      <p class="text">{item.text}</p>
    </li>
  {/each}
</ul>

<style>
  li {
    padding: 1.1rem 0;
    border-top: 1px solid var(--linie);
  }
  .titel {
    font-family: var(--schrift-info);
    font-size: 1em;
    font-weight: 600;
  }
  .nummer {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    column-gap: 1rem;
    line-height: 1.3;
  }
  b,
  a {
    font-size: 1.5em;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
  }
  a {
    display: inline-flex;
    align-items: center;
    gap: 0.4em;
    min-height: 2.75rem;
    font-size: min(1.5em, 8vw); /* passt auch bei großer Schrift in eine Zeile */
  }
  .symbol {
    width: 1em;
    height: 1em;
  }
  .wichtig b,
  .wichtig a {
    font-size: 2.5em;
    color: var(--stufe-sperre);
  }
  .zusatz,
  .text {
    font-size: max(0.875em, var(--text-klein));
    line-height: 1.45;
  }
  .zusatz {
    color: var(--text-leise);
  }
  .text {
    margin-top: 0.35rem;
  }
</style>
