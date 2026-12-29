<script lang="ts">
  import type { Snippet } from 'svelte';

  /** Abschnitt einer längeren Handy-Seite */
  let { title, children }: { title: string; children: Snippet } = $props();
</script>

<section aria-label={title}>
  <h2>{title}</h2>
  {@render children()}
</section>

<style>
  section {
    margin-top: 2.25rem;
  }
  h2 {
    margin-bottom: 0.75rem;
  }
</style>
