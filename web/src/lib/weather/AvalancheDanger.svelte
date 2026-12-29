<script lang="ts">
  import { language } from '../language.svelte';
  import type { Lawinen } from '../types';
  import { byElevation, elevation, levelColor, levelWord } from './avalanche';

  /**
   * Gefahrenstufen nach Höhenlage: der Berg in den Farben der europäischen Skala, daneben auf
   * gleicher Höhe Wort und Lage. Der Berg ist ein Schema, seine Teilung nicht maßstäblich.
   */
  let { report }: { report: Lawinen } = $props();

  const T = { de: 'darunter nicht bewertet', it: 'al di sotto nessuna valutazione', en: 'not rated below this' };
  const zones = $derived(byElevation(report.stufen));
  /** Liegt unten kein Schnee, beginnt die unterste Stufe erst am Berg. */
  const unrated = $derived(zones.at(-1)?.von !== null);
</script>

<ol style:--zonen={zones.length + (unrated ? 1 : 0)}>
  <li class="umriss" aria-hidden="true">
    <div class="berg">
      {#each zones as zone, i (i)}<span style:background={levelColor(zone.stufe)}></span>{/each}
      {#if unrated}<span class="ohne"></span>{/if}
    </div>
  </li>
  {#each zones as zone, i (i)}
    <li class="zone">
      <b class={{ schild: zone.stufe === 5 }}>{zone.stufe}</b>
      <span class="worte">
        <strong>{levelWord(zone.stufe, language.current)}</strong>
        <span class="lage">{elevation(zone, language.current)}</span>
      </span>
    </li>
  {/each}
  {#if unrated}<li class="zone"><span class="worte"><span class="lage">{T[language.current]}</span></span></li>{/if}
</ol>

<style>
  ol {
    position: relative;
    display: grid;
    grid-auto-rows: calc(13em / var(--zonen));
    line-height: 1.3;
  }
  .umriss {
    position: absolute;
    inset: 0 50% 0 0;
    filter: drop-shadow(0 0 0.03em rgb(23 23 23 / 0.8)) drop-shadow(0 0 0.03em rgb(23 23 23 / 0.8));
  }
  .berg {
    display: flex;
    flex-direction: column;
    height: 100%;
    clip-path: polygon(0 100%, 9% 79%, 16% 80%, 31% 41%, 37% 45%, 47% 14%, 50% 16%, 55% 0, 63% 12%, 68% 11%, 80% 46%, 84% 45%, 93% 73%, 96% 74%, 100% 100%);
  }
  .berg span {
    flex: 1;
  }
  .zone {
    display: grid;
    grid-template-columns: 1fr 1fr;
    align-items: center;
    border-top: 1px solid transparent;
  }
  .zone + .zone {
    border-top-color: rgb(23 23 23 / 0.35);
  }
  b {
    position: relative;
    justify-self: center;
    align-self: end;
    /* unter dem Gipfel, der etwas rechts der Mitte steht */
    margin: 0 0 0.12em 0.35em;
    font-size: 3.6em;
    font-weight: 600;
    line-height: 1;
  }
  /* Gilt eine Stufe für den ganzen Berg, steht die Zahl neben dem Wort. */
  .umriss + .zone:last-child b {
    align-self: center;
  }
  .worte {
    grid-column: 2;
    padding-left: 0.75em;
  }
  strong {
    display: block;
    font-size: 1.35em;
    font-weight: 600;
  }
  .lage {
    font-size: max(0.75em, var(--text-klein));
    color: var(--text-leise);
  }
  .ohne {
    background: var(--farbe-weiss);
  }
  .schild {
    padding: 0 0.22em;
    border-radius: 0.12em;
    background: #171717;
    color: #fff;
    font-size: 2.8em;
  }
</style>
