<script lang="ts">
  import type { Snippet } from 'svelte';
  import { language } from '../language.svelte';
  import type { Tour } from '../types';
  import Refreshments from './Refreshments.svelte';
  import { WORDS } from './words';

  /** Alles zum Lesen: Beschreibung, Tipp, Hinkommen, Einkehr, Hinweise. `children` steht vorn unter „Hinkommen“. */
  let { tour, links = false, children }: { tour: Tour; links?: boolean; children?: Snippet } = $props();

  const t = $derived(WORDS[language.current]);
</script>

<div class="fliesstext">{@html tour.textHtml}</div>
{#if tour.tipp}
  <h2>{t.tipp}</h2>
  <p>{tour.tipp}</p>
{/if}
{#if children || tour.start.vomHotel}
  <h2>{t.hinkommen}</h2>
  {@render children?.()}
  {#if tour.start.vomHotel}<p>{tour.start.vomHotel}</p>{/if}
{/if}
{#if tour.einkehr.length > 0}
  <h2>{t.einkehr}</h2>
  <Refreshments places={tour.einkehr} {links} />
{/if}
{#if tour.hinweise.length > 0}
  <h2>{t.hinweise}</h2>
  <div class="fliesstext">
    <ul>
      {#each tour.hinweise as hint, i (i)}<li>{hint}</li>{/each}
    </ul>
  </div>
{/if}

<style>
  h2 {
    margin: 2rem 0 0.6rem;
    font-size: var(--text-abschnitt, 1.5rem);
  }
</style>
