<script lang="ts">
  import Contact from '../Contact.svelte';
  import type { Einkehr } from '../types';

  /** Hütten und Gasthöfe an der Strecke */
  let { places, links = false }: { places: Einkehr[]; links?: boolean } = $props();
</script>

<ul>
  {#each places as { name, text, kontakt }, i (i)}
    <li>
      <b>{name}</b>
      {#if text}<p>{text}</p>{/if}
      {#if kontakt}<div class="kontakt"><Contact contact={kontakt} {links} /></div>{/if}
    </li>
  {/each}
</ul>

<style>
  li + li {
    margin-top: 1em;
    padding-top: 1em;
    border-top: 1px solid var(--linie);
  }
  b {
    font-weight: 650;
  }
  .kontakt {
    margin-top: 0.4em;
    font-size: max(0.9em, var(--text-klein));
  }
</style>
