<script lang="ts">
  import type { Snippet } from 'svelte';
  import { shell } from '../shell.svelte';
  import QrBox from './QrBox.svelte';

  /**
   * Rahmen jeder Themenseite: links der Inhalt, rechts eine schmale Spalte mit dem QR-Code an
   * immer derselben Stelle. `strip` legt Auswahlkarten auf den Boden, `tools` Schaltflächen in
   * die Leiste (mit `crowded`, wenn es mehrere lange sind), `limit` gibt der Seite ein eigenes
   * Zeitlimit in Sekunden. `qr={false}` lässt den QR-Code weg, wenn die Seite selbst einen zeigt:
   * Zwei nebeneinander verwechselt man.
   */
  let {
    children,
    side,
    strip,
    tools,
    crowded = false,
    limit = null,
    qr = true,
  }: { children: Snippet; side?: Snippet; strip?: Snippet; tools?: Snippet; crowded?: boolean; limit?: number | null; qr?: boolean } = $props();

  // Nicht $effect.pre: Beim Wechsel steht die neue Seite schon, bevor die alte aufräumt, und beim
  // Aufräumen sieht Svelte noch die alten Werte. Die alte nähme der neuen die Auswahl weg.
  $effect(() => {
    const own = { strip, tools, crowded, side: shell.narrow ? side : undefined, limit };
    shell.page = own;
    return () => {
      if (shell.page === own) shell.page = null;
    };
  });
</script>

<div class="themenseite">
  <div class="haupt">{@render children()}</div>
  <aside>
    <div class="neben">{#if !shell.narrow}{@render side?.()}{/if}</div>
    {#if qr}<QrBox />{/if}
  </aside>
</div>

<style>
  .themenseite {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 28rem;
    gap: 2.5rem;
    height: 100%;
    padding: 1.25rem var(--rand) 1.25rem;
  }
  .haupt {
    min-width: 0;
    min-height: 0;
  }
  aside {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    grid-template-rows: minmax(0, 1fr) auto;
    gap: 1.25rem;
    min-height: 0;
  }
  /* Was hier nicht ganz hineinpasst, lässt sich mit dem Finger schieben; die Kante verläuft, solange etwas folgt. */
  .neben {
    min-height: 0;
    overflow: hidden auto;
    overscroll-behavior: contain;
    scrollbar-width: none;
    touch-action: pan-y;
    mask-image: linear-gradient(to top, transparent, #000 var(--rest));
    animation: rest linear both;
    animation-timeline: scroll(self);
    animation-range: calc(100% - 4rem) 100%;
  }
  @property --rest {
    syntax: '<length>';
    inherits: false;
    initial-value: 0px;
  }
  @keyframes rest {
    from {
      --rest: 4rem;
    }
  }
  @container seite (width < 92rem) {
    .themenseite {
      grid-template-columns: minmax(0, 1fr) 14rem;
      gap: 1.5rem;
      padding-block: 0.75rem;
    }
    /* Die Spalte gehört hier dem QR-Code allein, `side` steht im Lesebereich. */
    aside {
      row-gap: 0;
    }
  }
  @container seite (orientation: portrait) {
    .themenseite {
      grid-template-columns: 1fr;
      grid-template-rows: minmax(0, 1fr) auto;
      padding-block: 1.25rem;
    }
    aside {
      grid-template-columns: minmax(0, 1fr) 28rem;
      grid-template-rows: auto;
      align-items: end;
    }
  }
</style>
