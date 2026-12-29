<script lang="ts">
  import type { Snippet } from 'svelte';
  import Skyline from '../../lib/Skyline.svelte';

  /**
   * Der „Boden“: Zone für alles, was man antippt. Auf der Startseite reicht er bis zur Mitte
   * und trägt die Kacheln, bei einer Auswahl trägt er die Karten, sonst nur die Leiste.
   */
  let { level, children }: { level: 'start' | 'auswahl' | 'leiste'; children: Snippet } = $props();
</script>

<div class="boden {level}">
  <div class="kette"><Skyline /></div>
  <div class="flaeche">{@render children()}</div>
</div>

<style>
  .boden {
    position: relative;
    z-index: 2;
    display: grid;
    grid-template: auto minmax(0, 1fr) / minmax(0, 1fr);
    flex: none;
    height: var(--boden-leiste);
    transition: height 320ms cubic-bezier(0.2, 0.7, 0.2, 1);
  }
  .auswahl {
    height: var(--boden-auswahl);
  }
  .start {
    height: var(--boden-start);
  }
  .kette {
    height: var(--kette);
    margin-bottom: -1px;
    transition: height 320ms cubic-bezier(0.2, 0.7, 0.2, 1);
    pointer-events: none;
  }
  .start .kette {
    height: var(--kette-start);
  }
  .flaeche {
    --fokus: var(--farbe-gold);
    min-height: 0;
    display: flex;
    flex-direction: column;
    background: var(--farbe-boden);
    color: var(--text-auf-boden);
  }
</style>
