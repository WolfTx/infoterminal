<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import Photo from '../../lib/Photo.svelte';

  /** Handy: Bilder nebeneinander zum Wischen. Das nächste lugt hervor und zeigt, dass es weitergeht. */
  let { photos }: { photos: string[] } = $props();

  const images = $derived(photos.flatMap((id) => content.image(id) ?? []));
</script>

{#if images.length > 0}
  <div class="reihe">
    {#each images as { id, breite, hoehe }, i}
      <div class="bild" style:aspect-ratio="{breite} / {hoehe}"><Photo {id} sizes="(width < 46rem) 90vw, 40rem" credit eager={i === 0} /></div>
    {/each}
  </div>
{/if}

<style>
  .reihe {
    display: flex;
    gap: 0.6rem;
    margin: 1rem calc(-1 * var(--anschnitt)) 0;
    padding: 0 var(--anschnitt);
    overflow-x: auto;
    overscroll-behavior-x: contain;
    scrollbar-width: none;
    scroll-snap-type: x mandatory;
    scroll-padding: 0 var(--anschnitt);
  }
  .bild {
    flex: none;
    height: 15rem;
    /* Hochformate etwas breiter, sonst endet am Handy das zweite genau am Rand und nichts lugt hervor. */
    min-width: min(62%, 14rem);
    max-width: 90%;
    border-radius: var(--radius);
    overflow: hidden;
    scroll-snap-align: start;
  }
  .bild:only-child {
    width: 100%;
    max-width: none;
  }
</style>
