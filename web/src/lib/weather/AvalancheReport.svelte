<script lang="ts">
  import { content } from '../content.svelte';
  import type { Lawinen } from '../types';

  /** Lawinenbericht in Worten, darunter, was die Stufen bedeuten */
  let { report }: { report: Lawinen } = $props();
</script>

{#if report.ueberschrift}<h3>{report.ueberschrift}</h3>{/if}
{#if report.text}
  {#each report.text.split('\n') as paragraph, i (i)}<p>{paragraph}</p>{/each}
{/if}
<p class="skala">{content.current!.wetter.lawinen.text}</p>

<style>
  h3 {
    font-size: var(--text-gross);
  }
  p {
    margin-top: 0.7em;
  }
  .skala {
    margin-top: 1.4em;
    padding-top: 1.2em;
    border-top: 1px solid var(--linie);
    font-size: max(0.875em, var(--text-klein));
    color: var(--text-leise);
  }
</style>
