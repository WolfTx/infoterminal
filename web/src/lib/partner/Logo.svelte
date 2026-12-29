<script lang="ts">
  import { content } from '../content.svelte';

  /**
   * Logo eines Partners neben seiner Kernaussage. Das von Alpenstudio ist Gold auf durchsichtigem
   * Grund: Auf Grund sähe man es kaum, deshalb liegt es auf einer dunklen Tafel.
   */
  let { id }: { id: string | undefined } = $props();

  const image = $derived(content.image(id));
</script>

{#if image}
  <img src="{image.basis}-{image.breiten[0]}.webp" width={image.breite} height={image.hoehe} alt="" />
{/if}

<style>
  img {
    flex: none;
    width: auto;
    height: 7.5rem;
    padding: 0.7rem;
    border-radius: var(--radius);
    background: var(--farbe-anthrazit);
  }
</style>
