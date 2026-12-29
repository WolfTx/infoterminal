<script lang="ts">
  import Icon from '../../lib/icons/Icon.svelte';
  import Photo from '../../lib/Photo.svelte';

  export interface LinkItem {
    href: string;
    title: string;
    line?: string | undefined;
    icon?: string | undefined;
    photo?: string | undefined;
  }

  /** Liste von Unterseiten, mit Foto oder Symbol */
  let { items }: { items: LinkItem[] } = $props();
</script>

<ul>
  {#each items as item (item.href)}
    <li>
      <a href={item.href}>
        {#if item.photo}
          <span class="foto"><Photo id={item.photo} sizes="6rem" decorative /></span>
        {:else if item.icon}
          <span class="symbol"><Icon name={item.icon} stroke={1.6} /></span>
        {/if}
        <span class="worte">
          <span class="titel">{item.title}</span>
          {#if item.line}<span class="zeile">{item.line}</span>{/if}
        </span>
        <span class="pfeil"><Icon name="chevron-right" /></span>
      </a>
    </li>
  {/each}
</ul>

<style>
  ul {
    margin-top: 1.25rem;
  }
  a {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 1rem;
    min-height: 4rem;
    padding: 0.7rem 0;
    border-top: 1px solid var(--linie);
    color: var(--text);
    text-decoration: none;
  }
  li:last-child a {
    border-bottom: 1px solid var(--linie);
  }
  .foto {
    flex: none;
    width: 6rem;
    height: 4.5rem;
    border-radius: 0.375rem;
    overflow: hidden;
  }
  .symbol {
    flex: none;
    width: 1.75rem;
    height: 1.75rem;
    color: var(--farbe-akzent);
  }
  .worte {
    flex: 1;
    min-width: 0;
    display: grid;
    line-height: 1.35;
    overflow-wrap: anywhere;
  }
  /* Bei großer Schrift ist neben dem Foto zu wenig Platz, dann stehen die Worte darunter. */
  .foto + .worte {
    flex-basis: 7rem;
  }
  .titel {
    font-weight: 600;
    font-size: 1.125rem;
  }
  .zeile {
    font-size: 0.9375rem;
    color: var(--text-leise);
  }
  .pfeil {
    flex: none;
    width: 1.25rem;
    height: 1.25rem;
    color: var(--text-leise);
  }
</style>
