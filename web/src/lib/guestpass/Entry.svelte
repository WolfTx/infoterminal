<script lang="ts">
  import type { Snippet } from 'svelte';
  import Icon from '../icons/Icon.svelte';
  import OpenMark from '../OpenMark.svelte';
  import type { Stand } from '../types';

  /**
   * Ein Punkt der Liste: Leistung, Angebot, Frage, Hinweis zu Bus und Bahn. Der Text steht unter
   * dem Titel oder, mit --titelspalte, daneben. `lines` sind Zeit und Ort eines Angebots.
   */
  let {
    title,
    icon,
    lines = [],
    stand,
    heading = 'h3',
    children,
  }: { title: string; icon?: string; lines?: (string | undefined)[]; stand?: Stand; heading?: 'h2' | 'h3'; children: Snippet } = $props();
</script>

<li>
  <div class="kopf">
    {#if icon}<span class="symbol"><Icon name={icon} stroke={1.6} /></span>{/if}
    <div>
      <svelte:element this={heading} class="titel">{title}</svelte:element>
      {#each lines as line}{#if line}<p>{line}</p>{/if}{/each}
      <OpenMark {stand} />
    </div>
  </div>
  <div class="text">{@render children()}</div>
</li>

<style>
  li {
    display: grid;
    grid-template-columns: var(--titelspalte, 1fr);
    gap: 0.4rem 2.5rem;
    padding: 1.1rem 0;
    border-top: 1px solid var(--linie);
  }
  .kopf {
    display: flex;
    gap: 0.9rem;
  }
  .symbol {
    flex: none;
    width: 1.75rem;
    height: 1.4em;
    color: var(--farbe-akzent);
  }
  .titel {
    font-family: var(--schrift-info);
    font-size: 1em;
    font-weight: 650;
    line-height: 1.4;
  }
  .kopf p {
    margin-top: 0.15em;
    font-size: 0.875em;
    line-height: 1.35;
    color: var(--text-leise);
  }
  .text {
    line-height: 1.4;
  }
</style>
