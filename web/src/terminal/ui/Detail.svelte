<script lang="ts">
  import type { Snippet } from 'svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import Photo from '../../lib/Photo.svelte';
  import type { Stand } from '../../lib/types';
  import ScrollArea from './ScrollArea.svelte';

  /** Beschreibung mit Foto: links das Bild, rechts Titel und Text zum Blättern */
  let {
    title,
    kicker,
    photo,
    stand,
    html,
    children,
  }: { title: string; kicker?: string | undefined; photo?: string | undefined; stand?: Stand | undefined; html?: string | undefined; children?: Snippet } = $props();
</script>

<article class={{ 'mit-foto': photo }}>
  {#if photo}<div class="foto"><Photo id={photo} sizes="30vw" credit eager /></div>{/if}
  <ScrollArea>
    <div class="text">
      {#if kicker}<p class="vorzeile">{kicker}</p>{/if}
      <h2>{title}</h2>
      <OpenMark {stand} />
      {#if html}<div class="fliesstext">{@html html}</div>{/if}
      {@render children?.()}
    </div>
  </ScrollArea>
</article>

<style>
  article {
    height: 100%;
  }
  .mit-foto {
    display: grid;
    grid-template-columns: minmax(0, 0.68fr) minmax(0, 1fr);
    gap: 2.5rem;
  }
  .foto {
    border-radius: var(--radius);
    overflow: hidden;
  }
  .text {
    max-width: 52rem;
    padding: 0.25rem 0 1.5rem;
  }
  h2 {
    font-size: 2.5rem;
  }
  .vorzeile {
    margin-bottom: 0.25rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  .fliesstext {
    margin-top: 1rem;
  }
  @container seite (width < 92rem) {
    .mit-foto {
      gap: 1.5rem;
    }
    h2 {
      font-size: 1.875rem;
    }
    .text {
      font-size: 1.3125rem;
    }
  }
  @container seite (orientation: portrait) {
    .mit-foto {
      grid-template-columns: 1fr;
      grid-template-rows: 26rem minmax(0, 1fr);
    }
  }
</style>
