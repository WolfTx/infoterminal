<script lang="ts">
  import type { Snippet } from 'svelte';
  import type { Route } from '../../lib/route';
  import { navigation } from '../navigation.svelte';
  import { shell, type Pager } from '../shell.svelte';

  /**
   * Bereich für längere Inhalte. Blättern lässt sich mit dem Finger und mit den Schaltflächen
   * in der Bodenleiste. Verlaufende Kanten zeigen, dass es weitergeht. Wo er steht, wenn die Seite
   * wechselt, gibt navigation vor; je Seite gibt es ihn einmal.
   */
  let { children }: { children: Snippet } = $props();

  let box = $state<HTMLElement>();
  let top = $state(0);
  let height = $state(0);
  let full = $state(0);

  const canBack = $derived(top > 8);
  const canForward = $derived(top + height < full - 8);

  const move = (direction: 1 | -1) => box?.scrollBy({ top: direction * height * 0.85, behavior: 'smooth' });
  const pager: Pager = {
    get canBack() {
      return canBack;
    },
    get canForward() {
      return canForward;
    },
    back: () => move(-1),
    forward: () => move(1),
  };

  $effect(() => {
    shell.pager = pager;
    return () => {
      if (shell.pager === pager) shell.pager = null;
    };
  });

  let placed: Route | null = null;
  /**
   * Hier ist er stehen geblieben, weil der Inhalt nicht bis zur gemerkten Stelle reicht: Er kommt erst nach und
   * nach, fehlt beim Wechsel der Sprache kurz, oder der Boden ist noch nicht so hoch wie auf dieser Seite.
   */
  let short: number | null = null;

  $effect(() => {
    void full;
    void height;
    if (!box || (placed === navigation.route && short === null)) return;
    placed = navigation.route;
    box.scrollTo({ top: navigation.top });
    short = box.scrollTop < navigation.top - 1 ? box.scrollTop : null;
  });

  function scrolled() {
    if (!box) return;
    top = box.scrollTop;
    if (top === short) return;
    // Am Ende eines zu kurzen Inhalts hat der Browser angehalten, nicht der Gast.
    const stopped = top < navigation.top && top + box.clientHeight >= box.scrollHeight - 1;
    short = stopped ? top : null;
    if (!stopped) navigation.top = top;
  }
</script>

<div class={['rahmen', { oben: canBack, unten: canForward }]} bind:this={box} bind:clientHeight={height} onscroll={scrolled}>
  <div bind:offsetHeight={full}>
    {@render children()}
    {#if shell.side}<div class="neben">{@render shell.side()}</div>{/if}
  </div>
</div>

<style>
  .rahmen {
    --kante-oben: 0rem;
    --kante-unten: 0rem;
    height: 100%;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-width: none;
    touch-action: pan-y;
    mask-image: linear-gradient(to bottom, transparent 0, #000 var(--kante-oben), #000 calc(100% - var(--kante-unten)), transparent 100%);
  }
  .neben {
    max-width: 34rem;
    padding: 0.5rem 0 2rem;
    font-size: 1.3125rem;
  }
  .oben {
    --kante-oben: 2.5rem;
  }
  .unten {
    --kante-unten: 4rem;
  }
</style>
