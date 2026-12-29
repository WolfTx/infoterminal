<script lang="ts">
  import Icon from '../../lib/icons/Icon.svelte';
  import type { Verweis } from '../../lib/types';
  import { host } from '../../lib/host';

  /** Verweise auf fremde Seiten, nur am Handy; am Terminal steht die Adresse als Text. */
  let { links }: { links: Verweis[] } = $props();
</script>

<ul>
  {#each links as link}
    <li>
      <a href={link.url} target="_blank" rel="noopener">
        <span class="worte">
          <span class="titel">{link.titel}</span>
          <span class="adresse">{host(link.url)}</span>
        </span>
        <span class="symbol"><Icon name="external-link" /></span>
      </a>
    </li>
  {/each}
</ul>

<style>
  a {
    display: flex;
    align-items: center;
    gap: 1rem;
    min-height: 4rem;
    padding: 0.7rem 0;
    border-top: 1px solid var(--linie);
    color: var(--text);
    text-decoration: none;
  }
  li:last-child a {
    border-bottom: 1px solid var(--linie);
  }
  .worte {
    flex: 1;
    min-width: 0;
    display: grid;
    line-height: 1.35;
  }
  .titel {
    font-weight: 600;
    font-size: 1.125rem;
  }
  .adresse {
    font-size: 0.9375rem;
    color: var(--text-leise);
  }
  .symbol {
    flex: none;
    width: 1.25rem;
    height: 1.25rem;
    color: var(--text-leise);
  }
</style>
