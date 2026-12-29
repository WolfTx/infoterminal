<script lang="ts">
  import Icon from '../icons/Icon.svelte';
  import type { Ausstattung } from '../types';

  /** Ausstattung mit Symbolen */
  let { items }: { items: Ausstattung[] } = $props();
</script>

<ul>
  {#each items as { symbol, titel }}
    <li><span class="symbol"><Icon name={symbol} stroke={1.5} /></span>{titel}</li>
  {/each}
</ul>

<style>
  ul {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 15rem), 1fr));
    gap: 0.45em 1.5rem;
  }
  li {
    display: flex;
    align-items: center;
    gap: 0.75em;
    line-height: 1.25;
    overflow-wrap: anywhere;
  }
  .symbol {
    flex: none;
    width: 1.4em;
    height: 1.4em;
    color: var(--farbe-akzent);
  }
</style>
