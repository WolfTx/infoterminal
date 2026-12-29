<script lang="ts">
  import type { Snippet } from 'svelte';
  import ScrollArea from './ScrollArea.svelte';
  import Stand from '../../lib/Stand.svelte';
  import type { Live } from '../../lib/types';

  /** Hauptbereich am Terminal für laufende Daten: Der Stand steht neben dem Titel und bleibt beim Blättern sichtbar. */
  let { title, source, children }: { title: string; source: { live: Live<unknown> | null; stale: boolean }; children: Snippet } = $props();
</script>

<section>
  <header>
    <h2>{title}</h2>
    <Stand {source} always />
  </header>
  <ScrollArea><div class="inhalt">{@render children()}</div></ScrollArea>
</section>

<style>
  section {
    display: grid;
    grid-template-rows: auto minmax(0, 1fr);
    gap: 1rem;
    height: 100%;
  }
  header {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 2rem;
  }
  h2 {
    font-size: 2.5rem;
  }
  .inhalt {
    padding-bottom: 1.5rem;
  }
  @container seite (width < 92rem) {
    h2 {
      font-size: 1.875rem;
    }
  }
</style>
