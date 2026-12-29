<script lang="ts">
  import { untrack, type Snippet } from 'svelte';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import { endSpace } from './strip';

  /**
   * Reihe von Auswahlkarten auf dem Boden. Passen nicht alle nebeneinander, erscheinen an den
   * Enden Pfeile. Mit rows={2} stehen doppelt so viele flache Karten da; das ist bei Listen
   * ohne Fotos besser als Blättern. Sie füllen sich Spalte für Spalte, mit `columns` stattdessen
   * zeilenweise in so vielen Spalten. `current` ist der Schlüssel der gewählten Karte: Sie wird
   * sichtbar gehalten.
   */
  let {
    children,
    label,
    current = null,
    rows = 1,
    columns,
  }: { children: Snippet; label: string; current?: string | null; rows?: 1 | 2; columns?: number | undefined } = $props();

  const T = { de: { zurueck: 'Weiter nach links', vor: 'Weiter nach rechts' }, it: { zurueck: 'Scorrere a sinistra', vor: 'Scorrere a destra' }, en: { zurueck: 'Scroll left', vor: 'Scroll right' } };
  const t = $derived(T[language.current]);

  let box = $state<HTMLElement>();
  let cards = $state<HTMLElement>();
  let left = $state(0);
  let width = $state(0);
  let height = $state(0);
  let full = $state(0);
  const overflowing = $derived(full > width + 8);
  const space = $derived.by(() => {
    if (!cards || !overflowing) return 0;
    const from = cards.offsetLeft;
    return endSpace(Array.from(cards.children, (card) => (card as HTMLElement).offsetLeft - from), full, width);
  });

  function move(direction: 1 | -1) {
    box?.scrollBy({ left: direction * width * 0.8, behavior: 'smooth' });
  }

  // Ändern sich danach noch die Maße, etwa weil die Pfeile erscheinen oder der Boden noch wächst, muss die
  // gewählte Karte noch einmal in die Mitte.
  $effect(() => {
    void current;
    void full;
    void width;
    void height;
    untrack(() => box?.querySelector('[aria-current="true"]')?.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }));
  });
</script>

<div class="auswahlreihe">
  {#if overflowing}
    <button type="button" class="pfeil" data-schnell aria-label={t.zurueck} disabled={left < 8} onclick={() => move(-1)}><Icon name="chevron-left" /></button>
  {/if}
  <div class="rahmen" role="group" aria-label={label} bind:this={box} bind:clientWidth={width} bind:clientHeight={height} onscroll={() => (left = box?.scrollLeft ?? 0)}>
    <div class={['karten', { doppelt: rows === 2, zeilenweise: columns }]} style:--spalten={columns} style:margin-right="{space}px" bind:this={cards} bind:offsetWidth={full}>{@render children()}</div>
  </div>
  {#if overflowing}
    <button type="button" class="pfeil" data-schnell aria-label={t.vor} disabled={left + width > full + space - 8} onclick={() => move(1)}><Icon name="chevron-right" /></button>
  {/if}
</div>

<style>
  .auswahlreihe {
    flex: 1;
    min-height: 0;
    display: flex;
    gap: 0.75rem;
    padding: 1rem var(--rand) 0;
  }
  .rahmen {
    flex: 1;
    min-width: 0;
    overflow-x: auto;
    overscroll-behavior: contain;
    scrollbar-width: none;
    scroll-snap-type: x proximity;
    touch-action: pan-x;
    border-radius: var(--radius-gross);
  }
  .karten {
    display: flex;
    gap: 0.9rem;
    width: max-content;
    min-width: 100%;
    height: 100%;
  }
  .karten > :global(*) {
    scroll-snap-align: start;
  }
  .doppelt {
    display: grid;
    grid-template-rows: repeat(2, minmax(0, 1fr));
    grid-auto-flow: column;
    grid-auto-columns: auto;
    gap: 0.75rem 0.9rem;
  }
  .zeilenweise {
    grid-template-columns: repeat(var(--spalten), auto);
    grid-auto-flow: row;
  }
  .pfeil {
    flex: none;
    display: grid;
    place-items: center;
    width: 4rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-boden-hell);
    color: var(--farbe-grund);
    transition: opacity 200ms;
  }
  .pfeil :global(svg) {
    width: 2.25rem;
    height: 2.25rem;
  }
  .pfeil:disabled {
    opacity: 0.35;
  }
  .pfeil:active:not(:disabled) {
    background: var(--farbe-gruen);
  }
</style>
