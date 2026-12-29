<script lang="ts">
  import type { Snippet } from 'svelte';
  import { language } from '../../../lib/language.svelte';
  import type { ListedTour } from '../../../lib/tours/tours';
  import { summary } from '../../../lib/tours/words';

  /** Was gerade passt, in einem Satz; darunter die Lawinengefahr */
  let { list, month, children }: { list: ListedTour[]; month: number; children: Snippet } = $props();

  const { title, text } = $derived(summary(list, month, language.current));
</script>

<div class="lage">
  <h2>{title}</h2>
  {#if text}<p>{text}</p>{/if}
  {@render children()}
</div>

<style>
  .lage {
    display: grid;
    align-content: start;
    gap: 0.8rem;
    font-size: 1.25rem;
  }
  h2 {
    font-size: 2.5rem;
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .lage {
      gap: 0.6rem;
      font-size: 1.1875rem;
      line-height: 1.3;
    }
    h2 {
      font-size: 1.875rem;
    }
  }
</style>
